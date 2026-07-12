/**
 * Judging screen: autosave a score via AJAX the moment it changes.
 *
 * Config (nonce + translated status strings) is passed in via wp_localize_script()
 * as window.EJGF_Autosave — see EJGF_Judging::enqueue_autosave_script().
 */
( function () {
	'use strict';

	var cfg = window.EJGF_Autosave;
	if ( ! cfg ) {
		return;
	}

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
			setStatus( status, cfg.saving, '#646970' );
			var body = new URLSearchParams();
			body.append( 'action', 'ejgf_autosave_score' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'entry_id', hidden.value );
			body.append( 'score', inp.value );
			fetch( ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			} )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					setStatus( status, res && res.success ? ( '\u2713 ' + cfg.saved ) : cfg.error, res && res.success ? '#00a32a' : '#b32d2e' );
				} )
				.catch( function () { setStatus( status, cfg.error, '#b32d2e' ); } );
		} );
	} );
} )();
