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
        // JavaScript submissions.
        add_action('wp_ajax_hscf_submit_form', array($this, 'handle_submission'));
        add_action('wp_ajax_nopriv_hscf_submit_form', array($this, 'handle_submission'));
        // Fresh nonce for pages served from a full-page cache (since 1.1.0).
        add_action('wp_ajax_hscf_nonce', array($this, 'send_nonce'));
        add_action('wp_ajax_nopriv_hscf_nonce', array($this, 'send_nonce'));
        // Submissions without JavaScript: the form posts to admin-post.php (since 1.1.0).
        add_action('admin_post_hscf_submit_form', array($this, 'handle_post_fallback'));
        add_action('admin_post_nopriv_hscf_submit_form', array($this, 'handle_post_fallback'));
    }

    /**
     * AJAX: return a fresh nonce (never cached).
     */
    public function send_nonce() {
        nocache_headers();
        wp_send_json_success(array('nonce' => wp_create_nonce('hscf_form_nonce')));
    }

    /**
     * AJAX submission.
     */
    public function handle_submission() {
        $result = $this->process($_POST); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in process().
        if ($result['success']) {
            wp_send_json_success(array('message' => $result['message']));
        }
        wp_send_json_error(array('message' => $result['message']));
    }

    /**
     * Non-JS submission: process, then redirect to the configured URL (success)
     * or back to the form page with ?hscf=sent / ?hscf=error.
     */
    public function handle_post_fallback() {
        $result   = $this->process($_POST); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in process().
        $referer  = wp_get_referer() ? wp_get_referer() : home_url('/');
        $redirect = isset($_POST['redirect_url']) ? HSCF_Renderer::safe_redirect_url(wp_unslash($_POST['redirect_url'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by safe_redirect_url().
        if ($result['success']) {
            wp_safe_redirect($redirect ? $redirect : add_query_arg('hscf', 'sent', $referer));
        } else {
            wp_safe_redirect(add_query_arg('hscf', 'error', $referer));
        }
        exit;
    }

    /**
     * Validate and send one submission to HubSpot.
     *
     * @param array $post Raw $_POST.
     * @return array{success:bool,message:string}
     */
    private function process($post) {
        $fail = static function ($message) {
            return array('success' => false, 'message' => $message);
        };

        // Verify nonce
        $nonce = isset($post['nonce']) ? sanitize_text_field(wp_unslash($post['nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'hscf_form_nonce')) {
            return $fail(__('Your session expired. Please reload the page and try again.', 'qowwa-forms-for-hubspot'));
        }

        // Fields: JavaScript sends form_data[...]; plain (no-JS) posts send the fields at the top level.
        $raw = isset($post['form_data']) && is_array($post['form_data']) ? $post['form_data'] : $this->top_level_fields($post);
        $form_data = array_map(
            static function ($v) {
                return is_array($v) ? '' : (string) wp_unslash($v);
            },
            $raw
        );
        $form_id = isset($post['form_id']) ? sanitize_text_field(wp_unslash($post['form_id'])) : '';

        if (empty($form_data)) {
            return $fail(__('No form data received', 'qowwa-forms-for-hubspot'));
        }

        // Honeypot: 1.1 markup uses "hscf_hp". 1.0.x markup (no hscf_v) used "website".
        $is_v2 = !empty($post['hscf_v']);
        if (!empty($post['hscf_hp']) || !empty($form_data['hscf_hp']) || (!$is_v2 && !empty($form_data['website']))) {
            return $fail(__('Spam detected', 'qowwa-forms-for-hubspot'));
        }
        unset($form_data['hscf_hp']);
        if (!$is_v2) {
            unset($form_data['website']);
        }

        // Validate required fields
        $validation_result = $this->validate_fields($form_data);
        if (!$validation_result['valid']) {
            return $fail($validation_result['message']);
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
                return $fail(__('HubSpot not configured. Please contact the site administrator.', 'qowwa-forms-for-hubspot'));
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
                return $fail(__('HubSpot form not configured. Please contact the site administrator.', 'qowwa-forms-for-hubspot'));
            }

            $result = $api->submit_to_form($portal_id, $form_guid, $sanitized_data, $this->context($post));
        }

        if ($result['success']) {
            return array(
                'success' => true,
                'message' => __('Thank you! Your form has been submitted successfully.', 'qowwa-forms-for-hubspot'),
            );
        }
        return $fail($result['message']);
    }

    /**
     * Fields posted at the top level (no-JS fallback): everything except our control fields.
     *
     * @param array $post Raw $_POST.
     * @return array
     */
    private function top_level_fields($post) {
        $reserved = array('action', 'nonce', 'form_id', 'hscf_v', 'redirect_url', 'page_uri', 'page_name', 'hutk');
        return array_diff_key($post, array_flip($reserved));
    }

    /**
     * HubSpot submission context: the page the visitor was on (not admin-ajax.php),
     * its title and the HubSpot tracking cookie, so the contact keeps its source.
     *
     * @param array $post Raw $_POST.
     * @return array
     */
    private function context($post) {
        $context = array();

        $uri = isset($post['page_uri']) ? esc_url_raw(wp_unslash($post['page_uri'])) : '';
        if (!$uri) {
            $uri = (string) wp_get_referer();
        }
        if ($uri && wp_parse_url($uri, PHP_URL_HOST) === wp_parse_url(home_url(), PHP_URL_HOST)) {
            $context['pageUri'] = $uri;
        }

        if (!empty($post['page_name'])) {
            $context['pageName'] = mb_substr(sanitize_text_field(wp_unslash($post['page_name'])), 0, 200);
        }

        $hutk = '';
        if (!empty($post['hutk'])) {
            $hutk = sanitize_text_field(wp_unslash($post['hutk']));
        } elseif (!empty($_COOKIE['hubspotutk'])) {
            $hutk = sanitize_text_field(wp_unslash($_COOKIE['hubspotutk']));
        }
        if (preg_match('/^[a-f0-9]{32}$/i', $hutk)) {
            $context['hutk'] = $hutk;
        }

        return $context;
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
            if ('' === $key) {
                continue;
            }

            if ($key === 'email') {
                $sanitized[$key] = sanitize_email($value);
            } else if ($key === 'message' || $key === 'notes') {
                $sanitized[$key] = sanitize_textarea_field($value);
            } else if ($key === 'website' && '' !== $value && !preg_match('#^https?://#i', $value)) {
                $sanitized[$key] = esc_url_raw('https://' . $value);
            } else {
                $sanitized[$key] = sanitize_text_field($value);
            }
        }

        return $sanitized;
    }
}
