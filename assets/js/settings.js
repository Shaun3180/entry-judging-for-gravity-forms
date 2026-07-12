/**
 * Entry Judging for Gravity Forms — Settings screen.
 *
 * Live-loads the judge-visible field checkboxes when the form picker
 * changes, instead of requiring a full page reload. Configuration (the
 * fields-lookup nonce and translated strings) is provided by PHP via
 * wp_localize_script() as the `ejgfSettings` global — see
 * EJGF_Admin::enqueue_assets(). `ajaxurl` is WordPress' own admin-wide
 * global; every wp-admin page defines it, so it doesn't need to be
 * localized here.
 */
( function () {
	'use strict';

	var cfg     = window.ejgfSettings || {};
	var strings = cfg.strings || {};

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
		wrap.innerHTML = '<p class="description"><span class="spinner is-active" style="float:none;margin:0 6px 0 0;"></span>' + strings.loading + '</p>';
		var body = new URLSearchParams();
		body.append( 'action', 'ejgf_form_fields' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'form_id', fid );
		fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				wrap.innerHTML = ( res && res.success ) ? res.data.html : '<p class="description">' + strings.error + '</p>';
			} )
			.catch( function () {
				wrap.innerHTML = '<p class="description">' + strings.error + '</p>';
			} );
	} );
} )();
