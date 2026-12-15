<?php
/**
 * 集計と保存.
 *
 * @package Coyomi
 */

defined( 'ABSPATH' ) || exit;

/**
 * 「記事のある日」の集計と、静的 JSON ファイルへの書き出し.
 *
 * ページ表示では DB を読まない. 集計は記事の変化・ウィジェット設定の保存・日次 cron のときだけ.
 *
 * データセット = 投稿タイプと対象カテゴリの組. 同じ組のウィジェットは 1 つのファイルを共有する.
 * ファイルは `uploads/lwac/{key}.json`. URL は固定で、ブラウザは毎回再検証して読む
 * (ページキャッシュに古い HTML が残っていても、カレンダーは最新のデータで描き直される).
 */
final class LWAC_Store {

	/**
	 * データ形式の版. 形を変えたら上げる (JS 側で照合する).
	 */
	const FORMAT = 1;

	/**
	 * 状態 (小さいので autoload. 表示時に読んでも追加のクエリにならない).
	 */
	const STATE_OPTION = 'lwac_state';

	/**
	 * ファイルに書けない環境向けの退避先 (autoload しない).
	 */
	const FALLBACK_PREFIX = 'lwac_fallback_';

	/**
	 * 保存先のサブディレクトリ名.
	 */
	const SUBDIR = 'lwac';

	/**
	 * ファイルに書けなかったときに、次に試すまでの秒数.
	 */
	const RETRY_INTERVAL = 300;

	/**
	 * 投稿タイプとカテゴリを正規化したデータセットを返す.
	 *
	 * @param mixed $post_types 投稿タイプ (配列).
	 * @param mixed $cats       カテゴリの term_id (配列). 空ならカテゴリで絞らない.
	 * @return array{post_types: string[], cats: int[]}
	 */
	public static function dataset( $post_types, $cats ) {
		$types = array();
		foreach ( (array) $post_types as $type ) {
			$type = sanitize_key( (string) $type );
			if ( '' !== $type ) {
				$types[] = $type;
			}
		}
		if ( empty( $types ) ) {
			$types = array( 'post' );
		}
		$types = array_values( array_unique( $types ) );
		sort( $types );

		$ids = array();
		foreach ( (array) $cats as $cat ) {
			$cat = (int) $cat;
			if ( $cat > 0 ) {
				$ids[] = $cat;
			}
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );

		return array(
			'post_types' => $types,
			'cats'       => $ids,
		);
	}

	/**
	 * データセットの識別子 (ファイル名に使う).
	 *
	 * @param array $dataset self::dataset() の戻り値.
	 */
	public static function key( array $dataset ) {
		return substr( md5( (string) wp_json_encode( $dataset ) ), 0, 12 );
	}

	/**
	 * いま使われているデータセット (ウィジェットの全インスタンスから).
	 *
	 * @return array<string, array> key => dataset
	 */
	public static function datasets_in_use() {
		$out       = array();
		$instances = get_option( 'widget_' . LWAC_Widget::ID_BASE, array() );
		if ( ! is_array( $instances ) ) {
			return $out;
		}
		foreach ( $instances as $number => $instance ) {
			if ( ! is_int( $number ) || ! is_array( $instance ) ) {
				continue;
			}
			$dataset = LWAC_Widget::dataset_of( $instance );
			$out[ self::key( $dataset ) ] = $dataset;
		}
		return $out;
	}

	/**
	 * 使われている全データセットを作り直す.
	 */
	public static function rebuild_all() {
		foreach ( self::datasets_in_use() as $dataset ) {
			self::rebuild( $dataset );
		}
		// ファイルに書けなかったものが残っていれば、Web リクエストでもう一度試す.
		// 書けない状態が続いても毎回のアクセスで集計しないよう、間隔を空ける.
		$state             = self::state();
		$state['dirty']    = ! empty( $state['error'] );
		$state['retry_at'] = $state['dirty'] ? time() + self::RETRY_INTERVAL : 0;
		self::save_state( $state );
		return ! $state['dirty'];
	}

