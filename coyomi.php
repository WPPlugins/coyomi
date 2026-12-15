<?php
/**
 * Plugin Name:       Coyomi – Archive Calendar
 * Description:       A calendar widget for date archives that runs no database queries on page views. Post dates are aggregated once when content changes and served as a static JSON file.
 * Version:           0.3.0
 * Requires at least: 5.5
 * Requires PHP:      7.4
 * Author:            Pifto Works
 * Author URI:        https://piftoworks.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       coyomi
 *
 * @package Coyomi
 */

defined( 'ABSPATH' ) || exit;

define( 'LWAC_VERSION', '0.3.0' );
define( 'LWAC_FILE', __FILE__ );
define( 'LWAC_DIR', __DIR__ );

/**
 * CSS / JS の ?ver=. プラグインの版にファイルの更新時刻を足す.
 *
 * 版の上げ忘れがあっても、ファイルを差し替えれば URL が変わる
 * (CDN やブラウザが古い CSS / JS を配り続けないように).
 *
 * @param string $file assets/ からの相対パス.
 */
function lwac_asset_version( $file ) {
	$path  = LWAC_DIR . '/assets/' . $file;
	$mtime = file_exists( $path ) ? filemtime( $path ) : false;
	return LWAC_VERSION . ( $mtime ? '.' . $mtime : '' );
}

require_once LWAC_DIR . '/includes/class-lwac-skins.php';
require_once LWAC_DIR . '/includes/class-lwac-store.php';
require_once LWAC_DIR . '/includes/class-lwac-invalidator.php';
require_once LWAC_DIR . '/includes/class-lwac-renderer.php';
require_once LWAC_DIR . '/includes/class-lwac-widget.php';
require_once LWAC_DIR . '/includes/class-lwac-settings.php';
// ウィジェットの設定フォームは REST (ブロックウィジェット) からも描かれ、そこから設定画面の URL を使うので常に読む.
require_once LWAC_DIR . '/includes/class-lwac-admin.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once LWAC_DIR . '/includes/class-lwac-cli.php';
	WP_CLI::add_command( 'coyomi', 'LWAC_CLI' );
}

add_action(
	'widgets_init',
	static function () {
		register_widget( 'LWAC_Widget' );
	}
);

// 訳は translate.wordpress.org の言語パックで届く (WordPress が自動で読む). languages/ は配布物に入れない.

// カレンダーは出力時に wp_kses() を通す. 外枠の style (配色の CSS 変数) が落ちないようにする.
add_filter( 'safe_style_css', array( 'LWAC_Skins', 'allow_css_vars' ) );
add_filter( 'safecss_filter_attr_allow_css', array( 'LWAC_Skins', 'allow_css_value' ), 10, 2 );

LWAC_Invalidator::register();

if ( is_admin() ) {
	LWAC_Admin::register();
}

add_action( 'wp_enqueue_scripts', array( 'LWAC_Widget', 'enqueue_assets' ) );
add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'widgets.php' === $hook ) {
			LWAC_Widget::enqueue_admin_assets();
		}
	}
);
add_action( 'customize_controls_enqueue_scripts', array( 'LWAC_Widget', 'enqueue_admin_assets' ) );

/*
 * 他のプラグインからの再集計の依頼口.
 * 例: do_action( 'coyomi_request_rebuild' ); (その場では集計せず、リクエストの最後に 1 回だけ行う)
 */
add_action( 'coyomi_request_rebuild', array( 'LWAC_Invalidator', 'mark_dirty' ) );

add_action( LWAC_Invalidator::CRON_HOOK, array( 'LWAC_Store', 'rebuild_all' ) );

register_activation_hook(
	__FILE__,
	static function () {
		LWAC_Settings::ensure_option();
		if ( ! wp_next_scheduled( LWAC_Invalidator::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', LWAC_Invalidator::CRON_HOOK );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( LWAC_Invalidator::CRON_HOOK );
	}
);
