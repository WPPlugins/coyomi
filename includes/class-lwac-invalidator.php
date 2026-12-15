<?php
/**
 * 再集計のきっかけ.
 *
 * @package Coyomi
 */

defined( 'ABSPATH' ) || exit;

/**
 * 記事の変化を見て「作り直しが要る」印を付け、リクエストの最後に 1 回だけ集計する.
 *
 * 一括編集やインポートで何百件変わっても、集計はリクエストあたり 1 回で済む.
 */
final class LWAC_Invalidator {

	/**
	 * 日次の作り直し (取りこぼしの保険).
	 */
	const CRON_HOOK = 'lwac_daily_rebuild';

	/**
	 * 変わったら作り直すサイトの設定 (パーマリンク構造・サイトの URL・タイムゾーン).
	 */
	const REBUILD_OPTIONS = array( 'permalink_structure', 'home', 'timezone_string', 'gmt_offset' );

	/**
	 * このリクエストで作り直すか.
	 *
	 * @var bool
	 */
	private static $dirty = false;

	/**
	 * フックを登録する.
	 */
	public static function register() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'on_updated' ), 10, 3 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_terms' ), 10, 6 );
		add_action( 'deleted_post', array( __CLASS__, 'on_deleted' ), 10, 2 );
		add_action( 'delete_category', array( __CLASS__, 'mark_dirty' ) );
		// 予定の url は集計したときのパーマリンク、date はサイトのタイムゾーンの日付のまま JSON に残る.
		foreach ( self::REBUILD_OPTIONS as $option ) {
			add_action( 'update_option_' . $option, array( __CLASS__, 'mark_dirty' ) );
		}
		add_action( 'init', array( __CLASS__, 'retry_if_needed' ), 20 );
	}

	/**
	 * 公開状態が変わった (公開・非公開化・ゴミ箱・予約投稿の公開).
	 *
	 * @param string  $new_status 新しい状態.
	 * @param string  $old_status 古い状態.
	 * @param WP_Post $post       投稿.
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status ) {
			return;
		}
		if ( ( 'publish' === $new_status || 'publish' === $old_status ) && self::is_tracked( $post ) ) {
			self::mark_dirty();
		}
	}

	/**
	 * 公開中の記事の日付・パスワードが変わった.
	 *
	 * @param int     $post_id ID.
	 * @param WP_Post $after   更新後.
	 * @param WP_Post $before  更新前.
	 */
	public static function on_updated( $post_id, $after, $before ) {
		if ( 'publish' !== $after->post_status || 'publish' !== $before->post_status || ! self::is_tracked( $after ) ) {
			return;
		}
		if ( $after->post_date !== $before->post_date || $after->post_password !== $before->post_password ) {
			self::mark_dirty();
		}
	}

	/**
	 * 公開中の記事のカテゴリが変わった.
	 *
	 * @param int    $object_id  ID.
	 * @param array  $terms      指定された語.
	 * @param array  $tt_ids     新しい term_taxonomy_id.
	 * @param string $taxonomy   分類.
	 * @param bool   $append     追加か.
	 * @param array  $old_tt_ids 古い term_taxonomy_id.
	 */
	public static function on_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
		if ( 'category' !== $taxonomy ) {
			return;
		}
		$new = array_map( 'intval', (array) $tt_ids );
		$old = array_map( 'intval', (array) $old_tt_ids );
		sort( $new );
		sort( $old );
		if ( $new === $old ) {
			return;
		}
		$post = get_post( $object_id );
		if ( $post && 'publish' === $post->post_status && self::is_tracked( $post ) ) {
			self::mark_dirty();
		}
	}

	/**
	 * 公開中の記事が完全に削除された (ゴミ箱を経由しない削除).
	 *
	 * @param int          $post_id ID.
	 * @param WP_Post|null $post    削除された投稿 (WP 5.5+).
	 */
	public static function on_deleted( $post_id, $post = null ) {
		if ( $post instanceof WP_Post && 'publish' === $post->post_status && self::is_tracked( $post ) ) {
			self::mark_dirty();
		}
	}

	/**
	 * 作り直しの印を付ける. 集計はリクエストの最後に 1 回.
	 */
	public static function mark_dirty() {
		if ( self::$dirty ) {
			return;
		}
		self::$dirty = true;
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
	}

	/**
	 * 印が付いていれば作り直す.
	 */
	public static function flush() {
		if ( ! self::$dirty ) {
			return;
		}
		self::$dirty = false;
		LWAC_Store::rebuild_all();
	}

	/**
	 * 前回ファイルに書けなかった (cron が別ユーザーで動いた等) なら、Web のリクエストでもう一度試す.
	 */
	public static function retry_if_needed() {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$state = LWAC_Store::state();
		if ( $state['dirty'] && time() >= $state['retry_at'] ) {
			self::mark_dirty();
		}
	}

	/**
	 * カレンダーが数えている投稿タイプか.
	 *
	 * @param WP_Post $post 投稿.
	 */
	private static function is_tracked( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		foreach ( LWAC_Store::datasets_in_use() as $dataset ) {
			if ( in_array( $post->post_type, $dataset['post_types'], true ) ) {
				return true;
			}
		}
		return false;
	}
}
