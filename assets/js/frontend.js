/**
 * Task & Earn Manager - Frontend Scripts
 */
(function($) {
    'use strict';

    $(document).ready(function() {

        // Create Task Form
        $('#tem-create-task-form').on('submit', function(e) {
            e.preventDefault();
            var $form = $(this);
            var $message = $form.find('.tem-form-message');
            var $btn = $form.find('button[type="submit"]');
            var originalText = $btn.text();

            $btn.prop('disabled', true).text('Submitting...');
            $message.removeClass('success error').hide();

            $.ajax({
                url: tem_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'tem_create_task',
                    nonce: tem_ajax.nonce,
                    title: $form.find('input[name="title"]').val(),
                    description: $form.find('textarea[name="description"]').val(),
                    requirements: $form.find('textarea[name="requirements"]').val(),
                    reward_points: $form.find('input[name="reward_points"]').val(),
                    max_submissions: $form.find('input[name="max_submissions"]').val(),
                    deadline: $form.find('input[name="deadline"]').val()
                },
                success: function(response) {
                    $btn.prop('disabled', false).text(originalText);
                    if (response.success) {
                        $message.addClass('success').html(
                            '<strong>' + response.data + '</strong><br><br>' +
                            'Your task has been submitted for admin approval.'
                        ).show();
                        $form[0].reset();
                    } else {
                        $message.addClass('error').text(response.data).show();
                    }
                },
                error: function(xhr, status, error) {
                    $btn.prop('disabled', false).text(originalText);
                    var msg = 'Server error. Please try again.';
                    if (xhr.status === 0) msg = 'Network error. Check your connection.';
                    else if (xhr.status === 403) msg = 'Session expired. Please refresh and log in again.';
                    else if (xhr.status === 500) msg = 'Server error (500). Check PHP error logs.';
                    $message.addClass('error').text(msg).show();
                    console.error('TEM AJAX Error:', status, error, xhr.responseText);
                }
            });
        });

        // Submit Proof Form
        $('#tem-submit-proof-form').on('submit', function(e) {
            e.preventDefault();
            var $form = $(this);
            var $message = $form.find('.tem-form-message');
            var $btn = $form.find('button[type="submit"]');
            var originalText = $btn.text();

            $btn.prop('disabled', true).text('Uploading...');
            $message.removeClass('success error').hide();

            var formData = new FormData(this);
            formData.append('action', 'tem_submit_proof');
            formData.append('nonce', tem_ajax.nonce);

            $.ajax({
                url: tem_ajax.ajax_url,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    $btn.prop('disabled', false).text(originalText);
                    if (response.success) {
                        $message.addClass('success').text(response.data).show();
                        $form[0].reset();
                    } else {
                        $message.addClass('error').text(response.data).show();
                    }
                },
                error: function(xhr, status, error) {
                    $btn.prop('disabled', false).text(originalText);
                    var msg = 'Upload failed. Please try again.';
                    if (xhr.status === 0) msg = 'Network error. Check your connection.';
                    else if (xhr.status === 500) msg = 'Server error (500). Check file size limits.';
                    $message.addClass('error').text(msg).show();
                    console.error('TEM Upload Error:', status, error);
                }
            });
        });

    });
})(jQuery);
