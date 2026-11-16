<?php
/**
 * Shortcode handler for Qowwa Forms for HubSpot
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class HSCF_Shortcode {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_shortcode('hscf_form', array($this, 'render_form'));
    }
    
    /**
     * Render form via shortcode
     *
     * Usage: [hscf_form]
     * With custom settings: [hscf_form form_id="xxx" button_text="Send" redirect_url="/thank-you/"]
     *
     * fields: comma-separated "name:Label:type:required[:options[:help]]".
     *   type     text | email | tel | url | number | textarea | select | radio
     *   options  for select/radio, separated by "|" (use value=Label for a different value)
     * e.g. fields="firstname:First name:text:yes,email:Work email:email:yes,service:What do you need?:select:yes:Website|Online store|Not sure yet"
     *
     * @param array $atts Shortcode attributes.
     */
    public function render_form($atts) {
        $atts = shortcode_atts(array(
            'form_id' => '',
            'form_name' => '',
            'button_text' => 'Submit',
            'success_message' => 'Thank you! Your form has been submitted successfully.',
            'redirect_url' => '',
            'primary_color' => '',
            'button_color' => '',
            'success_color' => '',
            'error_color' => '',
            'fields' => 'firstname:First Name:text:yes,lastname:Last Name:text:yes,email:Email:email:yes,message:Message:textarea:no'
        ), $atts, 'hscf_form');

        return HSCF_Renderer::render(array(
            'form_id' => $atts['form_id'],
            'form_name' => $atts['form_name'],
            'fields' => $this->parse_fields($atts['fields']),
            'button_text' => $atts['button_text'],
            'success_message' => $atts['success_message'],
            'redirect_url' => $atts['redirect_url'],
            'colors' => array(
                'primary' => $atts['primary_color'],
                'button' => $atts['button_color'],
                'success' => $atts['success_color'],
                'error' => $atts['error_color'],
            ),
        ));
    }

    /**
     * Parse fields string into array
     * Format: name:label:type:required[:options[:help]],…
     */
    private function parse_fields($fields_string) {
        $fields = array();

        foreach (explode(',', $fields_string) as $item) {
            $parts = explode(':', trim($item));
            if (count($parts) >= 4) {
                $fields[] = array(
                    'name' => $parts[0],
                    'label' => $parts[1],
                    'type' => $parts[2],
                    'required' => in_array($parts[3], array('yes', 'true', '1'), true),
                    'options' => isset($parts[4]) ? $parts[4] : '',
                    'help' => isset($parts[5]) ? $parts[5] : '',
                );
            }
        }

        // Default fields if none provided or parsing failed
        if (empty($fields)) {
            $fields = array(
                array('name' => 'firstname', 'label' => 'First Name', 'type' => 'text', 'required' => true),
                array('name' => 'lastname', 'label' => 'Last Name', 'type' => 'text', 'required' => true),
                array('name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true),
                array('name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => false),
            );
        }

        return $fields;
    }
}
