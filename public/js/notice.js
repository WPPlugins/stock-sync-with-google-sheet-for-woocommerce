(function ($) {
    $(document).on(
        'click', '.ssgsw_notice_dismiss', function (e) {
            e.preventDefault();
            $('.ssgsw_list_option').toggle();
        }
    );
    $(document).on(
        'click','.ssgsw_remove_text_dec',function (e) {
            var self = $(this);
            e.preventDefault();
            $.ajax(
                {
                    url: ssgsw_notice_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'sssgw_appscript_improved',
                        'nonce':ssgsw_notice_data.nonce,
                    }, beforeSend: function (response) {
                        self.html("Waiting....");
                    }, complete: function (response) {
                        self.html("Waiting....");
                    }, success: function (response) {
                        if (response.url ) {
                            window.location.href = response.url;
                        }
                    },
                }
            );
        }
    );
    $(document).on(
        'click','.ssgsw_skip_next_time',function (e) {
            var self = $(this);
            e.preventDefault();
            $.ajax(
                {
                    url: ssgsw_notice_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'sssgw_notice_skip',
                        'nonce':ssgsw_notice_data.nonce,
                    },beforeSend: function (response) {
                        self.html("Skiping....");
                    },complete: function (response) {
                        self.html("Skiping....");
                    },
                    success: function (response) {
                        window.location.reload();
                    },
                }
            );
        }
    );
    $(document).on(
        'click','.ssgsw_dismiss_notice',function (e) {
            e.preventDefault();
            var self = $(this);
            $.ajax(
                {
                    url: ssgsw_notice_data.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'sssgw_already_updated',
                        'nonce':ssgsw_notice_data.nonce,
                    },beforeSend: function (response) {
                        self.html("Dismissing....");
                    },complete: function (response) {
                        self.html("Dismissing....");
                    },
                    success: function (response) {
                        window.location.reload();
                    },
                }
            );
        }
    );
})(jQuery);