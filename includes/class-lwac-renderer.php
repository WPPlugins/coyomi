<?php
/**
 * 初期表示の HTML.
 *
 * @package Coyomi
 */

defined( 'ABSPATH' ) || exit;

/**
 * 最初に見える状態だけを HTML で出す. 切り替え後は JS がデータファイルから描く.
 *
 * JS が動かない環境でも、最初に見えている日付のリンクは使える.
 * `.lwac-body` と `.lwac-events` の中身は assets/calendar.js と一字一句同じにすること
 * (初期表示と切り替え後で見た目が変わらないように. tests/parity で両者を比べている).
 * そのため URL は get_day_link() ではなく、JS と同じひな形から作り、エスケープも同じ関数で行う.
 * 出力するときは wp_kses( ..., allowed_html() ) を通す. タグや属性を足したら allowed_html() にも足す (テストで見ている).
 */
final class LWAC_Renderer {

	/**
	 * レイアウトの一覧.
	 *
	 * @return array<string, string> key => 表示名
	 */
	public static function layouts() {
		return array(
			'month'    => __( 'Month calendar', 'coyomi' ),
			'week'     => __( 'Week strip', 'coyomi' ),
			'year'     => __( 'Year (12 months)', 'coyomi' ),
			'dropdown' => __( 'Dropdowns only', 'coyomi' ),
			'list'     => __( 'Tree (year / month / days)', 'coyomi' ),
		);
	}