	/**
	 * 1 つのデータセットを集計して書き出す.
	 *
	 * ファイルに書けなかったときは DB に退避し、状態に error を残す.
	 *
	 * @param array $dataset データセット.
	 * @return array 集計した内容.
	 */
	public static function rebuild( array $dataset ) {
		$key     = self::key( $dataset );
		$payload = self::build( $dataset );
		$state   = self::state();

		if ( self::write_file( $key, $payload ) ) {
			delete_option( self::FALLBACK_PREFIX . $key );
			$state['built'][ $key ] = $payload['generated'];
			unset( $state['error'][ $key ] );
			self::save_state( $state );
			return $payload;
		}

		// 予約投稿の cron が別ユーザーで動く環境などで書けないことがある. 表示が止まらないよう DB に退避する.
		update_option( self::FALLBACK_PREFIX . $key, $payload, false );
		$state['built'][ $key ] = $payload['generated'];
		$state['error'][ $key ] = 'write_failed';
		$state['dirty']         = true;
		self::save_state( $state );
		return $payload;
	}

	/**
	 * 集計する (クエリ 1 本 + 外部からの予定).
	 *
	 * @param array $dataset データセット.
	 * @return array{v: int, generated: int, days: array<string, int[]>, events: array<string, array>}
	 */
	public static function build( array $dataset ) {
		global $wpdb;

		$types = $dataset['post_types'];
		$cats  = $dataset['cats'];

		// 投稿タイプとカテゴリの数だけプレースホルダを並べ、値はすべて prepare() に渡す.
		// 直接の問い合わせはこの集計の 1 本だけ (WP_Query では日付の重複を除いた一覧を 1 本で取れない). 結果はファイルに書き出す.
		if ( empty( $cats ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT DATE(p.post_date) AS d FROM {$wpdb->posts} p "
						. 'WHERE p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND p.post_status = 'publish' AND p.post_password = '' ORDER BY d",
					$types
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT DATE(p.post_date) AS d FROM {$wpdb->posts} p "
						. "INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID "
						. "INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id "
						. "AND tt.taxonomy = 'category' AND tt.term_id IN (" . implode( ',', array_fill( 0, count( $cats ), '%d' ) ) . ') '
						. 'WHERE p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND p.post_status = 'publish' AND p.post_password = '' ORDER BY d",
					array_merge( $cats, $types )
				)
			);
		}

		$days = array();
		foreach ( (array) $rows as $date ) {
			if ( ! is_string( $date ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || '0000' === $m[1] ) {
				continue;
			}
			$days[ $m[1] . '-' . $m[2] ][] = (int) $m[3];
		}

		/**
		 * 日付に重ねて表示する予定 (セール等) を差し込む.
		 *
		 * 集計のときだけ呼ばれ、ページ表示では呼ばれない. 重い処理をしてもよい.
		 * 変化したら do_action( 'coyomi_request_rebuild' ) で再集計を頼むこと.
		 *
		 * 1 件の形: array( 'date' => 'YYYY-MM-DD' (サイトのタイムゾーンの日付), 'label' => 表示名,
		 *               'url' => 自サイトの記事の URL (任意), 'color' => '#rrggbb' か '#rgb' (任意), 'source' => 出どころの名札 (任意) )
		 *
		 * @param array $events  予定.
		 * @param array $dataset このカレンダーの投稿タイプとカテゴリ.
		 */
		try {
			$raw_events = apply_filters( 'coyomi_events', array(), $dataset ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 公開しているフック. 接頭辞はスラッグと同じ coyomi_.
		} catch ( \Throwable $e ) {
			// 集計は読者の初回表示や cron の中でも走る. 差し込む側が失敗しても、記事の日だけで集計を続ける.
			$raw_events = array();
		}

		return array(
			'v'         => self::FORMAT,
			'generated' => time(),
			'days'      => $days,
			'events'    => self::sanitize_events( is_array( $raw_events ) ? $raw_events : array() ),
		);
	}

	/**
	 * 外部から来た予定を検査して月ごとにまとめる.
	 *
	 * @param array $raw 予定.
	 * @return array<string, array<int, array{d: int, l: string, u: string, c: string, s: string}>>
	 */
	public static function sanitize_events( array $raw ) {
		$out  = array();
		$seen = array();
		foreach ( $raw as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['date'], $event['label'] ) ) {
				continue;
			}
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $event['date'], $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				continue;
			}
			$label = trim( wp_strip_all_tags( (string) $event['label'] ) );
			if ( '' === $label ) {
				continue;
			}
			$color = isset( $event['color'] ) ? (string) sanitize_hex_color( (string) $event['color'] ) : '';
			$label = mb_substr( $label, 0, 60 );
			$url   = isset( $event['url'] ) ? esc_url_raw( (string) $event['url'] ) : '';

