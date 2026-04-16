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
    }
    
    /**
     * Sanitize and encrypt access token
     */
    public function sanitize_access_token($token) {
        $token = sanitize_text_field($token);
        if (!empty($token)) {
            // Basic encryption using base64
            return base64_encode($token);
        }
        return '';
    }
    
    /**
     * Get decrypted access token
     */
    public static function get_access_token() {
        $encrypted = get_option('hscf_access_token', '');
        if (!empty($encrypted)) {
            return base64_decode($encrypted);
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
        
        $connection_mode = get_option('hscf_connection_mode', 'direct');
        $access_token = self::get_access_token();
        $portal_id = get_option('hscf_portal_id', '');
        $form_guid = get_option('hscf_default_form_guid', '');
        
        ?>
        <div class="wrap hscf-settings-wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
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
