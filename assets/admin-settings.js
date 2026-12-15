/**
 * Coyomi - 設定画面.
 *
 * プレビューは公開側と同じ calendar.js / calendar.css で描かれている. ここでは、保存前の選択
 * (レイアウト・配色・色) をその場でプレビューに反映し、データファイルの読み込み確認を受け持つ.
 */
( function ( $ ) {
	'use strict';

	var SWATCHES = [ '#2271b1', '#1e8a5a', '#d97706', '#dc2645', '#7c3aed', '#334155' ];

	var $preview = $( '.lwac-preview' );
	var skins = $preview.data( 'skins' ) || {};

	function checked( kind ) {
		return $( '.lwac-choice__input[data-kind="' + kind + '"]:checked' ).val();
	}

	/* 配色 + 変えた色 → CSS 変数. ウィジェットの style 属性と同じ形 (LWAC_Skins::style). */
	function applyStyle() {
		var vars = $.extend( {}, skins[ checked( 'skin' ) ] || {} );
		$( 'input.lwac-color' ).each( function () {
			var v = $.trim( this.value );
			if ( /^#([0-9a-f]{3}){1,2}$/i.test( v ) ) {
				vars[ $( this ).data( 'field' ) ] = v.toLowerCase();
			}
		} );
		var style = '';
		$.each( vars, function ( key, value ) {
			style += '--lwac-' + key + ':' + value + ';';
		} );
		$preview.find( '.lwac' ).attr( 'style', style );
	}

	function applyLayout() {
		var layout = checked( 'layout' );
		$preview.find( '.lwac-preview__item' ).each( function () {
			this.hidden = $( this ).data( 'layout' ) !== layout;
		} );
	}

	/* 仮想の幅のまま描き、枠に収まらないときだけ縮小する. */
	function applyWidth() {
		var width = parseInt( $( '#lwac-preview-width' ).val(), 10 ) || 300;
		var $stage = $preview.find( '.lwac-preview__stage' );
		var room = $preview.innerWidth() - 48;
		$stage.css( { width: width + 'px', zoom: room > 0 && room < width + 32 ? room / ( width + 32 ) : 1 } );
	}

	/*
	 * 配色を切り替えたら、各欄の「デフォルト」を新しい配色の色にする.
	 * 欄の色が前の配色の色のまま (= 変えていない) なら、欄も新しい配色の色にする. 変えた色は残す.
	 */
	function applySkinDefaults() {
		var vars = skins[ checked( 'skin' ) ] || {};
		$( 'input.lwac-color' ).each( function () {
			var field = $( this ).data( 'field' );
			var before = String( $( this ).attr( 'data-default-color' ) || '' ).toLowerCase();
			if ( ! vars[ field ] ) {
				return;
			}
			$( this ).attr( 'data-default-color', vars[ field ] );
			var untouched = ! this.value || this.value.toLowerCase() === before;
			if ( $( this ).closest( '.wp-picker-container' ).length ) {
				$( this ).wpColorPicker( 'option', 'defaultColor', vars[ field ] );
				if ( untouched ) {
					$( this ).wpColorPicker( 'color', vars[ field ] );
				}
			} else if ( untouched ) {
				this.value = vars[ field ];
			}
		} );
	}

	$( 'input.lwac-color' ).wpColorPicker( {
		palettes: SWATCHES,
		change: function () {
			window.setTimeout( applyStyle, 0 );
		},
		clear: function () {
			window.setTimeout( applyStyle, 0 );
		}
	} );

	$( document ).on( 'change', '.lwac-choice__input[data-kind="skin"]', function () {
		applySkinDefaults();
		applyStyle();
	} );
	$( document ).on( 'change', '.lwac-choice__input[data-kind="layout"]', applyLayout );
	$( '#lwac-preview-width' ).on( 'change', applyWidth );
	$( window ).on( 'resize', applyWidth );

	// プレビューの中のリンクで公開側へ移動しない (保存前の変更を失わないように).
	$preview.on( 'click', 'a', function ( e ) {
		e.preventDefault();
	} );
	// 日を選ぶとその日へ移る動き (calendar.js) も止める. 捕捉の段階で止めないと先に移動してしまう.
	if ( $preview.length ) {
		$preview[ 0 ].addEventListener( 'change', function ( e ) {
			if ( e.target.classList.contains( 'lwac-sel-day' ) ) {
				e.stopPropagation();
			}
		}, true );
	}

	if ( $preview.length ) {
		applyStyle();
		applyLayout();
		applyWidth();
	}

	/* データ: ブラウザからデータファイルを読めるか確かめる (カレンダーと同じ読み方で). */
	$( document ).on( 'click', '.lwac-check-url', function () {
		var $result = $( this ).siblings( '.lwac-check-result' );
		var url = $( this ).data( 'url' );
		$result.removeClass( 'is-ok is-ng' ).text( window.lwacAdmin.loading );
		window.fetch( url + '?t=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' } )
			.then( function ( res ) {
				if ( ! res.ok ) {
					throw new Error( 'HTTP ' + res.status );
				}
				return res.json();
			} )
			.then( function ( data ) {
				var months = Object.keys( data.days || {} );
				var days = months.reduce( function ( sum, ym ) {
					return sum + data.days[ ym ].length;
				}, 0 );
				$result.addClass( 'is-ok' ).text( window.lwacAdmin.ok.replace( '%1$d', months.length ).replace( '%2$d', days ) );
			} )
			.catch( function ( err ) {
				$result.addClass( 'is-ng' ).text( window.lwacAdmin.ng.replace( '%s', err.message ) );
			} );
	} );
}( jQuery ) );
