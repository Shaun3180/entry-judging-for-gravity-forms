/**
 * Settings screen: live-reload the judge-visible field checkboxes when the
 * form picker changes.
 *
 * Enqueued only on the Settings admin screen (see EJGF_Settings::enqueue_assets()).
 * Config — nonce and translated strings — is localized from PHP as
 * window.EJGFSettingsData so this file stays a plain static asset. The AJAX
 * URL uses WordPress core's global `ajaxurl`, already available on every
 * wp-admin screen.
 */
( function () {
	'use strict';

	var sel  = document.getElementById( 'ejgf_form_id' );
	var wrap = document.getElementById( 'ejgf-fields-wrap' );
	if ( ! sel || ! wrap ) {
		return;
	}

	var data = window.EJGFSettingsData || {};
	var t    = data.i18n || {};

	sel.addEventListener( 'change', function () {
		var fid = sel.value;
		if ( ! fid || '0' === fid ) {
			wrap.innerHTML = '<p class="description">' + wrap.getAttribute( 'data-empty' ) + '</p>';
			return;
		}
		wrap.innerHTML = '<p class="description"><span class="spinner is-active" style="float:none;margin:0 6px 0 0;"></span>' + t.loading + '</p>';
		var body = new URLSearchParams();
		body.append( 'action', 'ejgf_form_fields' );
		body.append( 'nonce', data.nonce );
		body.append( 'form_id', fid );
		fetch( window.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				wrap.innerHTML = ( res && res.success ) ? res.data.html : '<p class="description">' + t.error + '</p>';
			} )
			.catch( function () {
				wrap.innerHTML = '<p class="description">' + t.error + '</p>';
			} );
	} );
} )();
