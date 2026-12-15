<?php
/**
 * 設定画面.
 *
 * @package Coyomi
 */

defined( 'ABSPATH' ) || exit;

/**
 * 設定 → Coyomi.
 *
 * タブ: デザイン (全体設定とプレビュー) / 設置場所 (ウィジェットの一覧) / データ (集計ファイルの状態).
 * 見た目は Kukuriya の管理画面にそろえている (タブ・開閉できるパネル・右側のプレビュー・縞の表).
 */
final class LWAC_Admin {

	/**
	 * 画面のスラッグ.
	 */
	const SLUG = 'coyomi';

	/**
	 * 設定のグループ名.
	 */
	const GROUP = 'lwac_settings_group';

	/**
	 * フックを登録する.
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'init' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LWAC_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_post_lwac_rebuild', array( __CLASS__, 'handle_rebuild' ) );
	}

	/**
	 * 設定画面の URL.
	 *
	 * @param string $tab タブ.
	 */
	public static function page_url( $tab = '' ) {
		$args = array( 'page' => self::SLUG );
		if ( '' !== $tab ) {
			$args['tab'] = $tab;
		}
		return add_query_arg( $args, admin_url( 'options-general.php' ) );
	}

	/**
	 * メニューに足す.
	 */
	public static function menu() {
		$hook = add_options_page(
			__( 'Coyomi', 'coyomi' ),
			__( 'Coyomi', 'coyomi' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
		add_action( 'admin_enqueue_scripts', static function ( $current ) use ( $hook ) {
			if ( $current === $hook ) {
				self::enqueue();
			}
		} );
	}

	/**
	 * 設定の登録. 全体設定のオプションが無ければ autoload で作る
	 * (無いままだと、表示のたびに「無いこと」を確かめるクエリが 1 本増える).
	 */
	public static function init() {
		register_setting(
			self::GROUP,
			LWAC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'LWAC_Settings', 'sanitize' ),
				'default'           => LWAC_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
		LWAC_Settings::ensure_option();
	}

	/**
	 * プラグイン一覧の行に「設定」と「ウィジェット」を足す.
	 *
	 * @param string[] $links 既存のリンク.
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'coyomi' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'widgets.php' ) ) . '">' . esc_html__( 'Widgets', 'coyomi' ) . '</a>'
		);
		return $links;
	}

	/**
	 * 設定画面の CSS と JS. プレビューのために公開側と同じ CSS と JS も読む.
	 */
	private static function enqueue() {
		$base = plugins_url( 'assets/', LWAC_FILE );
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'lwac-calendar', $base . 'calendar.css', array(), lwac_asset_version( 'calendar.css' ) );
		wp_enqueue_style( 'lwac-admin-settings', $base . 'admin-settings.css', array(), lwac_asset_version( 'admin-settings.css' ) );
		wp_enqueue_script( 'lwac-calendar', $base . 'calendar.js', array(), lwac_asset_version( 'calendar.js' ), true );
		wp_enqueue_script( 'lwac-admin-settings', $base . 'admin-settings.js', array( 'jquery', 'wp-color-picker' ), lwac_asset_version( 'admin-settings.js' ), true );
		wp_localize_script(
			'lwac-admin-settings',
			'lwacAdmin',
			array(
				/* translators: 1: number of months, 2: number of days with posts. Result of loading the data file in the browser. */
				'ok'      => __( 'OK: %1$d months, %2$d days', 'coyomi' ),
				/* translators: %s: error message, such as "HTTP 404". */
				'ng'      => __( 'Could not load (%s). The calendar cannot switch months.', 'coyomi' ),
				'loading' => __( 'Checking…', 'coyomi' ),
			)
		);
	}

	/* ==================================================================
	 * 画面
	 * ================================================================== */

	/**
	 * 画面全体.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'design'    => __( 'Design', 'coyomi' ),
			'placement' => __( 'Placement', 'coyomi' ),
			'data'      => __( 'Data', 'coyomi' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示の切り替えだけ.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'design';
		$tab = array_key_exists( $tab, $tabs ) ? $tab : 'design';
		?>
		<div class="wrap lwac-admin">
			<h1 class="lwac-admin__title">
				<span class="dashicons dashicons-calendar-alt lwac-admin__mark" aria-hidden="true"></span>
				<?php esc_html_e( 'Coyomi', 'coyomi' ); ?>
			</h1>
			<?php self::notices(); ?>
			<nav class="lwac-tabs" aria-label="<?php esc_attr_e( 'Sections', 'coyomi' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a class="lwac-tabs__tab<?php echo $key === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::page_url( 'design' === $key ? '' : $key ) ); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'placement' === $tab ) {
				self::tab_placement();
			} elseif ( 'data' === $tab ) {
				self::tab_data();
			} else {
				self::tab_design();
			}
			?>
		</div>
		<?php
	}

	/**
	 * 開閉できるパネル (Kukuriya と同じ見た目).
	 *
	 * @param string   $title 見出し.
	 * @param callable $body  中身を出す関数.
	 * @param bool     $open  開いておくか.
	 * @param string   $class 追加のクラス.
	 */
	private static function panel( $title, $body, $open = true, $class = '' ) {
		?>
		<details class="lwac-panel <?php echo esc_attr( $class ); ?>"<?php echo $open ? ' open' : ''; ?>>
			<summary class="lwac-panel__title"><span><?php echo esc_html( $title ); ?></span></summary>
			<div class="lwac-panel__body"><?php call_user_func( $body ); ?></div>
		</details>
		<?php
	}

	/**
	 * 操作の結果の通知.
	 */
	private static function notices() {
		settings_errors();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- 結果の表示だけ.
		$notice = isset( $_GET['lwac_notice'] ) ? sanitize_key( wp_unslash( $_GET['lwac_notice'] ) ) : '';
		if ( 'rebuilt' === $notice ) {
			$ok = ! empty( $_GET['lwac_ok'] );
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'warning' ) . ' is-dismissible"><p>'
				. esc_html( $ok ? __( 'The data was rebuilt.', 'coyomi' ) : __( 'The data was rebuilt, but some files could not be written. The calendar keeps working from the database copy.', 'coyomi' ) )
				. '</p></div>';
		}
		// phpcs:enable
	}

