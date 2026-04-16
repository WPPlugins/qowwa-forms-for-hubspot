/**
 * Admin Settings JavaScript
 */
(function($) {
    'use strict';
    
    $(document).ready(function() {
        
        // Toggle settings sections based on connection mode
        $('input[name="hscf_connection_mode"]').on('change', function() {
            var mode = $(this).val();
            
            if (mode === 'direct') {
                $('#direct-settings').show();
                $('#form-settings').hide();
            } else {
                $('#direct-settings').hide();
                $('#form-settings').show();
            }
        });
        
        // Test connection button
        $('#hscf-test-connection').on('click', function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $status = $('#hscf-connection-status');
            
            // Disable button
            $button.prop('disabled', true);
            $status.html('<span class="testing">' + hscfAdmin.strings.testing + '</span>');
            
            // Make AJAX request
            $.ajax({
                url: hscfAdmin.ajax_url,
                type: 'POST',
                data: {
                    action: 'hscf_test_connection',
                    nonce: hscfAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $status.html('<span class="success">✓ ' + response.data.message + 
                            (response.data.portal_id ? ' (Portal ID: ' + response.data.portal_id + ')' : '') + 
                            '</span>');
                    } else {
                        $status.html('<span class="error">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function() {
                    $status.html('<span class="error">✗ ' + hscfAdmin.strings.error + '</span>');
                },
                complete: function() {
                    $button.prop('disabled', false);
                    
                    // Clear status after 5 seconds
                    setTimeout(function() {
                        $status.fadeOut(function() {
                            $(this).html('').show();
                        });
                    }, 5000);
                }
            });
        });
    });
    
})(jQuery);
