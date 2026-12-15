<?php
/**
 * ウィジェット.
 *
 * @package Coyomi
 */

defined( 'ABSPATH' ) || exit;

/**
 * アーカイブカレンダーのウィジェット.
 */
class LWAC_Widget extends WP_Widget {

	/**
	 * ウィジェットの ID の接頭辞.
	 */
	const ID_BASE = 'lwac_calendar';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			self::ID_BASE,
			__( 'Coyomi Archive Calendar', 'coyomi' ),
			array(
				'classname'                   => 'widget_lwac_calendar',
				'description'                 => __( 'Date archives as a calendar. No database queries on page views.', 'coyomi' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * 既定値を補った設定.
	 *
	 * @param array $instance 保存された設定.
	 */
	public static function settings( $instance ) {
		return wp_parse_args(
			is_array( $instance ) ? $instance : array(),
			array(
				'title'              => __( 'Archives', 'coyomi' ),
				'prev_text'          => '<',
				'next_text'          => '>',
				'categories'         => array(),
				'post_type'          => array( 'post' ),
				'disable_title_link' => 0,
				// 空 = 全体設定 (設定 → Coyomi) に従う.
				'nofollow'           => '',
				'layout'             => '',
				'skin'               => '',
				'colors'             => array(),
			)
		);
	}

	/**
	 * 設定からデータセットを作る.
	 *
	 * @param array $instance 保存された設定.
	 */
	public static function dataset_of( $instance ) {
		$settings = self::settings( $instance );
		return LWAC_Store::dataset( $settings['post_type'], $settings['categories'] );
	}

	/**
	 * 表示.
	 *
	 * @param array $args     サイドバーの設定.
	 * @param array $instance ウィジェットの設定.
	 */
	public function widget( $args, $instance ) {
		$settings = self::settings( $instance );
		$dataset  = self::dataset_of( $instance );
		$key      = LWAC_Store::key( $dataset );
		$data     = LWAC_Store::read( $dataset );

		// フックの外 (ブロック・カスタマイザーのプレビュー等) で呼ばれたときの保険.
		self::enqueue();

		$title = apply_filters( 'widget_title', $settings['title'], $instance, $this->id_base );

		echo wp_kses_post( $args['before_widget'] );
		if ( '' !== (string) $title ) {
			echo wp_kses_post( $args['before_title'] ) . esc_html( $title ) . wp_kses_post( $args['after_title'] );
		}
		echo wp_kses( LWAC_Renderer::render( LWAC_Settings::effective( $settings ), $data, $key ), LWAC_Renderer::allowed_html() );
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * 保存.
	 *
	 * ここではオプションを書き換えない. 従来のウィジェットのカスタマイザーは update() の最中の
	 * オプション更新を監視していて、ウィジェット自身の設定以外が書き換わると
	 * widget_setting_too_many_options で失敗し、公開ボタンが押せなくなる.
	 * データの作り直しはリクエストの最後に回す (まだ使われていない組み合わせは、表示時にその場で作られる).
	 *
	 * @param array $new_instance 入力.
	 * @param array $old_instance 以前の設定.
	 */
	public function update( $new_instance, $old_instance ) {
		$instance = array(
			'title'              => sanitize_text_field( isset( $new_instance['title'] ) ? $new_instance['title'] : '' ),
			'prev_text'          => self::arrow_text( isset( $new_instance['prev_text'] ) ? $new_instance['prev_text'] : '', '<' ),
			'next_text'          => self::arrow_text( isset( $new_instance['next_text'] ) ? $new_instance['next_text'] : '', '>' ),
			'categories'         => array_values( array_filter( array_map( 'absint', isset( $new_instance['categories'] ) ? (array) $new_instance['categories'] : array() ) ) ),
			'post_type'          => array_values( array_filter( array_map( 'sanitize_key', isset( $new_instance['post_type'] ) ? (array) $new_instance['post_type'] : array() ) ) ),
			'disable_title_link' => empty( $new_instance['disable_title_link'] ) ? 0 : 1,
			'nofollow'           => isset( $new_instance['nofollow'] ) && in_array( $new_instance['nofollow'], array( 'yes', 'no' ), true ) ? $new_instance['nofollow'] : '',
			'layout'             => LWAC_Settings::sanitize_layout( isset( $new_instance['layout'] ) ? $new_instance['layout'] : '', '' ),
			'skin'               => isset( $new_instance['skin'] ) && '' !== $new_instance['skin'] ? LWAC_Skins::sanitize_skin( $new_instance['skin'] ) : '',
		);
		// 色は基準 (配色の既定. 全体設定に従うなら全体設定の色を重ねたもの) との差分だけを残す.
		$instance['colors'] = LWAC_Skins::diff_colors( isset( $new_instance['colors'] ) ? (array) $new_instance['colors'] : array(), LWAC_Settings::base_palette( $instance['skin'] ) );
		if ( empty( $instance['post_type'] ) ) {
			$instance['post_type'] = array( 'post' );
		}

		LWAC_Invalidator::mark_dirty();

		return $instance;
	}

	/**
	 * 前後ボタンの文字 (短い文字列だけ).
	 *
	 * @param mixed  $value    入力.
	 * @param string $fallback 空のときの値.
	 */
	public static function arrow_text( $value, $fallback ) {
		$value = trim( wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' === $value ) {
			return $fallback;
		}
		return mb_substr( $value, 0, 8 );
	}

	/**
	 * 設定フォーム.
	 *
	 * @param array $instance 保存された設定.
	 */
	public function form( $instance ) {
		$settings   = self::settings( $instance );
		$cats       = array_map( 'intval', (array) $settings['categories'] );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'coyomi' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $settings['title'] ); ?>">
		</p>
		<?php
		$global    = LWAC_Settings::get();
		$layouts   = LWAC_Renderer::layouts();
		$skins     = LWAC_Skins::skins();
		$base      = LWAC_Settings::base_palette( $settings['skin'] );
		$colors    = LWAC_Skins::diff_colors( (array) $settings['colors'], $base );
		$palettes  = array( '' => LWAC_Settings::base_palette( '' ) );
		foreach ( array_keys( $skins ) as $name ) {
			$palettes[ $name ] = LWAC_Skins::palette( $name, array() );
		}
		/* translators: %s: the site-wide value */
		$follow = __( 'Site-wide setting (%s)', 'coyomi' );
		?>
		<p class="description">
			<?php
			printf(
				/* translators: %s: link to the settings page */
				esc_html__( 'Layout, colors and link settings follow the %s unless you choose them here.', 'coyomi' ),
				'<a href="' . esc_url( LWAC_Admin::page_url() ) . '">' . esc_html__( 'site-wide settings', 'coyomi' ) . '</a>'
			);
			?>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'layout' ) ); ?>"><?php esc_html_e( 'Layout:', 'coyomi' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'layout' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'layout' ) ); ?>">
				<option value="" <?php selected( $settings['layout'], '' ); ?>><?php echo esc_html( sprintf( $follow, $layouts[ $global['layout'] ] ) ); ?></option>
				<?php foreach ( $layouts as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['layout'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'skin' ) ); ?>"><?php esc_html_e( 'Color scheme:', 'coyomi' ); ?></label>
			<select class="widefat lwac-skin" id="<?php echo esc_attr( $this->get_field_id( 'skin' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'skin' ) ); ?>" data-palettes="<?php echo esc_attr( (string) wp_json_encode( $palettes ) ); ?>">
				<option value="" <?php selected( $settings['skin'], '' ); ?>><?php echo esc_html( sprintf( $follow, $skins[ $global['skin'] ]['label'] ) ); ?></option>
				<?php foreach ( $skins as $name => $skin ) : ?>
					<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $settings['skin'], $name ); ?>><?php echo esc_html( $skin['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<details class="lwac-colors" <?php echo empty( $colors ) ? '' : 'open'; ?>>
			<summary><?php esc_html_e( 'Customize colors', 'coyomi' ); ?><?php echo empty( $colors ) ? '' : ' (' . count( $colors ) . ')'; ?></summary>
			<p class="description"><?php esc_html_e( 'Only the colors you change are saved. Press "Default" to go back to the color of the scheme. Colors you have not changed follow the scheme when you switch it.', 'coyomi' ); ?></p>
			<?php foreach ( LWAC_Skins::color_fields() as $field => $label ) : ?>
				<p class="lwac-color-row">
					<label for="<?php echo esc_attr( $this->get_field_id( 'colors-' . $field ) ); ?>" style="display:block"><?php echo esc_html( $label ); ?></label>
					<input type="text" class="lwac-color" data-field="<?php echo esc_attr( $field ); ?>" id="<?php echo esc_attr( $this->get_field_id( 'colors-' . $field ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'colors' ) ); ?>[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( isset( $colors[ $field ] ) ? $colors[ $field ] : $base[ $field ] ); ?>" data-default-color="<?php echo esc_attr( $base[ $field ] ); ?>">
				</p>
			<?php endforeach; ?>
		</details>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'prev_text' ) ); ?>"><?php esc_html_e( 'Previous:', 'coyomi' ); ?></label>
			<input id="<?php echo esc_attr( $this->get_field_id( 'prev_text' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'prev_text' ) ); ?>" type="text" size="4" value="<?php echo esc_attr( $settings['prev_text'] ); ?>">
			<label for="<?php echo esc_attr( $this->get_field_id( 'next_text' ) ); ?>"><?php esc_html_e( 'Next:', 'coyomi' ); ?></label>
			<input id="<?php echo esc_attr( $this->get_field_id( 'next_text' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'next_text' ) ); ?>" type="text" size="4" value="<?php echo esc_attr( $settings['next_text'] ); ?>">
		</p>
		<p><?php esc_html_e( 'Post types:', 'coyomi' ); ?><br>
			<?php foreach ( $post_types as $type ) : ?>
				<label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'post_type' ) ); ?>[]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $settings['post_type'], true ) ); ?>> <?php echo esc_html( $type->labels->singular_name ); ?></label><br>
			<?php endforeach; ?>
		</p>
		<p><?php esc_html_e( 'Categories (none checked = all):', 'coyomi' ); ?></p>
		<div style="max-height:180px;overflow:auto;border:1px solid #dcdcde;padding:4px 8px;margin-bottom:1em">
			<?php
			foreach ( get_categories( array( 'hide_empty' => false ) ) as $cat ) :
				?>
				<label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'categories' ) ); ?>[]" value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php checked( in_array( (int) $cat->term_id, $cats, true ) ); ?>> <?php echo esc_html( $cat->name ); ?></label><br>
			<?php endforeach; ?>
		</div>
		<p>
			<label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'disable_title_link' ) ); ?>" value="1" <?php checked( ! empty( $settings['disable_title_link'] ) ); ?>> <?php esc_html_e( 'Do not link the month title', 'coyomi' ); ?></label>
		</p>
		<p>
			<?php $nofollow = 1 === $settings['nofollow'] || '1' === $settings['nofollow'] ? 'yes' : (string) $settings['nofollow']; ?>
			<label for="<?php echo esc_attr( $this->get_field_id( 'nofollow' ) ); ?>"><?php esc_html_e( 'Add rel="nofollow" to day links', 'coyomi' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'nofollow' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'nofollow' ) ); ?>">
				<option value="" <?php selected( ! in_array( $nofollow, array( 'yes', 'no' ), true ) ); ?>><?php echo esc_html( sprintf( $follow, $global['nofollow'] ? __( 'Add', 'coyomi' ) : __( 'Do not add', 'coyomi' ) ) ); ?></option>
				<option value="yes" <?php selected( $nofollow, 'yes' ); ?>><?php esc_html_e( 'Add', 'coyomi' ); ?></option>
				<option value="no" <?php selected( $nofollow, 'no' ); ?>><?php esc_html_e( 'Do not add', 'coyomi' ); ?></option>
			</select>
		</p>
		<?php
		return '';
	}

	/**
	 * ウィジェットが置かれているページでだけ CSS と JS を読む.
	 */
	public static function enqueue_assets() {
		if ( is_active_widget( false, false, self::ID_BASE, true ) ) {
			self::enqueue();
		}
	}

	/**
	 * 管理画面 (ウィジェット・カスタマイザー) のカラーピッカー.
	 */
	public static function enqueue_admin_assets() {
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'lwac-admin', plugins_url( 'assets/admin-widget.js', LWAC_FILE ), array( 'jquery', 'wp-color-picker' ), lwac_asset_version( 'admin-widget.js' ), true );
	}

	/**
	 * CSS と JS を読み込む (本文はフッター. jQuery は使わない).
	 */
	private static function enqueue() {
		$base = plugins_url( 'assets/', LWAC_FILE );
		wp_enqueue_style( 'lwac-calendar', $base . 'calendar.css', array(), lwac_asset_version( 'calendar.css' ) );
		wp_enqueue_script( 'lwac-calendar', $base . 'calendar.js', array(), lwac_asset_version( 'calendar.js' ), true );
	}
}