	/* ------------------------------------------------------------------
	 * デザイン
	 * ------------------------------------------------------------------ */

	/**
	 * デザインのタブ (左に設定、右にプレビュー).
	 */
	private static function tab_design() {
		$settings = LWAC_Settings::get();
		$skins    = LWAC_Skins::skins();
		$vars     = array();
		foreach ( $skins as $name => $skin ) {
			$vars[ $name ] = $skin['vars'];
		}
		?>
		<form method="post" action="options.php" class="lwac-design">
			<?php settings_fields( self::GROUP ); ?>
			<div class="lwac-design__main">
				<?php
				self::panel(
					__( 'Layout', 'coyomi' ),
					static function () use ( $settings ) {
						self::choice_buttons( 'layout', self::layout_descriptions(), $settings['layout'] );
						echo '<p class="lwac-hint">' . esc_html__( 'Each widget can choose its own layout. Widgets set to "Site-wide setting" use this one.', 'coyomi' ) . '</p>';
					}
				);
				self::panel(
					__( 'Color scheme', 'coyomi' ),
					static function () use ( $settings, $skins ) {
						$labels = array();
						foreach ( $skins as $name => $skin ) {
							$labels[ $name ] = array( $skin['label'], '' );
						}
						self::choice_buttons( 'skin', $labels, $settings['skin'], true );
						echo '<p class="lwac-hint">' . esc_html__( 'Switching the scheme keeps the colors you changed below and resets the rest to the new scheme.', 'coyomi' ) . '</p>';
					}
				);
				self::panel(
					__( 'Customize colors', 'coyomi' ),
					static function () use ( $settings ) {
						$base = LWAC_Skins::palette( $settings['skin'], array() );
						echo '<p class="lwac-hint">' . esc_html__( 'Only the colors you change are saved. Press "Default" to go back to the color of the scheme.', 'coyomi' ) . '</p>';
						echo '<div class="lwac-colors-grid">';
						foreach ( LWAC_Skins::color_fields() as $field => $label ) {
							$id = 'lwac-color-' . $field;
							echo '<div class="lwac-color-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>'
								. '<input type="text" class="lwac-color" id="' . esc_attr( $id ) . '" data-field="' . esc_attr( $field ) . '" name="' . esc_attr( LWAC_Settings::OPTION ) . '[colors][' . esc_attr( $field ) . ']" value="'
								. esc_attr( isset( $settings['colors'][ $field ] ) ? $settings['colors'][ $field ] : $base[ $field ] ) . '" data-default-color="' . esc_attr( $base[ $field ] ) . '"></div>';
						}
						echo '</div>';
					}
				);
				self::panel(
					__( 'Links', 'coyomi' ),
					static function () use ( $settings ) {
						echo '<label class="lwac-check"><input type="checkbox" name="' . esc_attr( LWAC_Settings::OPTION ) . '[nofollow]" value="1"' . checked( $settings['nofollow'], 1, false ) . '> '
							. esc_html__( 'Add rel="nofollow" to day links', 'coyomi' ) . '</label>';
						echo '<p class="lwac-hint">' . esc_html__( 'Day archives are a favorite of crawlers. Add nofollow if you do not want them followed from the calendar. Event links (sales etc.) are not affected.', 'coyomi' ) . '</p>';
					}
				);
				?>
				<p class="lwac-design__save"><?php submit_button( __( 'Save settings', 'coyomi' ), 'primary', 'submit', false ); ?></p>
			</div>
			<div class="lwac-design__side">
				<?php
				self::panel(
					__( 'Preview', 'coyomi' ),
					static function () use ( $settings, $vars ) {
						self::preview( $settings, $vars );
					},
					true,
					'lwac-panel--preview'
				);
				?>
			</div>
		</form>
		<?php
	}

