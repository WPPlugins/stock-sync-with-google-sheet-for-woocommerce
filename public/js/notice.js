(function($){
    $(document).on('click', '.ssgsw_notice_dismiss', function(e) {
        e.preventDefault();
        e.stopPropagation(); // Prevent this click from being propagated to the document
        $('.ssgsw_list_option').toggle();
    });
    
    $(document).on('click', function(event) {
        if (!$(event.target).closest('.ssgsw_list_option').length && !$(event.target).is('.ssgsw_notice_dismiss')) {
            $('.ssgsw_list_option').hide();
        }
    });
    
    $(document).on('click','.ssgsw_remove_text_dec',function(e) {
        var self = $(this);
        e.preventDefault();
        $.ajax({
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
                if ( response.url ) {
                    window.location.href = response.url;
                }
            },
        });
    });
    $(document).on('click','.ssgsw_skip_next_time',function(e) {
        var self = $(this);
        e.preventDefault();
        $.ajax({
            url: ssgsw_notice_data.ajax_url,
            type: 'POST',
            data: {
                action: 'sssgw_notice_skip',
                'nonce':ssgsw_notice_data.nonce,
            },beforeSend: function (response) {;
                self.html('Skipping...');
            },complete: function (response) {
                self.html('Not now, skip');
            },
            success: function (response) {
                self.html('Not now, skip');
                $('.ssgsw_list_option').hide();
                $('.ssgsw_appscript_notice3').fadeOut(300);
                $('.ssgsw_appscript_notice').show();
            },
        });
    });
    $(document).on('click','.ssgsw_dismiss_notice',function(e) {
        e.preventDefault();
        var self = $(this);
        $.ajax({
            url: ssgsw_notice_data.ajax_url,
            type: 'POST',
            data: {
                action: 'sssgw_already_updated',
                'nonce':ssgsw_notice_data.nonce,
            },beforeSend: function (response) {
                self.html('Dismissing...');
            },complete: function (response) {
                self.html('Dismiss, already updated');
            },
            success: function (response) {
                self.html('Dismiss, already updated');
                $('.ssgsw_appscript_notice3').fadeOut(300);
                $('.ssgsw_appscript_notice').hide();
            },
        });
    });

    $(document).on('click','.ssgsw_appscript_notice',function (e) {
        $(this).hide();
        $('.ssgsw_appscript_notice3').fadeIn(300);
    });
})(jQuery);