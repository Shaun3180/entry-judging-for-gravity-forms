<?php
/**
 * EJGF_Admin
 *
 * Registers the plugin's top-level "Judging" menu and its Judges/Results/
 * Settings sub-pages, the contextual Help tabs on each screen, and the
 * getting-started panel. The page render callbacks live on the feature classes
 * (Judging, Judges, Results, Settings) and are wired here via the container.
 *
 * @package Entry_Judging_For_Gravity_Forms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EJGF_Admin {

	/** @var string Hook suffix of the top-level Judging page, set in admin_menu(). */
	private $hook_judging = '';

	/** @var string Hook suffix of the Settings sub-page, set in admin_menu(). */
	private $hook_settings = '';

	/** @var string Hook suffix of the Archive sub-page, set in admin_menu(). */
	private $hook_archive = '';

	public function __construct() {
		$this->register_hooks();
	}

	private function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	// ── Menu ──────────────────────────────────────────────────────────────────

	public function admin_menu(): void {
		$hook_judging = add_menu_page(
			__( 'Judging', 'entry-judging-for-gravity-forms' ),
			__( 'Judging', 'entry-judging-for-gravity-forms' ),
			EJGF_JUDGE_CAP,              // judges + admins (admins hold this cap via their role)
			EJGF_MENU_SLUG,
			array( ejgf()->judging, 'render_page' ),
			'dashicons-awards',
			30
		);

		$hook_judges = add_submenu_page(
			EJGF_MENU_SLUG,
			__( 'Judges', 'entry-judging-for-gravity-forms' ),
			__( 'Judges', 'entry-judging-for-gravity-forms' ),
			'manage_options',
			EJGF_MENU_SLUG . '-judges',
			array( ejgf()->judges, 'render_judges_page' )
		);

		$hook_results = add_submenu_page(
			EJGF_MENU_SLUG,
			__( 'Results', 'entry-judging-for-gravity-forms' ),
			__( 'Results', 'entry-judging-for-gravity-forms' ),
			'manage_options',
			EJGF_MENU_SLUG . '-results',
			array( ejgf()->results, 'render_results_page' )
		);

		$hook_archive = add_submenu_page(
			EJGF_MENU_SLUG,
			__( 'Archive', 'entry-judging-for-gravity-forms' ),
			__( 'Archive', 'entry-judging-for-gravity-forms' ),
			'manage_options',
			EJGF_MENU_SLUG . '-archive',
			array( ejgf()->archive, 'render_archive_page' )
		);

		$hook_settings = add_submenu_page(
			EJGF_MENU_SLUG,
			__( 'Settings', 'entry-judging-for-gravity-forms' ),
			__( 'Settings', 'entry-judging-for-gravity-forms' ),
			'manage_options',
			EJGF_MENU_SLUG . '-settings',
			array( ejgf()->settings, 'render_settings_page' )
		);

		add_action( 'load-' . $hook_judging, array( $this, 'help_judging' ) );
		add_action( 'load-' . $hook_judges, array( $this, 'help_judges' ) );
		add_action( 'load-' . $hook_results, array( $this, 'help_results' ) );
		add_action( 'load-' . $hook_archive, array( $this, 'help_archive' ) );
		add_action( 'load-' . $hook_settings, array( $this, 'help_settings' ) );

		$this->hook_judging  = $hook_judging;
		$this->hook_archive  = $hook_archive;
		$this->hook_settings = $hook_settings;
	}

	// ── Assets ───────────────────────────────────────────────────────────────

	/**
	 * Enqueue each screen's JS only on its own page — never plugin-wide — per
	 * the $hook_suffix WordPress passes to admin_enqueue_scripts.
	 *
	 * Dynamic per-request values (the Judging screen's entry total, both
	 * screens' nonces, and translated strings) are attached via
	 * wp_localize_script() rather than baked into the files, so the .js
	 * itself stays static and cacheable. The Judging screen's count of
	 * entries isn't known yet at this hook, so EJGF_Judging::render_page()
	 * calls wp_localize_script() again once it has that value — localizing
	 * an already-enqueued handle from a later hook is a normal, supported
	 * pattern (it only appends data; it doesn't need to happen before the
	 * script is printed in the footer).
	 *
	 * @param string $hook_suffix The current admin page's hook suffix.
	 */
	public function enqueue_assets( $hook_suffix ): void {
		if ( $hook_suffix === $this->hook_judging ) {
			wp_enqueue_script(
				'ejgf-judging',
				EJGF_PLUGIN_URL . 'assets/js/judging.js',
				array(),
				EJGF_VERSION,
				true
			);
		}

		if ( $hook_suffix === $this->hook_archive ) {
			wp_enqueue_style(
				'ejgf-admin',
				EJGF_PLUGIN_URL . 'assets/css/admin.css',
				array(),
				EJGF_VERSION
			);
			wp_enqueue_script(
				'ejgf-admin',
				EJGF_PLUGIN_URL . 'assets/js/admin.js',
				array(),
				EJGF_VERSION,
				true
			);
		}

		if ( $hook_suffix === $this->hook_settings ) {
			wp_enqueue_script(
				'ejgf-settings',
				EJGF_PLUGIN_URL . 'assets/js/settings.js',
				array(),
				EJGF_VERSION,
				true
			);
			wp_localize_script(
				'ejgf-settings',
				'ejgfSettings',
				array(
					'nonce'   => wp_create_nonce( 'ejgf_settings_fields' ),
					'strings' => array(
						'loading' => __( 'Loading fields…', 'entry-judging-for-gravity-forms' ),
						'error'   => __( 'Could not load fields.', 'entry-judging-for-gravity-forms' ),
					),
				)
			);

			// Admin-wide styles/behavior (currently just the Pro upsell panel's
			// dismiss link) — scoped to Settings for now, since that's the only
			// screen that renders the panel.
			wp_enqueue_style(
				'ejgf-admin',
				EJGF_PLUGIN_URL . 'assets/css/admin.css',
				array(),
				EJGF_VERSION
			);
			wp_enqueue_script(
				'ejgf-admin',
				EJGF_PLUGIN_URL . 'assets/js/admin.js',
				array(),
				EJGF_VERSION,
				true
			);
		}
	}

	// ── Contextual Help tabs ────────────────────────────────────────────────────

	private function help_add( $tab ): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$screen->add_help_tab( $tab );
		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'Entry Judging for Gravity Forms', 'entry-judging-for-gravity-forms' ) . '</strong></p>'
			. '<p>' . esc_html__( 'Blind, fair judging of Gravity Forms entries.', 'entry-judging-for-gravity-forms' ) . '</p>'
		);
	}

	public function help_judging(): void {
		$this->help_add(
			array(
				'id'      => 'ejgf_help_judging',
				'title'   => __( 'How judging works', 'entry-judging-for-gravity-forms' ),
				'content' =>
					'<p>' . esc_html__( 'This screen lists the entries for the selected form with identifying fields hidden. Each judge enters a score per entry, and scores save automatically.', 'entry-judging-for-gravity-forms' ) . '</p>'
					. '<ol>'
					. '<li>' . esc_html__( 'An administrator chooses the form, score scale, and judge-visible fields in Settings.', 'entry-judging-for-gravity-forms' ) . '</li>'
					. '<li>' . esc_html__( 'Administrators designate judges on the Judges screen.', 'entry-judging-for-gravity-forms' ) . '</li>'
					. '<li>' . esc_html__( 'Judges score every entry on this screen.', 'entry-judging-for-gravity-forms' ) . '</li>'
					. '<li>' . esc_html__( 'Results stay hidden until all judges finish, then rankings appear on the Results screen.', 'entry-judging-for-gravity-forms' ) . '</li>'
					. '</ol>'
					. '<p>' . esc_html__( 'Once judging is under way, use "Close entries for judging" at the top of this screen to freeze the entry pool — otherwise a late submission counts against every judge and can silently re-lock Results.', 'entry-judging-for-gravity-forms' ) . '</p>',
			)
		);
	}

	public function help_judges(): void {
		$this->help_add(
			array(
				'id'      => 'ejgf_help_judges',
				'title'   => __( 'Assigning judges', 'entry-judging-for-gravity-forms' ),
				'content' =>
					'<p>' . esc_html__( 'Check any WordPress user to make them a judge. Judges get access to the Judging screen only — they do not need administrator access.', 'entry-judging-for-gravity-forms' ) . '</p>'
					. '<p>' . esc_html__( 'Administrators always have access and are not listed here. Create a WordPress user account for each judge first if they do not already have one.', 'entry-judging-for-gravity-forms' ) . '</p>',
			)
		);
	}

	public function help_results(): void {
		$this->help_add(
			array(
				'id'      => 'ejgf_help_results',
				'title'   => __( 'Results & the reveal lock', 'entry-judging-for-gravity-forms' ),
				'content' =>
					'<p>' . esc_html__( 'Entries are ranked by their average score. Results stay hidden until every assigned judge has scored every entry, which keeps judging fair.', 'entry-judging-for-gravity-forms' ) . '</p>'
					. '<p>' . esc_html__( 'If a judge cannot finish, use "Reveal results now" to override the lock. You can re-lock at any time.', 'entry-judging-for-gravity-forms' ) . '</p>'
					. '<p>' . esc_html__( 'If new entries keep re-locking a finished round, close entries for judging on the Judging screen so late submissions are excluded.', 'entry-judging-for-gravity-forms' ) . '</p>',
			)
		);
	}

	public function help_archive(): void {
		$this->help_add(
			array(
				'id'      => 'ejgf_help_archive',
				'title'   => __( 'Archived rounds', 'entry-judging-for-gravity-forms' ),
				'content' =>
					'<p>' . esc_html__( 'Each time you use "Reset for a new contest" on the Settings screen, the current final rankings (rank, entry, average, judges scored) are saved here before scores are cleared.', 'entry-judging-for-gravity-forms' ) . '</p>'
					. '<p>' . esc_html__( 'Snapshots do not include individual judge scores or entry field data — just enough to look up who placed where in a past round.', 'entry-judging-for-gravity-forms' ) . '</p>',
			)
		);
	}

	public function help_settings(): void {
		$this->help_add(
			array(
				'id'      => 'ejgf_help_settings',
				'title'   => __( 'Settings', 'entry-judging-for-gravity-forms' ),
				'content' =>
					'<p>' . esc_html__( 'Choose the form to judge, set the score scale, and pick which fields judges can see. Name, Email, Phone, Address, and Website fields are hidden by default to keep judging blind.', 'entry-judging-for-gravity-forms' ) . '</p>'
					. '<p>' . esc_html__( 'After changing the form, review the field selection below it and save.', 'entry-judging-for-gravity-forms' ) . '</p>'
					. '<p>' . esc_html__( 'Judging the same form again next round? "Reset for a new contest" at the bottom of this screen saves the current rankings to the Archive screen, then clears every judge\'s scores so the form is ready to reuse.', 'entry-judging-for-gravity-forms' ) . '</p>',
			)
		);
	}

	// ── Getting started ─────────────────────────────────────────────────────────

	/** Getting-started panel shown on the Judging screen before a form is chosen. */
	public function render_getting_started(): void {
		$settings_url = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-settings' );
		$judges_url   = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-judges' );
		$results_url  = admin_url( 'admin.php?page=' . EJGF_MENU_SLUG . '-results' );

		echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:4px 24px 20px;margin:14px 0;max-width:720px;">';
		echo '<h2>' . esc_html__( 'Getting started', 'entry-judging-for-gravity-forms' ) . '</h2>';
		echo '<p>' . esc_html__( 'Set up blind, fair judging in four steps:', 'entry-judging-for-gravity-forms' ) . '</p>';
		echo '<ol style="line-height:1.9;max-width:620px;">';
		/* translators: %s: Settings page URL */
		echo '<li>' . wp_kses_post( sprintf( __( '<a href="%s">Choose the form to judge</a> and set the score scale.', 'entry-judging-for-gravity-forms' ), esc_url( $settings_url ) ) ) . '</li>';
		/* translators: %s: Settings page URL */
		echo '<li>' . wp_kses_post( sprintf( __( '<a href="%s">Pick which fields judges can see</a> — Name, Email, Phone, Address, and Website are hidden by default.', 'entry-judging-for-gravity-forms' ), esc_url( $settings_url ) ) ) . '</li>';
		/* translators: %s: Judges page URL */
		echo '<li>' . wp_kses_post( sprintf( __( '<a href="%s">Assign your judges</a>.', 'entry-judging-for-gravity-forms' ), esc_url( $judges_url ) ) ) . '</li>';
		/* translators: %s: Results page URL */
		echo '<li>' . wp_kses_post( sprintf( __( 'Judges score entries on this screen; <a href="%s">results</a> unlock once everyone finishes.', 'entry-judging-for-gravity-forms' ), esc_url( $results_url ) ) ) . '</li>';
		echo '</ol>';
		echo '<p><a href="' . esc_url( $settings_url ) . '" class="button button-primary">' . esc_html__( 'Start in Settings', 'entry-judging-for-gravity-forms' ) . '</a></p>';
		echo '</div>';
	}
}