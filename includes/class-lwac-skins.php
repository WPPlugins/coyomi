<?php
/**
 * 配色 (スキン) と色の設定.
 *
 * @package Coyomi
 */

defined( 'ABSPATH' ) || exit;

/**
 * 配色の定義はここだけに置く. CSS は変数 (--lwac-*) を使うだけで、値はウィジェットの style 属性で渡す.
 *
 * 利用者が変えた色は「スキンの既定値との差分」だけを保存する. スキンを切り替えても、変えていない部分は新しいスキンに従う.
 */
final class LWAC_Skins {

	/**
	 * 既定のスキン.
	 */
	const DEFAULT_SKIN = 'calendrier';

	/**
	 * 配色が使う CSS 変数の名前 (--lwac-{key} の key). skins() の vars のキーと同じもの.
	 *
	 * wp_kses() のたびに呼ばれるフィルタで使うので、訳を読む skins() を通さずに名前だけを持つ. 食い違いはテストで見ている.
	 */
	const VAR_KEYS = array(
		'head-top',
		'head-bottom',
		'head-text',
		'menu-bg',
		'menu-text',
		'weekday-bg',
		'weekday-text',
		'day-bg',
		'day-text',
		'post-bg',
		'post-text',
		'today-bg',
		'today-text',
		'border',
		'mark',
		'event-text',
		'bar',
		'line',
		'gap',
		'nav-border',
		'today-post-bg',
		'today-post-text',
		'radius',
		'cell-radius',
		'shadow',
		'post-weight',
	);

	/**
	 * 利用者が変えられる色. キーは CSS 変数名 (--lwac-{key}) と同じ.
	 *
	 * @return array<string, string> key => 表示名
	 */
	public static function color_fields() {
		return array(
			'head-top'     => __( 'Header background (top)', 'coyomi' ),
			'head-bottom'  => __( 'Header background (bottom)', 'coyomi' ),
			'head-text'    => __( 'Header text', 'coyomi' ),
			'menu-bg'      => __( 'Month menu background', 'coyomi' ),
			'menu-text'    => __( 'Month menu text', 'coyomi' ),
			'weekday-bg'   => __( 'Weekday row background', 'coyomi' ),
			'weekday-text' => __( 'Weekday row text', 'coyomi' ),
			'day-bg'       => __( 'Day background', 'coyomi' ),
			'day-text'     => __( 'Day text', 'coyomi' ),
			'post-bg'      => __( 'Day with posts: background', 'coyomi' ),
			'post-text'    => __( 'Day with posts: text', 'coyomi' ),
			'today-bg'     => __( 'Today: background', 'coyomi' ),
			'today-text'   => __( 'Today: text', 'coyomi' ),
			'border'       => __( 'Grid lines', 'coyomi' ),
			'mark'         => __( 'Event mark (when the event has no color)', 'coyomi' ),
			'event-text'   => __( 'Event list text', 'coyomi' ),
			'bar'          => __( 'Year view bar', 'coyomi' ),
		);
	}