	/**
	 * レイアウトの説明.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function layout_descriptions() {
		$layouts = LWAC_Renderer::layouts();
		return array(
			'month'    => array( $layouts['month'], __( 'A month as a grid. The classic look.', 'coyomi' ) ),
			'week'     => array( $layouts['week'], __( 'One week in a row. Compact; steps through weeks with posts.', 'coyomi' ) ),
			'year'     => array( $layouts['year'], __( 'Twelve month tiles with a bar for how many days had posts.', 'coyomi' ) ),
			'dropdown' => array( $layouts['dropdown'], __( 'Pick a month, then a day. Takes the least space.', 'coyomi' ) ),
			'list'     => array( $layouts['list'], __( 'Year, month and day chips that open in place.', 'coyomi' ) ),
		);
	}

	/**
	 * プリセットのボタン (実体はラジオボタン).
	 *
	 * @param string $name     項目名.
	 * @param array  $choices  値 => array( 表示名, 説明 ).
	 * @param string $current  今の値.
	 * @param bool   $inline   横に並べるだけ (説明を出さない).
	 */
	private static function choice_buttons( $name, array $choices, $current, $inline = false ) {
		echo '<div class="lwac-choices' . ( $inline ? ' lwac-choices--inline' : '' ) . '" role="radiogroup">';
		foreach ( $choices as $value => $choice ) {
			echo '<label class="lwac-choice"><input type="radio" class="lwac-choice__input" name="' . esc_attr( LWAC_Settings::OPTION ) . '[' . esc_attr( $name ) . ']" value="' . esc_attr( $value ) . '"'
				. checked( $current, $value, false ) . ' data-kind="' . esc_attr( $name ) . '">'
				. '<span class="lwac-choice__body"><span class="lwac-choice__label">' . esc_html( $choice[0] ) . '</span>'
				. ( '' !== $choice[1] ? '<span class="lwac-choice__desc">' . esc_html( $choice[1] ) . '</span>' : '' )
				. '</span></label>';
		}
		echo '</div>';
	}

