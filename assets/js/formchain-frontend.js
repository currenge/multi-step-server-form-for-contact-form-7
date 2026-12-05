/**
 * Multi Step Server Form for Contact Form 7: front-end behavior of a chain page.
 *
 * After an interim step is saved, Contact Form 7 answers with the chain feedback. This script keeps the revision
 * field up to date, moves the visitor to the next step of the page, announces the step after a move, asks before a
 * step with unsaved changes is left by the Back link, and shows only the confirmation once the final step is sent.
 */
( function () {
	'use strict';

	var config = window.fcmsConfig || { keys: {} };
	var i18n = config.i18n || {};
	// Session storage key that names the chain whose step status gets the focus on the next page.
	var ANNOUNCE = 'fcmsAnnounce';

	function feedbackOf( form, response ) {
		var chain = form.getAttribute( 'data-fcms-chain' );
		var key = ( chain && config.keys && config.keys[ chain ] ) ? config.keys[ chain ] : 'fcms';
		return response && typeof response === 'object' ? response[ key ] : null;
	}

	function setRev( form, rev ) {
		var field = form.querySelector( 'input[name="_fcms_rev"]' );
		if ( field && typeof rev === 'number' ) {
			field.value = String( rev );
		}
	}

	// Remembers that the next page shows another step of this chain, so its status gets the focus there (also on
	// step 1, whose address has no step parameter).
	function markMove( wrap ) {
		try {
			window.sessionStorage.setItem( ANNOUNCE, wrap.getAttribute( 'data-fcms-chain' ) || '' );
		} catch ( e ) {
			// Storage is off: the status is still focused when the address names a step.
		}
	}

	document.addEventListener( 'wpcf7submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.getAttribute || ! form.getAttribute( 'data-fcms-chain' ) ) {
			return;
		}
		var fb = feedbackOf( form, event.detail ? event.detail.apiResponse : null );
		if ( ! fb ) {
			return;
		}
		// Only a saved step gives a new revision. After a refusal the field keeps the old value, so a stale tab
		// cannot overwrite answers saved in another tab by sending again.
		if ( ! fb.saved ) {
			return;
		}
		setRev( form, fb.rev );
		var wrap = form.closest( '.fcms-chain' );
		var next = wrap ? wrap.getAttribute( 'data-fcms-next-url' ) : '';
		if ( next ) {
			wrap.removeAttribute( 'data-fcms-dirty' );
			markMove( wrap );
			window.location.assign( next );
		}
	}, false );

	// A change typed or chosen by the visitor marks the step as changed until it is saved.
	function markDirty( event ) {
		var form = event.target && event.target.form;
		if ( ! event.isTrusted || ! form || ! form.getAttribute || ! form.getAttribute( 'data-fcms-chain' ) ) {
			return;
		}
		var wrap = form.closest( '.fcms-chain' );
		if ( wrap ) {
			wrap.setAttribute( 'data-fcms-dirty', '1' );
		}
	}
	document.addEventListener( 'input', markDirty, true );
	document.addEventListener( 'change', markDirty, true );

	// The Back link and the links of the progress strip: ask before changes on this step are lost, and announce the
	// step on the next page.
	document.addEventListener( 'click', function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( 'a.fcms-back, .fcms-progress a' ) : null;
		var wrap = link ? link.closest( '.fcms-chain' ) : null;
		if ( ! wrap ) {
			return;
		}
		if ( '1' === wrap.getAttribute( 'data-fcms-dirty' ) && i18n.leave && ! window.confirm( i18n.leave ) ) {
			event.preventDefault();
			return;
		}
		markMove( wrap );
	}, false );

	// After the final step is sent, show only the confirmation: the empty form, the Back link and the progress strip
	// would invite a second submission of answers that are no longer kept.
	document.addEventListener( 'wpcf7mailsent', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.getAttribute || '1' !== form.getAttribute( 'data-fcms-final' ) ) {
			return;
		}
		var wrap = form.closest( '.fcms-chain' );
		if ( ! wrap ) {
			return;
		}
		wrap.removeAttribute( 'data-fcms-dirty' );
		wrap.classList.add( 'is-complete' );
	}, false );

	// The submit button is hidden now, so keyboard focus moves to the chain area once Contact Form 7 has reset the
	// form. Screen readers hear the confirmation from Contact Form 7's own status region.
	document.addEventListener( 'wpcf7reset', function ( event ) {
		var form = event.target;
		var wrap = form && form.closest ? form.closest( '.fcms-chain' ) : null;
		if ( ! wrap || ! wrap.classList.contains( 'is-complete' ) ) {
			return;
		}
		wrap.setAttribute( 'tabindex', '-1' );
		wrap.focus();
	}, false );

	// After moving to another step, give keyboard and screen reader users the step they are on.
	function announceStep() {
		var wraps = document.querySelectorAll( '.fcms-chain[data-fcms-chain]' );
		var moved = null;
		try {
			moved = window.sessionStorage.getItem( ANNOUNCE );
			window.sessionStorage.removeItem( ANNOUNCE );
		} catch ( e ) {
			moved = null;
		}
		var search = window.location.search;
		var target = null;
		var i;
		// The chain that was just moved first, then a chain whose step the address names.
		for ( i = 0; i < wraps.length && ! target; i++ ) {
			if ( moved && moved === wraps[ i ].getAttribute( 'data-fcms-chain' ) ) {
				target = wraps[ i ];
			}
		}
		for ( i = 0; i < wraps.length && ! target; i++ ) {
			var param = wraps[ i ].getAttribute( 'data-fcms-param' ) || 'fcms_step';
			if ( new RegExp( '[?&](' + param + '|fcms_step)=' ).test( search ) ) {
				target = wraps[ i ];
			}
		}
		var status = target ? target.querySelector( '.fcms-status' ) : null;
		if ( status && ! target.classList.contains( 'is-complete' ) ) {
			status.focus();
		}
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', announceStep );
	} else {
		announceStep();
	}
}() );