	/**
	 * スキンの一覧.
	 *
	 * 色以外 (角の丸み・影・文字の太さ) も変数で持つ. 利用者が変えられるのは color_fields() の色だけ.
	 *
	 * @return array<string, array{label: string, vars: array<string, string>}>
	 */
	public static function skins() {
		return array(
			'calendrier' => array(
				'label' => __( 'Calendrier (red)', 'coyomi' ),
				'vars'  => array(
					'head-top'     => '#cd310d',
					'head-bottom'  => '#b32b0c',
					'head-text'    => '#ffffff',
					'menu-bg'      => '#ffffff',
					'menu-text'    => '#555555',
					'weekday-bg'   => '#ffffff',
					'weekday-text' => '#666666',
					'day-bg'       => '#ffffff',
					'day-text'     => '#999999',
					'post-bg'      => '#cd310d',
					'post-text'    => '#ffffff',
					'today-bg'     => '#f5d6cf',
					'today-text'   => '#cd310d',
					'border'       => '#e6e6e6',
					'mark'         => '#f0b400',
					'event-text'   => '#555555',
					'bar'          => '#cd310d',
					'line'         => '1px',
					'gap'          => '0',
					'nav-border'   => 'transparent',
					'today-post-bg'   => 'var(--lwac-post-bg)',
					'today-post-text' => 'var(--lwac-post-text)',
					'radius'       => '5px',
					'cell-radius'  => '0',
					'shadow'       => '0 3px 6px rgba(0,0,0,.3)',
					'post-weight'  => 'normal',
				),
			),
			'pastel'     => array(
				'label' => __( 'Pastel', 'coyomi' ),
				'vars'  => array(
					'head-top'     => '#f9d5e5',
					'head-bottom'  => '#f4c2d7',
					'head-text'    => '#6d3b52',
					'menu-bg'      => '#ffffff',
					'menu-text'    => '#6d3b52',
					'weekday-bg'   => '#fff7fb',
					'weekday-text' => '#b27a93',
					'day-bg'       => '#ffffff',
					'day-text'     => '#c3adb8',
					'post-bg'      => '#fbe1ec',
					'post-text'    => '#a0416c',
					'today-bg'     => '#fff1c4',
					'today-text'   => '#a0416c',
					'border'       => '#f4e3eb',
					'mark'         => '#6cbf9b',
					'event-text'   => '#6d3b52',
					'bar'          => '#e48bb0',
					'line'         => '0',
					'gap'          => '3px',
					'nav-border'   => 'transparent',
					'today-post-bg'   => 'var(--lwac-post-bg)',
					'today-post-text' => 'var(--lwac-post-text)',
					'radius'       => '12px',
					'cell-radius'  => '8px',
					'shadow'       => '0 2px 10px rgba(160,65,108,.15)',
					'post-weight'  => 'bold',
				),
			),
			'classic'    => array(
				'label' => __( 'Classic (light)', 'coyomi' ),
				'vars'  => array(
					'head-top'     => '#f6f7f7',
					'head-bottom'  => '#f0f0f1',
					'head-text'    => '#1d2327',
					'menu-bg'      => '#ffffff',
					'menu-text'    => '#1d2327',
					'weekday-bg'   => '#ffffff',
					'weekday-text' => '#646970',
					'day-bg'       => '#ffffff',
					'day-text'     => '#8c8f94',
					'post-bg'      => '#2271b1',
					'post-text'    => '#ffffff',
					'today-bg'     => '#e7f0fa',
					'today-text'   => '#2271b1',
					'border'       => '#dcdcde',
					'mark'         => '#d63638',
					'event-text'   => '#1d2327',
					'bar'          => '#2271b1',
					'line'         => '1px',
					'gap'          => '0',
					'nav-border'   => '#dcdcde',
					'today-post-bg'   => 'var(--lwac-post-bg)',
					'today-post-text' => 'var(--lwac-post-text)',
					'radius'       => '4px',
					'cell-radius'  => '0',
					'shadow'       => '0 1px 3px rgba(0,0,0,.12)',
					'post-weight'  => 'normal',
				),
			),
			'dark'       => array(
				'label' => __( 'Dark', 'coyomi' ),
				'vars'  => array(
					'head-top'     => '#2c2f36',
					'head-bottom'  => '#24272d',
					'head-text'    => '#f1f3f4',
					'menu-bg'      => '#2c2f36',
					'menu-text'    => '#e8eaed',
					'weekday-bg'   => '#1e2025',
					'weekday-text' => '#9aa0a6',
					'day-bg'       => '#1e2025',
					'day-text'     => '#5f6368',
					'post-bg'      => '#8ab4f8',
					'post-text'    => '#202124',
					'today-bg'     => '#3c4043',
					'today-text'   => '#8ab4f8',
					'border'       => '#2f3238',
					'mark'         => '#fdd663',
					'event-text'   => '#e8eaed',
					'bar'          => '#8ab4f8',
					'line'         => '1px',
					'gap'          => '0',
					'nav-border'   => 'transparent',
					'today-post-bg'   => 'var(--lwac-post-bg)',
					'today-post-text' => 'var(--lwac-post-text)',
					'radius'       => '8px',
					'cell-radius'  => '0',
					'shadow'       => '0 3px 10px rgba(0,0,0,.45)',
					'post-weight'  => 'bold',
				),
			),
			'simple'     => array(
				'label' => __( 'Simple (lines and text)', 'coyomi' ),
				'vars'  => array(
					'head-top'     => '#ffffff',
					'head-bottom'  => '#ffffff',
					'head-text'    => '#222222',
					'menu-bg'      => '#ffffff',
					'menu-text'    => '#222222',
					'weekday-bg'   => '#ffffff',
					'weekday-text' => '#999999',
					'day-bg'       => '#ffffff',
					'day-text'     => '#bbbbbb',
					'post-bg'      => '#ffffff',
					'post-text'    => '#e8453c',
					'today-bg'     => '#e8453c',
					'today-text'   => '#ffffff',
					'border'       => '#e3e3e3',
					'mark'         => '#e8453c',
					'event-text'   => '#222222',
					'bar'          => '#e8453c',
					'line'         => '1px',
					'gap'          => '0',
					'nav-border'   => '#e3e3e3',
					'today-post-bg'   => 'var(--lwac-today-bg)',
					'today-post-text' => 'var(--lwac-today-text)',
					'radius'       => '0',
					'cell-radius'  => '0',
					'shadow'       => 'none',
					'post-weight'  => 'bold',
				),
			),
		);
	}

