/**
 * Coyomi - ウィジェット設定のカラーピッカー.
 *
 * 欄には今の色が入っている (既定と同じ色は保存時に捨てる). 配色を切り替えたら、各ピッカーの「デフォルト」を
 * 新しい配色の色にし、変えていない欄 (= 前の配色の色のまま) は欄の色も新しい配色の色にする.
 */
( function ( $ ) {
	'use strict';

	function notify( input ) {
		// カスタマイザーとブロックウィジェットは change で変更を拾う.
		window.setTimeout( function () {
			$( input ).trigger( 'change' );
		}, 0 );
	}

	function init( $scope ) {
		$scope.find( 'input.lwac-color' ).each( function () {
			var input = this;
			if ( $( input ).closest( '.wp-picker-container' ).length || /__i__/.test( input.name ) ) {
				return; // 初期化済み、またはウィジェット一覧の雛形.
			}
			$( input ).wpColorPicker( {
				change: function () {
					notify( input );
				},
				clear: function () {
					notify( input );
				}
			} );
		} );
	}

	$( document ).on( 'change', 'select.lwac-skin', function () {
		var palettes = $( this ).data( 'palettes' ) || {};
		var palette = palettes[ this.value ] || {};
		$( this ).closest( 'form, .widget-inside, .wp-block-legacy-widget__edit-form, .widget-content' )
			.find( 'input.lwac-color' ).each( function () {
				var field = $( this ).data( 'field' );
				var before = String( $( this ).attr( 'data-default-color' ) || '' ).toLowerCase();
				if ( ! palette[ field ] ) {
					return;
				}
				$( this ).attr( 'data-default-color', palette[ field ] );
				var untouched = ! this.value || this.value.toLowerCase() === before;
				if ( $( this ).closest( '.wp-picker-container' ).length ) {
					$( this ).wpColorPicker( 'option', 'defaultColor', palette[ field ] );
					if ( untouched ) {
						$( this ).wpColorPicker( 'color', palette[ field ] );
					}
				} else if ( untouched ) {
					this.value = palette[ field ];
				}
			} );
	} );

	$( document ).on( 'widget-added widget-updated', function ( e, $widget ) {
		init( $widget );
	} );

	$( function () {
		init( $( '#widgets-right, .widgets-holder-wrap, body' ) );
	} );
}( jQuery ) );
