<?php
/**
 * アンインストール: 設定・状態・データファイルを消す.
 *
 * @package Coyomi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-lwac-store.php';

LWAC_Store::purge();
delete_option( 'widget_lwac_calendar' );
delete_option( 'lwac_settings' );
wp_clear_scheduled_hook( 'lwac_daily_rebuild' );
