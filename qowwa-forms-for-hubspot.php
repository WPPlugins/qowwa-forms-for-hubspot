<?php
/**
 * Plugin Name: Qowwa Forms for HubSpot
 * Description: Embed and customize HubSpot CRM forms with full styling control. Works with HubSpot free tier.
 * Version: 1.2.0
 * Author: Qowwa Business Solutions
 * Author URI: https://qowwa.net/
 * Author Email: info@qowwa.net
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: qowwa-forms-for-hubspot
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('HSCF_VERSION', '1.2.0');
define('HSCF_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('HSCF_PLUGIN_URL', plugin_dir_url(__FILE__));
define('HSCF_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin bootstrap (singleton).
 */
class HSCF_Plugin {

    /**
     * Instance of this class
     */
    private static $instance = null;

    /**
     * Get instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Load required files
     */
    private function load_dependencies() {
        require_once HSCF_PLUGIN_DIR . 'includes/class-spam-guard.php';
        require_once HSCF_PLUGIN_DIR . 'includes/class-captcha.php';
        require_once HSCF_PLUGIN_DIR . 'includes/class-renderer.php';
        require_once HSCF_PLUGIN_DIR . 'includes/class-settings.php';
        require_once HSCF_PLUGIN_DIR . 'includes/class-hubspot-api.php';
        require_once HSCF_PLUGIN_DIR . 'includes/class-form-handler.php';
        require_once HSCF_PLUGIN_DIR . 'includes/class-block.php';
        require_once HSCF_PLUGIN_DIR . 'includes/class-shortcode.php';
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('init', array($this, 'init'));

        // Elementor integration
        add_action('elementor/widgets/register', array($this, 'register_elementor_widgets'));

        // Activation/Deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }

    /**
     * Initialize plugin components
     */
    public function init() {
        // Activation hooks don't run on updates, so check the stored version here.
        $this->maybe_upgrade();

        // Front-end assets are registered once and enqueued by whichever renderer prints a form.
        HSCF_Renderer::register_assets();

        // Initialize settings
        HSCF_Settings::get_instance();

        // Initialize block
        HSCF_Block::get_instance();

        // Initialize form handler
        HSCF_Form_Handler::get_instance();

        // Initialize shortcode
        HSCF_Shortcode::get_instance();
    }

    /**
     * Plugin activation
     */
    public function activate() {
        // Set default options
        if (!get_option('hscf_connection_mode')) {
            add_option('hscf_connection_mode', 'direct');
        }

        $this->maybe_upgrade();

        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * One-time set-up after installing or updating (since 1.2.0): per-site secret,
     * spam-trap field name and the upgrade time used for the time-token grace period.
     */
    public function maybe_upgrade() {
        if (get_option('hscf_db_version') === HSCF_VERSION) {
            return;
        }
        HSCF_Spam_Guard::install();
        update_option('hscf_db_version', HSCF_VERSION);
    }

    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Register Elementor widgets
     */
    public function register_elementor_widgets($widgets_manager) {
        // Load the widget file if it hasn't been loaded yet
        if (!class_exists('HSCF_Elementor_Widget')) {
            require_once HSCF_PLUGIN_DIR . 'includes/class-elementor-widget.php';
        }

        if (class_exists('HSCF_Elementor_Widget')) {
            $widgets_manager->register(new HSCF_Elementor_Widget());
        }
    }
}

/**
 * Initialize the plugin
 */
function hscf_init() {
    return HSCF_Plugin::get_instance();
}

// Start the plugin
hscf_init();