	/**
	 * プレビュー. 5 つのレイアウトを公開側と同じ部品で描き、選んでいるものだけ見せる.
	 * 配色と色は保存前でも JS がその場で差し替える.
	 *
	 * @param array $settings 全体設定.
	 * @param array $vars     全スキンの変数.
	 */
	private static function preview( array $settings, array $vars ) {
		$datasets = LWAC_Store::datasets_in_use();
		$dataset  = empty( $datasets ) ? LWAC_Store::dataset( array( 'post' ), array() ) : reset( $datasets );
		$key      = LWAC_Store::key( $dataset );
		$data     = LWAC_Store::read( $dataset );
		?>
		<div class="lwac-preview-controls">
			<label for="lwac-preview-width"><?php esc_html_e( 'Preview width', 'coyomi' ); ?></label>
			<select id="lwac-preview-width">
				<option value="300"><?php esc_html_e( 'Sidebar (300px)', 'coyomi' ); ?></option>
				<option value="240"><?php esc_html_e( 'Narrow sidebar (240px)', 'coyomi' ); ?></option>
				<option value="360"><?php esc_html_e( 'Phone (360px)', 'coyomi' ); ?></option>
				<option value="680"><?php esc_html_e( 'Article width (680px)', 'coyomi' ); ?></option>
			</select>
		</div>
		<div class="lwac-preview" data-skins="<?php echo esc_attr( (string) wp_json_encode( $vars ) ); ?>">
			<div class="lwac-preview__stage" style="width:300px">
				<?php
				foreach ( array_keys( LWAC_Renderer::layouts() ) as $layout ) {
					$widget = array(
						'prev_text'          => '<',
						'next_text'          => '>',
						'disable_title_link' => 0,
						'layout'             => $layout,
						'skin'               => $settings['skin'],
						'colors'             => $settings['colors'],
						'nofollow'           => $settings['nofollow'],
					);
					echo '<div class="lwac-preview__item" data-layout="' . esc_attr( $layout ) . '"' . ( $layout === $settings['layout'] ? '' : ' hidden' ) . '>';
					echo '<h3 class="lwac-preview__widget-title">' . esc_html__( 'Archives', 'coyomi' ) . '</h3>';
					echo wp_kses( LWAC_Renderer::render( $widget, $data, $key ), LWAC_Renderer::allowed_html() );
					echo '</div>';
				}
				?>
			</div>
		</div>
		<p class="lwac-hint">
			<?php
			if ( empty( $datasets ) ) {
				esc_html_e( 'No calendar widget yet, so the preview shows all posts. The preview uses exactly the same styles and script as your site.', 'coyomi' );
			} else {
				esc_html_e( 'The preview uses the data of your first calendar widget and exactly the same styles and script as your site. Your theme may still change fonts and sizes a little.', 'coyomi' );
			}
			?>
		</p>
		<?php
	}

	/* ------------------------------------------------------------------
	 * 設置場所
	 * ------------------------------------------------------------------ */

	/**
	 * 設置場所のタブ.
	 */
	private static function tab_placement() {
		echo '<div class="lwac-card">';
		self::panel( __( 'Calendar widgets', 'coyomi' ), array( __CLASS__, 'widgets_table' ) );
		echo '</div>';
	}

	/**
	 * ウィジェットが置かれているサイドバー.
	 *
	 * @param string $widget_id ウィジェットの ID.
	 * @return string サイドバーの ID. 見つからなければ ''.
	 */
	private static function sidebar_of( $widget_id ) {
		// 生の option を読むだけ (書き戻さない). wp_get_sidebars_widgets() は表示条件のフィルタを通るので、
		// テーマの「PC だけ」などの設定で外れたウィジェットが見つからなくなる.
		$all = get_option( 'sidebars_widgets', array() );
		foreach ( is_array( $all ) ? $all : array() as $sidebar => $widgets ) {
			if ( is_array( $widgets ) && in_array( $widget_id, $widgets, true ) ) {
				return (string) $sidebar;
			}
		}
		return '';
	}

