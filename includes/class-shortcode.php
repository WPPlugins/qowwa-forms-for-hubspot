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
     * With custom settings: [hscf_form form_id="xxx" button_text="Send" button_color="#ff0000"]
     *
     * @param array $atts Shortcode attributes.
     */
    public function render_form($atts) {
        // Parse attributes
        $atts = shortcode_atts(array(
            'form_id' => '',
            'button_text' => 'Submit',
            'success_message' => 'Thank you! Your form has been submitted successfully.',
            'primary_color' => '#0066cc',
            'button_color' => '#0066cc',
            'success_color' => '#28a745',
            'error_color' => '#dc3545',
            'fields' => 'firstname:First Name:text:yes,lastname:Last Name:text:yes,email:Email:email:yes,message:Message:textarea:no'
        ), $atts, 'hscf_form');
        
        // Parse fields
        $fields = $this->parse_fields($atts['fields']);
        
        // Sanitize attributes
        $form_id = sanitize_text_field($atts['form_id']);
        $button_text = sanitize_text_field($atts['button_text']);
        $success_message = sanitize_text_field($atts['success_message']);
        $primary_color = sanitize_hex_color($atts['primary_color']);
        $button_color = sanitize_hex_color($atts['button_color']);
        $success_color = sanitize_hex_color($atts['success_color']);
        $error_color = sanitize_hex_color($atts['error_color']);
        
        $unique_id = 'hscf-form-' . uniqid();
        
        // Enqueue assets
        wp_enqueue_style('hscf-block-style');
        wp_enqueue_script('hscf-frontend');
        
        // Start output buffering
        ob_start();
        ?>
        <div class="hscf-form-wrapper" id="<?php echo esc_attr($unique_id); ?>" 
             data-form-id="<?php echo esc_attr($form_id); ?>"
             style="--hscf-primary: <?php echo esc_attr($primary_color); ?>; --hscf-button: <?php echo esc_attr($button_color); ?>; --hscf-success: <?php echo esc_attr($success_color); ?>; --hscf-error: <?php echo esc_attr($error_color); ?>;">
            
            <form class="hscf-form" method="post">
                <?php foreach ($fields as $field): ?>
                    <div class="hscf-field">
                        <label for="<?php echo esc_attr($unique_id . '-' . $field['name']); ?>">
                            <?php echo esc_html($field['label']); ?>
                            <?php if ($field['required']): ?>
                                <span class="required">*</span>
                            <?php endif; ?>
                        </label>
                        
                        <?php if ($field['type'] === 'textarea'): ?>
                            <textarea 
                                id="<?php echo esc_attr($unique_id . '-' . $field['name']); ?>"
                                name="<?php echo esc_attr($field['name']); ?>"
                                rows="5"
                                <?php echo $field['required'] ? 'required' : ''; ?>
                            ></textarea>
                        <?php else: ?>
                            <input 
                                type="<?php echo esc_attr($field['type']); ?>"
                                id="<?php echo esc_attr($unique_id . '-' . $field['name']); ?>"
                                name="<?php echo esc_attr($field['name']); ?>"
                                <?php echo $field['required'] ? 'required' : ''; ?>
                            >
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                
                <!-- Honeypot field for spam protection -->
                <input type="text" name="website" style="display:none;" tabindex="-1" autocomplete="off">
                
                <div class="hscf-field">
                    <button type="submit" class="hscf-submit">
                        <?php echo esc_html($button_text); ?>
                    </button>
                </div>
                
                <div class="hscf-message" style="display:none;"></div>
            </form>
        </div>
        <?php
        
        return ob_get_clean();
    }
    
    /**
     * Parse fields string into array
     * Format: name:label:type:required,name:label:type:required
     */
    private function parse_fields($fields_string) {
        $fields = array();
        $field_items = explode(',', $fields_string);
        
        foreach ($field_items as $item) {
            $parts = explode(':', trim($item));
            
            if (count($parts) >= 4) {
                $fields[] = array(
                    'name' => sanitize_key($parts[0]),
                    'label' => sanitize_text_field($parts[1]),
                    'type' => in_array($parts[2], array('text', 'email', 'tel', 'url', 'textarea')) ? $parts[2] : 'text',
                    'required' => ($parts[3] === 'yes' || $parts[3] === 'true' || $parts[3] === '1')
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

