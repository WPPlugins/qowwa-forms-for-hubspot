<?php
/**
 * HubSpot API Handler
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class HSCF_HubSpot_API {
    
    private $api_base = 'https://api.hubapi.com';

    /** Unauthenticated form submissions live on their own host: api.hubapi.com answers 404 there. */
    private $forms_base = 'https://api.hsforms.com';
    
    /**
     * Test connection to HubSpot
     */
    public function test_connection($access_token) {
        $response = wp_remote_get(
            $this->api_base . '/account-info/v3/details',
            array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $access_token,
                    'Content-Type' => 'application/json'
                ),
                'timeout' => 15
            )
        );
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($status_code === 200 && isset($body['portalId'])) {
            return array(
                'success' => true,
                'portal_id' => $body['portalId']
            );
        }
        
        return array(
            'success' => false,
            'message' => isset($body['message']) ? $body['message'] : __('Invalid credentials', 'qowwa-forms-for-hubspot')
        );
    }
    
    /**
     * Create or update contact
     */
    public function create_or_update_contact($access_token, $properties) {
        $email = isset($properties['email']) ? $properties['email'] : '';
        
        if (empty($email)) {
            return array(
                'success' => false,
                'message' => __('Email is required', 'qowwa-forms-for-hubspot')
            );
        }
        
        // Format properties for HubSpot
        $formatted_properties = array();
        foreach ($properties as $key => $value) {
            $formatted_properties[] = array(
                'property' => $key,
                'value' => $value
            );
        }
        
        $response = wp_remote_post(
            $this->api_base . '/contacts/v1/contact/createOrUpdate/email/' . urlencode($email),
            array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $access_token,
                    'Content-Type' => 'application/json'
                ),
                'body' => json_encode(array('properties' => $formatted_properties)),
                'timeout' => 15
            )
        );
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($status_code === 200 || $status_code === 201) {
            return array(
                'success' => true,
                'contact_id' => isset($body['vid']) ? $body['vid'] : null
            );
        }
        
        return array(
            'success' => false,
            'message' => isset($body['message']) ? $body['message'] : __('Failed to create contact', 'qowwa-forms-for-hubspot')
        );
    }
    
    /**
     * Submit to existing HubSpot form
     */
    public function submit_to_form($portal_id, $form_guid, $fields, $context = null) {
        $endpoint = sprintf(
            '%s/submissions/v3/integration/submit/%s/%s',
            $this->forms_base,
            $portal_id,
            $form_guid
        );
        
        // Format fields for HubSpot form submission
        $formatted_fields = array();
        foreach ($fields as $name => $value) {
            $formatted_fields[] = array(
                'name' => $name,
                'value' => $value
            );
        }
        
        // Context (since 1.1.0 passed in by the form handler: the visitor's page, its title and
        // the hubspotutk cookie). Older callers get the previous behaviour.
        if (null === $context) {
            $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
            $context = array(
                'pageUri' => esc_url_raw( home_url( $request_uri ) ),
                'pageName' => get_the_title()
            );
        }
        $data = array(
            'fields' => $formatted_fields,
        );
        if (!empty($context)) {
            $data['context'] = $context;
        }
        
        $response = wp_remote_post(
            $endpoint,
            array(
                'headers' => array(
                    'Content-Type' => 'application/json'
                ),
                'body' => json_encode($data),
                'timeout' => 15
            )
        );
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($status_code === 200 || $status_code === 201 || $status_code === 302) {
            return array(
                'success' => true
            );
        }
        
        return array(
            'success' => false,
            'message' => isset($body['message']) ? $body['message'] : __('Form submission failed', 'qowwa-forms-for-hubspot')
        );
    }
    
    /**
     * Get contact properties (for field mapping UI)
     */
    public function get_contact_properties($access_token) {
        $response = wp_remote_get(
            $this->api_base . '/properties/v1/contacts/properties',
            array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $access_token,
                    'Content-Type' => 'application/json'
                ),
                'timeout' => 15
            )
        );
        
        if (is_wp_error($response)) {
            return array();
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($status_code === 200 && is_array($body)) {
            return $body;
        }
        
        return array();
    }
}