	/**
	 * サイドバーの表示名.
	 *
	 * @param string $sidebar サイドバーの ID.
	 */
	private static function sidebar_label( $sidebar ) {
		global $wp_registered_sidebars;
		if ( '' === $sidebar ) {
			return __( '(not placed)', 'coyomi' );
		}
		if ( 'wp_inactive_widgets' === $sidebar ) {
			return __( 'Inactive widgets', 'coyomi' );
		}
		return isset( $wp_registered_sidebars[ $sidebar ]['name'] ) ? $wp_registered_sidebars[ $sidebar ]['name'] . ' (' . $sidebar . ')' : $sidebar;
	}

	/**
	 * 置いているカレンダーの一覧.
	 */
	public static function widgets_table() {
		$instances = get_option( 'widget_' . LWAC_Widget::ID_BASE, array() );
		$rows      = array();
		if ( is_array( $instances ) ) {
			foreach ( $instances as $number => $instance ) {
				if ( is_int( $number ) && is_array( $instance ) ) {
					$rows[ $number ] = LWAC_Widget::settings( $instance );
				}
			}
		}
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No calendar widget yet. Add "Coyomi Archive Calendar" in Appearance → Widgets.', 'coyomi' ) . '</p>';
		} else {
			$layouts = LWAC_Renderer::layouts();
			$skins   = LWAC_Skins::skins();
			$follow  = __( 'Site-wide', 'coyomi' );
			echo '<table class="lwac-table"><thead><tr><th>' . esc_html__( 'Widget', 'coyomi' ) . '</th><th>' . esc_html__( 'Area', 'coyomi' ) . '</th><th>'
				. esc_html__( 'Layout', 'coyomi' ) . '</th><th>' . esc_html__( 'Color scheme', 'coyomi' ) . '</th><th>'
				. esc_html__( 'Posts counted', 'coyomi' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Edit', 'coyomi' ) . '</span></th></tr></thead><tbody>';
			foreach ( $rows as $number => $w ) {
				$id      = LWAC_Widget::ID_BASE . '-' . $number;
				$eff     = LWAC_Settings::effective( $w );
				$layout  = '' === $w['layout'] ? $follow . ': ' . $layouts[ $eff['layout'] ] : $layouts[ $eff['layout'] ];
				$skin    = '' === $w['skin'] ? $follow . ': ' . $skins[ $eff['skin'] ]['label'] : $skins[ $eff['skin'] ]['label'];
				$colors  = count( (array) $w['colors'] );
				$cats    = empty( $w['categories'] )
					? __( 'all categories', 'coyomi' )
					/* translators: %d: number of categories */
					: sprintf( _n( '%d category', '%d categories', count( $w['categories'] ), 'coyomi' ), count( $w['categories'] ) );
				echo '<tr><td><strong>' . esc_html( '' !== $w['title'] ? $w['title'] : __( '(no title)', 'coyomi' ) ) . '</strong><br><code>' . esc_html( $id ) . '</code></td>'
					. '<td>' . esc_html( self::sidebar_label( self::sidebar_of( $id ) ) ) . '</td>'
					. '<td>' . esc_html( $layout ) . '</td>'
					/* translators: %d: number of colors changed */
					. '<td>' . esc_html( $skin ) . ( $colors ? '<br><small>' . esc_html( sprintf( _n( '%d color changed', '%d colors changed', $colors, 'coyomi' ), $colors ) ) . '</small>' : '' ) . '</td>'
					. '<td>' . esc_html( implode( ', ', (array) $w['post_type'] ) . ' / ' . $cats ) . '</td>'
					. '<td><a class="button button-small" href="' . esc_url( self::customizer_url( $id ) ) . '">' . esc_html__( 'Edit in the Customizer', 'coyomi' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p class="lwac-actions"><a class="button button-primary" href="' . esc_url( admin_url( 'widgets.php' ) ) . '">' . esc_html__( 'Open Widgets', 'coyomi' ) . '</a></p>';
	}

	/**
	 * カスタマイザーで、そのウィジェットがある場所を開く URL.
	 *
	 * ブロック式のウィジェット (WP 5.8+ の既定) ではウィジェットごとの項目が無く、エリア単位でしか開けない.
	 * 従来のウィジェットならウィジェットそのものを開ける (autofocus[control]).
	 *
	 * @param string $widget_id ウィジェットの ID (lwac_calendar-N).
	 */
	public static function customizer_url( $widget_id ) {
		$sidebar = self::sidebar_of( $widget_id );
		if ( '' === $sidebar || 'wp_inactive_widgets' === $sidebar ) {
			$args = array( 'autofocus[panel]' => 'widgets' );
		} elseif ( function_exists( 'wp_use_widgets_block_editor' ) && wp_use_widgets_block_editor() ) {
			$args = array( 'autofocus[section]' => 'sidebar-widgets-' . $sidebar );
		} else {
			$number = (int) substr( $widget_id, strrpos( $widget_id, '-' ) + 1 );
			$args   = array( 'autofocus[control]' => 'widget_' . LWAC_Widget::ID_BASE . '[' . $number . ']' );
		}
		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'customize.php' ) );
	}

	/* ------------------------------------------------------------------
	 * データ
	 * ------------------------------------------------------------------ */

	/**
	 * データのタブ.
	 */
	private static function tab_data() {
		echo '<div class="lwac-card">';
		self::panel( __( 'Coyomi', 'coyomi' ), array( __CLASS__, 'about_panel' ) );
		self::panel( __( 'Aggregated data', 'coyomi' ), array( __CLASS__, 'data_panel' ) );
		self::panel( __( 'For developers', 'coyomi' ), array( __CLASS__, 'developers_panel' ), false );
		echo '</div>';
	}

	/**
	 * 概要.
	 */
	public static function about_panel() {
		$state = LWAC_Store::state();
		$dir   = LWAC_Store::dir();
		$next  = wp_next_scheduled( LWAC_Invalidator::CRON_HOOK );
		echo '<p>' . esc_html__( 'Days with posts are aggregated when content changes and served as a static file. Page views run no database queries for the calendar.', 'coyomi' ) . '</p>';
		self::kv_table(
			array(
				__( 'Version', 'coyomi' )           => LWAC_VERSION,
				__( 'Data directory', 'coyomi' )    => $dir,
				__( 'Writable', 'coyomi' )          => ( is_dir( $dir ) ? wp_is_writable( $dir ) : wp_is_writable( dirname( $dir ) ) ) ? __( 'Yes', 'coyomi' ) : __( 'No (the database copy is used)', 'coyomi' ),
				__( 'Next daily rebuild', 'coyomi' ) => $next ? wp_date( 'Y-m-d H:i:s', $next ) : __( 'Not scheduled', 'coyomi' ),
				__( 'Retry pending', 'coyomi' )     => $state['dirty'] ? __( 'Yes', 'coyomi' ) : __( 'No', 'coyomi' ),
			)
		);
	}

	/**
	 * データセットごとの状態.
	 */
	public static function data_panel() {
		$state    = LWAC_Store::state();
		$datasets = LWAC_Store::datasets_in_use();
		if ( empty( $datasets ) ) {
			echo '<p>' . esc_html__( 'No data yet. It is created when you add a calendar widget.', 'coyomi' ) . '</p>';
		} else {
			echo '<p class="lwac-hint">' . esc_html__( 'Widgets with the same post types and categories share one file.', 'coyomi' ) . '</p>';
			echo '<table class="lwac-table"><thead><tr><th>' . esc_html__( 'File', 'coyomi' ) . '</th><th>' . esc_html__( 'Posts counted', 'coyomi' ) . '</th><th>'
				. esc_html__( 'Months / days / events', 'coyomi' ) . '</th><th>' . esc_html__( 'Size', 'coyomi' ) . '</th><th>'
				. esc_html__( 'Built', 'coyomi' ) . '</th><th>' . esc_html__( 'Loads in the browser', 'coyomi' ) . '</th></tr></thead><tbody>';
			foreach ( $datasets as $key => $dataset ) {
				$path  = LWAC_Store::path( $key );
				$data  = is_readable( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$days  = 0;
				$evts  = 0;
				if ( is_array( $data ) ) {
					foreach ( (array) $data['days'] as $list ) {
						$days += count( $list );
					}
					foreach ( (array) $data['events'] as $list ) {
						$evts += count( $list );
					}
				}
				$error = isset( $state['error'][ $key ] );
				$url   = LWAC_Store::url( $key );
				echo '<tr><td><code>' . esc_html( $key ) . '.json</code>' . ( $error ? '<br><span class="lwac-bad">' . esc_html__( 'Could not write the file. Using the database copy.', 'coyomi' ) . '</span>' : '' ) . '</td>'
					. '<td>' . esc_html( implode( ', ', $dataset['post_types'] ) . ' / ' . ( empty( $dataset['cats'] ) ? __( 'all categories', 'coyomi' ) : implode( ', ', $dataset['cats'] ) ) ) . '</td>'
					. '<td>' . ( is_array( $data ) ? esc_html( count( (array) $data['days'] ) . ' / ' . $days . ' / ' . $evts ) : '—' ) . '</td>'
					. '<td>' . esc_html( is_readable( $path ) ? size_format( (int) filesize( $path ) ) : '—' ) . '</td>'
					. '<td>' . esc_html( isset( $state['built'][ $key ] ) ? wp_date( 'Y-m-d H:i:s', (int) $state['built'][ $key ] ) : '—' ) . '</td>'
					. '<td><button type="button" class="button button-small lwac-check-url" data-url="' . esc_url( $url ) . '">' . esc_html__( 'Check', 'coyomi' ) . '</button> <span class="lwac-check-result" aria-live="polite"></span>'
					. '<br><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><small>' . esc_html( $url ) . '</small></a></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lwac-actions">';
		wp_nonce_field( 'lwac_rebuild' );
		echo '<input type="hidden" name="action" value="lwac_rebuild">';
		echo '<a class="lwac-link-button" href="' . esc_url( self::page_url( 'data' ) ) . '">' . esc_html__( 'Reload', 'coyomi' ) . '</a> ';
		submit_button( __( 'Rebuild now', 'coyomi' ), 'primary', 'submit', false );
		echo '</form>';
	}

	/**
	 * 開発者向けの説明.
	 */
	public static function developers_panel() {
		self::kv_table(
			array(
				'coyomi_events'          => __( 'Filter. Add events (sales etc.) to days. Called only when the data is rebuilt.', 'coyomi' ),
				'coyomi_request_rebuild' => __( 'Action. Ask for a rebuild at the end of the request.', 'coyomi' ),
				'coyomi_data_url'        => __( 'Filter. Change the data file URL (for unusual setups).', 'coyomi' ),
				'wp coyomi status'       => __( 'WP-CLI. Show the data files.', 'coyomi' ),
				'wp coyomi rebuild'      => __( 'WP-CLI. Rebuild all data files.', 'coyomi' ),
				'wp coyomi compare'      => __( 'WP-CLI. Compare the days with the legacy plugin\'s queries.', 'coyomi' ),
			),
			true
		);
	}

	/**
	 * 縞の表 (項目 => 値).
	 *
	 * @param array<string, string> $rows 行.
	 * @param bool                  $code 項目を等幅にする.
	 */
	private static function kv_table( array $rows, $code = false ) {
		echo '<table class="lwac-table lwac-table--kv"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . ( $code ? '<code>' . esc_html( $label ) . '</code>' : esc_html( $label ) ) . '</th><td>' . esc_html( (string) $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ==================================================================
	 * 操作
	 * ================================================================== */

	/**
	 * 今すぐ作り直す.
	 */
	public static function handle_rebuild() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'coyomi' ), 403 );
		}
		check_admin_referer( 'lwac_rebuild' );
		$ok = LWAC_Store::rebuild_all();
		wp_safe_redirect(
			add_query_arg(
				array(
					'lwac_notice' => 'rebuilt',
					'lwac_ok'     => $ok ? 1 : 0,
				),
				self::page_url( 'data' )
			)
		);
		exit;
	}
}