	/**
	 * ウィジェット本体の HTML.
	 *
	 * @param array  $settings LWAC_Widget::settings() の戻り値.
	 * @param array  $data     LWAC_Store::read() の戻り値.
	 * @param string $key      データセットの識別子.
	 */
	public static function render( array $settings, array $data, $key ) {
		global $wp_locale;

		$data['days']   = isset( $data['days'] ) ? (array) $data['days'] : array();
		$data['events'] = isset( $data['events'] ) ? (array) $data['events'] : array();

		$layout = array_key_exists( $settings['layout'], self::layouts() ) ? $settings['layout'] : 'month';
		$months = self::months( $data );
		list( $ym, $mode, $day ) = self::initial_month( $months, self::post_months( $data ) );

		$month_names = array();
		$month_abbr  = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$month_names[] = $wp_locale->get_month( $i );
			$month_abbr[]  = $wp_locale->get_month_abbrev( $wp_locale->get_month( $i ) );
		}
		$weekdays = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$weekdays[] = $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $i ) );
		}

		$has_file = LWAC_Store::has_file( $key );
		$cfg      = array(
			'layout'     => $layout,
			'src'        => $has_file ? LWAC_Store::url( $key ) : '',
			'mode'       => $mode,
			'ym'         => $ym,
			'day'        => $day,
			'today'      => current_time( 'Y-m-d' ),
			'sow'        => (int) get_option( 'start_of_week', 0 ),
			'tz'         => (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ),
			'titleLink'  => empty( $settings['disable_title_link'] ),
			'nofollow'   => ! empty( $settings['nofollow'] ),
			'dayUrl'     => self::link_template( get_day_link( 1987, 6, 5 ), array( '1987', '06', '05' ) ),
			'monthUrl'   => self::link_template( get_month_link( 1987, 6 ), array( '1987', '06' ) ),
			'yearUrl'    => self::link_template( get_year_link( 1987 ), array( '1987' ) ),
			'months'     => $month_names,
			'monthsAbbr' => $month_abbr,
			'weekdays'   => $weekdays,
			/* translators: {month} = month name, {year} = year. Title of the calendar. */
			'titleFmt'   => __( '{month} {year}', 'coyomi' ),
			'dateFmt'    => (string) get_option( 'date_format', 'Y-m-d' ),
			'i18n'       => array(
				'chooseMonth' => __( 'Choose a month', 'coyomi' ),
				'chooseDay'   => __( 'Choose a day', 'coyomi' ),
				'monthPosts'  => __( 'All posts this month', 'coyomi' ),
				/* translators: {from} and {to} are short dates such as 12/4. An event (sale) held on several days in a row. */
				'range'       => __( '{from}–{to}', 'coyomi' ),
				/* translators: Badge on an event (sale) that is held today. */
				'now'         => __( 'On now', 'coyomi' ),
				/* translators: Badge on an event (sale) that has ended. */
				'ended'       => __( 'Ended', 'coyomi' ),
			),
		);

		$view  = self::view( $layout, $cfg, $data, $months );
		$style = LWAC_Skins::style( $settings['skin'], (array) $settings['colors'] );

		$out = '<div class="lwac lwac-layout-' . $layout . '" style="' . esc_attr( $style ) . '" data-lwac="' . esc_attr( (string) wp_json_encode( $cfg ) ) . '"';
		if ( ! $has_file ) {
			// ファイルに書けない環境: 全データを属性に埋め込む (退避時だけ). & も必ず符号化して、JS が元のデータに戻せるようにする.
			$out .= ' data-lwac-data="' . self::h( (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '"';
		}
		$out .= '>';
		if ( null !== $view['title'] ) {
			$out .= self::nav( $settings, $cfg, $view );
		}
		$out .= '<div class="lwac-body">' . $view['body'] . '</div>';
		$out .= '<ul class="lwac-events">' . $view['events'] . '</ul>';
		$out .= '</div>';

		return $out;
	}

	/**
	 * render() が出すタグと属性. 出力するときに wp_kses() へ渡す.
	 *
	 * 外枠の style (配色の CSS 変数) は LWAC_Skins::allow_css_vars() / allow_css_value() で許可している.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html() {
		return array(
			'div'    => array(
				'class'          => true,
				'style'          => true,
				'aria-hidden'    => true,
				'data-lwac'      => true,
				'data-lwac-data' => true,
			),
			'button' => array(
				'type'          => true,
				'class'         => true,
				'aria-label'    => true,
				'aria-expanded' => true,
				'disabled'      => true,
				'data-y'        => true,
				'data-ym'       => true,
			),
			'span'   => array(
				'class'       => true,
				'aria-hidden' => true,
			),
			'a'      => array(
				'href'  => true,
				'class' => true,
				'title' => true,
				'rel'   => true,
			),
			'ul'     => array( 'class' => true ),
			'li'     => array( 'class' => true ),
			'i'      => array(
				'class' => true,
				'style' => true,
			),
			'select' => array(
				'class'      => true,
				'aria-label' => true,
			),
			'option' => array(
				'value'    => true,
				'selected' => true,
			),
		);
	}

	/**
	 * レイアウトごとの初期状態.
	 *
	 * @param string   $layout レイアウト.
	 * @param array    $cfg    設定.
	 * @param array    $data   データ.
	 * @param string[] $months 行き来できる月 (新しい順).
	 * @return array{title: ?string, href: string, prev: bool, next: bool, menu: bool, body: string, events: string}
	 */
	private static function view( $layout, array $cfg, array $data, array $months ) {
		$ym = $cfg['ym'];
		switch ( $layout ) {
			case 'week':
				$weeks = self::weeks( $data, $cfg['sow'] );
				$start = self::initial_week( $cfg, $data, $weeks );
				$mid   = self::add_days( $start, 3 );
				return array(
					'title'  => self::month_title( $cfg, substr( $mid, 0, 7 ) ),
					'href'   => self::fill( $cfg['monthUrl'], substr( $mid, 0, 7 ) ),
					// 最初の週が一覧に無いこともある (対象外カテゴリの記事しか無い日のアーカイブ等) ので、位置ではなく前後の有無で決める.
					'prev'   => empty( $weeks ) || $weeks[ count( $weeks ) - 1 ] >= $start,
					'next'   => empty( $weeks ) || $weeks[0] <= $start,
					'menu'   => count( $months ) > 1,
					'body'   => self::week_body( $start, $data, $cfg ),
					'events' => self::events_between( $start, self::add_days( $start, 6 ), $data, $cfg ),
				);

			case 'year':
				$years = self::years( $months );
				$year  = substr( $ym, 0, 4 );
				$i     = array_search( $year, $years, true );
				return array(
					'title'  => $year,
					'href'   => self::fill( $cfg['yearUrl'], $year . '-01' ),
					'prev'   => $i >= count( $years ) - 1,
					'next'   => $i <= 0,
					'menu'   => count( $years ) > 1,
					'body'   => self::year_body( $year, $data, $cfg ),
					'events' => '',
				);

			case 'dropdown':
				return array(
					'title'  => null,
					'href'   => '',
					'prev'   => true,
					'next'   => true,
					'menu'   => false,
					'body'   => self::dropdown_body( $ym, $months, $data, $cfg ),
					'events' => self::events_between( $ym . '-01', $ym . '-31', $data, $cfg ),
				);

			case 'list':
				return array(
					'title'  => null,
					'href'   => '',
					'prev'   => true,
					'next'   => true,
					'menu'   => false,
					'body'   => self::list_body( array( substr( $ym, 0, 4 ) ), array( $ym ), $months, $data, $cfg ),
					'events' => self::events_between( $ym . '-01', $ym . '-31', $data, $cfg ),
				);

			default:
				$i = array_search( $ym, $months, true );
				return array(
					'title'  => self::month_title( $cfg, $ym ),
					'href'   => self::fill( $cfg['monthUrl'], $ym ),
					'prev'   => $i >= count( $months ) - 1,
					'next'   => $i <= 0,
					'menu'   => count( $months ) > 1,
					'body'   => self::month_body( $ym, $data, $cfg ),
					'events' => self::events_between( $ym . '-01', $ym . '-31', $data, $cfg ),
				);
		}
	}

	/**
	 * 見出し (前後ボタン・タイトル・選択メニューの開閉). 中身は JS がその場で書き換える.
	 *
	 * @param array $settings 設定.
	 * @param array $cfg      表示設定.
	 * @param array $view     初期状態.
	 */
	private static function nav( array $settings, array $cfg, array $view ) {
		$out  = '<div class="lwac-nav">';
		$out .= '<button type="button" class="lwac-prev" aria-label="' . esc_attr__( 'Previous', 'coyomi' ) . '"'
			. ( $view['prev'] ? ' disabled' : '' ) . '><span>' . esc_html( $settings['prev_text'] ) . '</span></button>';
		$out .= '<div class="lwac-head">';
		if ( $cfg['titleLink'] ) {
			$out .= '<a class="lwac-title" href="' . self::h( $view['href'] ) . '">' . self::h( $view['title'] ) . '</a>';
		} else {
			$out .= '<span class="lwac-title">' . self::h( $view['title'] ) . '</span>';
		}
		if ( $view['menu'] ) {
			$out .= '<button type="button" class="lwac-toggle" aria-expanded="false" aria-label="'
				. esc_attr( $cfg['i18n']['chooseMonth'] ) . '"><span aria-hidden="true">&#x25bc;</span></button>';
		}
		$out .= '</div>';
		$out .= '<button type="button" class="lwac-next" aria-label="' . esc_attr__( 'Next', 'coyomi' ) . '"'
			. ( $view['next'] ? ' disabled' : '' ) . '><span>' . esc_html( $settings['next_text'] ) . '</span></button>';
		$out .= '</div>';
		return $out;
	}

	/* ------------------------------------------------------------------
	 * レイアウト: 月
	 * ------------------------------------------------------------------ */

	/**
	 * 曜日の行と 1 か月分のマス目 (6 週 × 7 日で固定. 月によって高さが変わらないように).
	 *
	 * @param string $ym   'YYYY-MM'.
	 * @param array  $data データ.
	 * @param array  $cfg  表示設定.
	 */
	public static function month_body( $ym, array $data, array $cfg ) {
		$out = '<div class="lwac-weekdays" aria-hidden="true">';
		for ( $i = 0; $i < 7; $i++ ) {
			$out .= '<span>' . self::h( $cfg['weekdays'][ ( $i + $cfg['sow'] ) % 7 ] ) . '</span>';
		}
		$out .= '</div><div class="lwac-grid">';

		$year  = (int) substr( $ym, 0, 4 );
		$month = (int) substr( $ym, 5, 2 );
		$lead  = ( (int) gmdate( 'w', gmmktime( 0, 0, 0, $month, 1, $year ) ) - $cfg['sow'] + 7 ) % 7;
		$days  = (int) gmdate( 't', gmmktime( 0, 0, 0, $month, 1, $year ) );

		for ( $cell = 0; $cell < 42; $cell++ ) {
			$day = $cell - $lead + 1;
			if ( $day < 1 || $day > $days ) {
				$out .= '<span class="lwac-day lwac-empty"></span>';
				continue;
			}
			$out .= self::day_cell( sprintf( '%s-%02d', $ym, $day ), $data, $cfg, '' );
		}
		return $out . '</div>';
	}

	/**
	 * 1 日分のマス. 月・週のレイアウトで共通.
	 *
	 * @param string $date  'YYYY-MM-DD'.
	 * @param array  $data  データ.
	 * @param array  $cfg   表示設定.
	 * @param string $extra 日付の前に付ける HTML (週レイアウトの曜日など).
	 */
	private static function day_cell( $date, array $data, array $cfg, $extra ) {
		$ym     = substr( $date, 0, 7 );
		$day    = (int) substr( $date, 8, 2 );
		$posts  = isset( $data['days'][ $ym ] ) && in_array( $day, $data['days'][ $ym ], true );
		$events = self::events_on( $date, $data );

		$cls = 'lwac-day';
		if ( $date === $cfg['today'] ) {
			$cls .= ' lwac-today';
		}
		$marks = '';
		if ( $events ) {
			$cls  .= ' lwac-has-event';
			$marks = '<span class="lwac-marks">' . implode( '', array_map( array( __CLASS__, 'mark' ), array_slice( $events, 0, 3 ) ) ) . '</span>';
		}
		if ( $posts ) {
			$cls .= ' lwac-has-posts';
			return '<span class="' . $cls . '">' . $extra . '<a href="' . self::h( self::fill( $cfg['dayUrl'], $date ) ) . '"'
				. ( $cfg['nofollow'] ? ' rel="nofollow"' : '' ) . ' title="' . self::h( self::format_date( $cfg, $date ) ) . '">'
				. $day . '</a>' . $marks . '</span>';
		}
		return '<span class="' . $cls . '">' . $extra . '<span class="lwac-num">' . $day . '</span>' . $marks . '</span>';
	}

	/* ------------------------------------------------------------------
	 * レイアウト: 週
	 * ------------------------------------------------------------------ */

	/**
	 * 1 週間を横 1 列に. 各マスに曜日を添え、月初めには月名を出す.
	 *
	 * @param string $start 週の初日 'YYYY-MM-DD'.
	 * @param array  $data  データ.
	 * @param array  $cfg   表示設定.
	 */
	public static function week_body( $start, array $data, array $cfg ) {
		$out = '<div class="lwac-weekrow">';
		for ( $i = 0; $i < 7; $i++ ) {
			$date  = self::add_days( $start, $i );
			$wday  = (int) gmdate( 'w', self::ts( $date ) );
			$extra = '<span class="lwac-wd">' . self::h( $cfg['weekdays'][ $wday ] ) . '</span>';
			if ( '01' === substr( $date, 8, 2 ) ) {
				$extra .= '<span class="lwac-mon">' . self::h( $cfg['monthsAbbr'][ (int) substr( $date, 5, 2 ) - 1 ] ) . '</span>';
			}
			$out .= self::day_cell( $date, $data, $cfg, $extra );
		}
		return $out . '</div>';
	}

	/**
	 * 記事か予定のある週 (週の初日, 新しい順).
	 *
	 * @param array $data データ.
	 * @param int   $sow  週の始まり.
	 * @return string[]
	 */
	public static function weeks( array $data, $sow ) {
		$weeks = array();
		foreach ( self::all_days( $data ) as $date ) {
			$weeks[ self::week_start( $date, $sow ) ] = true;
		}
		$weeks = array_keys( $weeks );
		rsort( $weeks, SORT_STRING );
		return $weeks;
	}

	/**
	 * 最初に見せる週.
	 *
	 * @param array    $cfg   表示設定.
	 * @param array    $data  データ.
	 * @param string[] $weeks 週 (新しい順).
	 */
	private static function initial_week( array $cfg, array $data, array $weeks ) {
		if ( '' !== $cfg['day'] ) {
			return self::week_start( $cfg['day'], $cfg['sow'] );
		}
		$limit = 'latest' === $cfg['mode'] ? $cfg['today'] : $cfg['ym'] . '-31';
		// 記事のある日で決める. 見つからないとき (開く月に予定しか無い等) だけ予定の日も見る.
		foreach ( array( false, true ) as $with_events ) {
			$pick = '';
			foreach ( self::all_days( $data, $with_events ) as $date ) {
				if ( $date <= $limit && ( 'latest' === $cfg['mode'] || 0 === strpos( $date, $cfg['ym'] ) ) ) {
					$pick = $date;
				}
			}
			if ( '' !== $pick ) {
				return self::week_start( $pick, $cfg['sow'] );
			}
		}
		return empty( $weeks ) ? self::week_start( $cfg['today'], $cfg['sow'] ) : $weeks[ count( $weeks ) - 1 ];
	}

	/* ------------------------------------------------------------------
	 * レイアウト: 年
	 * ------------------------------------------------------------------ */

	/**
	 * 12 か月のタイル. 記事のあった日の割合を細いバーで見せる.
	 *
	 * @param string $year 年.
	 * @param array  $data データ.
	 * @param array  $cfg  表示設定.
	 */
	public static function year_body( $year, array $data, array $cfg ) {
		$out = '<div class="lwac-yeargrid">';
		for ( $m = 1; $m <= 12; $m++ ) {
			$ym    = sprintf( '%s-%02d', $year, $m );
			$count = isset( $data['days'][ $ym ] ) ? count( $data['days'][ $ym ] ) : 0;
			$total = (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, (int) $year ) );
			$pct   = (int) round( $count / $total * 100 );
			$cls   = 'lwac-mtile';
			if ( substr( $cfg['today'], 0, 7 ) === $ym ) {
				$cls .= ' lwac-today';
			}
			$marks = '';
			if ( ! empty( $data['events'][ $ym ] ) ) {
				$cls  .= ' lwac-has-event';
				// 同じ予定 (続いた日) は印 1 つ.
				$marks = '<span class="lwac-marks">' . implode( '', array_map( array( __CLASS__, 'mark' ), array_slice( self::distinct_events( $data['events'][ $ym ] ), 0, 3 ) ) ) . '</span>';
			}
			$inner = '<span class="lwac-mname">' . self::h( $cfg['monthsAbbr'][ $m - 1 ] ) . '</span>'
				. '<span class="lwac-bar"><i style="width:' . $pct . '%"></i></span>';
			if ( $count > 0 ) {
				$cls .= ' lwac-has-posts';
				$out .= '<span class="' . $cls . '"><a href="' . self::h( self::fill( $cfg['monthUrl'], $ym ) ) . '" title="'
					. self::h( self::month_title( $cfg, $ym ) ) . '">' . $inner . '</a>' . $marks . '</span>';
			} else {
				$out .= '<span class="' . $cls . '">' . $inner . $marks . '</span>';
			}
		}
		return $out . '</div>';
	}

	/**
	 * 記事か予定のある年 (新しい順).
	 *
	 * @param string[] $months 月 (新しい順).
	 * @return string[]
	 */
	public static function years( array $months ) {
		$years = array();
		foreach ( $months as $ym ) {
			$years[ substr( $ym, 0, 4 ) ] = true;
		}
		return array_map( 'strval', array_keys( $years ) );
	}

	/* ------------------------------------------------------------------
	 * レイアウト: ドロップダウン
	 * ------------------------------------------------------------------ */

	/**
	 * 年月と日の 2 段の選択. 日を選ぶとその日のアーカイブへ移る.
	 *
	 * @param string   $ym     選んでいる月.
	 * @param string[] $months 月 (新しい順).
	 * @param array    $data   データ.
	 * @param array    $cfg    表示設定.
	 */
	public static function dropdown_body( $ym, array $months, array $data, array $cfg ) {
		$out = '<div class="lwac-selects"><select class="lwac-sel-month" aria-label="' . self::h( $cfg['i18n']['chooseMonth'] ) . '">';
		foreach ( $months as $m ) {
			$out .= '<option value="' . $m . '"' . ( $m === $ym ? ' selected' : '' ) . '>' . self::h( self::month_title( $cfg, $m ) ) . '</option>';
		}
		$out .= '</select><select class="lwac-sel-day" aria-label="' . self::h( $cfg['i18n']['chooseDay'] ) . '">'
			. '<option value="">' . self::h( $cfg['i18n']['chooseDay'] ) . '</option>';
		foreach ( isset( $data['days'][ $ym ] ) ? $data['days'][ $ym ] : array() as $day ) {
			$date = sprintf( '%s-%02d', $ym, $day );
			$out .= '<option value="' . self::h( self::fill( $cfg['dayUrl'], $date ) ) . '">' . self::h( self::format_date( $cfg, $date ) ) . '</option>';
		}
		$out .= '</select></div>';
		if ( ! empty( $data['days'][ $ym ] ) ) {
			$out .= '<a class="lwac-month-link" href="' . self::h( self::fill( $cfg['monthUrl'], $ym ) ) . '"'
				. ( $cfg['nofollow'] ? ' rel="nofollow"' : '' ) . '>' . self::h( $cfg['i18n']['monthPosts'] ) . '</a>';
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * レイアウト: ツリー
	 * ------------------------------------------------------------------ */

	/**
	 * 年 ▸ 月 ▸ 日付チップ. 開いている年と月だけ中身を出す.
	 *
	 * @param string[] $open_years  開いている年.
	 * @param string[] $open_months 開いている月.
	 * @param string[] $months      月 (新しい順).
	 * @param array    $data        データ.
	 * @param array    $cfg         表示設定.
	 */
	public static function list_body( array $open_years, array $open_months, array $months, array $data, array $cfg ) {
		$out = '<ul class="lwac-tree">';
		foreach ( self::years( $months ) as $year ) {
			$open = in_array( $year, $open_years, true );
			$out .= '<li class="lwac-tree-year' . ( $open ? ' is-open' : '' ) . '"><button type="button" class="lwac-tree-toggle" aria-expanded="'
				. ( $open ? 'true' : 'false' ) . '" data-y="' . $year . '">' . $year . '</button>';
			if ( $open ) {
				$out .= '<ul>';
				foreach ( $months as $ym ) {
					if ( 0 !== strpos( $ym, $year . '-' ) ) {
						continue;
					}
					$mopen = in_array( $ym, $open_months, true );
					$out  .= '<li class="lwac-tree-month' . ( $mopen ? ' is-open' : '' ) . '"><button type="button" class="lwac-tree-toggle" aria-expanded="'
						. ( $mopen ? 'true' : 'false' ) . '" data-ym="' . $ym . '">' . self::h( $cfg['months'][ (int) substr( $ym, 5, 2 ) - 1 ] ) . '</button>';
					if ( $mopen ) {
						$out .= self::chips( $ym, $data, $cfg );
					}
					$out .= '</li>';
				}
				$out .= '</ul>';
			}
			$out .= '</li>';
		}
		return $out . '</ul>';
	}

	/**
	 * 1 か月分の日付チップ.
	 *
	 * @param string $ym   'YYYY-MM'.
	 * @param array  $data データ.
	 * @param array  $cfg  表示設定.
	 */
	private static function chips( $ym, array $data, array $cfg ) {
		$days = isset( $data['days'][ $ym ] ) ? $data['days'][ $ym ] : array();
		foreach ( self::event_days( $ym, $data ) as $event_day ) {
			if ( ! in_array( $event_day, $days, true ) ) {
				$days[] = $event_day;
			}
		}
		sort( $days );
		$out = '<div class="lwac-chips">';
		foreach ( $days as $day ) {
			$out .= self::day_cell( sprintf( '%s-%02d', $ym, $day ), $data, $cfg, '' );
		}
		if ( ! empty( $data['days'][ $ym ] ) ) {
			$out .= '<a class="lwac-month-link" href="' . self::h( self::fill( $cfg['monthUrl'], $ym ) ) . '"'
				. ( $cfg['nofollow'] ? ' rel="nofollow"' : '' ) . '>' . self::h( $cfg['i18n']['monthPosts'] ) . '</a>';
		}
		return $out . '</div>';
	}

	/* ------------------------------------------------------------------
	 * 予定
	 * ------------------------------------------------------------------ */

	/**
	 * 期間内の予定の一覧 (<li> の並び).
	 *
	 * 続いた日は 1 行にまとめ、期間の外へ続く分も含めて「12/4–12/11」と出す.
	 * 行の状態 (開催中・終了) は表示設定の今日で決める. JS はブラウザの今日で描き直すので、
	 * ページキャッシュに古い HTML が残っていても正しく見える.
	 *
	 * @param string $from 'YYYY-MM-DD'.
	 * @param string $to   'YYYY-MM-DD'.
	 * @param array  $data データ.
	 * @param array  $cfg  表示設定.
	 */
	private static function events_between( $from, $to, array $data, array $cfg ) {
		$out = '';
		foreach ( self::event_runs( $data ) as $run ) {
			if ( $run['from'] > $to || $run['to'] < $from ) {
				continue;
			}
			$event = $run['event'];
			$label = '' !== $event['u']
				? '<a href="' . self::h( $event['u'] ) . '">' . self::h( $event['l'] ) . '</a>'
				: '<span>' . self::h( $event['l'] ) . '</span>';
			$date  = self::short_date( $run['from'] );
			if ( $run['to'] !== $run['from'] ) {
				$date = strtr(
					$cfg['i18n']['range'],
					array(
						'{from}' => $date,
						'{to}'   => self::short_date( $run['to'] ),
					)
				);
			}
			if ( $run['to'] < $cfg['today'] ) {
				$state = 'past';
				$badge = $cfg['i18n']['ended'];
			} elseif ( $run['from'] <= $cfg['today'] ) {
				$state = 'now';
				$badge = $cfg['i18n']['now'];
			} else {
				$state = 'next';
				$badge = '';
			}
			$out .= '<li class="lwac-event-' . $state . '">' . self::mark( $event ) . '<span class="lwac-event-date">' . self::h( $date ) . '</span>' . $label
				. ( '' !== $badge ? '<span class="lwac-event-state">' . self::h( $badge ) . '</span>' : '' ) . '</li>';
		}
		return $out;
	}

	/**
	 * 予定を「続いた日」のまとまりにする. 表示名・URL・出どころが同じで日が続くものが 1 つのまとまり.
	 *
	 * @param array $data データ.
	 * @return array<int, array{from: string, to: string, event: array}> 始まりの日の順 (同じ日は差し込まれた順).
	 */
	private static function event_runs( array $data ) {
		$runs   = array();
		$last   = array(); // まとまりの識別 => $runs の位置.
		$months = array_map( 'strval', array_keys( (array) $data['events'] ) );
		sort( $months, SORT_STRING );
		foreach ( $months as $ym ) {
			foreach ( $data['events'][ $ym ] as $event ) {
				$date = sprintf( '%s-%02d', $ym, $event['d'] );
				$id   = self::event_id( $event );
				if ( isset( $last[ $id ] ) ) {
					$run = $runs[ $last[ $id ] ];
					if ( $run['to'] === $date || self::add_days( $run['to'], 1 ) === $date ) {
						$runs[ $last[ $id ] ]['to'] = $date;
						continue;
					}
				}
				$last[ $id ] = count( $runs );
				$runs[]      = array(
					'from'  => $date,
					'to'    => $date,
					'event' => $event,
				);
			}
		}
		return $runs;
	}

	/**
	 * 同じ予定かを見分ける値 (表示名・URL・出どころ).
	 *
	 * @param array $event 予定.
	 */
	private static function event_id( array $event ) {
		return $event['l'] . "\n" . $event['u'] . "\n" . $event['s'];
	}

	/**
	 * 同じ予定を除いた一覧 (最初に出てきたものを残す).
	 *
	 * @param array $events 予定.
	 */
	private static function distinct_events( array $events ) {
		$out = array();
		foreach ( $events as $event ) {
			$id = self::event_id( $event );
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $event;
			}
		}
		return array_values( $out );
	}

	/**
	 * 予定のある日 (ツリーのチップ用).
	 *
	 * @param string $ym   'YYYY-MM'.
	 * @param array  $data データ.
	 * @return int[]
	 */
	private static function event_days( $ym, array $data ) {
		$days = array();
		foreach ( empty( $data['events'][ $ym ] ) ? array() : $data['events'][ $ym ] as $event ) {
			$days[] = (int) $event['d'];
		}
		return array_values( array_unique( $days ) );
	}

	/**
	 * 予定の一覧の日付 (例: 12/4).
	 *
	 * @param string $date 'YYYY-MM-DD'.
	 */
	private static function short_date( $date ) {
		return (int) substr( $date, 5, 2 ) . '/' . (int) substr( $date, 8, 2 );
	}

	/**
	 * その日の予定.
	 *
	 * @param string $date 'YYYY-MM-DD'.
	 * @param array  $data データ.
	 */
	private static function events_on( $date, array $data ) {
		$ym  = substr( $date, 0, 7 );
		$day = (int) substr( $date, 8, 2 );
		$out = array();
		if ( ! empty( $data['events'][ $ym ] ) ) {
			foreach ( $data['events'][ $ym ] as $event ) {
				if ( (int) $event['d'] === $day ) {
					$out[] = $event;
				}
			}
		}
		return $out;
	}

	/**
	 * 予定の印.
	 *
	 * @param array $event 予定.
	 */
	private static function mark( $event ) {
		return '<i class="lwac-mark"' . ( '' !== $event['c'] ? ' style="background:' . self::h( $event['c'] ) . '"' : '' ) . '></i>';
	}

	/* ------------------------------------------------------------------
	 * 月と日付の計算
	 * ------------------------------------------------------------------ */

	/**
	 * 行き来できる月 (新しい順). 記事のある月と予定のある月.
	 *
	 * @param array $data データ.
	 * @return string[] 'YYYY-MM' の配列.
	 */
	public static function months( array $data ) {
		$months = array_map( 'strval', array_unique( array_merge( array_keys( (array) $data['days'] ), array_keys( (array) $data['events'] ) ) ) );
		rsort( $months, SORT_STRING );
		if ( empty( $months ) ) {
			$months = array( current_time( 'Y-m' ) );
		}
		return array_values( $months );
	}

	/**
	 * 記事のある月 (新しい順). 最初に開く月はこれで決める (予定だけの月からは開かない).
	 *
	 * @param array $data データ.
	 * @return string[] 'YYYY-MM' の配列.
	 */
	public static function post_months( array $data ) {
		$months = array_map( 'strval', array_keys( (array) $data['days'] ) );
		rsort( $months, SORT_STRING );
		return $months;
	}

	/**
	 * 記事か予定のある日 (古い順).
	 *
	 * @param array $data        データ.
	 * @param bool  $with_events 予定の日も入れるか.
	 * @return string[] 'YYYY-MM-DD'.
	 */
	private static function all_days( array $data, $with_events = true ) {
		$set = array();
		foreach ( (array) $data['days'] as $ym => $days ) {
			foreach ( $days as $day ) {
				$set[ sprintf( '%s-%02d', $ym, $day ) ] = true;
			}
		}
		foreach ( $with_events ? (array) $data['events'] : array() as $ym => $events ) {
			foreach ( $events as $event ) {
				$set[ sprintf( '%s-%02d', $ym, $event['d'] ) ] = true;
			}
		}
		$dates = array_map( 'strval', array_keys( $set ) );
		sort( $dates, SORT_STRING );
		return $dates;
	}

	/**
	 * 最初に見せる月と、その決め方.
	 *
	 * - 日付アーカイブ: その月 ('fixed'. 日のアーカイブなら日も返す)
	 * - タグ・投稿者などのアーカイブ: 一覧の先頭記事の月 ('fixed')
	 * - それ以外 (トップ・記事・カテゴリ): 今月以前で最新の月 ('latest'. JS が最新のデータで選び直す)
	 *
	 * 予定は開く月を変えない. 年のアーカイブと 'latest' は記事のある月から選ぶ (記事が 1 件も無いときだけ予定の月も見る).
	 *
	 * @param string[] $months      行き来できる月 (新しい順).
	 * @param string[] $post_months 記事のある月 (新しい順). 省略すると $months.
	 * @return array{0: string, 1: string, 2: string} 月, 決め方, 日 (日のアーカイブ以外は '').
	 */
	public static function initial_month( array $months, array $post_months = array() ) {
		$from   = empty( $post_months ) ? $months : $post_months;
		$latest = array( self::latest_until( $from, current_time( 'Y-m' ) ), 'latest', '' );

		if ( is_date() ) {
			$year  = (int) get_query_var( 'year' );
			$month = (int) get_query_var( 'monthnum' );
			$day   = (int) get_query_var( 'day' );
			$m     = (string) get_query_var( 'm' );
			if ( ! $year && strlen( $m ) >= 4 ) {
				$year  = (int) substr( $m, 0, 4 );
				$month = strlen( $m ) >= 6 ? (int) substr( $m, 4, 2 ) : 0;
				$day   = strlen( $m ) >= 8 ? (int) substr( $m, 6, 2 ) : 0;
			}
			if ( $year && $month ) {
				$ym = sprintf( '%04d-%02d', $year, $month );
				if ( ! in_array( $ym, $months, true ) ) {
					return $latest;
				}
				return array( $ym, 'fixed', $day && checkdate( $month, $day, $year ) ? sprintf( '%s-%02d', $ym, $day ) : '' );
			}
			if ( $year ) {
				foreach ( array_merge( $from, $months ) as $ym ) {
					if ( 0 === strpos( $ym, $year . '-' ) ) {
						return array( $ym, 'fixed', '' );
					}
				}
			}
			return $latest;
		}

		if ( is_archive() && ! is_category() ) {
			global $wp_query;
			if ( ! empty( $wp_query->posts[0] ) && $wp_query->posts[0] instanceof WP_Post ) {
				$ym = substr( $wp_query->posts[0]->post_date, 0, 7 );
				if ( in_array( $ym, $months, true ) ) {
					return array( $ym, 'fixed', '' );
				}
			}
		}

		return $latest;
	}

	/**
	 * 今月以前で最新の月. 先の月へは最初から飛ばない.
	 *
	 * @param string[] $months 行き来できる月 (新しい順).
	 * @param string   $now    今月 'YYYY-MM'.
	 */
	public static function latest_until( array $months, $now ) {
		foreach ( $months as $ym ) {
			if ( $ym <= $now ) {
				return $ym;
			}
		}
		return $months[ count( $months ) - 1 ];
	}

	/**
	 * 週の初日.
	 *
	 * @param string $date 'YYYY-MM-DD'.
	 * @param int    $sow  週の始まり (0 = 日曜).
	 */
	public static function week_start( $date, $sow ) {
		$wday = (int) gmdate( 'w', self::ts( $date ) );
		return self::add_days( $date, - ( ( $wday - $sow + 7 ) % 7 ) );
	}

	/**
	 * 日付をずらす.
	 *
	 * @param string $date 'YYYY-MM-DD'.
	 * @param int    $n    日数.
	 */
	public static function add_days( $date, $n ) {
		return gmdate( 'Y-m-d', self::ts( $date ) + $n * DAY_IN_SECONDS );
	}

	/**
	 * 'YYYY-MM-DD' を UTC の時刻に (曜日と日付の計算用).
	 *
	 * @param string $date 日付.
	 */
	private static function ts( $date ) {
		return gmmktime( 0, 0, 0, (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) );
	}

	/**
	 * 月の見出し (例: 9月 2026).
	 *
	 * @param array  $cfg 表示設定.
	 * @param string $ym  'YYYY-MM'.
	 */
	private static function month_title( array $cfg, $ym ) {
		return strtr(
			$cfg['titleFmt'],
			array(
				'{month}' => $cfg['months'][ (int) substr( $ym, 5, 2 ) - 1 ],
				'{year}'  => substr( $ym, 0, 4 ),
			)
		);
	}

	/**
	 * PHP の date() 書式のうち、日付の表示に使う文字だけを扱う (JS の formatDate と同じ).
	 *
	 * @param array  $cfg  表示設定.
	 * @param string $date 'YYYY-MM-DD'.
	 */
	private static function format_date( array $cfg, $date ) {
		$y   = (int) substr( $date, 0, 4 );
		$m   = (int) substr( $date, 5, 2 );
		$d   = (int) substr( $date, 8, 2 );
		$fmt = $cfg['dateFmt'];
		$out = '';
		$len = strlen( $fmt );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $fmt[ $i ];
			if ( '\\' === $c ) {
				++$i;
				$out .= $i < $len ? $fmt[ $i ] : '';
				continue;
			}
			switch ( $c ) {
				case 'Y':
					$out .= $y;
					break;
				case 'y':
					$out .= substr( (string) $y, -2 );
					break;
				case 'n':
					$out .= $m;
					break;
				case 'm':
					$out .= sprintf( '%02d', $m );
					break;
				case 'j':
					$out .= $d;
					break;
				case 'd':
					$out .= sprintf( '%02d', $d );
					break;
				case 'F':
					$out .= $cfg['months'][ $m - 1 ];
					break;
				case 'M':
					$out .= $cfg['monthsAbbr'][ $m - 1 ];
					break;
				case 'D':
				case 'l':
				case 'N':
				case 'w':
				case 'S':
				case 'a':
				case 'A':
				case 'g':
				case 'G':
				case 'h':
				case 'H':
				case 'i':
				case 's':
					break;
				default:
					$out .= $c;
			}
		}
		return trim( $out, " \t,\n" );
	}

	/**
	 * ひな形に日付を入れる (JS の fill と同じ).
	 *
	 * @param string $tpl  ひな形.
	 * @param string $date 'YYYY-MM' か 'YYYY-MM-DD'.
	 */
	private static function fill( $tpl, $date ) {
		$parts = array(
			'{Y}' => substr( $date, 0, 4 ),
			'{m}' => substr( $date, 5, 2 ),
			'{d}' => strlen( $date ) >= 10 ? substr( $date, 8, 2 ) : '01',
		);
		foreach ( $parts as $token => $value ) {
			$pos = strpos( $tpl, $token );
			if ( false !== $pos ) {
				$tpl = substr_replace( $tpl, $value, $pos, strlen( $token ) );
			}
		}
		return $tpl;
	}

	/**
	 * HTML のエスケープ (JS の esc と同じ結果にする).
	 *
	 * @param string $s 文字列.
	 */
	private static function h( $s ) {
		return strtr(
			(string) $s,
			array(
				'&' => '&amp;',
				'<' => '&lt;',
				'>' => '&gt;',
				'"' => '&quot;',
				"'" => '&#39;',
			)
		);
	}

	/**
	 * リンクの URL を JS 用のひな形にする. パーマリンク設定に依存しないよう、実際に作った URL の数字を置き換える.
	 *
	 * @param string   $url   仮の日付で作った URL.
	 * @param string[] $parts 仮の日付の年・月・日 (この順で URL に現れる).
	 */
	private static function link_template( $url, array $parts ) {
		$tokens = array( '{Y}', '{m}', '{d}' );
		$pos    = strrpos( $url, $parts[0] );
		if ( false === $pos ) {
			return '';
		}
		$head = substr( $url, 0, $pos );
		$tail = substr( $url, $pos );
		foreach ( $parts as $i => $part ) {
			$at = strpos( $tail, $part );
			if ( false === $at ) {
				return '';
			}
			$tail = substr_replace( $tail, $tokens[ $i ], $at, strlen( $part ) );
		}
		return esc_url_raw( $head ) . $tail;
	}
}
