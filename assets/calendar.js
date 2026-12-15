/**
 * Coyomi - 切り替えと描き直し.
 *
 * 最初の状態は PHP が描いている. ここではデータファイル (静的 JSON) を読み、
 * 最新のデータで描き直してから、前後の切り替え・月の選択・ツリーの開閉を受け持つ.
 * `.lwac-body` と `.lwac-events` の中身は includes/class-lwac-renderer.php と一字一句同じにすること.
 */
( function () {
	'use strict';

	var FORMAT = 1;
	var DAY_MS = 86400000;

	/* ---------------------------------------------------------------
	 * 文字列と日付
	 * --------------------------------------------------------------- */

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function h( s ) {
		return String( s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	function fill( tpl, date ) {
		return tpl
			.replace( '{Y}', date.slice( 0, 4 ) )
			.replace( '{m}', date.slice( 5, 7 ) )
			.replace( '{d}', date.length >= 10 ? date.slice( 8, 10 ) : '01' );
	}

	function ts( date ) {
		return Date.UTC( +date.slice( 0, 4 ), +date.slice( 5, 7 ) - 1, +date.slice( 8, 10 ) );
	}

	function iso( t ) {
		var d = new Date( t );
		return d.getUTCFullYear() + '-' + pad( d.getUTCMonth() + 1 ) + '-' + pad( d.getUTCDate() );
	}

	function addDays( date, n ) {
		return iso( ts( date ) + n * DAY_MS );
	}

	function wday( date ) {
		return new Date( ts( date ) ).getUTCDay();
	}

	function weekStart( date, sow ) {
		return addDays( date, -( ( wday( date ) - sow + 7 ) % 7 ) );
	}

	function daysInMonth( ym ) {
		return new Date( Date.UTC( +ym.slice( 0, 4 ), +ym.slice( 5, 7 ), 0 ) ).getUTCDate();
	}

	function today( cfg ) {
		return iso( Date.now() + cfg.tz * 1000 );
	}

	function monthTitle( cfg, ym ) {
		return cfg.titleFmt.replace( '{month}', cfg.months[ +ym.slice( 5, 7 ) - 1 ] ).replace( '{year}', ym.slice( 0, 4 ) );
	}

	/**
	 * PHP の date() 書式のうち、日付の表示に使う文字だけを扱う (PHP 側の format_date と同じ).
	 */
	function formatDate( cfg, date ) {
		var y = +date.slice( 0, 4 );
		var m = +date.slice( 5, 7 );
		var d = +date.slice( 8, 10 );
		var fmt = cfg.dateFmt;
		var out = '';
		for ( var i = 0; i < fmt.length; i++ ) {
			var c = fmt.charAt( i );
			if ( '\\' === c ) {
				i++;
				out += fmt.charAt( i );
				continue;
			}
			switch ( c ) {
				case 'Y': out += y; break;
				case 'y': out += String( y ).slice( -2 ); break;
				case 'n': out += m; break;
				case 'm': out += pad( m ); break;
				case 'j': out += d; break;
				case 'd': out += pad( d ); break;
				case 'F': out += cfg.months[ m - 1 ]; break;
				case 'M': out += cfg.monthsAbbr[ m - 1 ]; break;
				case 'D': case 'l': case 'N': case 'w': case 'S':
				case 'a': case 'A': case 'g': case 'G': case 'h': case 'H': case 'i': case 's':
					break;
				default: out += c;
			}
		}
		return out.replace( /^[\s,]+|[\s,]+$/g, '' );
	}

	/* ---------------------------------------------------------------
	 * データの見方
	 * --------------------------------------------------------------- */

	function monthsOf( data ) {
		var seen = {};
		Object.keys( data.days ).concat( Object.keys( data.events ) ).forEach( function ( ym ) {
			seen[ ym ] = true;
		} );
		return Object.keys( seen ).sort().reverse();
	}

	/* 記事のある月. 最初に開く月はこれで決める (予定だけの月からは開かない). */
	function postMonthsOf( data ) {
		return Object.keys( data.days ).sort().reverse();
	}

	function yearsOf( months ) {
		var seen = {};
		var out = [];
		months.forEach( function ( ym ) {
			var y = ym.slice( 0, 4 );
			if ( ! seen[ y ] ) {
				seen[ y ] = true;
				out.push( y );
			}
		} );
		return out;
	}

	/* 記事か予定のある日 (古い順). withEvents が false なら記事の日だけ. */
	function allDays( data, withEvents ) {
		var set = {};
		Object.keys( data.days ).forEach( function ( ym ) {
			data.days[ ym ].forEach( function ( d ) {
				set[ ym + '-' + pad( d ) ] = true;
			} );
		} );
		Object.keys( false === withEvents ? {} : data.events ).forEach( function ( ym ) {
			data.events[ ym ].forEach( function ( ev ) {
				set[ ym + '-' + pad( ev.d ) ] = true;
			} );
		} );
		return Object.keys( set ).sort();
	}

	function weeksOf( data, sow ) {
		var seen = {};
		allDays( data ).forEach( function ( date ) {
			seen[ weekStart( date, sow ) ] = true;
		} );
		return Object.keys( seen ).sort().reverse();
	}

	function latestUntil( list, limit ) {
		for ( var i = 0; i < list.length; i++ ) {
			if ( list[ i ] <= limit ) {
				return list[ i ];
			}
		}
		return list[ list.length - 1 ];
	}

	function hasPosts( data, date ) {
		return ( data.days[ date.slice( 0, 7 ) ] || [] ).indexOf( +date.slice( 8, 10 ) ) >= 0;
	}

	function eventsOn( data, date ) {
		var d = +date.slice( 8, 10 );
		return ( data.events[ date.slice( 0, 7 ) ] || [] ).filter( function ( ev ) {
			return ev.d === d;
		} );
	}

	/* ---------------------------------------------------------------
	 * 部品 (PHP の同名の関数と同じ HTML を返す)
	 * --------------------------------------------------------------- */

	function mark( ev ) {
		return '<i class="lwac-mark"' + ( ev.c ? ' style="background:' + h( ev.c ) + '"' : '' ) + '></i>';
	}

	function monthLink( cfg, ym ) {
		return '<a class="lwac-month-link" href="' + h( fill( cfg.monthUrl, ym ) ) + '"' +
			( cfg.nofollow ? ' rel="nofollow"' : '' ) + '>' + h( cfg.i18n.monthPosts ) + '</a>';
	}

	function dayCell( date, data, cfg, now, extra ) {
		var day = +date.slice( 8, 10 );
		var events = eventsOn( data, date );
		var cls = 'lwac-day';
		if ( date === now ) {
			cls += ' lwac-today';
		}
		var marks = '';
		if ( events.length ) {
			cls += ' lwac-has-event';
			marks = '<span class="lwac-marks">' + events.slice( 0, 3 ).map( mark ).join( '' ) + '</span>';
		}
		if ( hasPosts( data, date ) ) {
			cls += ' lwac-has-posts';
			return '<span class="' + cls + '">' + extra + '<a href="' + h( fill( cfg.dayUrl, date ) ) + '"' +
				( cfg.nofollow ? ' rel="nofollow"' : '' ) + ' title="' + h( formatDate( cfg, date ) ) + '">' +
				day + '</a>' + marks + '</span>';
		}
		return '<span class="' + cls + '">' + extra + '<span class="lwac-num">' + day + '</span>' + marks + '</span>';
	}

	/* 同じ予定かを見分ける値 (表示名・URL・出どころ). */
	function eventId( ev ) {
		return ev.l + '\n' + ev.u + '\n' + ev.s;
	}

	/* 同じ予定を除いた一覧 (最初に出てきたものを残す). */
	function distinctEvents( events ) {
		var seen = Object.create( null );
		return events.filter( function ( ev ) {
			var id = eventId( ev );
			if ( seen[ id ] ) {
				return false;
			}
			seen[ id ] = true;
			return true;
		} );
	}

	/* 予定を「続いた日」のまとまりにする. 表示名・URL・出どころが同じで日が続くものが 1 つのまとまり. */
	function eventRuns( data ) {
		var runs = [];
		var last = Object.create( null );
		Object.keys( data.events ).sort().forEach( function ( ym ) {
			data.events[ ym ].forEach( function ( ev ) {
				var date = ym + '-' + pad( ev.d );
				var id = eventId( ev );
				var run = id in last ? runs[ last[ id ] ] : null;
				if ( run && ( run.to === date || addDays( run.to, 1 ) === date ) ) {
					run.to = date;
					return;
				}
				last[ id ] = runs.length;
				runs.push( { from: date, to: date, ev: ev } );
			} );
		} );
		return runs;
	}

	function shortDate( date ) {
		return ( +date.slice( 5, 7 ) ) + '/' + ( +date.slice( 8, 10 ) );
	}

	/*
	 * 期間内の予定の一覧. 続いた日は 1 行にまとめ、期間の外へ続く分も含めて出す.
	 * 行の状態 (開催中・終了) はブラウザの今日で決める (ページキャッシュの古い HTML でも正しく見えるように).
	 * 文言が無いのは、更新前の HTML がページキャッシュに残っているとき.
	 */
	function eventsBetween( data, from, to, cfg, now ) {
		var out = '';
		eventRuns( data ).forEach( function ( run ) {
			if ( run.from > to || run.to < from ) {
				return;
			}
			var ev = run.ev;
			var label = ev.u ?
				'<a href="' + h( ev.u ) + '">' + h( ev.l ) + '</a>' :
				'<span>' + h( ev.l ) + '</span>';
			var date = shortDate( run.from );
			if ( run.to !== run.from ) {
				date = ( cfg.i18n.range || '{from}–{to}' ).replace( '{from}', date ).replace( '{to}', shortDate( run.to ) );
			}
			var state = 'next';
			var badge = '';
			if ( run.to < now ) {
				state = 'past';
				badge = cfg.i18n.ended || '';
			} else if ( run.from <= now ) {
				state = 'now';
				badge = cfg.i18n.now || '';
			}
			out += '<li class="lwac-event-' + state + '">' + mark( ev ) + '<span class="lwac-event-date">' + h( date ) + '</span>' + label +
				( badge ? '<span class="lwac-event-state">' + h( badge ) + '</span>' : '' ) + '</li>';
		} );
		return out;
	}

	/* ---------------------------------------------------------------
	 * レイアウトごとの本体
	 * --------------------------------------------------------------- */

	function monthBody( ym, data, cfg, now ) {
		var out = '<div class="lwac-weekdays" aria-hidden="true">';
		for ( var i = 0; i < 7; i++ ) {
			out += '<span>' + h( cfg.weekdays[ ( i + cfg.sow ) % 7 ] ) + '</span>';
		}
		out += '</div><div class="lwac-grid">';
		var lead = ( wday( ym + '-01' ) - cfg.sow + 7 ) % 7;
		var days = daysInMonth( ym );
		for ( var cell = 0; cell < 42; cell++ ) {
			var day = cell - lead + 1;
			if ( day < 1 || day > days ) {
				out += '<span class="lwac-day lwac-empty"></span>';
				continue;
			}
			out += dayCell( ym + '-' + pad( day ), data, cfg, now, '' );
		}
		return out + '</div>';
	}

	function weekBody( start, data, cfg, now ) {
		var out = '<div class="lwac-weekrow">';
		for ( var i = 0; i < 7; i++ ) {
			var date = addDays( start, i );
			var extra = '<span class="lwac-wd">' + h( cfg.weekdays[ wday( date ) ] ) + '</span>';
			if ( '01' === date.slice( 8, 10 ) ) {
				extra += '<span class="lwac-mon">' + h( cfg.monthsAbbr[ +date.slice( 5, 7 ) - 1 ] ) + '</span>';
			}
			out += dayCell( date, data, cfg, now, extra );
		}
		return out + '</div>';
	}

	function yearBody( year, data, cfg, now ) {
		var out = '<div class="lwac-yeargrid">';
		for ( var m = 1; m <= 12; m++ ) {
			var ym = year + '-' + pad( m );
			var count = ( data.days[ ym ] || [] ).length;
			var pct = Math.round( count / daysInMonth( ym ) * 100 );
			var cls = 'lwac-mtile';
			if ( now.slice( 0, 7 ) === ym ) {
				cls += ' lwac-today';
			}
			var marks = '';
			if ( ( data.events[ ym ] || [] ).length ) {
				cls += ' lwac-has-event';
				// 同じ予定 (続いた日) は印 1 つ.
				marks = '<span class="lwac-marks">' + distinctEvents( data.events[ ym ] ).slice( 0, 3 ).map( mark ).join( '' ) + '</span>';
			}
			var inner = '<span class="lwac-mname">' + h( cfg.monthsAbbr[ m - 1 ] ) + '</span>' +
				'<span class="lwac-bar"><i style="width:' + pct + '%"></i></span>';
			if ( count > 0 ) {
				cls += ' lwac-has-posts';
				out += '<span class="' + cls + '"><a href="' + h( fill( cfg.monthUrl, ym ) ) + '" title="' +
					h( monthTitle( cfg, ym ) ) + '">' + inner + '</a>' + marks + '</span>';
			} else {
				out += '<span class="' + cls + '">' + inner + marks + '</span>';
			}
		}
		return out + '</div>';
	}

	function dropdownBody( ym, months, data, cfg ) {
		var out = '<div class="lwac-selects"><select class="lwac-sel-month" aria-label="' + h( cfg.i18n.chooseMonth ) + '">';
		months.forEach( function ( m ) {
			out += '<option value="' + m + '"' + ( m === ym ? ' selected' : '' ) + '>' + h( monthTitle( cfg, m ) ) + '</option>';
		} );
		out += '</select><select class="lwac-sel-day" aria-label="' + h( cfg.i18n.chooseDay ) + '">' +
			'<option value="">' + h( cfg.i18n.chooseDay ) + '</option>';
		( data.days[ ym ] || [] ).forEach( function ( d ) {
			var date = ym + '-' + pad( d );
			out += '<option value="' + h( fill( cfg.dayUrl, date ) ) + '">' + h( formatDate( cfg, date ) ) + '</option>';
		} );
		out += '</select></div>';
		if ( ( data.days[ ym ] || [] ).length ) {
			out += monthLink( cfg, ym );
		}
		return out;
	}

	function chips( ym, data, cfg, now ) {
		var days = ( data.days[ ym ] || [] ).slice();
		( data.events[ ym ] || [] ).forEach( function ( ev ) {
			if ( days.indexOf( ev.d ) < 0 ) {
				days.push( ev.d );
			}
		} );
		days.sort( function ( a, b ) {
			return a - b;
		} );
		var out = '<div class="lwac-chips">';
		days.forEach( function ( d ) {
			out += dayCell( ym + '-' + pad( d ), data, cfg, now, '' );
		} );
		if ( ( data.days[ ym ] || [] ).length ) {
			out += monthLink( cfg, ym );
		}
		return out + '</div>';
	}

	function listBody( openYears, openMonths, months, data, cfg, now ) {
		var out = '<ul class="lwac-tree">';
		yearsOf( months ).forEach( function ( year ) {
			var open = openYears.indexOf( year ) >= 0;
			out += '<li class="lwac-tree-year' + ( open ? ' is-open' : '' ) + '"><button type="button" class="lwac-tree-toggle" aria-expanded="' +
				( open ? 'true' : 'false' ) + '" data-y="' + year + '">' + year + '</button>';
			if ( open ) {
				out += '<ul>';
				months.forEach( function ( ym ) {
					if ( ym.slice( 0, 5 ) !== year + '-' ) {
						return;
					}
					var mopen = openMonths.indexOf( ym ) >= 0;
					out += '<li class="lwac-tree-month' + ( mopen ? ' is-open' : '' ) + '"><button type="button" class="lwac-tree-toggle" aria-expanded="' +
						( mopen ? 'true' : 'false' ) + '" data-ym="' + ym + '">' + h( cfg.months[ +ym.slice( 5, 7 ) - 1 ] ) + '</button>';
					if ( mopen ) {
						out += chips( ym, data, cfg, now );
					}
					out += '</li>';
				} );
				out += '</ul>';
			}
			out += '</li>';
		} );
		return out + '</ul>';
	}

	/* ---------------------------------------------------------------
	 * ウィジェット
	 * --------------------------------------------------------------- */

	function Calendar( root ) {
		this.root = root;
		this.cfg = JSON.parse( root.getAttribute( 'data-lwac' ) );
		this.layout = this.cfg.layout;
		this.data = null;
		this.pages = [];
		this.key = '';
		this.ym = this.cfg.ym;
		this.openYears = [ this.ym.slice( 0, 4 ) ];
		this.openMonths = [ this.ym ];
		this.menu = null;
		this.menuTimer = 0;

		this.title = root.querySelector( '.lwac-title' );
		this.prev = root.querySelector( '.lwac-prev' );
		this.next = root.querySelector( '.lwac-next' );
		this.toggle = root.querySelector( '.lwac-toggle' );
		this.body = root.querySelector( '.lwac-body' );
		this.events = root.querySelector( '.lwac-events' );

		var self = this;
		if ( this.prev ) {
			this.prev.addEventListener( 'click', function () {
				self.step( 1 );
			} );
			this.next.addEventListener( 'click', function () {
				self.step( -1 );
			} );
		}
		if ( this.toggle ) {
			this.toggle.addEventListener( 'click', function () {
				self.toggleMenu();
			} );
		}
		this.body.addEventListener( 'change', function ( e ) {
			self.onChange( e );
		} );
		this.body.addEventListener( 'click', function ( e ) {
			self.onClick( e );
		} );
		this.load();
	}

	Calendar.prototype.load = function () {
		var self = this;
		// ファイルに書けない環境では、データが HTML に埋め込まれている (0.3.0 から属性. ページキャッシュに残る 0.2 の HTML は script 要素).
		var inline = this.root.getAttribute( 'data-lwac-data' );
		var legacy = inline ? null : this.root.querySelector( 'script.lwac-data' );
		if ( inline || legacy ) {
			this.setData( JSON.parse( inline || legacy.textContent ) );
			return;
		}
		if ( ! this.cfg.src || ! window.fetch ) {
			return;
		}
		// 途中のキャッシュ (CDN 等) が長く持っていても、1 分以上古いものは使わない.
		var url = this.cfg.src + '?t=' + Math.floor( Date.now() / 60000 );
		window.fetch( url, { cache: 'no-cache', credentials: 'same-origin' } )
			.then( function ( res ) {
				if ( ! res.ok ) {
					throw new Error( 'HTTP ' + res.status );
				}
				return res.json();
			} )
			.then( function ( data ) {
				self.setData( data );
			} )
			.catch( function ( err ) {
				// 最初の状態 (PHP が描いたもの) はそのまま使えるので、ページは止めずに原因だけ残す.
				// 押しても動かないボタンは残さない.
				[ self.prev, self.next, self.toggle ].forEach( function ( b ) {
					if ( b ) {
						b.disabled = true;
					}
				} );
				if ( window.console && window.console.warn ) {
					window.console.warn( '[Coyomi] Could not load ' + self.cfg.src + ' (' + err.message + '). ' +
						'Month switching is disabled. If uploads are served from another domain, see the coyomi_data_url filter.' );
				}
			} );
	};

	Calendar.prototype.setData = function ( data ) {
		if ( ! data || FORMAT !== data.v ) {
			return;
		}
		data.days = data.days || {};
		data.events = data.events || {};
		this.data = data;
		this.months = monthsOf( data );
		if ( ! this.months.length ) {
			this.months = [ this.cfg.ym ];
		}

		var now = today( this.cfg );
		if ( 'latest' === this.cfg.mode ) {
			// 記事のある月のうち、今月以前で最新の月 (予定は開く月を変えない. 記事が 1 件も無いときだけ予定の月も見る).
			var postMonths = postMonthsOf( data );
			this.ym = latestUntil( postMonths.length ? postMonths : this.months, now.slice( 0, 7 ) );
			this.openYears = [ this.ym.slice( 0, 4 ) ];
			this.openMonths = [ this.ym ];
		}

		if ( 'week' === this.layout ) {
			this.pages = weeksOf( data, this.cfg.sow );
			this.key = this.initialWeek( now );
		} else if ( 'year' === this.layout ) {
			this.pages = yearsOf( this.months );
			this.key = this.ym.slice( 0, 4 );
		} else {
			this.pages = this.months;
			this.key = this.ym;
		}
		// 最初の状態は PHP でも描いているが、ページキャッシュで古い可能性があるので描き直す.
		this.show( this.key );
	};

	Calendar.prototype.initialWeek = function ( now ) {
		var cfg = this.cfg;
		if ( cfg.day ) {
			return weekStart( cfg.day, cfg.sow );
		}
		var latest = 'latest' === cfg.mode;
		var limit = latest ? now : this.ym + '-31';
		var ym = this.ym;
		// 記事のある日で決める. 見つからないとき (開く月に予定しか無い等) だけ予定の日も見る.
		var withEvents = [ false, true ];
		for ( var i = 0; i < withEvents.length; i++ ) {
			var pick = '';
			allDays( this.data, withEvents[ i ] ).forEach( function ( date ) {
				if ( date <= limit && ( latest || 0 === date.indexOf( ym ) ) ) {
					pick = date;
				}
			} );
			if ( pick ) {
				return weekStart( pick, cfg.sow );
			}
		}
		return this.pages.length ? this.pages[ this.pages.length - 1 ] : weekStart( now, cfg.sow );
	};

	/**
	 * dir = 1 で古い方、-1 で新しい方へ. 今の位置が一覧に無くても、前後の有るものへ移る.
	 */
	Calendar.prototype.step = function ( dir ) {
		if ( ! this.data ) {
			return;
		}
		var key = this.key;
		var list = dir > 0 ? this.pages : this.pages.slice().reverse();
		for ( var i = 0; i < list.length; i++ ) {
			if ( dir > 0 ? list[ i ] < key : list[ i ] > key ) {
				this.show( list[ i ] );
				return;
			}
		}
	};

	Calendar.prototype.show = function ( key ) {
		var cfg = this.cfg;
		var data = this.data;
		var now = today( cfg );
		var title = null;
		var href = '';
		var body = '';
		var events = '';
		this.key = key;

		switch ( this.layout ) {
			case 'week':
				var mid = addDays( key, 3 ).slice( 0, 7 );
				this.ym = mid;
				title = monthTitle( cfg, mid );
				href = fill( cfg.monthUrl, mid );
				body = weekBody( key, data, cfg, now );
				events = eventsBetween( data, key, addDays( key, 6 ), cfg, now );
				break;
			case 'year':
				title = key;
				href = fill( cfg.yearUrl, key + '-01' );
				body = yearBody( key, data, cfg, now );
				break;
			case 'dropdown':
				this.ym = key;
				body = dropdownBody( key, this.months, data, cfg );
				events = eventsBetween( data, key + '-01', key + '-31', cfg, now );
				break;
			case 'list':
				this.ym = key;
				body = listBody( this.openYears, this.openMonths, this.months, data, cfg, now );
				events = eventsBetween( data, key + '-01', key + '-31', cfg, now );
				break;
			default:
				this.ym = key;
				title = monthTitle( cfg, key );
				href = fill( cfg.monthUrl, key );
				body = monthBody( key, data, cfg, now );
				events = eventsBetween( data, key + '-01', key + '-31', cfg, now );
		}

		this.body.innerHTML = body;
		this.events.innerHTML = events;

		if ( null !== title && this.title ) {
			this.title.textContent = title;
			if ( 'A' === this.title.tagName ) {
				this.title.setAttribute( 'href', href );
			}
			var pages = this.pages;
			this.prev.disabled = ! pages.some( function ( p ) {
				return p < key;
			} );
			this.next.disabled = ! pages.some( function ( p ) {
				return p > key;
			} );
		}
		if ( this.menu ) {
			this.markCurrent();
		}
	};

	/* ドロップダウン: 月を選ぶと日の選択肢を入れ替え、日を選ぶとその日へ移る. */
	Calendar.prototype.onChange = function ( e ) {
		var el = e.target;
		if ( ! this.data ) {
			return;
		}
		if ( el.classList.contains( 'lwac-sel-month' ) ) {
			this.show( el.value );
			var sel = this.body.querySelector( '.lwac-sel-month' );
			if ( sel ) {
				sel.focus();
			}
		} else if ( el.classList.contains( 'lwac-sel-day' ) && el.value ) {
			window.location.href = el.value;
		}
	};

	/* ツリー: 年と月の開閉. */
	Calendar.prototype.onClick = function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.lwac-tree-toggle' ) : null;
		if ( ! btn || ! this.data ) {
			return;
		}
		var y = btn.getAttribute( 'data-y' );
		var ym = btn.getAttribute( 'data-ym' );
		var focus;
		if ( y ) {
			this.openYears = toggleIn( this.openYears, y );
			focus = '[data-y="' + y + '"]';
		} else {
			this.openMonths = toggleIn( this.openMonths, ym );
			focus = '[data-ym="' + ym + '"]';
			if ( this.openMonths.indexOf( ym ) >= 0 ) {
				this.ym = ym;
			}
		}
		this.show( this.ym );
		var again = this.body.querySelector( focus );
		if ( again ) {
			again.focus();
		}
	};

	function toggleIn( list, value ) {
		var i = list.indexOf( value );
		if ( i >= 0 ) {
			return list.slice( 0, i ).concat( list.slice( i + 1 ) );
		}
		return list.concat( [ value ] );
	}

	/* 選択メニュー (月・週は月の一覧、年は年の一覧). */
	Calendar.prototype.menuItems = function () {
		var cfg = this.cfg;
		if ( 'year' === this.layout ) {
			return this.pages.map( function ( y ) {
				return { key: y, text: y };
			} );
		}
		return this.months.map( function ( ym ) {
			return { key: ym, text: monthTitle( cfg, ym ) };
		} );
	};

	Calendar.prototype.pick = function ( key ) {
		if ( 'week' === this.layout ) {
			// その月の最新の記事の週へ. 記事が無い月 (予定だけ) は月の初めの週.
			var days = allDays( this.data, false ).filter( function ( d ) {
				return 0 === d.indexOf( key );
			} );
			this.show( weekStart( days.length ? days[ days.length - 1 ] : key + '-01', this.cfg.sow ) );
			return;
		}
		this.show( key );
	};

	Calendar.prototype.currentMenuKey = function () {
		return 'year' === this.layout ? this.key : this.ym;
	};

	Calendar.prototype.buildMenu = function () {
		var self = this;
		var head = this.root.querySelector( '.lwac-head' );
		var ul = document.createElement( 'ul' );
		ul.className = 'lwac-menu';
		ul.hidden = true;
		ul.innerHTML = this.menuItems().map( function ( item ) {
			return '<li><button type="button" data-key="' + h( item.key ) + '">' + h( item.text ) + '</button></li>';
		} ).join( '' );
		ul.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest ? e.target.closest( 'button[data-key]' ) : null;
			if ( btn ) {
				self.pick( btn.getAttribute( 'data-key' ) );
				self.closeMenu();
			}
		} );
		ul.addEventListener( 'mouseleave', function () {
			self.menuTimer = window.setTimeout( function () {
				self.closeMenu();
			}, 300 );
		} );
		ul.addEventListener( 'mouseenter', function () {
			window.clearTimeout( self.menuTimer );
		} );
		head.appendChild( ul );
		this.menu = ul;

		document.addEventListener( 'click', function ( e ) {
			if ( ! self.menu.hidden && ! head.contains( e.target ) ) {
				self.closeMenu();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && ! self.menu.hidden ) {
				self.closeMenu();
				self.toggle.focus();
			}
		} );
	};

	Calendar.prototype.markCurrent = function () {
		var key = this.currentMenuKey();
		var cur = null;
		Array.prototype.forEach.call( this.menu.querySelectorAll( 'button' ), function ( b ) {
			var on = b.getAttribute( 'data-key' ) === key;
			b.classList.toggle( 'lwac-selected', on );
			if ( on ) {
				cur = b;
			}
		} );
		return cur;
	};

	Calendar.prototype.toggleMenu = function () {
		if ( ! this.data ) {
			return;
		}
		if ( this.menu && ! this.menu.hidden ) {
			this.closeMenu();
			return;
		}
		if ( ! this.menu ) {
			this.buildMenu();
		}
		this.menu.hidden = false;
		this.toggle.setAttribute( 'aria-expanded', 'true' );
		var cur = this.markCurrent();
		if ( cur ) {
			this.menu.scrollTop = cur.parentNode.offsetTop;
			cur.focus( { preventScroll: true } );
		}
	};

	Calendar.prototype.closeMenu = function () {
		if ( this.menu ) {
			this.menu.hidden = true;
			this.toggle.setAttribute( 'aria-expanded', 'false' );
		}
	};

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( '.lwac[data-lwac]' ), function ( root ) {
			if ( ! root.lwac ) {
				try {
					root.lwac = new Calendar( root );
				} catch ( e ) {
					// 壊れた設定でもページ全体は止めない (PHP で描いた状態はそのまま使える).
				}
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
