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
        add_action('init', array($this, 'register_block'));
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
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
            array('wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n'),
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
     * Enqueue frontend assets
     */
    public function enqueue_frontend_assets() {
        if (!is_admin() && has_block('qowwa-forms-for-hubspot/form')) {
            wp_enqueue_style(
                'hscf-block-style',
                HSCF_PLUGIN_URL . 'assets/css/frontend.css',
                array(),
                HSCF_VERSION
            );
            
            wp_enqueue_script(
                'hscf-frontend',
                HSCF_PLUGIN_URL . 'assets/js/frontend.js',
                array('jquery'),
                HSCF_VERSION,
                true
            );
            
            wp_localize_script('hscf-frontend', 'hscfFrontend', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hscf_form_nonce')
            ));
        }
    }
    
    /**
     * Render block on frontend
     */
    public function render_block($attributes) {
        $form_id = isset($attributes['formId']) ? esc_attr($attributes['formId']) : '';
        $primary_color = isset($attributes['primaryColor']) ? esc_attr($attributes['primaryColor']) : '#0066cc';
        $button_color = isset($attributes['buttonColor']) ? esc_attr($attributes['buttonColor']) : '#0066cc';
        $success_color = isset($attributes['successColor']) ? esc_attr($attributes['successColor']) : '#28a745';
        $error_color = isset($attributes['errorColor']) ? esc_attr($attributes['errorColor']) : '#dc3545';
        $fields = isset($attributes['fields']) ? $attributes['fields'] : array();
        $button_text = isset($attributes['buttonText']) ? esc_html($attributes['buttonText']) : 'Submit';
        $success_message = isset($attributes['successMessage']) ? esc_html($attributes['successMessage']) : 'Thank you!';
        
        $unique_id = 'hscf-form-' . uniqid();
        
        ob_start();
        ?>
        <div class="hscf-form-wrapper" id="<?php echo esc_attr( $unique_id ); ?>" 
             data-form-id="<?php echo esc_attr( $form_id ); ?>"
             style="--hscf-primary: <?php echo esc_attr( $primary_color ); ?>; --hscf-button: <?php echo esc_attr( $button_color ); ?>; --hscf-success: <?php echo esc_attr( $success_color ); ?>; --hscf-error: <?php echo esc_attr( $error_color ); ?>;">
            
            <form class="hscf-form" method="post">
                <?php foreach ($fields as $field): 
                    $field_name = isset($field['name']) ? esc_attr($field['name']) : '';
                    $field_label = isset($field['label']) ? esc_html($field['label']) : '';
                    $field_type = isset($field['type']) ? esc_attr($field['type']) : 'text';
                    $field_required = isset($field['required']) ? $field['required'] : false;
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
        return ob_get_clean();
    }
}
