<?php
/**
 * Form Submission Handler
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class HSCF_Form_Handler {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('wp_ajax_hscf_submit_form', array($this, 'handle_submission'));
        add_action('wp_ajax_nopriv_hscf_submit_form', array($this, 'handle_submission'));
    }
    
    /**
     * Handle form submission
     */
    public function handle_submission() {
        // Verify nonce
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'hscf_form_nonce' ) ) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'qowwa-forms-for-hubspot')
            ));
        }
        
        // Get form data
        $form_data = isset( $_POST['form_data'] ) && is_array( $_POST['form_data'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['form_data'] ) ) : array();
        $form_id = isset( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '';
        
        if (empty($form_data)) {
            wp_send_json_error(array(
                'message' => __('No form data received', 'qowwa-forms-for-hubspot')
            ));
        }
        
        // Honeypot check
        if (!empty($form_data['website'])) {
            wp_send_json_error(array(
                'message' => __('Spam detected', 'qowwa-forms-for-hubspot')
            ));
        }
        
        // Remove honeypot field
        unset($form_data['website']);
        
        // Validate required fields
        $validation_result = $this->validate_fields($form_data);
        if (!$validation_result['valid']) {
            wp_send_json_error(array(
                'message' => $validation_result['message']
            ));
        }
        
        // Sanitize all fields
        $sanitized_data = $this->sanitize_fields($form_data);
        
        // Get connection mode
        $connection_mode = get_option('hscf_connection_mode', 'direct');
        
        $api = new HSCF_HubSpot_API();
        
        if ($connection_mode === 'direct') {
            // Direct to Contacts mode
            $access_token = HSCF_Settings::get_access_token();
            
            if (empty($access_token)) {
                wp_send_json_error(array(
                    'message' => __('HubSpot not configured. Please contact the site administrator.', 'qowwa-forms-for-hubspot')
                ));
            }
            
            $result = $api->create_or_update_contact($access_token, $sanitized_data);
            
        } else {
            // Existing Form mode
            $portal_id = get_option('hscf_portal_id', '');
            $form_guid = get_option('hscf_default_form_guid', '');
            
            // Check if form has its own GUID
            if (!empty($form_id)) {
                $form_guid = $form_id;
            }
            
            if (empty($portal_id) || empty($form_guid)) {
                wp_send_json_error(array(
                    'message' => __('HubSpot form not configured. Please contact the site administrator.', 'qowwa-forms-for-hubspot')
                ));
            }
            
            $result = $api->submit_to_form($portal_id, $form_guid, $sanitized_data);
        }
        
        if ($result['success']) {
            wp_send_json_success(array(
                'message' => __('Thank you! Your form has been submitted successfully.', 'qowwa-forms-for-hubspot')
            ));
        } else {
            wp_send_json_error(array(
                'message' => $result['message']
            ));
        }
    }
    
    /**
     * Validate form fields
     */
    private function validate_fields($data) {
        // Check for required email field
        if (empty($data['email'])) {
            return array(
                'valid' => false,
                'message' => __('Email is required', 'qowwa-forms-for-hubspot')
            );
        }
        
        // Validate email format
        if (!is_email($data['email'])) {
            return array(
                'valid' => false,
                'message' => __('Please enter a valid email address', 'qowwa-forms-for-hubspot')
            );
        }
        
        return array('valid' => true);
    }
    
    /**
     * Sanitize form fields
     */
    private function sanitize_fields($data) {
        $sanitized = array();
        
        foreach ($data as $key => $value) {
            $key = sanitize_key($key);
            
            if ($key === 'email') {
                $sanitized[$key] = sanitize_email($value);
            } else if ($key === 'message' || $key === 'notes') {
                $sanitized[$key] = sanitize_textarea_field($value);
            } else {
                $sanitized[$key] = sanitize_text_field($value);
            }
        }
        
        return $sanitized;
    }
}
