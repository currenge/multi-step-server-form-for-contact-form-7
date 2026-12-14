/**
 * Multi Step Server Form for Contact Form 7: chain editor (ordering steps, adding and removing forms) and copy buttons.
 */
( function ( $ ) {
	'use strict';

	var t = window.fcmsAdmin || {};

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var n = 0;
		return String( text || '' ).replace( /%(\d+\$)?[sd]/g, function ( match, pos ) {
			var i = pos ? parseInt( pos, 10 ) - 1 : n++;
			return args[ i ] !== undefined ? String( args[ i ] ) : '';
		} );
	}

	function say( text ) {
		$( '#fcms-live' ).text( text );
	}

	// Set when the steps or the page change, cleared when the editor form is saved.
	var dirty = false;

	function markDirty() {
		dirty = true;
	}

	function refresh() {
		var $rows = $( '#fcms-steps > li' );
		var last = $rows.length - 1;
		$rows.each( function ( i ) {
			var $row = $( this );
			$row.find( '.fcms-step-badge' )
				.text( i === last ? t.final : t.mailOff )
				.toggleClass( 'fcms-badge-ok', i === last );
			$row.find( '.fcms-up' ).prop( 'disabled', i === 0 );
			$row.find( '.fcms-down' ).prop( 'disabled', i === last );
		} );
		if ( $rows.length >= 2 ) {
			$( '#fcms-steps-error' ).prop( 'hidden', true );
		}
		// The plain hint is not shown while the error says the same thing.
		$( '.fcms-empty-steps' ).prop( 'hidden', $rows.length >= 2 || ! $( '#fcms-steps-error' ).prop( 'hidden' ) );
		var used = $rows.find( 'input[name="forms[]"]' ).map( function () {
			return this.value;
		} ).get();
		$( '#fcms-add-form option' ).each( function () {
			if ( this.value !== 'new' ) {
				$( this ).prop( 'disabled', used.indexOf( this.value ) !== -1 || this.hasAttribute( 'data-locked' ) );
			}
		} );
	}

	function announceMove( $row ) {
		var $rows = $( '#fcms-steps > li' );
		say( format( t.moved, $row.data( 'title' ), $rows.index( $row ) + 1, $rows.length ) );
	}

	function makeRow( value, title ) {
		var $li = $( '<li class="fcms-step"></li>' ).attr( 'data-title', title );
		$li.append( '<span class="fcms-handle dashicons dashicons-menu" aria-hidden="true"></span>' );
		$li.append( $( '<input type="hidden" name="forms[]">' ).val( value ) );
		$li.append( $( '<span class="fcms-step-title"></span>' ).append( $( '<bdi></bdi>' ).text( title ) ) );
		$li.append( '<span class="fcms-badge fcms-step-badge"></span>' );
		var $actions = $( '<span class="fcms-step-actions"></span>' );
		$actions.append( $( '<button type="button" class="button button-small fcms-up"></button>' ).text( t.up ).attr( 'aria-label', format( t.moveUp, title ) ) ).append( ' ' );
		$actions.append( $( '<button type="button" class="button button-small fcms-down"></button>' ).text( t.down ).attr( 'aria-label', format( t.moveDown, title ) ) ).append( ' ' );
		$actions.append( $( '<button type="button" class="button button-small button-link-delete fcms-remove"></button>' ).text( t.removeLabel ).attr( 'aria-label', format( t.remove, title ) ) );
		$li.append( $actions );
		return $li;
	}

	$( function () {
		var $list = $( '#fcms-steps' );
		if ( $list.length && $.fn.sortable ) {
			$list.sortable( {
				handle: '.fcms-handle',
				axis: 'y',
				update: function ( e, ui ) {
					markDirty();
					refresh();
					announceMove( ui.item );
				}
			} );
		}

		$list.on( 'click', '.fcms-up', function () {
			var $row = $( this ).closest( 'li' );
			$row.prev().before( $row );
			refresh();
			announceMove( $row );
			$row.find( '.fcms-up' ).prop( 'disabled' ) ? $row.find( '.fcms-down' ).trigger( 'focus' ) : $( this ).trigger( 'focus' );
		} );

		$list.on( 'click', '.fcms-down', function () {
			var $row = $( this ).closest( 'li' );
			$row.next().after( $row );
			refresh();
			announceMove( $row );
			$row.find( '.fcms-down' ).prop( 'disabled' ) ? $row.find( '.fcms-up' ).trigger( 'focus' ) : $( this ).trigger( 'focus' );
		} );

		$list.on( 'click', '.fcms-remove', function () {
			var $row = $( this ).closest( 'li' );
			var title = $row.data( 'title' );
			var $next = $row.next().length ? $row.next() : $row.prev();
			$row.remove();
			refresh();
			say( format( t.removed, title ) );
			( $next.length ? $next.find( '.fcms-remove' ) : $( '#fcms-add-form' ) ).trigger( 'focus' );
		} );

		$( '#fcms-add-button' ).on( 'click', function () {
			var $opt = $( '#fcms-add-form option:selected' );
			if ( ! $opt.length || $opt.prop( 'disabled' ) ) {
				return;
			}
			var value = $opt.val();
			var title = value === 'new' ? t.newForm : String( $opt.data( 'title' ) );
			var $row = makeRow( value, title );
			$list.append( $row );
			refresh();
			// The added form can no longer be chosen: preselect the next free one for the next Add.
			if ( $opt.prop( 'disabled' ) ) {
				$( '#fcms-add-form' ).val( $( '#fcms-add-form option:not(:disabled)' ).first().val() );
			}
			say( format( t.added, title ) );
			// Focus moves to the new row, so keyboard users can move or remove it at once.
			var $focus = $row.find( 'button:not(:disabled)' ).first();
			( $focus.length ? $focus : $( '#fcms-add-form' ) ).trigger( 'focus' );
		} );

		$( '.fcms-copy' ).on( 'click', function () {
			var $btn = $( this );
			var field = document.getElementById( $btn.data( 'target' ) );
			if ( ! field ) {
				return;
			}
			field.select();
			var done = function () {
				say( t.copied );
				$btn.text( t.copied );
				window.setTimeout( function () {
					$btn.text( t.copy );
				}, 2000 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( field.value ).then( done );
			} else if ( document.execCommand( 'copy' ) ) {
				done();
			}
		} );

		$( '.fcms-disconnect' ).on( 'submit', function ( e ) {
			if ( ! window.confirm( t.confirmOff ) ) {
				e.preventDefault();
			}
		} );

		$( '.fcms-add-mail' ).on( 'submit', function ( e ) {
			if ( ! window.confirm( t.confirmMail ) ) {
				e.preventDefault();
			}
		} );

		$( '.fcms-restore' ).on( 'click', function ( e ) {
			if ( ! window.confirm( t.confirmBack ) ) {
				e.preventDefault();
			}
		} );

		// Unsaved changes of the steps or the page: warn before they are lost.
		$list.on( 'click', '.fcms-up, .fcms-down, .fcms-remove', markDirty );
		$( '#fcms-add-button' ).on( 'click', markDirty );
		$( '.fcms-editor' ).on( 'change input', 'select, input[type="text"]', function () {
			if ( this.id !== 'fcms-add-form' ) {
				markDirty();
			}
		} );
		$( '.fcms-editor' ).on( 'submit', function ( e ) {
			// A chain needs two steps. Stop here, so the name and the other changes on the screen are not lost.
			if ( $( '#fcms-steps > li' ).length < 2 ) {
				e.preventDefault();
				var $err = $( '#fcms-steps-error' );
				$err.find( 'p' ).text( t.fewSteps );
				$err.prop( 'hidden', false );
				$( '.fcms-empty-steps' ).prop( 'hidden', true );
				$err.trigger( 'focus' );
				return;
			}
			dirty = false;
		} );
		$( window ).on( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				if ( e.originalEvent ) {
					e.originalEvent.returnValue = t.unsaved;
				}
				return t.unsaved;
			}
		} );

		$( '.fcms-flash' ).trigger( 'focus' );
		refresh();
	} );
}( jQuery ) );
