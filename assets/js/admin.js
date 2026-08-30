/**
 * Task & Earn Manager - Admin Scripts
 */
(function($) {
    'use strict';

    $(document).ready(function() {

        var currentSubmissionId = 0;
        var currentAction = '';

        // Approve button
        $('.tem-approve-btn').on('click', function() {
            currentSubmissionId = $(this).data('id');
            currentAction = 'approve';
            $('#tem-review-notes').val('');
            $('#tem-review-modal').show();
        });

        // Reject button
        $('.tem-reject-btn').on('click', function() {
            currentSubmissionId = $(this).data('id');
            currentAction = 'reject';
            $('#tem-review-notes').val('');
            $('#tem-review-modal').show();
        });

        // Cancel
        $('#tem-cancel-action').on('click', function() {
            $('#tem-review-modal').hide();
        });

        // Confirm
        $('#tem-confirm-action').on('click', function() {
            var $btn = $(this);
            var notes = $('#tem-review-notes').val();

            $btn.prop('disabled', true).text('Processing...');

            $.post(tem_admin_ajax.ajax_url, {
                action: 'tem_review_submission',
                nonce: tem_admin_ajax.nonce,
                submission_id: currentSubmissionId,
                review_action: currentAction,
                notes: notes
            }, function(response) {
                $btn.prop('disabled', false).text('Confirm');
                $('#tem-review-modal').hide();

                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data || 'Error processing submission.');
                }
            });
        });

        // Close modal on outside click
        $('#tem-review-modal').on('click', function(e) {
            if (e.target === this) {
                $(this).hide();
            }
        });

    });
})(jQuery);
