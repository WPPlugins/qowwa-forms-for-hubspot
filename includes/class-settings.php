<?php
/**
 * Settings Page Handler
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class HSCF_Settings {
    
    private static $instance = null;

    /** Access token as encoded earlier in this request (see sanitize_access_token()). */
    private static $encoded_token = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        // AJAX handlers
        add_action('wp_ajax_hscf_test_connection', array($this, 'ajax_test_connection'));

        // Spam log (since 1.2.0)
        add_action('admin_post_hscf_clear_log', array($this, 'handle_clear_log'));
        add_action('admin_init', array($this, 'add_privacy_policy_content'));
    }

    /**
     * Suggested privacy-policy text (Settings → Privacy).
     */
    public function add_privacy_policy_content() {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        $content = '<p>' . esc_html__( 'When you submit a form on this site, the information you enter is sent to HubSpot, the customer relationship management (CRM) service we use, together with the address of the page you were on and, if present, HubSpot\'s tracking cookie (hubspotutk).', 'qowwa-forms-for-hubspot' ) . '</p>'
            . '<p>' . esc_html__( 'When we submit to a HubSpot form, your IP address is also sent to HubSpot so it can record where the submission came from.', 'qowwa-forms-for-hubspot' ) . '</p>'
            . '<p>' . esc_html__( 'To protect the form from spam, we keep a short-lived counter of recent submissions per IP address and per email address, stored only as a one-way hash, which expires within 24 hours. For submissions rejected as spam we keep, for up to 30 days, the time, the reason, the domain part of the email address and a shortened hash of the IP address.', 'qowwa-forms-for-hubspot' ) . '</p>'
            . $this->captcha_privacy_text()
            . '<p>' . wp_kses_post( sprintf(
                /* translators: %s: link to HubSpot's privacy policy */
                __( 'HubSpot privacy policy: %s', 'qowwa-forms-for-hubspot' ),
                '<a href="https://legal.hubspot.com/privacy-policy">https://legal.hubspot.com/privacy-policy</a>'
            ) ) . '</p>';
        wp_add_privacy_policy_content( __( 'Qowwa Forms for HubSpot', 'qowwa-forms-for-hubspot' ), $content );
    }

    /**
     * Privacy text for the CAPTCHA in use, if any.
     *
     * @return string HTML.
     */
    private function captcha_privacy_text() {
        $services = array(
            'turnstile' => array('Cloudflare Turnstile', 'https://www.cloudflare.com/privacypolicy/'), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- optional external service, documented in readme.txt.
            'recaptcha3' => array('Google reCAPTCHA', 'https://policies.google.com/privacy'),
        );
        $provider = HSCF_Captcha::provider();
        if (!isset($services[$provider])) {
            return '';
        }
        return '<p>' . sprintf(
            /* translators: 1: CAPTCHA service name, 2: link to its privacy policy */
            esc_html__( 'Pages with a form load %1$s, which checks that you are not a bot. It receives your IP address and information about your browser and how you use the page. Privacy policy: %2$s', 'qowwa-forms-for-hubspot' ),
            esc_html($services[$provider][0]),
            '<a href="' . esc_url($services[$provider][1]) . '">' . esc_html($services[$provider][1]) . '</a>'
        ) . '</p>';
    }

    /**
     * admin-post: empty the spam log.
     */
    public function handle_clear_log() {
        if (!current_user_can('manage_options')) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'qowwa-forms-for-hubspot' ) );
        }
        check_admin_referer('hscf_clear_log');
        HSCF_Spam_Guard::clear_log();
        wp_safe_redirect(add_query_arg(array('page' => 'qowwa-forms-for-hubspot', 'tab' => 'log', 'cleared' => '1'), admin_url('options-general.php')));
        exit;
    }
    
    /**
     * Add settings page to WordPress admin
     */
    public function add_settings_page() {
        add_options_page(
            __('Qowwa Forms Settings', 'qowwa-forms-for-hubspot'),
            __('Qowwa Forms', 'qowwa-forms-for-hubspot'),
            'manage_options',
            'qowwa-forms-for-hubspot',
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        // Connection settings
        register_setting('hscf_settings', 'hscf_connection_mode', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'direct'
        ));
        
        register_setting('hscf_settings', 'hscf_access_token', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_access_token'),
            'default' => ''
        ));
        
        register_setting('hscf_settings', 'hscf_portal_id', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ));
        
        register_setting('hscf_settings', 'hscf_default_form_guid', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ));

        // Spam protection (since 1.2.0). Own group: options.php empties every option of the
        // group it saves, so the two tabs must not share one.
        register_setting('hscf_spam_settings', 'hscf_trusted_proxy_header', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_proxy_header'),
            'default' => 'none'
        ));

        register_setting('hscf_spam_settings', 'hscf_send_ip', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_checkbox'),
            'default' => '1'
        ));

        register_setting('hscf_spam_settings', 'hscf_captcha_provider', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_captcha_provider'),
            'default' => 'none'
        ));

        register_setting('hscf_spam_settings', 'hscf_captcha_site_key', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ));

        register_setting('hscf_spam_settings', 'hscf_captcha_secret', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_captcha_secret'),
            'default' => ''
        ));

        register_setting('hscf_spam_settings', 'hscf_recaptcha_min_score', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_min_score'),
            'default' => '0.5'
        ));

        register_setting('hscf_spam_settings', 'hscf_blocked_domains', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_blocked_domains'),
            'default' => ''
        ));

        register_setting('hscf_spam_settings', 'hscf_blocked_phrases', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_blocked_phrases'),
            'default' => ''
        ));

        register_setting('hscf_spam_settings', 'hscf_screen_field', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_key',
            'default' => ''
        ));

        register_setting('hscf_spam_settings', 'hscf_screen_value', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ));

        register_setting('hscf_spam_settings', 'hscf_screen_email', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_screen_email'),
            'default' => ''
        ));
    }

    /**
     * @param mixed $value Submitted value.
     * @return string One domain per line.
     */
    public function sanitize_blocked_domains($value) {
        $domains = HSCF_Spam_Guard::parse_domains(is_string($value) ? sanitize_textarea_field($value) : '');
        if ($domains['invalid']) {
            add_settings_error(
                'hscf_blocked_domains',
                'hscf_blocked_domains',
                /* translators: %s: list of entries */
                sprintf( __( 'These blocked domains were not saved because they are not valid domains: %s', 'qowwa-forms-for-hubspot' ), esc_html( implode( ', ', $domains['invalid'] ) ) )
            );
        }
        return implode("\n", $domains['valid']);
    }

    /**
     * @param mixed $value Submitted value.
     * @return string One phrase per line.
     */
    public function sanitize_blocked_phrases($value) {
        $lines = explode("\n", is_string($value) ? sanitize_textarea_field($value) : '');
        return implode("\n", array_unique(array_filter(array_map('trim', $lines), 'strlen')));
    }

    /**
     * @param mixed $value Submitted value.
     * @return string Valid email address or ''.
     */
    public function sanitize_screen_email($value) {
        $value = is_string($value) ? trim($value) : '';
        if ('' === $value || is_email($value)) {
            return sanitize_email($value);
        }
        add_settings_error('hscf_screen_email', 'hscf_screen_email', __( 'The address for screened-out submissions is not a valid email address, so it was not saved.', 'qowwa-forms-for-hubspot' ));
        return '';
    }

    /**
     * @param mixed $value Submitted value.
     * @return string none|turnstile|recaptcha3
     */
    public function sanitize_captcha_provider($value) {
        return in_array($value, array('none', 'turnstile', 'recaptcha3'), true) ? $value : 'none';
    }

    /**
     * Encode the CAPTCHA secret. The saved secret is never printed in the page, so an empty
     * field means "keep it". WordPress may call this twice for one save, hence the prefix.
     *
     * @param mixed $value Submitted value.
     * @return string
     */
    public function sanitize_captcha_secret($value) {
        $value = is_string($value) ? trim(sanitize_text_field($value)) : '';
        if ('' === $value) {
            return (string) get_option('hscf_captcha_secret', '');
        }
        if (0 === strpos($value, HSCF_Captcha::SECRET_PREFIX)) {
            return $value;
        }
        return HSCF_Captcha::SECRET_PREFIX . base64_encode($value);
    }

    /**
     * @param mixed $value Submitted value.
     * @return string Number from 0 to 1.
     */
    public function sanitize_min_score($value) {
        return is_numeric($value) ? (string) min(1, max(0, round((float) $value, 2))) : '0.5';
    }

    /**
     * @param mixed $value Submitted value.
     * @return string none|cf|xff
     */
    public function sanitize_proxy_header($value) {
        return in_array($value, array('none', 'cf', 'xff'), true) ? $value : 'none';
    }

    /**
     * @param mixed $value Submitted value.
     * @return string '1' or '0'
     */
    public function sanitize_checkbox($value) {
        return empty($value) ? '0' : '1';
    }
    
    /**
     * Sanitize and encrypt access token
     */
    public function sanitize_access_token($token) {
        $token = sanitize_text_field($token);
        if (!empty($token)) {
            // WordPress sanitizes an option twice when it is saved for the first time: don't encode it twice.
            if ($token === self::$encoded_token) {
                return $token;
            }
            // Basic encryption using base64
            self::$encoded_token = base64_encode($token);
            return self::$encoded_token;
        }
        return '';
    }
    
    /**
     * Get decrypted access token
     */
    public static function get_access_token() {
        $encrypted = get_option('hscf_access_token', '');
        if (!empty($encrypted)) {
            $token = base64_decode($encrypted);
            // Up to 1.1.0 the first save encoded the token twice. HubSpot tokens start with "pat-".
            if (0 === strpos($token, 'cGF0L')) {
                $inner = base64_decode($token, true);
                if (false !== $inner && 0 === strpos($inner, 'pat-')) {
                    return $inner;
                }
            }
            return $token;
        }
        return '';
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        if ('settings_page_qowwa-forms-for-hubspot' !== $hook) {
            return;
        }
        
        wp_enqueue_style(
            'hscf-admin-styles',
            HSCF_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            HSCF_VERSION
        );
        
        wp_enqueue_script(
            'hscf-admin-script',
            HSCF_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            HSCF_VERSION,
            true
        );
        
        wp_localize_script('hscf-admin-script', 'hscfAdmin', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hscf_admin_nonce'),
            'strings' => array(
                'testing' => __('Testing connection...', 'qowwa-forms-for-hubspot'),
                'success' => __('Connection successful!', 'qowwa-forms-for-hubspot'),
                'error' => __('Connection failed. Please check your credentials.', 'qowwa-forms-for-hubspot')
            )
        ));
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            wp_die( esc_html( __( 'You do not have sufficient permissions to access this page.', 'qowwa-forms-for-hubspot' ) ) );
        }
        
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch only.
        if (!in_array($tab, array('general', 'spam', 'log'), true)) {
            $tab = 'general';
        }

        if ('general' !== $tab) {
            ?>
            <div class="wrap hscf-settings-wrap">
                <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
                <?php $this->render_tabs($tab); ?>
                <div class="hscf-settings-container">
                    <?php 'spam' === $tab ? $this->render_spam_tab() : $this->render_log_tab(); ?>
                </div>
            </div>
            <?php
            return;
        }

        $connection_mode = get_option('hscf_connection_mode', 'direct');
        $access_token = self::get_access_token();
        $portal_id = get_option('hscf_portal_id', '');
        $form_guid = get_option('hscf_default_form_guid', '');

        ?>
        <div class="wrap hscf-settings-wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <?php $this->render_tabs($tab); ?>

            <div class="hscf-settings-container">
                <form method="post" action="options.php">
                    <?php
                    settings_fields('hscf_settings');
                    do_settings_sections('hscf_settings');
                    ?>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e( 'Connection Mode', 'qowwa-forms-for-hubspot' ); ?></label>
                            </th>
                            <td>
                                <fieldset>
                                    <label>
                                        <input type="radio" name="hscf_connection_mode" value="direct" 
                                               <?php checked($connection_mode, 'direct'); ?>>
                                        <strong><?php esc_html_e( 'Direct to Contacts', 'qowwa-forms-for-hubspot' ); ?></strong>
                                        <span class="description"><?php esc_html_e( '(Recommended)', 'qowwa-forms-for-hubspot' ); ?></span>
                                    </label>
                                    <p class="description">
                                        <?php esc_html_e( 'Creates contacts directly in HubSpot. No need to create forms in HubSpot.', 'qowwa-forms-for-hubspot' ); ?>
                                    </p>
                                    
                                    <label>
                                        <input type="radio" name="hscf_connection_mode" value="form" 
                                               <?php checked($connection_mode, 'form'); ?>>
                                        <strong><?php esc_html_e( 'Use Existing HubSpot Forms', 'qowwa-forms-for-hubspot' ); ?></strong>
                                        <span class="description"><?php esc_html_e( '(Advanced)', 'qowwa-forms-for-hubspot' ); ?></span>
                                    </label>
                                    <p class="description">
                                        <?php esc_html_e( 'Submit to existing HubSpot forms. Triggers form-specific workflows.', 'qowwa-forms-for-hubspot' ); ?>
                                    </p>
                                </fieldset>
                            </td>
                        </tr>
                    </table>
                    
                    <hr>
                    
                    <!-- Direct to Contacts Settings -->
                    <div id="direct-settings" style="<?php echo esc_attr( $connection_mode === 'direct' ? '' : 'display:none;' ); ?>">
                        <h2><?php esc_html_e( 'Direct to Contacts Settings', 'qowwa-forms-for-hubspot' ); ?></h2>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="hscf_access_token"><?php esc_html_e( 'Private App Access Token', 'qowwa-forms-for-hubspot' ); ?> *</label>
                                </th>
                                <td>
                                    <input type="password" 
                                           id="hscf_access_token" 
                                           name="hscf_access_token" 
                                           value="<?php echo esc_attr($access_token); ?>" 
                                           class="regular-text"
                                           autocomplete="off">
                                    
                                    <div class="hscf-help-box">
                                        <h4><?php esc_html_e( 'How to get your access token:', 'qowwa-forms-for-hubspot' ); ?></h4>
                                        <ol>
                                            <li><?php esc_html_e( 'Go to HubSpot → Settings → Integrations → Private Apps', 'qowwa-forms-for-hubspot' ); ?></li>
                                            <li><?php esc_html_e( 'Click "Create a private app"', 'qowwa-forms-for-hubspot' ); ?></li>
                                            <li><?php esc_html_e( 'Give it a name (e.g., "WordPress Forms")', 'qowwa-forms-for-hubspot' ); ?></li>
                                            <li><?php esc_html_e( 'Under "Scopes", enable: crm.objects.contacts.write', 'qowwa-forms-for-hubspot' ); ?></li>
                                            <li><?php esc_html_e( 'Click "Create app" and copy the access token', 'qowwa-forms-for-hubspot' ); ?></li>
                                            <li><?php esc_html_e( 'Paste the token here', 'qowwa-forms-for-hubspot' ); ?></li>
                                        </ol>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- Existing Form Settings -->
                    <div id="form-settings" style="<?php echo esc_attr( $connection_mode === 'form' ? '' : 'display:none;' ); ?>">
                        <h2><?php esc_html_e( 'Existing HubSpot Form Settings', 'qowwa-forms-for-hubspot' ); ?></h2>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="hscf_portal_id"><?php esc_html_e( 'Portal ID', 'qowwa-forms-for-hubspot' ); ?> *</label>
                                </th>
                                <td>
                                    <input type="text" 
                                           id="hscf_portal_id" 
                                           name="hscf_portal_id" 
                                           value="<?php echo esc_attr($portal_id); ?>" 
                                           class="regular-text">
                                    <p class="description">
                                        <?php esc_html_e( 'Find this in HubSpot → Settings → Account Setup → Account Defaults', 'qowwa-forms-for-hubspot' ); ?>
                                    </p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="hscf_default_form_guid"><?php esc_html_e( 'Default Form GUID', 'qowwa-forms-for-hubspot' ); ?></label>
                                </th>
                                <td>
                                    <input type="text" 
                                           id="hscf_default_form_guid" 
                                           name="hscf_default_form_guid" 
                                           value="<?php echo esc_attr($form_guid); ?>" 
                                           class="regular-text">
                                    <p class="description">
                                        <?php esc_html_e( 'Optional. You can also set this per form in the block settings.', 'qowwa-forms-for-hubspot' ); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                        
                        <div class="hscf-help-box">
                            <h4><?php esc_html_e( 'How to find your Form GUID:', 'qowwa-forms-for-hubspot' ); ?></h4>
                            <ol>
                                <li><?php esc_html_e( 'Go to HubSpot → Marketing → Forms', 'qowwa-forms-for-hubspot' ); ?></li>
                                <li><?php esc_html_e( 'Click on your form', 'qowwa-forms-for-hubspot' ); ?></li>
                                <li><?php esc_html_e( 'Look at the URL: hubspot.com/forms/[PORTAL-ID]/[FORM-GUID]', 'qowwa-forms-for-hubspot' ); ?></li>
                                <li><?php esc_html_e( 'Copy the FORM-GUID (the long string after the portal ID)', 'qowwa-forms-for-hubspot' ); ?></li>
                            </ol>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <?php submit_button( esc_html__( 'Save Changes', 'qowwa-forms-for-hubspot' ) ); ?>
                </form>
                
                <div class="hscf-test-connection">
                    <button type="button" id="hscf-test-connection" class="button button-secondary">
                        <?php esc_html_e( 'Test Connection', 'qowwa-forms-for-hubspot' ); ?>
                    </button>
                    <span id="hscf-connection-status"></span>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Tab navigation.
     *
     * @param string $current Current tab.
     */
    private function render_tabs($current) {
        $tabs = array(
            'general' => __( 'Connection', 'qowwa-forms-for-hubspot' ),
            'spam' => __( 'Spam protection', 'qowwa-forms-for-hubspot' ),
            'log' => __( 'Spam log', 'qowwa-forms-for-hubspot' ),
        );
        echo '<nav class="nav-tab-wrapper hscf-tabs">';
        foreach ($tabs as $key => $label) {
            $url = add_query_arg(array('page' => 'qowwa-forms-for-hubspot', 'tab' => $key), admin_url('options-general.php'));
            printf(
                '<a href="%s" class="nav-tab%s"%s>%s</a>',
                esc_url($url),
                $current === $key ? ' nav-tab-active' : '',
                $current === $key ? ' aria-current="page"' : '',
                esc_html($label)
            );
        }
        echo '</nav>';
    }

    /**
     * Spam protection settings.
     */
    private function render_spam_tab() {
        $proxy = get_option('hscf_trusted_proxy_header', 'none');
        $send_ip = get_option('hscf_send_ip', '1');
        $captcha = HSCF_Captcha::chosen_provider();
        $has_secret = '' !== HSCF_Captcha::secret_key();
        if ('none' !== $captcha && 'none' === HSCF_Captcha::provider()) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The CAPTCHA is not active yet: enter both the site key and the secret key.', 'qowwa-forms-for-hubspot' ) . '</p></div>';
        }
        ?>
        <p><?php esc_html_e( 'These protections are always on and need no set-up: a hidden trap field, a minimum time before a form can be sent, a check for links in name fields, and limits on how often one visitor or email address can submit. Submissions caught by them get the normal success message, so spammers learn nothing, and nothing is sent to HubSpot.', 'qowwa-forms-for-hubspot' ); ?></p>
        <form method="post" action="options.php">
            <?php settings_fields('hscf_spam_settings'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">
                        <label for="hscf_trusted_proxy_header"><?php esc_html_e( 'Trusted proxy header', 'qowwa-forms-for-hubspot' ); ?></label>
                    </th>
                    <td>
                        <select id="hscf_trusted_proxy_header" name="hscf_trusted_proxy_header">
                            <option value="none" <?php selected($proxy, 'none'); ?>><?php esc_html_e( 'None (use the connecting IP address)', 'qowwa-forms-for-hubspot' ); ?></option>
                            <option value="cf" <?php selected($proxy, 'cf'); ?>>CF-Connecting-IP (Cloudflare)</option>
                            <option value="xff" <?php selected($proxy, 'xff'); ?>><?php esc_html_e( 'X-Forwarded-For (first address)', 'qowwa-forms-for-hubspot' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( 'If your site is behind Cloudflare, a load balancer or another reverse proxy, choose the header it uses to pass on the visitor\'s IP address. Otherwise every visitor seems to share the proxy\'s address, and rate limits would affect them all together. Only choose a header your proxy always sets: visitors could fake it otherwise.', 'qowwa-forms-for-hubspot' ); ?></p>
                        <p class="description">
                            <?php
                            /* translators: %s: IP address */
                            printf( esc_html__( 'Your IP address as the plugin currently sees it: %s', 'qowwa-forms-for-hubspot' ), '<code>' . esc_html( HSCF_Spam_Guard::client_ip() ? HSCF_Spam_Guard::client_ip() : '—' ) . '</code>' );
                            ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Visitor IP', 'qowwa-forms-for-hubspot' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="hscf_send_ip" value="1" <?php checked($send_ip, '1'); ?>>
                            <?php esc_html_e( 'Send the visitor\'s IP address to HubSpot', 'qowwa-forms-for-hubspot' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( '"Existing HubSpot Forms" mode only. Lets HubSpot record where a submission came from instead of seeing every one as coming from your web server. Mention it in your privacy policy (suggested text is under Settings → Privacy).', 'qowwa-forms-for-hubspot' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'Sales pitches', 'qowwa-forms-for-hubspot' ); ?></h2>
            <p><?php esc_html_e( 'Submissions that match a rule below get the normal success message and are listed in the spam log, but are not sent to HubSpot.', 'qowwa-forms-for-hubspot' ); ?></p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="hscf_blocked_domains"><?php esc_html_e( 'Blocked email domains', 'qowwa-forms-for-hubspot' ); ?></label></th>
                    <td>
                        <textarea id="hscf_blocked_domains" name="hscf_blocked_domains" rows="5" class="large-text code" spellcheck="false"><?php echo esc_textarea(get_option('hscf_blocked_domains', '')); ?></textarea>
                        <p class="description"><?php esc_html_e( 'One per line, for example example.com. Subdomains are blocked too. Well-known throwaway-mailbox services are always blocked.', 'qowwa-forms-for-hubspot' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="hscf_blocked_phrases"><?php esc_html_e( 'Blocked phrases', 'qowwa-forms-for-hubspot' ); ?></label></th>
                    <td>
                        <textarea id="hscf_blocked_phrases" name="hscf_blocked_phrases" rows="5" class="large-text"><?php echo esc_textarea(get_option('hscf_blocked_phrases', '')); ?></textarea>
                        <p class="description"><?php esc_html_e( 'One per line. Searched for in the message, company and name fields. Capital letters don\'t matter, and only whole words match. Choose phrases a real customer would not write, such as "guest post" or "first page of Google".', 'qowwa-forms-for-hubspot' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Screen-out rule', 'qowwa-forms-for-hubspot' ); ?></th>
                    <td>
                        <p>
                            <label for="hscf_screen_field"><?php esc_html_e( 'Field name', 'qowwa-forms-for-hubspot' ); ?></label><br>
                            <input type="text" id="hscf_screen_field" name="hscf_screen_field" value="<?php echo esc_attr(get_option('hscf_screen_field', '')); ?>" class="regular-text" spellcheck="false">
                        </p>
                        <p>
                            <label for="hscf_screen_value"><?php esc_html_e( 'Answer that screens the visitor out', 'qowwa-forms-for-hubspot' ); ?></label><br>
                            <input type="text" id="hscf_screen_value" name="hscf_screen_value" value="<?php echo esc_attr(get_option('hscf_screen_value', '')); ?>" class="regular-text">
                        </p>
                        <p>
                            <label for="hscf_screen_email"><?php esc_html_e( 'Email these submissions to (optional)', 'qowwa-forms-for-hubspot' ); ?></label><br>
                            <input type="email" id="hscf_screen_email" name="hscf_screen_email" value="<?php echo esc_attr(get_option('hscf_screen_email', '')); ?>" class="regular-text">
                        </p>
                        <p class="description"><?php esc_html_e( 'Add a dropdown or radio field to your form, such as "What is this about?", with an answer like "I want to offer you a service". Enter that field\'s name and that answer here. If the option is written as value=Label, enter the value. Without an email address, the contents of these submissions are not kept.', 'qowwa-forms-for-hubspot' ); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'CAPTCHA (optional)', 'qowwa-forms-for-hubspot' ); ?></h2>
            <p><?php esc_html_e( 'Off by default. Turn it on only if spam still gets through. It loads a script from Cloudflare or Google on pages with a form, and visitors without JavaScript can no longer send the form. If the service cannot be reached, submissions are refused with an error message.', 'qowwa-forms-for-hubspot' ); ?></p>
            <p><strong><?php esc_html_e( 'After changing these settings, clear your page cache. Cached pages have no CAPTCHA, so forms on them would be refused.', 'qowwa-forms-for-hubspot' ); ?></strong></p>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="hscf_captcha_provider"><?php esc_html_e( 'Provider', 'qowwa-forms-for-hubspot' ); ?></label></th>
                    <td>
                        <select id="hscf_captcha_provider" name="hscf_captcha_provider">
                            <option value="none" <?php selected($captcha, 'none'); ?>><?php esc_html_e( 'None', 'qowwa-forms-for-hubspot' ); ?></option>
                            <option value="turnstile" <?php selected($captcha, 'turnstile'); ?>>Cloudflare Turnstile</option>
                            <option value="recaptcha3" <?php selected($captcha, 'recaptcha3'); ?>>Google reCAPTCHA v3</option>
                        </select>
                        <p class="description"><?php esc_html_e( 'Each provider has its own pair of keys. If you switch provider, enter both new keys.', 'qowwa-forms-for-hubspot' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="hscf_captcha_site_key"><?php esc_html_e( 'Site key', 'qowwa-forms-for-hubspot' ); ?></label></th>
                    <td><input type="text" id="hscf_captcha_site_key" name="hscf_captcha_site_key" value="<?php echo esc_attr(HSCF_Captcha::site_key()); ?>" class="regular-text" autocomplete="off" spellcheck="false"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="hscf_captcha_secret"><?php esc_html_e( 'Secret key', 'qowwa-forms-for-hubspot' ); ?></label></th>
                    <td>
                        <input type="password" id="hscf_captcha_secret" name="hscf_captcha_secret" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr($has_secret ? '••••••••••••' : ''); ?>">
                        <?php if ($has_secret) : ?>
                            <p class="description"><?php esc_html_e( 'A secret key is saved. Leave this empty to keep it.', 'qowwa-forms-for-hubspot' ); ?></p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="hscf_recaptcha_min_score"><?php esc_html_e( 'Minimum score', 'qowwa-forms-for-hubspot' ); ?></label></th>
                    <td>
                        <input type="number" id="hscf_recaptcha_min_score" name="hscf_recaptcha_min_score" value="<?php echo esc_attr((string) HSCF_Captcha::min_score()); ?>" min="0" max="1" step="0.05" class="small-text">
                        <p class="description"><?php esc_html_e( 'reCAPTCHA v3 only. 0 is very likely a bot, 1 very likely a person. Submissions below this score are refused. Google suggests starting with 0.5.', 'qowwa-forms-for-hubspot' ); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button( esc_html__( 'Save Changes', 'qowwa-forms-for-hubspot' ) ); ?>
        </form>
        <?php
    }

    /**
     * Spam log: counts per reason and recent entries.
     */
    private function render_log_tab() {
        $log = array_reverse(HSCF_Spam_Guard::get_log());
        $week = HSCF_Spam_Guard::counts(7);
        $month = HSCF_Spam_Guard::counts(30);
        $reasons = array_keys($month);
        if (isset($_GET['cleared'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
            echo '<div class="notice notice-success inline"><p>' . esc_html__( 'The spam log was cleared.', 'qowwa-forms-for-hubspot' ) . '</p></div>';
        }
        ?>
        <p><?php esc_html_e( 'Submissions the plugin rejected, kept for 30 days (at most 200). Only the email domain and a shortened, one-way hash of the IP address are stored.', 'qowwa-forms-for-hubspot' ); ?></p>

        <h2><?php esc_html_e( 'Rejections by reason', 'qowwa-forms-for-hubspot' ); ?></h2>
        <?php if (empty($reasons)) : ?>
            <p><?php esc_html_e( 'Nothing rejected in the last 30 days.', 'qowwa-forms-for-hubspot' ); ?></p>
        <?php else : ?>
            <table class="widefat striped hscf-log-counts">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e( 'Reason', 'qowwa-forms-for-hubspot' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Last 7 days', 'qowwa-forms-for-hubspot' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Last 30 days', 'qowwa-forms-for-hubspot' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reasons as $reason) : ?>
                        <tr>
                            <td><?php echo esc_html(HSCF_Spam_Guard::reason_label($reason)); ?> <code><?php echo esc_html($reason); ?></code></td>
                            <td><?php echo esc_html(number_format_i18n(isset($week[$reason]) ? $week[$reason] : 0)); ?></td>
                            <td><?php echo esc_html(number_format_i18n($month[$reason])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2><?php esc_html_e( 'Recent rejections', 'qowwa-forms-for-hubspot' ); ?></h2>
        <?php if (empty($log)) : ?>
            <p><?php esc_html_e( 'The log is empty.', 'qowwa-forms-for-hubspot' ); ?></p>
        <?php else : ?>
            <table class="widefat striped hscf-log">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e( 'Time', 'qowwa-forms-for-hubspot' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Form', 'qowwa-forms-for-hubspot' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Reason', 'qowwa-forms-for-hubspot' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Email domain', 'qowwa-forms-for-hubspot' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'IP (hash)', 'qowwa-forms-for-hubspot' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($log as $entry) : ?>
                        <tr>
                            <td><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), isset($entry['t']) ? (int) $entry['t'] : 0)); ?></td>
                            <td><?php echo esc_html(!empty($entry['form']) ? $entry['form'] : '—'); ?></td>
                            <td><?php echo esc_html(HSCF_Spam_Guard::reason_label(isset($entry['reason']) ? $entry['reason'] : '')); ?></td>
                            <td><?php echo esc_html(!empty($entry['domain']) ? $entry['domain'] : '—'); ?></td>
                            <td><code><?php echo esc_html(!empty($entry['ip']) ? $entry['ip'] : '—'); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hscf-clear-log">
                <input type="hidden" name="action" value="hscf_clear_log">
                <?php wp_nonce_field('hscf_clear_log'); ?>
                <?php submit_button( esc_html__( 'Clear log', 'qowwa-forms-for-hubspot' ), 'secondary', 'submit', false ); ?>
            </form>
        <?php endif; ?>
        <?php
    }

    /**
     * AJAX: Test HubSpot connection
     */
    public function ajax_test_connection() {
        check_ajax_referer('hscf_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied', 'qowwa-forms-for-hubspot')));
        }
        
        $connection_mode = get_option('hscf_connection_mode', 'direct');
        
        if ($connection_mode === 'direct') {
            $token = self::get_access_token();
            
            if (empty($token)) {
                wp_send_json_error(array('message' => __('Access token is required', 'qowwa-forms-for-hubspot')));
            }
            
            $api = new HSCF_HubSpot_API();
            $result = $api->test_connection($token);
            
            if ($result['success']) {
                wp_send_json_success(array(
                    'message' => __('Connection successful!', 'qowwa-forms-for-hubspot'),
                    'portal_id' => $result['portal_id']
                ));
            } else {
                wp_send_json_error(array('message' => $result['message']));
            }
        } else {
            $portal_id = get_option('hscf_portal_id', '');
            
            if (empty($portal_id)) {
                wp_send_json_error(array('message' => __('Portal ID is required', 'qowwa-forms-for-hubspot')));
            }
            
            wp_send_json_success(array(
                'message' => __('Settings saved. Portal ID: ', 'qowwa-forms-for-hubspot') . $portal_id
            ));
        }
    }
}
