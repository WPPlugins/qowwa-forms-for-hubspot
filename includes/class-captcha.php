<?php
/**
 * Optional CAPTCHA (Cloudflare Turnstile or Google reCAPTCHA v3). Off by default:
 * no outside script is loaded and no outside service is called until the site
 * owner chooses a provider and saves both keys.
 *
 * @since 1.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HSCF_Captcha {

	/** POST field that carries the token. */
	const FIELD = 'hscf_c';

	/** reCAPTCHA action name. Also used in frontend.js. */
	const ACTION = 'hscf_submit';

	/** Marks an already encoded secret, so sanitising it twice does no harm. */
	const SECRET_PREFIX = 'b64:';

	/** Verification endpoints. */
	const VERIFY_URLS = array(
		'turnstile'  => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- optional external service, documented in readme.txt.
		'recaptcha3' => 'https://www.google.com/recaptcha/api/siteverify',
	);

	/**
	 * Chosen provider, whether or not its keys are saved.
	 *
	 * @return string none|turnstile|recaptcha3
	 */
	public static function chosen_provider() {
		$provider = get_option( 'hscf_captcha_provider', 'none' );
		return is_string( $provider ) && isset( self::VERIFY_URLS[ $provider ] ) ? $provider : 'none';
	}

	/**
	 * Provider in use: the chosen one once both keys are saved, otherwise 'none'.
	 *
	 * @return string none|turnstile|recaptcha3
	 */
	public static function provider() {
		return '' !== self::site_key() && '' !== self::secret_key() ? self::chosen_provider() : 'none';
	}

	/**
	 * @return string
	 */
	public static function site_key() {
		return trim( (string) get_option( 'hscf_captcha_site_key', '' ) );
	}

	/**
	 * @return string
	 */
	public static function secret_key() {
		$stored = (string) get_option( 'hscf_captcha_secret', '' );
		if ( 0 !== strpos( $stored, self::SECRET_PREFIX ) ) {
			return '';
		}
		return (string) base64_decode( substr( $stored, strlen( self::SECRET_PREFIX ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- stored like the access token.
	}

	/**
	 * Lowest accepted reCAPTCHA v3 score.
	 *
	 * @return float 0–1.
	 */
	public static function min_score() {
		return min( 1.0, max( 0.0, (float) get_option( 'hscf_recaptcha_min_score', '0.5' ) ) );
	}

	/* ------------------------------------------------------------------
	 * Front end
	 * ------------------------------------------------------------------ */

	/**
	 * Show the CAPTCHA in the form being rendered? Not in wp-admin, the block editor
	 * preview (REST) or the Elementor editor.
	 *
	 * @return bool
	 */
	public static function should_render() {
		if ( 'none' === self::provider() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return false;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) ) {
			$elementor = \Elementor\Plugin::$instance;
			if ( ( isset( $elementor->editor ) && $elementor->editor->is_edit_mode() ) || ( isset( $elementor->preview ) && $elementor->preview->is_preview_mode() ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Load the provider's official script. No version argument: the providers want the URL unchanged.
	 */
	public static function enqueue() {
		if ( 'turnstile' === self::provider() ) {
			$src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- optional external service, documented in readme.txt.
		} else {
			$src = 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( self::site_key() );
		}
		wp_enqueue_script(
			'hscf-captcha',
			$src,
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- third-party script.
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Placeholder read by frontend.js, plus a notice for visitors without JavaScript.
	 *
	 * @return string HTML.
	 */
	public static function markup() {
		/**
		 * Notice shown to visitors without JavaScript while a CAPTCHA is on. Return '' to hide it.
		 *
		 * @since 1.2.0
		 *
		 * @param string $message Plain text.
		 */
		$notice = (string) apply_filters( 'hscf_noscript_message', __( 'Please turn on JavaScript in your browser to send this form.', 'qowwa-forms-for-hubspot' ) );

		return sprintf(
			'<div class="hscf-captcha%1$s" data-provider="%2$s" data-sitekey="%3$s"></div>%4$s',
			'turnstile' === self::provider() ? ' hscf-field' : '',
			esc_attr( self::provider() ),
			esc_attr( self::site_key() ),
			'' !== $notice ? '<noscript><p class="hscf-noscript">' . esc_html( $notice ) . '</p></noscript>' : ''
		);
	}

	/* ------------------------------------------------------------------
	 * Server
	 * ------------------------------------------------------------------ */

	/**
	 * Verify the token sent with a submission. Fails closed: if the provider can't be
	 * reached, the submission is refused with a visible error.
	 *
	 * @param array $post Raw $_POST.
	 * @return true|string True, 'captcha_failed', 'captcha_config' or 'captcha_unreachable'.
	 */
	public static function verify( $post ) {
		$provider = self::provider();
		if ( 'none' === $provider ) {
			return true;
		}

		$token = isset( $post[ self::FIELD ] ) && is_string( $post[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $post[ self::FIELD ] ) ) : '';
		if ( ! preg_match( '/^[\w.\-]{1,8192}$/', $token ) ) {
			return 'captcha_failed';
		}

		$body = array(
			'secret'   => self::secret_key(),
			'response' => $token,
		);
		$ip   = HSCF_Spam_Guard::client_ip();
		if ( '' !== $ip ) {
			$body['remoteip'] = $ip;
		}

		$response = wp_remote_post(
			self::VERIFY_URLS[ $provider ],
			array(
				'timeout' => 5,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 500 ) {
			return 'captcha_unreachable';
		}
		// A wrong secret is answered with HTTP 400 and a JSON body, so read the body whatever the 4xx code.
		$result = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $result ) || ! isset( $result['success'] ) ) {
			return 'captcha_unreachable';
		}

		if ( true !== $result['success'] ) {
			$errors = isset( $result['error-codes'] ) ? (array) $result['error-codes'] : array();
			if ( array_intersect( $errors, array( 'invalid-input-secret', 'missing-input-secret' ) ) ) {
				return 'captcha_config';
			}
			return in_array( 'internal-error', $errors, true ) ? 'captcha_unreachable' : 'captcha_failed';
		}

		// Cloudflare's public test keys always report "example.com".
		$is_test = 'turnstile' === $provider && ! empty( $result['metadata']['result_with_testing_key'] );
		if ( ! $is_test && ! self::hostname_ok( isset( $result['hostname'] ) ? $result['hostname'] : '' ) ) {
			return 'captcha_failed';
		}

		if ( 'recaptcha3' === $provider ) {
			if ( ! isset( $result['action'], $result['score'] ) || self::ACTION !== $result['action'] || (float) $result['score'] < self::min_score() ) {
				return 'captcha_failed';
			}
		}
		return true;
	}

	/**
	 * Was the CAPTCHA solved on this site? "www." is ignored.
	 *
	 * @param string $hostname Hostname reported by the provider.
	 * @return bool
	 */
	private static function hostname_ok( $hostname ) {
		/**
		 * Hostnames on which a CAPTCHA may be solved. Add yours if the site uses several domains.
		 *
		 * @since 1.2.0
		 *
		 * @param string[] $hostnames Default: this site's hostname.
		 */
		$allowed = (array) apply_filters( 'hscf_captcha_hostnames', array( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$clean   = static function ( $host ) {
			return preg_replace( '/^www\./', '', strtolower( trim( (string) $host ) ) );
		};
		$hostname = $clean( $hostname );
		return '' !== $hostname && in_array( $hostname, array_map( $clean, $allowed ), true );
	}
}
