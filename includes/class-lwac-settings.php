<?php
/**
 * サイト全体の設定.
 *
 * @package Coyomi
 */

defined( 'ABSPATH' ) || exit;

/**
 * 全体設定 (既定の見た目) と、ウィジェットの設定との重ね合わせ.
 *
 * ウィジェットのレイアウト・配色・nofollow は、空 = 全体設定に従う.
 * 色は「配色の既定 → 全体設定で変えた色 → ウィジェットで変えた色」の順に重ねる.
 * ウィジェットで別の配色を選んだときは、全体設定の色は引き継がない (その配色の既定から始める).
 *
 * 表示のたびに読むので autoload のオプション 1 つにまとめる (追加のクエリにならない).
 */
final class LWAC_Settings {

	/**
	 * オプション名.
	 */
	const OPTION = 'lwac_settings';

	/**
	 * 既定値.
	 */
	public static function defaults() {
		return array(
			'layout'   => 'month',
			'skin'     => LWAC_Skins::DEFAULT_SKIN,
			'colors'   => array(),
			'nofollow' => 0,
		);
	}

	/**
	 * オプションが無ければ autoload で作る.
	 *
	 * 無いままだと get_option() が表示のたびに「無いこと」を確かめるクエリを 1 本投げる.
	 * 有効化のときと管理画面を開いたときに呼ぶ (更新で有効化フックが走らない場合の保険).
	 */
	public static function ensure_option() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', true );
		}
	}

	/**
	 * 保存されている全体設定 (検査済み).
	 */
	public static function get() {
		// 1 回のリクエストで何度も呼ばれる (ウィジェットごと) ので覚えておく. 保存されたら忘れる.
		static $cache = null;
		static $hooked = false;
		if ( ! $hooked ) {
			$hooked = true;
			add_action(
				'update_option_' . self::OPTION,
				static function () use ( &$cache ) {
					$cache = null;
				}
			);
		}
		if ( null !== $cache ) {
			return $cache;
		}
		$raw = get_option( self::OPTION, null );
		if ( null === $raw ) {
			// 有効化フックを通らずに更新された場合など. 無いままだと表示のたびにクエリが増えるので、ここで作る.
			add_option( self::OPTION, self::defaults(), '', true );
			$raw = self::defaults();
		}
		$cache = self::sanitize( is_array( $raw ) ? $raw : array() );
		return $cache;
	}

	/**
	 * 全体設定の入力を検査する.
	 *
	 * @param mixed $raw 入力.
	 */
	public static function sanitize( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$def  = self::defaults();
		$skin = isset( $raw['skin'] ) ? LWAC_Skins::sanitize_skin( $raw['skin'] ) : $def['skin'];
		return array(
			'layout'   => self::sanitize_layout( isset( $raw['layout'] ) ? $raw['layout'] : '', $def['layout'] ),
			'skin'     => $skin,
			'colors'   => LWAC_Skins::sanitize_colors( isset( $raw['colors'] ) ? (array) $raw['colors'] : array(), $skin ),
			'nofollow' => empty( $raw['nofollow'] ) ? 0 : 1,
		);
	}

	/**
	 * レイアウト名を検査する.
	 *
	 * @param mixed  $layout   入力.
	 * @param string $fallback 不正なときの値 ('' = 全体設定に従う).
	 */
	public static function sanitize_layout( $layout, $fallback ) {
		return is_string( $layout ) && array_key_exists( $layout, LWAC_Renderer::layouts() ) ? $layout : $fallback;
	}

	/**
	 * ウィジェットの設定に全体設定を重ねて、実際に使う値を返す.
	 *
	 * @param array $widget LWAC_Widget::settings() の戻り値.
	 * @return array ウィジェットの設定に layout / skin / colors / nofollow を確定させたもの.
	 */
	public static function effective( array $widget ) {
		$global = self::get();

		$widget['layout'] = self::sanitize_layout( $widget['layout'], $global['layout'] );

		if ( '' === (string) $widget['skin'] ) {
			$widget['skin']   = $global['skin'];
			$widget['colors'] = array_merge( $global['colors'], (array) $widget['colors'] );
		} else {
			$widget['skin'] = LWAC_Skins::sanitize_skin( $widget['skin'] );
		}

		$widget['nofollow'] = self::nofollow_of( $widget['nofollow'], $global['nofollow'] );

		return $widget;
	}

	/**
	 * ウィジェットの nofollow 設定を解決する.
	 *
	 * 'yes' / 'no' は個別指定、それ以外は全体設定に従う.
	 * 以前の版はチェックボックス (1 / 0) だったので、1 は 'yes' とみなす.
	 *
	 * @param mixed $value  ウィジェットの値.
	 * @param int   $global 全体設定の値.
	 */
	public static function nofollow_of( $value, $global ) {
		if ( 'yes' === $value || 1 === $value || '1' === $value ) {
			return 1;
		}
		if ( 'no' === $value ) {
			return 0;
		}
		return (int) $global;
	}

	/**
	 * ウィジェットの色の基準になる配色 (色の入力欄の「既定」に使う).
	 *
	 * @param string $widget_skin ウィジェットの配色 ('' = 全体設定に従う).
	 * @return array<string, string> 色の項目 => 色.
	 */
	public static function base_palette( $widget_skin ) {
		if ( '' === (string) $widget_skin ) {
			$global = self::get();
			return LWAC_Skins::palette( $global['skin'], $global['colors'] );
		}
		return LWAC_Skins::palette( $widget_skin, array() );
	}
}
