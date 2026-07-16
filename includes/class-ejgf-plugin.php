<?php
/**
 * EJGF_Plugin
 *
 * The plugin container. Instantiates each feature class once, exposes them as
 * public properties (so cross-screen wiring like the admin menu can reach the
 * render callbacks), and is itself reachable through the ejgf() accessor —
 * mirroring the single-entry-point pattern used across our other plugins.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EJGF_Plugin {

	/** @var EJGF_Settings */
	public EJGF_Settings $settings;

	/** @var EJGF_Admin */
	public EJGF_Admin $admin;

	/** @var EJGF_Judges */
	public EJGF_Judges $judges;

	/** @var EJGF_Results */
	public EJGF_Results $results;

	/** @var EJGF_Judging */
	public EJGF_Judging $judging;

	/** @var EJGF_Archive */
	public EJGF_Archive $archive;

	public function __construct() {
		// Feature classes register their own hooks in their constructors. Order is
		// not significant: admin_menu (which references the render callbacks below)
		// fires long after every object here exists.
		$this->settings = new EJGF_Settings();
		$this->judges   = new EJGF_Judges();
		$this->results  = new EJGF_Results();
		$this->judging  = new EJGF_Judging();
		$this->archive  = new EJGF_Archive();
		$this->admin    = new EJGF_Admin();

		// Dependency guard for Gravity Forms (kept as a simple global callback).
		add_action( 'admin_init', 'ejgf_check_dependency' );
	}
}
