<?php
/**
 * Cookie Consent
 *
 * @package MartinCV
 */

namespace MartinCV;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cookie_Consent Class
 *
 * Small add-on for the Complianz cookie banner and Site Kit's Google tag:
 *
 * - Opt-in: every optional cookie category starts switched off and the Google
 *   tag is not loaded until the visitor accepts statistics in the banner.
 *   Complianz itself does not manage the tag that Site Kit prints.
 * - The visitor's choice is passed to Google (Consent Mode). After a decline
 *   Google Analytics is switched off for the page, so nothing is sent.
 * - The Google tag is never printed outside the live site, so local and
 *   staging visits stay out of the statistics.
 */
class Cookie_Consent {
	use \MartinCV\Traits\Singleton;

	/**
	 * Host of the live site: the only place visits are measured.
	 */
	const LIVE_HOST = 'martincv.com';

	/**
	 * Complianz categories and the Google consent types each one controls.
	 */
	const CATEGORIES = array(
		'statistics'  => array( 'analytics_storage' ),
		'marketing'   => array( 'ad_storage', 'ad_user_data', 'ad_personalization' ),
		'preferences' => array( 'functionality_storage', 'personalization_storage' ),
	);

	/**
	 * Script handle of the Google tag printed by Site Kit.
	 */
	const GOOGLE_TAG_HANDLE = 'google_gtagjs';

	/**
	 * Initialize.
	 *
	 * @return void
	 */
	public function initialize(): void {
		add_filter( 'googlesitekit_analytics-4_tag_blocked', array( $this, 'block_tag_outside_live' ) );
		add_filter( 'googlesitekit_tagmanager_tag_blocked', array( $this, 'block_tag_outside_live' ) );

		add_filter( 'script_loader_tag', array( $this, 'hold_google_tag' ), 10, 2 );

		// Before Site Kit prints the Google tag, so the default is known first.
		add_action( 'wp_head', array( $this, 'print_consent_script' ), 0 );
	}

	/**
	 * Keep the Google tag off every copy of the site except the live one.
	 *
	 * @param bool $blocked Whether the tag is already blocked.
	 * @return bool
	 */
	public function block_tag_outside_live( $blocked ): bool {
		return (bool) $blocked || ! $this->is_live_site();
	}

	/**
	 * Print the Google tag switched off; the consent script loads it once the
	 * visitor allows statistics.
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle The script handle.
	 * @return string
	 */
	public function hold_google_tag( $tag, $handle ) {
		if ( self::GOOGLE_TAG_HANDLE !== $handle || ! class_exists( 'COMPLIANZ' ) ) {
			return $tag;
		}

		return preg_replace( '/<script\b([^>]*?)\ssrc=/', '<script type="text/plain" data-martincv-consent="statistics"$1 data-src=', (string) $tag, 1 );
	}

	/**
	 * Measurement IDs of the Google Analytics properties Site Kit reports to.
	 *
	 * @return string[]
	 */
	private function get_measurement_ids(): array {
		$settings = (array) get_option( 'googlesitekit_analytics-4_settings', array() );
		$id       = isset( $settings['measurementID'] ) ? (string) $settings['measurementID'] : '';

		return preg_match( '/^G-[A-Z0-9]+$/', $id ) ? array( $id ) : array();
	}

	/**
	 * Whether this is the live site.
	 *
	 * @return bool
	 */
	private function is_live_site(): bool {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = preg_replace( '/^www\./', '', $host );

		/**
		 * Filters whether visits to this copy of the site are measured.
		 *
		 * @param bool $is_live Whether the site runs on the live host.
		 */
		return (bool) apply_filters( 'martincv_is_live_site', self::LIVE_HOST === $host );
	}

	/**
	 * Print the consent defaults and keep them in step with the banner.
	 *
	 * @return void
	 */
	public function print_consent_script(): void {
		if ( ! class_exists( 'COMPLIANZ' ) ) {
			return;
		}

		/**
		 * Filters whether cookie categories start enabled before the visitor chooses.
		 *
		 * Off by default: consent has to be the visitor's own choice (opt-in).
		 *
		 * @param bool $enabled True to start with every category enabled.
		 */
		$enabled_by_default = (bool) apply_filters( 'martincv_cookies_enabled_by_default', false );
		?>
		<script id="martincv-cookie-consent">
		( function () {
			var categories = <?php echo wp_json_encode( self::CATEGORIES ); ?>;
			var enabledByDefault = <?php echo $enabled_by_default ? 'true' : 'false'; ?>;
			var measurementIds = <?php echo wp_json_encode( $this->get_measurement_ids() ); ?>;

			window.dataLayer = window.dataLayer || [];
			function gtag() { window.dataLayer.push( arguments ); }

			function choice( category ) {
				var match = document.cookie.match( new RegExp( '(?:^|; )cmplz_' + category + '=([^;]*)' ) );
				return match ? match[ 1 ] : '';
			}

			function isAllowed( category ) {
				var value = choice( category );
				return '' === value ? enabledByDefault : 'allow' === value;
			}

			function consentState() {
				var state = {};
				Object.keys( categories ).forEach( function ( category ) {
					categories[ category ].forEach( function ( type ) {
						state[ type ] = isAllowed( category ) ? 'granted' : 'denied';
					} );
				} );
				return state;
			}

			// Google Analytics sends nothing at all while this switch is on.
			function applyStatisticsSwitch() {
				measurementIds.forEach( function ( id ) {
					window[ 'ga-disable-' + id ] = ! isAllowed( 'statistics' );
				} );
			}

			// Load the Google tag that was printed switched off.
			function loadTags() {
				if ( ! isAllowed( 'statistics' ) ) return;
				document.querySelectorAll( 'script[type="text/plain"][data-martincv-consent="statistics"]' ).forEach( function ( held ) {
					var script = document.createElement( 'script' );
					script.src = held.getAttribute( 'data-src' );
					script.async = true;
					if ( held.id ) script.id = held.id;
					held.parentNode.replaceChild( script, held );
				} );
			}

			function update() {
				applyStatisticsSwitch();
				// While the Google tag is still held back it has read nothing yet, so
				// the choice becomes the default and the first page view carries it.
				if ( document.querySelector( 'script[type="text/plain"][data-martincv-consent="statistics"]' ) ) {
					Object.assign( defaultState, consentState() );
				}
				gtag( 'consent', 'update', consentState() );
				loadTags();
			}

			// Switch on the banner's category toggles until the visitor has chosen.
			function precheck() {
				Object.keys( categories ).forEach( function ( category ) {
					if ( '' !== choice( category ) || ! enabledByDefault ) return;
					document.querySelectorAll( 'input.cmplz-' + category ).forEach( function ( input ) {
						input.checked = true;
					} );
				} );
			}

			var defaultState = consentState();

			applyStatisticsSwitch();
			gtag( 'consent', 'default', defaultState );

			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', loadTags );
			} else {
				loadTags();
			}

			document.addEventListener( 'cmplz_status_change', update );
			document.addEventListener( 'cmplz_revoke', update );
			[ 'cmplz_cookie_warning_loaded', 'cmplz_manage_consent_container_loaded' ].forEach( function ( name ) {
				document.addEventListener( name, function () {
					precheck();
					// Complianz syncs the toggles once more right after it shows the banner.
					setTimeout( precheck, 50 );
					setTimeout( precheck, 500 );
				} );
			} );
		} )();
		</script>
		<?php
	}
}
