<?php
/**
 * Gutenberg Block Handler
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class HSCF_Block {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // The plugin creates this object inside its own `init` callback. A callback added to
        // the action that is currently running (same priority) is never called, so register
        // straight away in that case — otherwise the block renders as nothing.
        if (did_action('init') || doing_action('init')) {
            $this->register_block();
        } else {
            add_action('init', array($this, 'register_block'));
        }
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
    }
    
    /**
     * Block type registration args.
     *
     * @return array<string,mixed>
     */
    private function get_block_type_args() {
        return array(
            'editor_script' => 'hscf-block-editor',
            'style' => 'hscf-block-style',
            'render_callback' => array($this, 'render_block'),
            'attributes' => array(
                'formId' => array(
                    'type' => 'string',
                    'default' => '',
                ),
                'primaryColor' => array(
                    'type' => 'string',
                    'default' => '#0066cc',
                ),
                'buttonColor' => array(
                    'type' => 'string',
                    'default' => '#0066cc',
                ),
                'successColor' => array(
                    'type' => 'string',
                    'default' => '#28a745',
                ),
                'errorColor' => array(
                    'type' => 'string',
                    'default' => '#dc3545',
                ),
                'fields' => array(
                    'type' => 'array',
                    'default' => array(
                        array('name' => 'firstname', 'label' => 'First Name', 'type' => 'text', 'required' => true),
                        array('name' => 'lastname', 'label' => 'Last Name', 'type' => 'text', 'required' => true),
                        array('name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true),
                        array('name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => false),
                    ),
                ),
                'buttonText' => array(
                    'type' => 'string',
                    'default' => 'Submit',
                ),
                'successMessage' => array(
                    'type' => 'string',
                    'default' => 'Thank you! Your form has been submitted successfully.',
                ),
                'redirectUrl' => array(
                    'type' => 'string',
                    'default' => '',
                ),
                'formName' => array(
                    'type' => 'string',
                    'default' => '',
                ),
            ),
        );
    }

    /**
     * Register the block.
     */
    public function register_block() {
        $args = $this->get_block_type_args();
        register_block_type('qowwa-forms-for-hubspot/form', $args);
    }
    
    /**
     * Enqueue editor assets
     */
    public function enqueue_editor_assets() {
        wp_enqueue_script(
            'hscf-block-editor',
            HSCF_PLUGIN_URL . 'build/index.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render'),
            HSCF_VERSION,
            true
        );
        
        // Editor styles are optional - only enqueue if file exists
        $editor_css_path = HSCF_PLUGIN_DIR . 'assets/css/editor.css';
        if (file_exists($editor_css_path)) {
            wp_enqueue_style(
                'hscf-block-editor-style',
                HSCF_PLUGIN_URL . 'assets/css/editor.css',
                array('wp-edit-blocks'),
                HSCF_VERSION
            );
        }
    }
    
    /**
     * Render block on frontend
     */
    public function render_block($attributes) {
        $a = wp_parse_args($attributes, array(
            'formId' => '',
            'formName' => '',
            'fields' => array(),
            'buttonText' => '',
            'successMessage' => '',
            'redirectUrl' => '',
            'primaryColor' => '',
            'buttonColor' => '',
            'successColor' => '',
            'errorColor' => '',
        ));
        return HSCF_Renderer::render(array(
            'form_id' => $a['formId'],
            'form_name' => $a['formName'],
            'fields' => $a['fields'],
            'button_text' => $a['buttonText'],
            'success_message' => $a['successMessage'],
            'redirect_url' => $a['redirectUrl'],
            'colors' => array(
                'primary' => $a['primaryColor'],
                'button' => $a['buttonColor'],
                'success' => $a['successColor'],
                'error' => $a['errorColor'],
            ),
        ));
    }
}
