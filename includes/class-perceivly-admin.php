<?php
/**
 * Admin screen (Perceivly menu), dashboard widget and form handlers.
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything an administrator sees. Every action needs manage_options and a nonce.
 */
final class Perceivly_Admin {

	const SLUG = 'perceivly';
	const CAP  = 'manage_options';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PERCEIVLY_FILE ), array( __CLASS__, 'action_links' ) );
		foreach ( array( 'connect', 'disconnect', 'refresh', 'scan', 'apply', 'undo' ) as $action ) {
			add_action( 'admin_post_perceivly_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Perceivly accessibility', 'perceivly' ),
			__( 'Perceivly', 'perceivly' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-universal-access-alt',
			81
		);
	}

	/**
	 * Styles, on our screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG === $hook || 'index.php' === $hook ) {
			wp_enqueue_style( 'perceivly-admin', plugins_url( 'assets/admin.css', PERCEIVLY_FILE ), array(), PERCEIVLY_VERSION );
		}
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'perceivly' ) . '</a>' );
		return $links;
	}

	/**
	 * Address of our screen, with an optional notice code.
	 *
	 * @param string $notice Notice code.
	 * @return string
	 */
	private static function page_url( $notice = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return '' === $notice ? $url : add_query_arg( 'perceivly_notice', rawurlencode( $notice ), $url );
	}

	// ------------------------------------------------------------------ Handlers.

	/**
	 * Check capability and nonce for a form action, or stop.
	 *
	 * @param string $action Action name.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'perceivly' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'perceivly_' . $action );
	}

	/**
	 * Go back to our screen with a notice.
	 *
	 * @param string $notice Notice code.
	 */
	private static function back( $notice ) {
		wp_safe_redirect( self::page_url( $notice ) );
		exit;
	}

	/**
	 * The fix id posted with a form, or ''.
	 *
	 * @return string
	 */
	private static function posted_fix_id() {
		// Nonce checked in guard() before this runs.
		$id = isset( $_POST['fix_id'] ) ? sanitize_text_field( wp_unslash( $_POST['fix_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id ) ? strtolower( $id ) : '';
	}

	/**
	 * Connect with a site key: checked against Perceivly before it is saved.
	 */
	public static function handle_connect() {
		self::guard( 'connect' );
		// Nonce checked in guard() above.
		$key = isset( $_POST['perceivly_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['perceivly_key'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! preg_match( Perceivly_Store::KEY_FORMAT, $key ) ) {
			self::back( 'key_format' );
		}
		$result = Perceivly_Api::request( 'GET', '/status', null, $key );
		if ( ! $result['ok'] ) {
			self::back( 401 === $result['status'] ? 'key_invalid' : 'unreachable' );
		}
		Perceivly_Store::set_key( $key );
		self::back( 'connected' );
	}

	/**
	 * Forget the key.
	 */
	public static function handle_disconnect() {
		self::guard( 'disconnect' );
		Perceivly_Store::disconnect();
		self::back( 'disconnected' );
	}

	/**
	 * Fetch the status again.
	 */
	public static function handle_refresh() {
		self::guard( 'refresh' );
		delete_transient( Perceivly_Store::STATUS );
		self::back( '' );
	}

	/**
	 * Start a check now.
	 */
	public static function handle_scan() {
		self::guard( 'scan' );
		$result = Perceivly_Api::request( 'POST', '/checks', array() );
		delete_transient( Perceivly_Store::STATUS );
		if ( $result['ok'] ) {
			self::back( 'scan_started' );
		}
		$known = array( 'busy', 'too_soon', 'unauthorized', 'rate_limited' );
		self::back( in_array( $result['error'], $known, true ) ? 'scan_' . $result['error'] : 'unreachable' );
	}

	/**
	 * Apply one fix.
	 */
	public static function handle_apply() {
		self::guard( 'apply' );
		$fix_id = self::posted_fix_id();
		if ( '' === $fix_id ) {
			self::back( 'fix_not_found' );
		}
		$everywhere = ! empty( $_POST['everywhere'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		self::back( Perceivly_Fixes::apply( $fix_id, $everywhere ) );
	}

	/**
	 * Undo one fix.
	 */
	public static function handle_undo() {
		self::guard( 'undo' );
		$fix_id = self::posted_fix_id();
		self::back( '' === $fix_id ? 'not_applied' : Perceivly_Fixes::undo( $fix_id ) );
	}

	// ------------------------------------------------------------------ Screen.

	/**
	 * Notice texts by code. Codes come from the address bar, so only known codes are shown.
	 *
	 * @return array<string, array{0: string, 1: string}> code => [type, text]
	 */
	private static function notices() {
		return array(
			'connected'          => array( 'success', __( 'Connected to Perceivly.', 'perceivly' ) ),
			'disconnected'       => array( 'success', __( 'Disconnected. Fixes you applied stay in place until you undo them; reconnect to manage them.', 'perceivly' ) ),
			'key_format'         => array( 'error', __( 'That doesn’t look like a Perceivly site key. It starts with “pvwp_”.', 'perceivly' ) ),
			'key_invalid'        => array( 'error', __( 'Perceivly didn’t accept this site key. Create a new one in Perceivly under Site settings → WordPress plugin.', 'perceivly' ) ),
			'unreachable'        => array( 'error', __( 'Perceivly couldn’t be reached. Try again in a minute.', 'perceivly' ) ),
			'scan_started'       => array( 'success', __( 'Check started. Results appear here when it finishes, usually within a few minutes.', 'perceivly' ) ),
			'scan_busy'          => array( 'warning', __( 'A check is already running.', 'perceivly' ) ),
			'scan_too_soon'      => array( 'warning', __( 'You can start a check once an hour.', 'perceivly' ) ),
			'scan_rate_limited'  => array( 'warning', __( 'Too many requests. Try again in a minute.', 'perceivly' ) ),
			'scan_unauthorized'  => array( 'error', __( 'This site key is no longer valid. Connect again with a new key.', 'perceivly' ) ),
			'applied'            => array( 'success', __( 'Fix applied. Perceivly’s evidence log records it. Check the page, and run a new check to confirm the issue is gone.', 'perceivly' ) ),
			'applied_unreported' => array( 'warning', __( 'Fix applied, but Perceivly couldn’t be told yet. The plugin will try again next time you open this screen.', 'perceivly' ) ),
			'undone'             => array( 'success', __( 'Fix undone.', 'perceivly' ) ),
			'undone_unreported'  => array( 'warning', __( 'Fix undone, but Perceivly couldn’t be told yet. The plugin will try again next time you open this screen.', 'perceivly' ) ),
			'already_applied'    => array( 'warning', __( 'This fix is already applied.', 'perceivly' ) ),
			'not_applied'        => array( 'warning', __( 'This fix isn’t applied on this site.', 'perceivly' ) ),
			'fix_not_found'      => array( 'error', __( 'That fix is no longer available. Refresh the list.', 'perceivly' ) ),
			'not_applicable'     => array( 'error', __( 'This fix can’t be applied automatically. Use its code by hand.', 'perceivly' ) ),
		);
	}

	/**
	 * The notice from the address bar, if it's a known one.
	 */
	private static function render_notice() {
		$code    = isset( $_GET['perceivly_notice'] ) ? sanitize_key( wp_unslash( $_GET['perceivly_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notices = self::notices();
		if ( 0 === strpos( $code, 'api_' ) ) {
			$code = 'api_unauthorized' === $code ? 'scan_unauthorized' : 'unreachable';
		}
		if ( isset( $notices[ $code ] ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $notices[ $code ][0] ),
				esc_html( $notices[ $code ][1] )
			);
		}
	}

	/**
	 * A small form that posts to admin-post.php.
	 *
	 * @param string $action Action name.
	 * @param string $label  Button text.
	 * @param string $class  Button classes.
	 * @param array  $fields Hidden fields.
	 * @param string $extra  Extra HTML inside the form (already escaped).
	 */
	private static function action_form( $action, $label, $class = 'button', array $fields = array(), $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="perceivly-inline-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( 'perceivly_' . $action ) . '">';
		wp_nonce_field( 'perceivly_' . $action );
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by the caller.
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}

	/**
	 * The Perceivly screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		echo '<div class="wrap perceivly">';
		echo '<h1>' . esc_html__( 'Perceivly accessibility', 'perceivly' ) . '</h1>';
		self::render_notice();
		if ( '' === Perceivly_Store::key() ) {
			self::render_connect();
		} else {
			Perceivly_Fixes::flush_pending();
			self::render_connected();
		}
		echo '</div>';
	}

	/**
	 * Not connected yet: the key form and how to get a key.
	 */
	private static function render_connect() {
		$signup = untrailingslashit( PERCEIVLY_SERVICE_URL ) . '/signup?utm_source=wordpress-plugin';
		$docs   = untrailingslashit( PERCEIVLY_SERVICE_URL ) . '/docs/wordpress';
		echo '<p class="perceivly-lead">' . esc_html__( 'Perceivly checks your site for accessibility issues on a schedule, explains each one and suggests fixes. This plugin shows your score and top issues here, starts checks, and applies the ready-to-apply fixes Perceivly sends when you click Apply. It never changes your site on its own and adds no overlay widget.', 'perceivly' ) . '</p>';
		echo '<h2>' . esc_html__( 'Connect this site', 'perceivly' ) . '</h2>';
		echo '<ol class="perceivly-steps">';
		echo '<li>' . wp_kses(
			sprintf(
				/* translators: %s: sign-up address. */
				__( 'No account yet? <a href="%s" target="_blank" rel="noopener">Start free with Perceivly</a> and add this site.', 'perceivly' ),
				esc_url( $signup )
			),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		) . '</li>';
		echo '<li>' . esc_html__( 'In Perceivly, open the site, then Site settings → WordPress plugin → Create site key.', 'perceivly' ) . '</li>';
		echo '<li>' . esc_html__( 'Paste the key below.', 'perceivly' ) . '</li>';
		echo '</ol>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="perceivly_connect">';
		wp_nonce_field( 'perceivly_connect' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="perceivly_key">' . esc_html__( 'Site key', 'perceivly' ) . '</label></th><td>';
		echo '<input type="password" id="perceivly_key" name="perceivly_key" class="regular-text code" autocomplete="off" spellcheck="false" aria-describedby="perceivly_key_help" required>';
		echo '<p class="description" id="perceivly_key_help">' . esc_html__( 'Starts with “pvwp_”. Each key belongs to one site in Perceivly.', 'perceivly' ) . '</p>';
		echo '</td></tr></table>';
		submit_button( __( 'Connect', 'perceivly' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'What is shared', 'perceivly' ) . '</h2>';
		echo '<p>' . esc_html__( 'Nothing is sent until you connect. After that, this screen and the dashboard widget ask Perceivly for your site’s results, and the plugin tells Perceivly when someone applies or undoes a fix, with their display name, so your evidence log shows it. Your visitors’ data is never sent.', 'perceivly' ) . '</p>';
		echo '<p><a href="' . esc_url( $docs ) . '" target="_blank" rel="noopener">' . esc_html__( 'How the plugin works', 'perceivly' ) . '</a></p>';
	}

	/**
	 * Severity words (never color alone).
	 *
	 * @param string $severity critical|serious|moderate|minor.
	 * @return string
	 */
	private static function severity_label( $severity ) {
		$labels = array(
			'critical' => __( 'Critical', 'perceivly' ),
			'serious'  => __( 'Serious', 'perceivly' ),
			'moderate' => __( 'Moderate', 'perceivly' ),
			'minor'    => __( 'Minor', 'perceivly' ),
		);
		return isset( $labels[ $severity ] ) ? $labels[ $severity ] : '';
	}

	/**
	 * A date from the API in the site's format, or ''.
	 *
	 * @param mixed $iso ISO 8601 date.
	 * @return string
	 */
	private static function format_date( $iso ) {
		$time = is_string( $iso ) ? strtotime( $iso ) : false;
		return $time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : '';
	}

	/**
	 * Connected: status, issues, fixes.
	 */
	private static function render_connected() {
		$status = Perceivly_Api::status();
		if ( ! $status['ok'] ) {
			$message = 'unauthorized' === $status['error']
				? __( 'Perceivly no longer accepts this site key (it may have been revoked). Connect again with a new key.', 'perceivly' )
				: __( 'Perceivly couldn’t be reached. Try again in a minute.', 'perceivly' );
			echo '<div class="notice notice-error inline"><p>' . esc_html( $message ) . '</p></div>';
			echo '<div class="perceivly-actions">';
			self::action_form( 'refresh', __( 'Try again', 'perceivly' ) );
			self::action_form( 'disconnect', __( 'Disconnect', 'perceivly' ) );
			echo '</div>';
			self::render_applied( array() );
			return;
		}
		$s    = $status['data'];
		$site = isset( $s['site'] ) && is_array( $s['site'] ) ? $s['site'] : array();

		echo '<section class="perceivly-card" aria-labelledby="perceivly-score-title">';
		echo '<h2 id="perceivly-score-title">' . esc_html( isset( $site['name'] ) ? (string) $site['name'] : __( 'Your site', 'perceivly' ) ) . '</h2>';
		if ( isset( $site['url'] ) && is_string( $site['url'] ) ) {
			$their = preg_replace( '/^www\./', '', (string) wp_parse_url( $site['url'], PHP_URL_HOST ) );
			$ours  = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			echo '<p class="perceivly-muted">' . esc_html( $site['url'] ) . '</p>';
			if ( $their && $ours && strtolower( $their ) !== strtolower( $ours ) ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html(
					sprintf(
						/* translators: 1: host checked by Perceivly, 2: this WordPress site's host. */
						__( 'This key belongs to %1$s, but this WordPress site is at %2$s. Fixes only apply where the page matches what Perceivly scanned.', 'perceivly' ),
						$their,
						$ours
					)
				) . '</p></div>';
			}
		}
		$score = isset( $s['score'] ) && is_numeric( $s['score'] ) ? (int) $s['score'] : null;
		echo '<div class="perceivly-scores">';
		echo '<p class="perceivly-score"><span class="perceivly-score-number">' . ( null === $score ? '–' : esc_html( (string) $score ) ) . '</span> <span class="perceivly-score-label">' . esc_html__( 'accessibility score (of 100)', 'perceivly' ) . '</span></p>';
		if ( isset( $s['agentReadiness']['score'] ) && is_numeric( $s['agentReadiness']['score'] ) ) {
			echo '<p class="perceivly-score"><span class="perceivly-score-number">' . esc_html( (string) (int) $s['agentReadiness']['score'] ) . '</span> <span class="perceivly-score-label">' . esc_html__( 'AI agent readiness (of 100)', 'perceivly' ) . '</span></p>';
		}
		echo '</div>';
		$last = self::format_date( isset( $s['lastCheckedAt'] ) ? $s['lastCheckedAt'] : null );
		echo '<p>' . esc_html(
			'' === $last
				? __( 'No finished check yet.', 'perceivly' )
				/* translators: %s: date and time. */
				: sprintf( __( 'Last checked %s.', 'perceivly' ), $last )
		);
		if ( ! empty( $s['checkInProgress'] ) ) {
			echo ' <strong>' . esc_html__( 'A check is running now.', 'perceivly' ) . '</strong>';
		}
		echo '</p>';
		if ( isset( $s['issues'] ) && is_array( $s['issues'] ) ) {
			echo '<ul class="perceivly-counts">';
			foreach ( array( 'critical', 'serious', 'moderate', 'minor' ) as $sev ) {
				$n = isset( $s['issues'][ $sev ] ) ? (int) $s['issues'][ $sev ] : 0;
				echo '<li class="perceivly-sev perceivly-sev-' . esc_attr( $sev ) . '"><strong>' . esc_html( (string) $n ) . '</strong> ' . esc_html( self::severity_label( $sev ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p class="perceivly-muted">' . esc_html__( 'Automated checks find only part of all accessibility issues. Some need a manual review, such as keyboard use and whether alt text really describes the image.', 'perceivly' ) . '</p>';
		echo '<div class="perceivly-actions">';
		self::action_form( 'scan', __( 'Scan now', 'perceivly' ), 'button button-primary' );
		self::action_form( 'refresh', __( 'Refresh', 'perceivly' ) );
		$links = isset( $s['links'] ) && is_array( $s['links'] ) ? $s['links'] : array();
		echo '<a class="button" href="' . esc_url( Perceivly_Api::service_link( isset( $links['dashboard'] ) ? $links['dashboard'] : '' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in Perceivly', 'perceivly' ) . '</a>';
		echo '</div>';
		echo '</section>';

		self::render_top_issues( $s );
		self::render_fixes();

		echo '<h2>' . esc_html__( 'Connection', 'perceivly' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: the first characters of the site key. */
				__( 'Connected with site key %s…', 'perceivly' ),
				substr( Perceivly_Store::key(), 0, 12 )
			)
		) . '</p>';
		self::action_form( 'disconnect', __( 'Disconnect', 'perceivly' ) );
	}

	/**
	 * Top 10 open issues.
	 *
	 * @param array $s Status data.
	 */
	private static function render_top_issues( array $s ) {
		$issues = isset( $s['topIssues'] ) && is_array( $s['topIssues'] ) ? $s['topIssues'] : array();
		echo '<h2>' . esc_html__( 'Top issues', 'perceivly' ) . '</h2>';
		if ( ! $issues ) {
			echo '<p>' . esc_html__( 'No open issues found by the latest check.', 'perceivly' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped perceivly-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Issue', 'perceivly' ) . '</th><th scope="col">' . esc_html__( 'Severity', 'perceivly' ) . '</th><th scope="col">' . esc_html__( 'WCAG', 'perceivly' ) . '</th><th scope="col">' . esc_html__( 'Pages', 'perceivly' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}
			$title = isset( $issue['title'] ) ? (string) $issue['title'] : '';
			$wcag  = isset( $issue['wcag'] ) && is_array( $issue['wcag'] ) ? implode( ', ', array_map( 'strval', $issue['wcag'] ) ) : '';
			echo '<tr><td><a href="' . esc_url( Perceivly_Api::service_link( isset( $issue['url'] ) ? $issue['url'] : '' ) ) . '" target="_blank" rel="noopener">' . esc_html( $title ) . '</a></td>';
			echo '<td>' . esc_html( self::severity_label( isset( $issue['severity'] ) ? (string) $issue['severity'] : '' ) ) . '</td>';
			echo '<td>' . esc_html( $wcag ) . '</td>';
			echo '<td>' . esc_html( (string) ( isset( $issue['affectedPages'] ) ? (int) $issue['affectedPages'] : 0 ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * AI fixes from Perceivly, with Apply / Undo for those that come with a ready-to-apply change.
	 */
	private static function render_fixes() {
		echo '<h2>' . esc_html__( 'AI fix suggestions', 'perceivly' ) . '</h2>';
		$result = Perceivly_Api::fixes();
		if ( ! $result['ok'] ) {
			echo '<p>' . esc_html__( 'The fix list couldn’t be loaded. Try again in a minute.', 'perceivly' ) . '</p>';
			self::render_applied( array() );
			return;
		}
		$fixes     = $result['data']['data'];
		$applied   = Perceivly_Store::applied();
		echo '<p>' . esc_html__( 'Suggestions are written by AI (Claude, by Anthropic) when someone clicks “Suggest a fix” on an issue in Perceivly. Check each one before you apply it. Nothing changes on your site until you click Apply, and Undo takes it back.', 'perceivly' ) . '</p>';
		if ( ! $fixes ) {
			echo '<p>' . esc_html__( 'No suggestions yet. Open an issue in Perceivly and choose “Suggest a fix”.', 'perceivly' ) . '</p>';
		}
		$listed = array();
		foreach ( $fixes as $fix ) {
			if ( ! is_array( $fix ) || ! isset( $fix['id'] ) || ! is_string( $fix['id'] ) ) {
				continue;
			}
			$listed[ $fix['id'] ] = true;
			self::render_fix( $fix, isset( $applied[ $fix['id'] ] ) );
		}
		self::render_applied( $listed );
		self::render_log();
	}

	/**
	 * One fix.
	 *
	 * @param array $fix        Fix from the API.
	 * @param bool  $is_applied Applied on this site.
	 */
	private static function render_fix( array $fix, $is_applied ) {
		$id         = $fix['id'];
		$title      = isset( $fix['title'] ) ? (string) $fix['title'] : '';
		$page       = isset( $fix['pageUrl'] ) ? (string) $fix['pageUrl'] : '';
		$confidence = isset( $fix['confidence'] ) ? (string) $fix['confidence'] : '';
		$conf_words = array(
			'high'   => __( 'High confidence', 'perceivly' ),
			'medium' => __( 'Medium confidence', 'perceivly' ),
			'low'    => __( 'Low confidence', 'perceivly' ),
		);
		$heading_id = 'perceivly-fix-' . sanitize_html_class( $id );
		echo '<article class="perceivly-card perceivly-fix" aria-labelledby="' . esc_attr( $heading_id ) . '">';
		echo '<h3 id="' . esc_attr( $heading_id ) . '">' . esc_html( $title ) . '</h3>';
		echo '<p class="perceivly-muted">';
		if ( isset( $fix['severity'] ) ) {
			echo esc_html( self::severity_label( (string) $fix['severity'] ) ) . ' · ';
		}
		echo esc_html( isset( $conf_words[ $confidence ] ) ? $conf_words[ $confidence ] : '' );
		if ( '' !== $page ) {
			echo ' · <a href="' . esc_url( $page ) . '" target="_blank" rel="noopener">' . esc_html( $page ) . '</a>';
		}
		echo '</p>';
		echo '<p>' . esc_html( isset( $fix['summary'] ) ? (string) $fix['summary'] : '' ) . '</p>';
		if ( ! empty( $fix['manualCheck'] ) ) {
			echo '<p><strong>' . esc_html__( 'Check before applying:', 'perceivly' ) . '</strong> ' . esc_html( (string) $fix['manualCheck'] ) . '</p>';
		}
		if ( ! empty( $fix['code'] ) ) {
			echo '<details><summary>' . esc_html__( 'Corrected code', 'perceivly' ) . '</summary><pre class="perceivly-code"><code>' . esc_html( (string) $fix['code'] ) . '</code></pre></details>';
		}
		$applicable = ! empty( $fix['applicable'] ) && null !== Perceivly_Patch::applicable( isset( $fix['patch'] ) ? $fix['patch'] : null );
		echo '<div class="perceivly-actions">';
		if ( $is_applied ) {
			echo '<p><strong>' . esc_html__( 'Applied on this site.', 'perceivly' ) . '</strong></p>';
			self::action_form( 'undo', __( 'Undo', 'perceivly' ), 'button', array( 'fix_id' => $id ) );
		} elseif ( $applicable ) {
			$checkbox_id = 'perceivly-everywhere-' . sanitize_html_class( $id );
			$extra       = '<p><input type="checkbox" name="everywhere" value="1" id="' . esc_attr( $checkbox_id ) . '"> <label for="' . esc_attr( $checkbox_id ) . '">' . esc_html__( 'Also on other pages where this exact element appears (for example a logo in the header)', 'perceivly' ) . '</label></p>';
			self::action_form( 'apply', __( 'Apply', 'perceivly' ), 'button button-primary', array( 'fix_id' => $id ), $extra );
		} else {
			echo '<p>' . esc_html__( 'Perceivly sent this fix as code only, without a ready-to-apply change (for example a color or layout change). Use the code by hand.', 'perceivly' ) . '</p>';
		}
		echo '</div>';
		echo '</article>';
	}

	/**
	 * Fixes applied here that Perceivly no longer lists (the issue was fixed): they can still be undone.
	 *
	 * @param array $listed Fix ids already shown.
	 */
	private static function render_applied( array $listed ) {
		$rest = array_diff_key( Perceivly_Store::applied(), $listed );
		if ( ! $rest ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Other applied fixes', 'perceivly' ) . '</h2>';
		echo '<ul class="perceivly-applied">';
		foreach ( $rest as $fix_id => $entry ) {
			echo '<li><span>' . esc_html( isset( $entry['title'] ) ? (string) $entry['title'] : (string) $fix_id ) . ' — ' . esc_html( isset( $entry['page_url'] ) ? (string) $entry['page_url'] : '' ) . '</span> ';
			self::action_form( 'undo', __( 'Undo', 'perceivly' ), 'button', array( 'fix_id' => (string) $fix_id ) );
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * The local Apply/Undo log.
	 */
	private static function render_log() {
		$log = array_slice( Perceivly_Store::log(), 0, 20 );
		if ( ! $log ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Recent changes', 'perceivly' ) . '</h2>';
		echo '<table class="widefat striped perceivly-table"><thead><tr><th scope="col">' . esc_html__( 'When', 'perceivly' ) . '</th><th scope="col">' . esc_html__( 'What', 'perceivly' ) . '</th><th scope="col">' . esc_html__( 'Who', 'perceivly' ) . '</th></tr></thead><tbody>';
		foreach ( $log as $line ) {
			$what = 'applied' === $line['action'] ? __( 'Applied', 'perceivly' ) : __( 'Undone', 'perceivly' );
			echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $line['at'] ) ) . '</td>';
			echo '<td>' . esc_html( $what . ': ' . $line['title'] . ' — ' . $line['page'] ) . '</td>';
			echo '<td>' . esc_html( (string) $line['user'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	// ------------------------------------------------------------------ Dashboard widget.

	/**
	 * Register the widget for administrators of a connected site.
	 */
	public static function dashboard_widget() {
		if ( current_user_can( self::CAP ) ) {
			wp_add_dashboard_widget( 'perceivly_dashboard', __( 'Perceivly accessibility', 'perceivly' ), array( __CLASS__, 'render_widget' ) );
		}
	}

	/**
	 * Score and counts, from the cached status (a short request when the cache is empty).
	 */
	public static function render_widget() {
		if ( '' === Perceivly_Store::key() ) {
			echo '<p>' . esc_html__( 'Connect this site to Perceivly to see its accessibility score here.', 'perceivly' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Connect', 'perceivly' ) . '</a></p>';
			return;
		}
		$status = Perceivly_Api::status( false, 5 );
		if ( ! $status['ok'] ) {
			echo '<p>' . esc_html__( 'Perceivly couldn’t be reached right now.', 'perceivly' ) . '</p>';
		} else {
			$s     = $status['data'];
			$score = isset( $s['score'] ) && is_numeric( $s['score'] ) ? (string) (int) $s['score'] : '–';
			echo '<p class="perceivly-score"><span class="perceivly-score-number">' . esc_html( $score ) . '</span> <span class="perceivly-score-label">' . esc_html__( 'accessibility score (of 100)', 'perceivly' ) . '</span></p>';
			if ( isset( $s['issues'] ) && is_array( $s['issues'] ) ) {
				echo '<ul class="perceivly-counts">';
				foreach ( array( 'critical', 'serious', 'moderate', 'minor' ) as $sev ) {
					$n = isset( $s['issues'][ $sev ] ) ? (int) $s['issues'][ $sev ] : 0;
					echo '<li class="perceivly-sev perceivly-sev-' . esc_attr( $sev ) . '"><strong>' . esc_html( (string) $n ) . '</strong> ' . esc_html( self::severity_label( $sev ) ) . '</li>';
				}
				echo '</ul>';
			}
		}
		echo '<p><a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Issues, checks and fixes', 'perceivly' ) . '</a></p>';
	}
}