	/**
	 * スキン名を検査する.
	 *
	 * @param mixed $skin 入力.
	 */
	public static function sanitize_skin( $skin ) {
		$skin = sanitize_key( (string) $skin );
		return array_key_exists( $skin, self::skins() ) ? $skin : self::DEFAULT_SKIN;
	}

	/**
	 * 色の入力を検査し、スキンの既定値と同じものは捨てる (差分だけ残す).
	 *
	 * @param mixed  $raw  入力 (key => '#rrggbb').
	 * @param string $skin スキン名.
	 * @return array<string, string>
	 */
	public static function sanitize_colors( $raw, $skin ) {
		return self::diff_colors( $raw, self::palette( $skin, array() ) );
	}

	/**
	 * 色の入力を検査し、基準 (配色の既定、または全体設定を重ねたもの) と同じものは捨てる.
	 *
	 * @param mixed                 $raw  入力 (key => '#rrggbb').
	 * @param array<string, string> $base 基準の色.
	 * @return array<string, string>
	 */
	public static function diff_colors( $raw, array $base ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( array_keys( self::color_fields() ) as $key ) {
			if ( ! isset( $raw[ $key ] ) || ! is_string( $raw[ $key ] ) ) {
				continue;
			}
			$color = sanitize_hex_color( trim( $raw[ $key ] ) );
			if ( ! $color ) {
				continue;
			}
			$color = strtolower( $color );
			if ( ! isset( $base[ $key ] ) || self::expand( $color ) !== self::expand( $base[ $key ] ) ) {
				$out[ $key ] = $color;
			}
		}
		return $out;
	}

	/**
	 * 配色に色の変更を重ねた、色の項目だけの一覧.
	 *
	 * @param string $skin   スキン名.
	 * @param array  $colors 変えた色.
	 * @return array<string, string>
	 */
	public static function palette( $skin, array $colors ) {
		$skins = self::skins();
		$vars  = array_intersect_key( $skins[ self::sanitize_skin( $skin ) ]['vars'], self::color_fields() );
		foreach ( $colors as $key => $color ) {
			if ( isset( $vars[ $key ] ) && is_string( $color ) && sanitize_hex_color( $color ) ) {
				$vars[ $key ] = strtolower( $color );
			}
		}
		return $vars;
	}

	/**
	 * スキンと利用者の色を合わせた CSS 変数 (style 属性の値).
	 *
	 * @param string $skin   スキン名.
	 * @param array  $colors 利用者が変えた色.
	 */
	public static function style( $skin, array $colors ) {
		$skins = self::skins();
		$vars  = array_merge( $skins[ self::sanitize_skin( $skin ) ]['vars'], self::sanitize_colors( $colors, $skin ) );
		$out   = array();
		foreach ( $vars as $key => $value ) {
			$out[] = '--lwac-' . $key . ':' . $value;
		}
		// 区切りは ; だけ (wp_kses() を通しても同じ文字列になる形).
		return implode( ';', $out );
	}

	/**
	 * 出力時の wp_kses() で外枠の style を落とさないよう、配色の CSS 変数の名前を許可する (safe_style_css).
	 *
	 * WordPress 6.0 までは CSS 変数を 1 つも許可していない.
	 *
	 * @param string[] $properties 許可する CSS のプロパティ.
	 * @return string[]
	 */
	public static function allow_css_vars( $properties ) {
		foreach ( self::VAR_KEYS as $key ) {
			$properties[] = '--lwac-' . $key;
		}
		return $properties;
	}

	/**
	 * 配色の CSS 変数の値を許可する (safecss_filter_attr_allow_css).
	 *
	 * 既定の検査は ( を含む値を落とすので、影の rgba() と、WordPress 6.0 までの var() が消える.
	 * Coyomi の変数で、値が色・長さ・語・var(--lwac-*)・rgb() / rgba() だけでできているときに限って通す.
	 *
	 * @param bool   $allow 既定の検査の結果.
	 * @param string $css   検査する宣言 (例: --lwac-shadow:0 3px 6px rgba(0,0,0,.3)).
	 */
	public static function allow_css_value( $allow, $css ) {
		if ( $allow || ! is_string( $css ) || ! preg_match( '/^--lwac-([a-z-]+)\s*:\s*(.+)$/', trim( $css ), $m ) || ! in_array( $m[1], self::VAR_KEYS, true ) ) {
			return $allow;
		}
		return 1 === preg_match( '/^(?:[#a-zA-Z0-9 .%,-]|var\(--lwac-[a-z-]+\)|rgba?\([0-9 .,%]+\))+$/', trim( $m[2] ) );
	}

	/**
	 * '#abc' を '#aabbcc' にそろえる (比較用).
	 *
	 * @param string $hex 色.
	 */
	private static function expand( $hex ) {
		$hex = strtolower( $hex );
		if ( 4 === strlen( $hex ) ) {
			return '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
		}
		return $hex;
	}
}
