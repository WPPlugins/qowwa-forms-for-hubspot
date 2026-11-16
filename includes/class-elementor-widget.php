<?php
/**
 * Elementor Widget for HubSpot Forms
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class HSCF_Elementor_Widget extends \Elementor\Widget_Base {
    
    /**
     * Get widget name
     */
    public function get_name() {
        return 'hscf_hubspot_form';
    }
    
    /**
     * Get widget title
     */
    public function get_title() {
        return __('Qowwa HubSpot Form', 'qowwa-forms-for-hubspot');
    }
    
    /**
     * Get widget icon
     */
    public function get_icon() {
        return 'eicon-form-horizontal';
    }
    
    /**
     * Get widget categories
     */
    public function get_categories() {
        return ['general'];
    }
    
    /**
     * Register widget controls
     */
    protected function register_controls() {
        
        // Form Settings Section
        $this->start_controls_section(
            'form_settings_section',
            [
                'label' => __('Form Settings', 'qowwa-forms-for-hubspot'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );
        
        $this->add_control(
            'form_id',
            [
                'label' => __('Form GUID (Optional)', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::TEXT,
                'description' => __('Leave empty to use default from plugin settings', 'qowwa-forms-for-hubspot'),
                'default' => '',
            ]
        );
        
        $this->add_control(
            'button_text',
            [
                'label' => __('Button Text', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::TEXT,
                'default' => 'Submit',
            ]
        );
        
        $this->add_control(
            'redirect_url',
            [
                'label' => __('Redirect after success (optional)', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::TEXT,
                'placeholder' => '/thank-you/',
                'description' => __('A page on this site, e.g. /thank-you/ — useful for conversion tracking.', 'qowwa-forms-for-hubspot'),
            ]
        );

        $this->add_control(
            'success_message',
            [
                'label' => __('Success Message', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::TEXTAREA,
                'default' => 'Thank you! Your form has been submitted successfully.',
            ]
        );
        
        $this->end_controls_section();
        
        // Form Fields Section
        $this->start_controls_section(
            'form_fields_section',
            [
                'label' => __('Form Fields', 'qowwa-forms-for-hubspot'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );
        
        $repeater = new \Elementor\Repeater();
        
        $repeater->add_control(
            'field_name',
            [
                'label' => __('Field Name', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::TEXT,
                'default' => 'firstname',
                'description' => __('HubSpot property name (e.g., firstname, email)', 'qowwa-forms-for-hubspot'),
            ]
        );
        
        $repeater->add_control(
            'field_label',
            [
                'label' => __('Field Label', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::TEXT,
                'default' => 'First Name',
            ]
        );
        
        $repeater->add_control(
            'field_type',
            [
                'label' => __('Field Type', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 'text',
                'options' => [
                    'text' => __('Text', 'qowwa-forms-for-hubspot'),
                    'email' => __('Email', 'qowwa-forms-for-hubspot'),
                    'tel' => __('Phone', 'qowwa-forms-for-hubspot'),
                    'url' => __('URL', 'qowwa-forms-for-hubspot'),
                    'textarea' => __('Textarea', 'qowwa-forms-for-hubspot'),
                    'select' => __('Dropdown', 'qowwa-forms-for-hubspot'),
                    'radio' => __('Radio buttons', 'qowwa-forms-for-hubspot'),
                ],
            ]
        );
        
        $repeater->add_control(
            'field_options',
            [
                'label' => __('Options', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::TEXTAREA,
                'description' => __('Dropdown / radio only. One per line; use value=Label to send a different internal value.', 'qowwa-forms-for-hubspot'),
                'condition' => ['field_type' => ['select', 'radio']],
            ]
        );

        $repeater->add_control(
            'field_help',
            [
                'label' => __('Help text', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::TEXT,
            ]
        );

        $repeater->add_control(
            'field_required',
            [
                'label' => __('Required', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => __('Yes', 'qowwa-forms-for-hubspot'),
                'label_off' => __('No', 'qowwa-forms-for-hubspot'),
                'return_value' => 'yes',
                'default' => 'yes',
            ]
        );
        
        $this->add_control(
            'fields',
            [
                'label' => __('Form Fields', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::REPEATER,
                'fields' => $repeater->get_controls(),
                'default' => [
                    [
                        'field_name' => 'firstname',
                        'field_label' => 'First Name',
                        'field_type' => 'text',
                        'field_required' => 'yes',
                    ],
                    [
                        'field_name' => 'lastname',
                        'field_label' => 'Last Name',
                        'field_type' => 'text',
                        'field_required' => 'yes',
                    ],
                    [
                        'field_name' => 'email',
                        'field_label' => 'Email',
                        'field_type' => 'email',
                        'field_required' => 'yes',
                    ],
                    [
                        'field_name' => 'message',
                        'field_label' => 'Message',
                        'field_type' => 'textarea',
                        'field_required' => 'no',
                    ],
                ],
                'title_field' => '{{{ field_label }}}',
            ]
        );
        
        $this->end_controls_section();
        
        // Style Section - Colors
        $this->start_controls_section(
            'style_colors_section',
            [
                'label' => __('Colors', 'qowwa-forms-for-hubspot'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );
        
        $this->add_control(
            'primary_color',
            [
                'label' => __('Primary Color', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#0066cc',
                'description' => __('Label and focus colors', 'qowwa-forms-for-hubspot'),
            ]
        );
        
        $this->add_control(
            'button_color',
            [
                'label' => __('Button Color', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#0066cc',
            ]
        );
        
        $this->add_control(
            'success_color',
            [
                'label' => __('Success Color', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#28a745',
            ]
        );
        
        $this->add_control(
            'error_color',
            [
                'label' => __('Error Color', 'qowwa-forms-for-hubspot'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#dc3545',
            ]
        );
        
        $this->end_controls_section();
    }
    
    /**
     * Render widget output on the frontend
     */
    protected function render() {
        $settings = $this->get_settings_for_display();
        $fields = array();
        foreach ((array) $settings['fields'] as $field) {
            $fields[] = array(
                'name' => isset($field['field_name']) ? $field['field_name'] : '',
                'label' => isset($field['field_label']) ? $field['field_label'] : '',
                'type' => isset($field['field_type']) ? $field['field_type'] : 'text',
                'required' => isset($field['field_required']) && 'yes' === $field['field_required'],
                'options' => isset($field['field_options']) ? $field['field_options'] : '',
                'help' => isset($field['field_help']) ? $field['field_help'] : '',
            );
        }
        echo HSCF_Renderer::render(array( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the renderer.
            'form_id' => isset($settings['form_id']) ? $settings['form_id'] : '',
            'fields' => $fields,
            'button_text' => isset($settings['button_text']) ? $settings['button_text'] : '',
            'success_message' => isset($settings['success_message']) ? $settings['success_message'] : '',
            'redirect_url' => isset($settings['redirect_url']) ? $settings['redirect_url'] : '',
            'colors' => array(
                'primary' => isset($settings['primary_color']) ? $settings['primary_color'] : '',
                'button' => isset($settings['button_color']) ? $settings['button_color'] : '',
                'success' => isset($settings['success_color']) ? $settings['success_color'] : '',
                'error' => isset($settings['error_color']) ? $settings['error_color'] : '',
            ),
        ));
    }
}
