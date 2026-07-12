/**
 * Settings screen: reload the judge-visible field list via AJAX when the
 * selected form changes.
 *
 * Config (nonce + translated strings) is passed in via wp_localize_script()
 * as window.EJGF_SettingsFields — see EJGF_Settings::enqueue_fields_script().
 */
( function () {
	'use strict';

	var cfg = window.EJGF_SettingsFields;
	if ( ! cfg ) {
		return;
	}

	var sel  = document.getElementById( 'ejgf_form_id' );
	var wrap = document.getElementById( 'ejgf-fields-wrap' );
	if ( ! sel || ! wrap ) {
		return;
	}

	sel.addEventListener( 'change', function () {
		var fid = sel.value;
		if ( ! fid || '0' === fid ) {
			wrap.innerHTML = '<p class="description">' + wrap.getAttribute( 'data-empty' ) + '</p>';
			return;
		}
		wrap.innerHTML = '<p class="description"><span class="spinner is-active" style="float:none;margin:0 6px 0 0;"></span>' + cfg.loadingText + '</p>';
		var body = new URLSearchParams();
		body.append( 'action', 'ejgf_form_fields' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'form_id', fid );
		fetch( ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				wrap.innerHTML = ( res && res.success ) ? res.data.html : '<p class="description">' + cfg.errorText + '</p>';
			} )
			.catch( function () {
				wrap.innerHTML = '<p class="description">' + cfg.errorText + '</p>';
			} );
	} );
} )();
