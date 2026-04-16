/**
 * Frontend Form JavaScript
 */
(function($) {
    'use strict';
    
    $(document).ready(function() {
        
        // Handle form submission
        $('.hscf-form').on('submit', function(e) {
            e.preventDefault();
            
            var $form = $(this);
            var $wrapper = $form.closest('.hscf-form-wrapper');
            var $button = $form.find('.hscf-submit');
            var $message = $form.find('.hscf-message');
            var formId = $wrapper.data('form-id');
            
            // Get form data
            var formData = {};
            $form.serializeArray().forEach(function(field) {
                formData[field.name] = field.value;
            });
            
            // Disable submit button
            $button.prop('disabled', true).text('Submitting...');
            $message.hide().removeClass('success error');
            
            // Submit via AJAX
            $.ajax({
                url: hscfFrontend.ajax_url,
                type: 'POST',
                data: {
                    action: 'hscf_submit_form',
                    nonce: hscfFrontend.nonce,
                    form_data: formData,
                    form_id: formId
                },
                success: function(response) {
                    if (response.success) {
                        $message
                            .addClass('success')
                            .html(response.data.message)
                            .fadeIn();
                        
                        // Reset form
                        $form[0].reset();
                        
                        // Scroll to message
                        $('html, body').animate({
                            scrollTop: $message.offset().top - 100
                        }, 500);
                    } else {
                        $message
                            .addClass('error')
                            .html(response.data.message)
                            .fadeIn();
                    }
                },
                error: function() {
                    $message
                        .addClass('error')
                        .html('An error occurred. Please try again.')
                        .fadeIn();
                },
                complete: function() {
                    $button.prop('disabled', false).text($button.data('original-text') || 'Submit');
                }
            });
        });
        
        // Store original button text
        $('.hscf-submit').each(function() {
            $(this).data('original-text', $(this).text());
        });
    });
    
})(jQuery);
