<?php
/**
 * Spam gate: every submission passes through HSCF_Spam_Guard::check() before
 * anything is sent to HubSpot.
 *
 * @since 1.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HSCF_Spam_Guard {

	/** Option holding the rejection log (never autoloaded). */
	const LOG_OPTION = 'hscf_spam_log';

	/** Most entries kept in the log. */
	const LOG_MAX = 200;

	/** Log entries older than this many days are purged. */
	const LOG_DAYS = 30;

	/** Seconds after upgrading to 1.2.0 during which a missing time token is tolerated (cached pages). */
	const TOKEN_GRACE = 172800;

	/** Reasons answered with a normal, visible error. Every other reason gets a fake success. */
	const LOUD_REASONS = array( 'rate_limited', 'captcha_failed', 'captcha_config', 'captcha_unreachable' );

	/** Plausible names for the trap field. Fax fields are skipped by browser autofill. */
	const TRAP_NAMES = array( 'fax_number', 'fax_ext', 'office_fax', 'fax_line' );

	/** Throwaway-mailbox services blocked by default (filter: hscf_blocked_email_domains). */
	const DISPOSABLE_DOMAINS = array(
		'10minutemail.com',
		'10minutemail.net',
		'discard.email',
		'dispostable.com',
		'emailondeck.com',
		'fakeinbox.com',
		'getnada.com',
		'grr.la',
		'guerrillamail.biz',
		'guerrillamail.com',
		'guerrillamail.net',
		'guerrillamail.org',
		'guerrillamailblock.com',
		'maildrop.cc',
		'mailinator.com',
		'mailnesia.com',
		'mintemail.com',
		'moakt.com',
		'mohmal.com',
		'mytemp.email',
		'sharklasers.com',
		'temp-mail.org',
		'tempail.com',
		'tempmail.com',
		'tempr.email',
		'throwawaymail.com',
		'trashmail.com',
		'trashmail.de',
		'yopmail.com',
		'yopmail.fr',
		'yopmail.net',
	);

	/** Client IP, worked out once per request. */
	private static $ip = null;

	/**
	 * Run every check.
	 *
	 * @param array  $post      Raw $_POST.
	 * @param array  $form_data Submitted fields (unslashed strings).
	 * @param string $form_id   Form ID / GUID.
	 * @return true|string True to accept, or a reason code. 'expired' means "ask the visitor to reload", not spam.
	 */
	public static function check( $post, $form_data, $form_id ) {
		$result = self::run_checks( $post, $form_data, $form_id );

		/**
		 * Add your own spam rules, or override the built-in result.
		 *
		 * Return true to accept the submission, or a short reason code (e.g. 'my_rule') to reject it.
		 * Unknown reason codes are rejected silently: the visitor sees the normal success message.
		 *
		 * @since 1.2.0
		 *
		 * @param true|string $result    Result of the built-in checks.
		 * @param array       $form_data Submitted fields.
		 * @param string      $form_id   Form ID / GUID.
		 * @param array       $post      Raw $_POST.
		 */
		$filtered = apply_filters( 'hscf_spam_check', $result, $form_data, $form_id, $post );
		if ( true === $filtered ) {
			return true;
		}
		if ( is_string( $filtered ) && '' !== sanitize_key( $filtered ) ) {
			return sanitize_key( $filtered );
		}
		return $result;
	}

	/**
	 * Built-in checks, cheapest first.
	 *
	 * @param array  $post      Raw $_POST.
	 * @param array  $form_data Submitted fields.
	 * @param string $form_id   Form ID.
	 * @return true|string
	 */
	private static function run_checks( $post, $form_data, $form_id ) {
		if ( self::trap_filled( $post, $form_data ) ) {
			return 'honeypot';
		}

		$token = self::check_token( $post, $form_id );
		if ( true !== $token ) {
			return $token;
		}

		if ( self::bad_name( $form_data ) ) {
			return 'bad_name';
		}

		if ( self::blocked_domain( isset( $form_data['email'] ) ? $form_data['email'] : '' ) ) {
			return 'blocklist_domain';
		}

		if ( self::blocked_phrase( $form_data ) ) {
			return 'blocklist_phrase';
		}

		if ( self::screened_out( $form_data ) ) {
			return 'screen_rule';
		}

		if ( self::over_rate_limit( isset( $form_data['email'] ) ? $form_data['email'] : '' ) ) {
			return 'rate_limited';
		}

		// Last, because it calls an outside service. True at once when no CAPTCHA is set up.
		return HSCF_Captcha::verify( $post );
	}

	/**
	 * Is this reason answered with a fake success?
	 *
	 * @param string $reason Reason code.
	 * @return bool
	 */
	public static function is_silent( $reason ) {
		return 'expired' !== $reason && ! in_array( $reason, self::LOUD_REASONS, true );
	}

	/* ------------------------------------------------------------------
	 * Secrets and set-up
	 * ------------------------------------------------------------------ */

	/**
	 * Create the per-site secret, trap field name and upgrade time if they don't exist yet.
	 */
	public static function install() {
		if ( ! get_option( 'hscf_secret' ) ) {
			update_option( 'hscf_secret', wp_generate_password( 64, true, true ) );
		}
		if ( ! get_option( 'hscf_upgraded_at' ) ) {
			update_option( 'hscf_upgraded_at', time() );
		}
		if ( ! get_option( 'hscf_hp_name' ) ) {
			$base = self::TRAP_NAMES[ wp_rand( 0, count( self::TRAP_NAMES ) - 1 ) ];
			update_option( 'hscf_hp_name', $base . '_' . strtolower( wp_generate_password( 4, false, false ) ) );
		}
	}

	/**
	 * Per-site secret for signing tokens and hashing IPs/emails.
	 *
	 * @return string
	 */
	private static function secret() {
		$secret = (string) get_option( 'hscf_secret', '' );
		return '' !== $secret ? $secret : wp_salt( 'nonce' );
	}

	/**
	 * Keyed hash: used so no raw IP or email address is ever stored.
	 *
	 * @param string $value Value.
	 * @return string 64 hex characters.
	 */
	public static function hash( $value ) {
		return hash_hmac( 'sha256', (string) $value, self::secret() );
	}

	/* ------------------------------------------------------------------
	 * Honeypot
	 * ------------------------------------------------------------------ */

	/**
	 * Name of this site's trap field.
	 *
	 * @return string
	 */
	public static function trap_name() {
		$name = sanitize_key( (string) get_option( 'hscf_hp_name', '' ) );
		return '' !== $name ? $name : 'fax_number';
	}

	/**
	 * Neutral class for the trap field's wrapper (its CSS is printed inline, see HSCF_Renderer::register_assets()).
	 *
	 * @return string
	 */
	public static function trap_class() {
		return 'hscf-row-' . substr( md5( self::trap_name() ), 0, 5 );
	}

	/**
	 * Every field name that is a trap: this site's name plus "hscf_hp" from 1.1.x pages still in a cache.
	 *
	 * @return string[]
	 */
	public static function trap_names() {
		return array( self::trap_name(), 'hscf_hp' );
	}

	/**
	 * @param array $post      Raw $_POST.
	 * @param array $form_data Fields.
	 * @return bool
	 */
	private static function trap_filled( $post, $form_data ) {
		foreach ( self::trap_names() as $name ) {
			if ( ! empty( $post[ $name ] ) || ! empty( $form_data[ $name ] ) ) {
				return true;
			}
		}
		// 1.0.x markup (no hscf_v) used "website" as the trap.
		return empty( $post['hscf_v'] ) && ! empty( $form_data['website'] );
	}

	/* ------------------------------------------------------------------
	 * Time token
	 * ------------------------------------------------------------------ */

	/**
	 * Signed "issued at" token for one form: "<timestamp>.<hmac>".
	 *
	 * @param string   $form_id Form ID.
	 * @param int|null $time    Issue time (default now).
	 * @return string
	 */
	public static function make_token( $form_id, $time = null ) {
		$time = null === $time ? time() : (int) $time;
		return $time . '.' . self::sign_token( $form_id, $time );
	}

	/**
	 * Token for the background refresh: keep the one the page already has while it is
	 * valid and not too old (so "time on page" keeps counting from page load), otherwise issue a new one.
	 *
	 * @param string $form_id Form ID.
	 * @param string $current Token printed in the page.
	 * @return string
	 */
	public static function refresh_token( $form_id, $current ) {
		$issued = self::token_time( $form_id, $current );
		if ( false !== $issued && ( time() - $issued ) < self::max_token_age() / 2 ) {
			return (string) $current;
		}
		return self::make_token( $form_id );
	}

	/**
	 * @param string $form_id Form ID.
	 * @param int    $time    Issue time.
	 * @return string
	 */
	private static function sign_token( $form_id, $time ) {
		return hash_hmac( 'sha256', sanitize_text_field( (string) $form_id ) . '|' . (int) $time, self::secret() );
	}

	/**
	 * Issue time of a correctly signed token.
	 *
	 * @param string $form_id Form ID.
	 * @param string $token   Token.
	 * @return int|false
	 */
	private static function token_time( $form_id, $token ) {
		if ( ! is_string( $token ) || ! preg_match( '/^(\d{9,11})\.([a-f0-9]{64})$/', $token, $m ) ) {
			return false;
		}
		return hash_equals( self::sign_token( $form_id, (int) $m[1] ), $m[2] ) ? (int) $m[1] : false;
	}

	/**
	 * @return int Seconds after which a token counts as expired.
	 */
	private static function max_token_age() {
		/**
		 * Seconds after which the form's time token expires and the visitor is asked to resubmit.
		 * The default is longer than a WordPress nonce lives, so the token never fails before the nonce does.
		 *
		 * @since 1.2.0
		 *
		 * @param int $seconds Default 2 days.
		 */
		return max( 60, (int) apply_filters( 'hscf_max_token_age', 2 * DAY_IN_SECONDS ) );
	}

	/**
	 * @param array  $post    Raw $_POST.
	 * @param string $form_id Form ID.
	 * @return true|string True, 'too_fast', 'missing_token' or 'expired'.
	 */
	private static function check_token( $post, $form_id ) {
		$token  = isset( $post['hscf_t'] ) && is_string( $post['hscf_t'] ) ? sanitize_text_field( wp_unslash( $post['hscf_t'] ) ) : '';
		$issued = self::token_time( $form_id, $token );

		if ( false === $issued ) {
			// Pages built before 1.2.0 (hscf_v < 3) may still be served from a cache for a while.
			$version  = isset( $post['hscf_v'] ) ? (int) $post['hscf_v'] : 0;
			$upgraded = (int) get_option( 'hscf_upgraded_at', 0 );
			if ( $version < 3 && '' === $token && $upgraded && ( time() - $upgraded ) < self::TOKEN_GRACE ) {
				return true;
			}
			return 'missing_token';
		}

		$age = time() - $issued;

		/**
		 * Submissions sent sooner than this many seconds after the form was shown are treated as bots.
		 *
		 * @since 1.2.0
		 *
		 * @param int $seconds Default 3.
		 */
		if ( $age < (int) apply_filters( 'hscf_min_submit_seconds', 3 ) ) {
			return 'too_fast';
		}
		if ( $age > self::max_token_age() ) {
			return 'expired';
		}
		return true;
	}

	/* ------------------------------------------------------------------
	 * Name sanity
	 * ------------------------------------------------------------------ */

	/**
	 * Links or HTML in a name field. Never applied to "company" (often "Company or website").
	 *
	 * @param array $form_data Fields.
	 * @return bool
	 */
	private static function bad_name( $form_data ) {
		/**
		 * Fields checked for links and HTML.
		 *
		 * @since 1.2.0
		 *
		 * @param string[] $fields Default firstname, lastname.
		 */
		$fields = (array) apply_filters( 'hscf_name_fields', array( 'firstname', 'lastname' ) );
		foreach ( $fields as $field ) {
			if ( empty( $form_data[ $field ] ) || ! is_string( $form_data[ $field ] ) ) {
				continue;
			}
			if ( preg_match( '~[<>]|://|\bwww\.|\b[a-z0-9-]+\.[a-z]{2,}/|\.(?:com|net|org|info|biz|io|ru|xyz|top|online|site|store|shop)\b~i', $form_data[ $field ] ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------
	 * Blocklists and screening
	 * ------------------------------------------------------------------ */

	/**
	 * Read a list of domains: one per line, or separated by commas or spaces. "@", "*." and "https://" are dropped.
	 *
	 * @param string|array $list List.
	 * @return array{valid:string[],invalid:string[]}
	 */
	public static function parse_domains( $list ) {
		$out   = array(
			'valid'   => array(),
			'invalid' => array(),
		);
		$items = is_array( $list ) ? $list : preg_split( '/[\s,;]+/', (string) $list );
		foreach ( $items as $item ) {
			$item = strtolower( trim( (string) $item ) );
			if ( '' === $item ) {
				continue;
			}
			$domain = preg_replace( array( '~^https?://~', '~/.*$~', '~^.*@~', '~^\*?\.~', '~\.$~' ), '', $item );
			$ok     = preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domain );

			$out[ $ok ? 'valid' : 'invalid' ][] = $ok ? $domain : $item;
		}
		$out['valid'] = array_values( array_unique( $out['valid'] ) );
		return $out;
	}

	/**
	 * Is the email's domain, or a parent of it, on the blocklist?
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	private static function blocked_domain( $email ) {
		$at = strrpos( (string) $email, '@' );
		if ( false === $at ) {
			return false;
		}
		$domain = rtrim( strtolower( trim( substr( $email, $at + 1 ) ) ), '.' );

		/**
		 * Email domains that are always blocked, besides the ones in the settings. Subdomains are included.
		 * The defaults are throwaway-mailbox services only, never ordinary free mail such as gmail.com.
		 *
		 * @since 1.2.0
		 *
		 * @param string[] $domains Domains.
		 */
		$defaults = (array) apply_filters( 'hscf_blocked_email_domains', self::DISPOSABLE_DOMAINS );
		$own      = self::parse_domains( (string) get_option( 'hscf_blocked_domains', '' ) );
		$builtin  = self::parse_domains( $defaults );
		foreach ( array_merge( $own['valid'], $builtin['valid'] ) as $blocked ) {
			if ( $domain === $blocked || substr( $domain, -strlen( $blocked ) - 1 ) === '.' . $blocked ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Does a text field contain a blocked phrase? Case is ignored, and only whole words
	 * count: "seo" matches "SEO services" but not "Seoul".
	 *
	 * @param array $form_data Fields.
	 * @return bool
	 */
	private static function blocked_phrase( $form_data ) {
		$phrases = array_filter( array_map( 'trim', explode( "\n", (string) get_option( 'hscf_blocked_phrases', '' ) ) ), 'strlen' );
		if ( ! $phrases ) {
			return false;
		}
		/**
		 * Fields searched for blocked phrases.
		 *
		 * @since 1.2.0
		 *
		 * @param string[] $fields Default message, company, firstname, lastname.
		 */
		$fields = (array) apply_filters( 'hscf_phrase_fields', array( 'message', 'company', 'firstname', 'lastname' ) );
		foreach ( $phrases as $phrase ) {
			// Any run of spaces or line breaks in the text matches a space in the phrase.
			$words   = array_map(
				static function ( $word ) {
					return preg_quote( $word, '/' );
				},
				preg_split( '/\s+/', $phrase )
			);
			$pattern = '/(?<![\p{L}\p{N}])' . implode( '\s+', $words ) . '(?![\p{L}\p{N}])/iu';
			foreach ( $fields as $field ) {
				if ( ! empty( $form_data[ $field ] ) && is_string( $form_data[ $field ] ) && preg_match( $pattern, wp_check_invalid_utf8( $form_data[ $field ], true ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Did the visitor pick the answer that marks a sales pitch (e.g. "I want to sell you something")?
	 *
	 * @param array $form_data Fields.
	 * @return bool
	 */
	private static function screened_out( $form_data ) {
		$field = sanitize_key( (string) get_option( 'hscf_screen_field', '' ) );
		$value = self::fold( get_option( 'hscf_screen_value', '' ) );
		if ( '' === $field || '' === $value ) {
			return false;
		}
		foreach ( $form_data as $key => $submitted ) {
			if ( sanitize_key( $key ) === $field && self::fold( $submitted ) === $value ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param mixed $text Text.
	 * @return string Cleaned and in lower case, for comparing.
	 */
	private static function fold( $text ) {
		$text = sanitize_text_field( (string) $text );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Email a screened-out submission to the address in the settings, if there is one.
	 * It counts towards the rate limits, so the form can't be used to flood that mailbox.
	 *
	 * @param array  $form_data Fields.
	 * @param string $form_id   Form ID.
	 * @param string $page      Page address, '' if unknown.
	 */
	public static function forward_screened( $form_data, $form_id, $page ) {
		$to    = sanitize_email( (string) get_option( 'hscf_screen_email', '' ) );
		$email = isset( $form_data['email'] ) ? sanitize_email( $form_data['email'] ) : '';
		if ( ! is_email( $to ) || self::over_rate_limit( $email ) ) {
			return;
		}
		self::record_submission( $email );

		$lines = array( __( 'This submission matched your screen-out rule and was not sent to HubSpot.', 'qowwa-forms-for-hubspot' ), '' );
		foreach ( array_slice( $form_data, 0, 50, true ) as $key => $value ) {
			$lines[] = sanitize_key( $key ) . ': ' . mb_substr( sanitize_textarea_field( $value ), 0, 10000 );
		}
		$lines[] = '';
		if ( '' !== $page ) {
			/* translators: %s: page address */
			$lines[] = sprintf( __( 'Page: %s', 'qowwa-forms-for-hubspot' ), $page );
		}
		if ( '' !== (string) $form_id ) {
			/* translators: %s: form ID */
			$lines[] = sprintf( __( 'Form: %s', 'qowwa-forms-for-hubspot' ), sanitize_text_field( $form_id ) );
		}

		wp_mail(
			$to,
			/* translators: %s: site name */
			sprintf( __( '[%s] Screened-out form submission', 'qowwa-forms-for-hubspot' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			implode( "\n", $lines ),
			is_email( $email ) ? array( 'Reply-To: ' . $email ) : array()
		);
	}

	/* ------------------------------------------------------------------
	 * Rate limiting
	 * ------------------------------------------------------------------ */

	/**
	 * Limits: [ max submissions, window in seconds ].
	 *
	 * @return array<string,array{0:int,1:int}>
	 */
	private static function rate_limits() {
		/**
		 * Submission limits. Each entry is array( max, seconds ). Set max to 0 to switch a limit off.
		 *
		 * @since 1.2.0
		 *
		 * @param array $limits ip_short (3 per 10 minutes), ip_day (10 per day), email_day (3 per day).
		 */
		return (array) apply_filters(
			'hscf_rate_limits',
			array(
				'ip_short'  => array( 3, 10 * MINUTE_IN_SECONDS ),
				'ip_day'    => array( 10, DAY_IN_SECONDS ),
				'email_day' => array( 3, DAY_IN_SECONDS ),
			)
		);
	}

	/**
	 * Transient keys for this visitor and email, by limit name.
	 *
	 * @param string $email Email.
	 * @return array<string,string>
	 */
	private static function rate_keys( $email ) {
		$keys = array();
		$ip   = self::client_ip();
		if ( '' !== $ip ) {
			$ip_hash          = substr( self::hash( 'ip|' . $ip ), 0, 32 );
			$keys['ip_short'] = 'hscf_rl_' . $ip_hash . '_s';
			$keys['ip_day']   = 'hscf_rl_' . $ip_hash . '_d';
		}
		$email = strtolower( trim( (string) $email ) );
		if ( '' !== $email && is_email( $email ) ) {
			$keys['email_day'] = 'hscf_rl_' . substr( self::hash( 'email|' . $email ), 0, 32 ) . '_e';
		}
		return $keys;
	}

	/**
	 * @param string $email Email.
	 * @return bool
	 */
	private static function over_rate_limit( $email ) {
		$limits = self::rate_limits();
		foreach ( self::rate_keys( $email ) as $name => $key ) {
			if ( empty( $limits[ $name ][0] ) ) {
				continue;
			}
			$bucket = get_transient( $key );
			if ( is_array( $bucket ) && isset( $bucket['n'] ) && (int) $bucket['n'] >= (int) $limits[ $name ][0] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count a submission that passed every check (called just before it is sent to HubSpot).
	 *
	 * @param string $email Email.
	 */
	public static function record_submission( $email ) {
		$limits = self::rate_limits();
		$now    = time();
		foreach ( self::rate_keys( $email ) as $name => $key ) {
			if ( empty( $limits[ $name ][0] ) || empty( $limits[ $name ][1] ) ) {
				continue;
			}
			$window = (int) $limits[ $name ][1];
			$bucket = get_transient( $key );
			if ( ! is_array( $bucket ) || ! isset( $bucket['n'], $bucket['start'] ) || ( $now - (int) $bucket['start'] ) >= $window ) {
				$bucket = array(
					'n'     => 0,
					'start' => $now,
				);
			}
			++$bucket['n'];
			// Fixed window: the counter expires when the window that started with the first submission ends.
			set_transient( $key, $bucket, max( 1, $window - ( $now - (int) $bucket['start'] ) ) );
		}
	}

	/* ------------------------------------------------------------------
	 * Client IP
	 * ------------------------------------------------------------------ */

	/**
	 * The visitor's IP: REMOTE_ADDR, or the trusted proxy header chosen in the settings.
	 *
	 * @return string '' when unknown.
	 */
	public static function client_ip() {
		if ( null !== self::$ip ) {
			return self::$ip;
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		$header    = get_option( 'hscf_trusted_proxy_header', 'none' );
		$candidate = '';
		if ( 'cf' === $header && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$candidate = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( 'xff' === $header && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$parts     = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$candidate = trim( $parts[0] );
		}
		if ( '' !== $candidate && filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
			$ip = $candidate;
		}

		/**
		 * The visitor's IP address, used for rate limiting and sent to HubSpot.
		 *
		 * @since 1.2.0
		 *
		 * @param string $ip IP address.
		 */
		$ip = (string) apply_filters( 'hscf_client_ip', $ip );

		self::$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
		return self::$ip;
	}

	/* ------------------------------------------------------------------
	 * Rejection log
	 * ------------------------------------------------------------------ */

	/**
	 * Record one rejection. Stores only the email domain and a short IP hash.
	 *
	 * @param string $reason  Reason code.
	 * @param string $form_id Form ID.
	 * @param string $email   Submitted email (only its domain is kept).
	 */
	public static function log( $reason, $form_id, $email ) {
		$domain = '';
		$email  = (string) $email;
		$at     = strrpos( $email, '@' );
		if ( false !== $at ) {
			$domain = substr( strtolower( preg_replace( '/[^A-Za-z0-9.\-]/', '', substr( $email, $at + 1 ) ) ), 0, 100 );
		}
		$ip = self::client_ip();

		$log   = self::prune( self::get_log() );
		$log[] = array(
			't'      => time(),
			'form'   => substr( sanitize_text_field( (string) $form_id ), 0, 64 ),
			'reason' => sanitize_key( $reason ),
			'domain' => $domain,
			'ip'     => '' !== $ip ? substr( self::hash( 'ip|' . $ip ), 0, 12 ) : '',
		);
		update_option( self::LOG_OPTION, array_slice( $log, -self::LOG_MAX ), false );
	}

	/**
	 * Log entries, oldest first.
	 *
	 * @return array[]
	 */
	public static function get_log() {
		$log = get_option( self::LOG_OPTION, array() );
		return is_array( $log ) ? array_values( array_filter( $log, 'is_array' ) ) : array();
	}

	/**
	 * Drop entries older than LOG_DAYS.
	 *
	 * @param array[] $log Entries.
	 * @return array[]
	 */
	private static function prune( $log ) {
		$cut = time() - self::LOG_DAYS * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				$log,
				static function ( $entry ) use ( $cut ) {
					return isset( $entry['t'] ) && (int) $entry['t'] >= $cut;
				}
			)
		);
	}

	/**
	 * Count rejections per reason in the last $days days.
	 *
	 * @param int $days Days.
	 * @return array<string,int>
	 */
	public static function counts( $days ) {
		$cut    = time() - (int) $days * DAY_IN_SECONDS;
		$counts = array();
		foreach ( self::get_log() as $entry ) {
			if ( isset( $entry['t'], $entry['reason'] ) && (int) $entry['t'] >= $cut ) {
				$counts[ $entry['reason'] ] = isset( $counts[ $entry['reason'] ] ) ? $counts[ $entry['reason'] ] + 1 : 1;
			}
		}
		arsort( $counts );
		return $counts;
	}

	/**
	 * Empty the log.
	 */
	public static function clear_log() {
		update_option( self::LOG_OPTION, array(), false );
	}

	/**
	 * Human-readable reason.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function reason_label( $reason ) {
		$labels = array(
			'honeypot'            => __( 'Hidden trap field filled in', 'qowwa-forms-for-hubspot' ),
			'too_fast'            => __( 'Sent too fast', 'qowwa-forms-for-hubspot' ),
			'missing_token'       => __( 'Missing or invalid form token', 'qowwa-forms-for-hubspot' ),
			'rate_limited'        => __( 'Too many submissions', 'qowwa-forms-for-hubspot' ),
			'bad_name'            => __( 'Link or HTML in a name field', 'qowwa-forms-for-hubspot' ),
			'blocklist_domain'    => __( 'Blocked email domain', 'qowwa-forms-for-hubspot' ),
			'blocklist_phrase'    => __( 'Blocked phrase', 'qowwa-forms-for-hubspot' ),
			'screen_rule'         => __( 'Screen-out rule', 'qowwa-forms-for-hubspot' ),
			'captcha_failed'      => __( 'CAPTCHA failed', 'qowwa-forms-for-hubspot' ),
			'captcha_config'      => __( 'CAPTCHA secret key rejected: check your settings', 'qowwa-forms-for-hubspot' ),
			'captcha_unreachable' => __( 'CAPTCHA service unreachable', 'qowwa-forms-for-hubspot' ),
		);
		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : $reason;
	}
}
