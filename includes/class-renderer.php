<?php
/**
 * Form renderer shared by the block, the shortcode and the Elementor widget.
 *
 * @since 1.1.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HSCF_Renderer {

	/** Field types the renderer understands. */
	const FIELD_TYPES = array( 'text', 'email', 'tel', 'url', 'number', 'textarea', 'select', 'radio' );

	/** Colour defaults of 1.0.x — only colours that differ from these are printed inline. */
	const LEGACY_COLORS = array(
		'primary' => '#0066cc',
		'button'  => '#0066cc',
		'success' => '#28a745',
		'error'   => '#dc3545',
	);

	/** Sensible autocomplete tokens for common HubSpot property names. */
	const AUTOCOMPLETE = array(
		'firstname'   => 'given-name',
		'lastname'    => 'family-name',
		'email'       => 'email',
		'phone'       => 'tel',
		'mobilephone' => 'tel',
		'company'     => 'organization',
		'website'     => 'url',
		'jobtitle'    => 'organization-title',
		'city'        => 'address-level2',
		'country'     => 'country-name',
		'zip'         => 'postal-code',
	);

	/**
	 * Register (not enqueue) the front-end assets. Called on init so every
	 * renderer — block, shortcode, Elementor — can enqueue them when it renders.
	 */
	public static function register_assets() {
		wp_register_style( 'hscf-block-style', HSCF_PLUGIN_URL . 'assets/css/frontend.css', array(), HSCF_VERSION );
		// The trap field's wrapper has a per-site class, so its CSS can't live in the static stylesheet.
		wp_add_inline_style(
			'hscf-block-style',
			'.' . HSCF_Spam_Guard::trap_class() . '{position:absolute!important;width:1px!important;height:1px!important;margin:-1px!important;padding:0!important;border:0!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap!important;pointer-events:none}'
		);
		wp_register_script(
			'hscf-frontend',
			HSCF_PLUGIN_URL . 'assets/js/frontend.js',
			array(),
			HSCF_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'hscf-frontend',
			'hscfFrontend',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				// Trap fields: never validated by the script, sent as they are.
				'hp'       => HSCF_Spam_Guard::trap_names(),
				'i18n'     => array(
					'sending'  => __( 'Sending…', 'qowwa-forms-for-hubspot' ),
					'required' => __( 'Please fill in this field.', 'qowwa-forms-for-hubspot' ),
					'choose'   => __( 'Please choose an option.', 'qowwa-forms-for-hubspot' ),
					'email'    => __( 'Please enter a valid email address.', 'qowwa-forms-for-hubspot' ),
					'url'      => __( 'Please enter a valid web address, starting with https://', 'qowwa-forms-for-hubspot' ),
					'invalid'  => __( 'Please check this field.', 'qowwa-forms-for-hubspot' ),
					'fix'      => __( 'Please correct the highlighted fields.', 'qowwa-forms-for-hubspot' ),
					'captcha'  => __( 'Please complete the security check, then send the form again.', 'qowwa-forms-for-hubspot' ),
					'captcha_load' => __( 'The security check could not load. Please turn off any ad or script blocker for this page, reload it and try again.', 'qowwa-forms-for-hubspot' ),
					'network'  => __( 'Something went wrong. Please check your connection and try again.', 'qowwa-forms-for-hubspot' ),
				),
			)
		);
	}

	/**
	 * Normalise one field definition from any source.
	 *
	 * @param array $field name, label, type, required, options (string "a|b" / "value=Label|…" or array), help.
	 * @return array|null
	 */
	public static function normalize_field( $field ) {
		$name = isset( $field['name'] ) ? sanitize_key( $field['name'] ) : '';
		if ( '' === $name || in_array( $name, array_merge( HSCF_Spam_Guard::trap_names(), array( 'hscf_t', HSCF_Captcha::FIELD, 'nonce', 'action' ) ), true ) ) {
			return null;
		}
		$type = isset( $field['type'] ) && in_array( $field['type'], self::FIELD_TYPES, true ) ? $field['type'] : 'text';

		return array(
			'name'     => $name,
			'label'    => isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : $name,
			'type'     => $type,
			'required' => ! empty( $field['required'] ) && 'no' !== $field['required'] && 'false' !== $field['required'],
			'options'  => self::parse_options( isset( $field['options'] ) ? $field['options'] : '' ),
			'help'     => isset( $field['help'] ) ? sanitize_text_field( $field['help'] ) : '',
		);
	}

	/**
	 * "Website|Online store" or "website=Website|store=Online store" (also one per line) → [[value, label], …].
	 *
	 * @param string|array $options Options.
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function parse_options( $options ) {
		if ( is_string( $options ) ) {
			$options = preg_split( '/\s*[|\n]\s*/', trim( $options ) );
		}
		$out = array();
		foreach ( (array) $options as $opt ) {
			if ( is_array( $opt ) ) {
				$value = isset( $opt['value'] ) ? $opt['value'] : ( isset( $opt[0] ) ? $opt[0] : '' );
				$label = isset( $opt['label'] ) ? $opt['label'] : ( isset( $opt[1] ) ? $opt[1] : $value );
			} else {
				$opt = trim( (string) $opt );
				if ( '' === $opt ) {
					continue;
				}
				$parts = explode( '=', $opt, 2 );
				$value = trim( $parts[0] );
				$label = isset( $parts[1] ) ? trim( $parts[1] ) : $value;
			}
			$out[] = array( sanitize_text_field( $value ), sanitize_text_field( $label ) );
		}
		return $out;
	}

	/**
	 * Render a form.
	 *
	 * @param array $config form_id, form_name, fields[], button_text, success_message, redirect_url, colors[primary|button|success|error].
	 * @return string HTML.
	 */
	public static function render( $config ) {
		wp_enqueue_style( 'hscf-block-style' );
		wp_enqueue_script( 'hscf-frontend' );
		$captcha = HSCF_Captcha::should_render();
		if ( $captcha ) {
			HSCF_Captcha::enqueue();
		}

		$uid      = 'hscf-' . wp_unique_id();
		$fields   = array_values( array_filter( array_map( array( __CLASS__, 'normalize_field' ), (array) ( isset( $config['fields'] ) ? $config['fields'] : array() ) ) ) );
		$redirect = isset( $config['redirect_url'] ) ? self::safe_redirect_url( $config['redirect_url'] ) : '';
		$form_id  = isset( $config['form_id'] ) ? (string) $config['form_id'] : '';
		$trap     = HSCF_Spam_Guard::trap_name();

		/**
		 * Ask HubSpot's tracking code not to capture this form as a "non-HubSpot form".
		 * The plugin already sends the submission through the API; a second browser-side
		 * capture duplicates it and even records submissions the plugin rejected.
		 *
		 * Note: data-hs-do-not-collect is a community-reported workaround, not documented by HubSpot.
		 *
		 * @since 1.2.0
		 *
		 * @param bool  $do_not_collect Default true.
		 * @param array $config         Form config.
		 */
		$do_not_collect = (bool) apply_filters( 'hscf_hs_do_not_collect', true, $config );

		$style = '';
		foreach ( self::LEGACY_COLORS as $key => $default ) {
			$value = isset( $config['colors'][ $key ] ) ? sanitize_hex_color( $config['colors'][ $key ] ) : '';
			if ( $value && strtolower( $value ) !== $default ) {
				$style .= '--hscf-' . $key . ':' . $value . ';';
			}
		}

		ob_start();
		?>
		<div class="hscf-form-wrapper" id="<?php echo esc_attr( $uid ); ?>"
			data-form-id="<?php echo esc_attr( isset( $config['form_id'] ) ? $config['form_id'] : '' ); ?>"
			data-form-name="<?php echo esc_attr( isset( $config['form_name'] ) ? $config['form_name'] : '' ); ?>"
			<?php if ( $redirect ) : ?>data-redirect="<?php echo esc_url( $redirect ); ?>"<?php endif; ?>
			<?php if ( ! empty( $config['success_message'] ) ) : ?>data-success="<?php echo esc_attr( $config['success_message'] ); ?>"<?php endif; ?>
			<?php if ( $style ) : ?>style="<?php echo esc_attr( $style ); ?>"<?php endif; ?>>
			<form class="hscf-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo $do_not_collect ? ' data-hs-do-not-collect="true"' : ''; ?>>
				<?php foreach ( $fields as $field ) : ?>
					<?php echo self::render_field( $field, $uid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_field(). ?>
				<?php endforeach; ?>

				<div class="<?php echo esc_attr( HSCF_Spam_Guard::trap_class() ); ?>" aria-hidden="true">
					<label for="<?php echo esc_attr( $uid . '-' . $trap ); ?>"><?php esc_html_e( 'Fax', 'qowwa-forms-for-hubspot' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $uid . '-' . $trap ); ?>" name="<?php echo esc_attr( $trap ); ?>" value="" tabindex="-1" autocomplete="off">
				</div>
				<input type="hidden" name="action" value="hscf_submit_form">
				<input type="hidden" name="hscf_v" value="3">
				<input type="hidden" name="hscf_t" value="<?php echo esc_attr( HSCF_Spam_Guard::make_token( $form_id ) ); ?>">
				<input type="hidden" name="form_id" value="<?php echo esc_attr( isset( $config['form_id'] ) ? $config['form_id'] : '' ); ?>">
				<input type="hidden" name="redirect_url" value="<?php echo esc_url( $redirect ); ?>">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'hscf_form_nonce' ) ); ?>">

				<?php if ( $captcha ) : ?>
					<?php echo HSCF_Captcha::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in markup(). ?>
				<?php endif; ?>
				<div class="hscf-field hscf-actions">
					<button type="submit" class="hscf-submit"><?php echo esc_html( isset( $config['button_text'] ) && '' !== $config['button_text'] ? $config['button_text'] : __( 'Submit', 'qowwa-forms-for-hubspot' ) ); ?></button>
				</div>
				<div class="hscf-message" role="status" aria-live="polite" tabindex="-1" hidden></div>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * One field.
	 *
	 * @param array  $f   Normalised field.
	 * @param string $uid Form id prefix.
	 * @return string
	 */
	private static function render_field( $f, $uid ) {
		$id        = $uid . '-' . $f['name'];
		$described = array();
		if ( $f['help'] ) {
			$described[] = $id . '-help';
		}
		$described[] = $id . '-error';
		$req_mark    = $f['required'] ? ' <span class="required" aria-hidden="true">*</span>' : '';
		$common      = sprintf(
			'name="%s" aria-describedby="%s"%s',
			esc_attr( $f['name'] ),
			esc_attr( implode( ' ', $described ) ),
			$f['required'] ? ' required aria-required="true"' : ''
		);
		$help  = $f['help'] ? sprintf( '<p class="hscf-help" id="%s">%s</p>', esc_attr( $id . '-help' ), esc_html( $f['help'] ) ) : '';
		$error = sprintf( '<p class="hscf-error" id="%s" hidden></p>', esc_attr( $id . '-error' ) );

		if ( 'radio' === $f['type'] ) {
			$items = '';
			foreach ( $f['options'] as $i => $opt ) {
				$items .= sprintf(
					'<label class="hscf-choice"><input type="radio" id="%1$s" %2$s value="%3$s"> <span>%4$s</span></label>',
					esc_attr( $id . '-' . $i ),
					$common,
					esc_attr( $opt[0] ),
					esc_html( $opt[1] )
				);
			}
			return sprintf(
				'<fieldset class="hscf-field hscf-field--radio" data-field="%1$s"><legend>%2$s%3$s</legend>%4$s<div class="hscf-choices">%5$s</div>%6$s</fieldset>',
				esc_attr( $f['name'] ),
				esc_html( $f['label'] ),
				$req_mark,
				$help,
				$items,
				$error
			);
		}

		$label = sprintf( '<label for="%s">%s%s</label>', esc_attr( $id ), esc_html( $f['label'] ), $req_mark );
		$auto  = isset( self::AUTOCOMPLETE[ $f['name'] ] ) ? ' autocomplete="' . esc_attr( self::AUTOCOMPLETE[ $f['name'] ] ) . '"' : '';

		if ( 'textarea' === $f['type'] ) {
			$control = sprintf( '<textarea id="%s" %s rows="4"></textarea>', esc_attr( $id ), $common );
		} elseif ( 'select' === $f['type'] ) {
			$opts = '<option value="">' . esc_html__( 'Choose…', 'qowwa-forms-for-hubspot' ) . '</option>';
			foreach ( $f['options'] as $opt ) {
				$opts .= sprintf( '<option value="%s">%s</option>', esc_attr( $opt[0] ), esc_html( $opt[1] ) );
			}
			$control = sprintf( '<select id="%s" %s>%s</select>', esc_attr( $id ), $common, $opts );
		} else {
			$extra = '';
			if ( 'email' === $f['type'] ) {
				$extra = ' inputmode="email" spellcheck="false"';
			} elseif ( 'tel' === $f['type'] ) {
				$extra = ' inputmode="tel"';
			} elseif ( 'url' === $f['type'] ) {
				// type="text": browsers reject "example.com" in type="url" fields; the handler adds https://.
				$extra = ' inputmode="url" spellcheck="false" autocapitalize="off" placeholder="example.com"';
			}
			$type    = 'url' === $f['type'] ? 'text' : $f['type'];
			$control = sprintf( '<input type="%s" id="%s" %s%s%s>', esc_attr( $type ), esc_attr( $id ), $common, $auto, $extra );
		}

		return sprintf(
			'<div class="hscf-field hscf-field--%1$s" data-field="%2$s">%3$s%4$s%5$s%6$s</div>',
			esc_attr( $f['type'] ),
			esc_attr( $f['name'] ),
			$label,
			$help,
			$control,
			$error
		);
	}

	/**
	 * Allow only http(s) URLs on this site (relative paths become absolute).
	 *
	 * @param string $url URL.
	 * @return string '' when not allowed.
	 */
	public static function safe_redirect_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
			$url = home_url( $url );
		}
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		return ( $url && wp_validate_redirect( $url, '' ) ) ? $url : '';
	}
}
