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
                ],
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
        
        $form_id = !empty($settings['form_id']) ? esc_attr($settings['form_id']) : '';
        $primary_color = esc_attr($settings['primary_color']);
        $button_color = esc_attr($settings['button_color']);
        $success_color = esc_attr($settings['success_color']);
        $error_color = esc_attr($settings['error_color']);
        $button_text = esc_html($settings['button_text']);
        $success_message = esc_html($settings['success_message']);
        
        $unique_id = 'hscf-form-' . uniqid();
        
        ?>
        <div class="hscf-form-wrapper" id="<?php echo esc_attr( $unique_id ); ?>" 
             data-form-id="<?php echo esc_attr( $form_id ); ?>"
             style="--hscf-primary: <?php echo esc_attr( $primary_color ); ?>; --hscf-button: <?php echo esc_attr( $button_color ); ?>; --hscf-success: <?php echo esc_attr( $success_color ); ?>; --hscf-error: <?php echo esc_attr( $error_color ); ?>;">
            
            <form class="hscf-form" method="post">
                <?php foreach ($settings['fields'] as $field): 
                    $field_name = esc_attr($field['field_name']);
                    $field_label = esc_html($field['field_label']);
                    $field_type = esc_attr($field['field_type']);
                    $field_required = ($field['field_required'] === 'yes');
                ?>
                    <div class="hscf-field">
                        <label for="<?php echo esc_attr( $unique_id . '-' . $field_name ); ?>">
                            <?php echo esc_html( $field_label ); ?>
                            <?php if ($field_required): ?>
                                <span class="required">*</span>
                            <?php endif; ?>
                        </label>
                        
                        <?php if ($field_type === 'textarea'): ?>
                            <textarea 
                                id="<?php echo esc_attr( $unique_id . '-' . $field_name ); ?>"
                                name="<?php echo esc_attr( $field_name ); ?>"
                                rows="5"
                                <?php echo $field_required ? esc_attr( 'required' ) : ''; ?>
                            ></textarea>
                        <?php else: ?>
                            <input 
                                type="<?php echo esc_attr( $field_type ); ?>"
                                id="<?php echo esc_attr( $unique_id . '-' . $field_name ); ?>"
                                name="<?php echo esc_attr( $field_name ); ?>"
                                <?php echo $field_required ? esc_attr( 'required' ) : ''; ?>
                            >
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                
                <!-- Honeypot field for spam protection -->
                <input type="text" name="website" style="display:none;" tabindex="-1" autocomplete="off">
                
                <div class="hscf-field">
                    <button type="submit" class="hscf-submit">
                        <?php echo esc_html( $button_text ); ?>
                    </button>
                </div>
                
                <div class="hscf-message" style="display:none;"></div>
            </form>
        </div>
        <?php
    }
}