			// 完全に同じ予定 (日付・表示名・URL が同じ) は最初の 1 件だけ残す. 複数のプラグインが同じセールを出したとき.
			$id = $m[0] . "\n" . $label . "\n" . $url;
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;

			$out[ $m[1] . '-' . $m[2] ][] = array(
				'd' => (int) $m[3],
				'l' => $label,
				'u' => $url,
				'c' => $color,
				's' => isset( $event['source'] ) ? substr( sanitize_key( (string) $event['source'] ), 0, 32 ) : '',
			);
		}
		foreach ( $out as $ym => $list ) {
			// 日の順. 同じ日の中は差し込まれた順のまま (PHP 7 の usort は同じ値の順を保たないので、元の位置で決める).
			$order = array_keys( $list );
			usort(
				$order,
				static function ( $a, $b ) use ( $list ) {
					return $list[ $a ]['d'] === $list[ $b ]['d'] ? $a - $b : $list[ $a ]['d'] - $list[ $b ]['d'];
				}
			);
			$sorted = array();
			foreach ( $order as $i ) {
				$sorted[] = $list[ $i ];
			}
			$out[ $ym ] = $sorted;
		}
		ksort( $out );
		return $out;
	}

	/**
	 * 表示用にデータを読む. DB は読まない (ファイルが無い初回と、書けない環境の退避時を除く).
	 *
	 * @param array $dataset データセット.
	 * @return array
	 */
	public static function read( array $dataset ) {
		$key  = self::key( $dataset );
		$path = self::path( $key );

		if ( is_readable( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- ローカルファイル.
			$data = json_decode( (string) file_get_contents( $path ), true );
			if ( is_array( $data ) && isset( $data['v'] ) && self::FORMAT === (int) $data['v'] ) {
				return $data;
			}
		}

		$state = self::state();
		if ( isset( $state['error'][ $key ] ) ) {
			$data = get_option( self::FALLBACK_PREFIX . $key );
			if ( is_array( $data ) ) {
				return $data;
			}
		}

		// 初回だけ: その場で集計する.
		return self::rebuild( $dataset );
	}

	/**
	 * ファイルに書けているか (書けないなら JS は読みに行かず、HTML に埋め込んだデータを使う).
	 *
	 * @param string $key データセットの識別子.
	 */
	public static function has_file( $key ) {
		$state = self::state();
		return ! isset( $state['error'][ $key ] ) && is_readable( self::path( $key ) );
	}

	/**
	 * 保存先ディレクトリ.
	 */
	public static function dir() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . self::SUBDIR;
	}

	/**
	 * データファイルのパス.
	 *
	 * @param string $key データセットの識別子.
	 */
	public static function path( $key ) {
		return self::dir() . '/' . $key . '.json';
	}

	/**
	 * データファイルの URL.
	 *
	 * @param string $key データセットの識別子.
	 */
	public static function url( $key ) {
		$path = wp_normalize_path( self::path( $key ) );

		/*
		 * uploads の URL (wp_upload_dir の baseurl) は使わない. メディアを外部ストレージや CDN に置くサイトでは
		 * 別ドメインを指し、そこにはファイルが無い (あっても CORS で読めない). ファイルを実際に書いた場所から、
		 * サイト本体の URL で組み立てる.
		 */
		$url   = '';
		$roots = array(
			array( wp_normalize_path( untrailingslashit( ABSPATH ) ), 'site_url' ),
			array( wp_normalize_path( untrailingslashit( WP_CONTENT_DIR ) ), 'content_url' ),
		);
		foreach ( $roots as $root ) {
			if ( 0 === strpos( $path, $root[0] . '/' ) ) {
				$url = call_user_func( $root[1], substr( $path, strlen( $root[0] ) ) );
				break;
			}
		}
		if ( '' === $url ) {
			// 設置先の外に uploads がある特殊な構成だけ. 読めないときは JS が警告を出す.
			$uploads = wp_upload_dir( null, false );
			$url     = trailingslashit( $uploads['baseurl'] ) . self::SUBDIR . '/' . $key . '.json';
		}

		/**
		 * データファイルの URL を差し替える (配信の経路が特殊なサイト向け).
		 *
		 * ブラウザがページと同じオリジンで読める URL にすること. 別オリジンなら CORS の許可が要る.
		 *
		 * @param string $url  URL.
		 * @param string $key  データセットの識別子.
		 * @param string $path サーバー上のファイルのパス.
		 */
		return (string) apply_filters( 'coyomi_data_url', $url, $key, $path ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 公開しているフック. 接頭辞はスラッグと同じ coyomi_.
	}

	/**
	 * 途中で読まれても壊れないよう、一時ファイルに書いてから置き換える.
	 *
	 * @param string $key     データセットの識別子.
	 * @param array  $payload 内容.
	 */
	private static function write_file( $key, array $payload ) {
		$dir = self::dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$path = self::path( $key );
		// 置き換え (rename) に要るのはフォルダへの書き込み権限. 書けないときは呼び出し側が DB に退避する.
		if ( ! wp_is_writable( $dir ) ) {
			return false;
		}
		$json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			return false;
		}
		$tmp = $path . '.' . wp_generate_password( 6, false ) . '.tmp';
		/*
		 * WP_Filesystem は使わない. 集計は cron や読者の表示中にも走り、そこでは認証を求められると書けない.
		 * 書いている途中のファイルを読まれないよう、一時ファイルに書いてから置き換える (WP_Filesystem には無い操作).
		 */
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $tmp, $json ) ) {
			wp_delete_file( $tmp );
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if ( ! rename( $tmp, $path ) ) {
			wp_delete_file( $tmp );
			return false;
		}
		// Web サーバーと cron のどちらのユーザーからも読めるように.
		chmod( $path, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		return true;
	}

	/**
	 * 状態を読む.
	 *
	 * @return array{built: array<string, int>, error: array<string, string>, dirty: bool, retry_at: int}
	 */
	public static function state() {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'built'    => isset( $state['built'] ) && is_array( $state['built'] ) ? $state['built'] : array(),
			'error'    => isset( $state['error'] ) && is_array( $state['error'] ) ? $state['error'] : array(),
			'dirty'    => ! empty( $state['dirty'] ),
			'retry_at' => isset( $state['retry_at'] ) ? (int) $state['retry_at'] : 0,
		);
	}

	/**
	 * 状態を保存する.
	 *
	 * @param array $state 状態.
	 */
	public static function save_state( array $state ) {
		update_option( self::STATE_OPTION, $state, true );
	}

	/**
	 * 保存したものをすべて消す (アンインストール時).
	 */
	public static function purge() {
		$state = self::state();
		foreach ( array_keys( $state['built'] ) as $key ) {
			delete_option( self::FALLBACK_PREFIX . $key );
		}
		delete_option( self::STATE_OPTION );
		$dir = self::dir();
		foreach ( (array) glob( $dir . '/*.json' ) as $file ) {
			wp_delete_file( $file );
		}
		// ほかのファイルが残っていれば、フォルダは消さない.
		if ( is_dir( $dir ) && array() === (array) glob( $dir . '/*' ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}
}
