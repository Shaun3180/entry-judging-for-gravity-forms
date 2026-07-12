/**
 * Judging screen: autosave a score the moment it changes.
 *
 * Enqueued only on the Judging admin screen (see EJGF_Judging::enqueue_assets()).
 * Config — ajax URL, nonce, and translated strings — is localized from PHP
 * as window.EJGFJudgingData so this file stays a plain static asset.
 */
( function () {
	'use strict';

	var data = window.EJGFJudgingData || {};
	var t    = data.i18n || {};

	function setStatus( el, msg, color ) {
		if ( el ) {
			el.textContent = msg;
			el.style.color = color;
		}
	}

	document.querySelectorAll( 'input[name="ejgf_score"]' ).forEach( function ( inp ) {
		var form = inp.closest( 'form' );
		if ( ! form ) {
			return;
		}
		var hidden = form.querySelector( 'input[name="ejgf_entry_id"]' );
		var status = form.querySelector( '.ejgf-autosave-status' );
		var stat0  = form.querySelector( '.ejgf-scored-static' );
		if ( ! hidden ) {
			return;
		}
		inp.addEventListener( 'change', function () {
			if ( stat0 ) {
				stat0.style.display = 'none';
			}
			setStatus( status, t.saving, '#646970' );
			var body = new URLSearchParams();
			body.append( 'action', 'ejgf_autosave_score' );
			body.append( 'nonce', data.nonce );
			body.append( 'entry_id', hidden.value );
			body.append( 'score', inp.value );
			fetch( data.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			} )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					var ok = !! ( res && res.success );
					setStatus( status, ok ? ( '\u2713 ' + t.saved ) : t.error, ok ? '#00a32a' : '#b32d2e' );
				} )
				.catch( function () {
					setStatus( status, t.error, '#b32d2e' );
				} );
		} );
	} );
} )();
