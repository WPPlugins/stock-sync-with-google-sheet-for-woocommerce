<?php $configureMode = get_option( 'configureMode' ) ? true : false; ?>

<div class="container wsmgs_welcome_container">
    <h2 class="text-center"><?php _e( 'Welcome to Setup Page!', WSMGS_TEXT_DOMAIN ); ?></h2>

    <div class="welcome-meesage-wrap">
        <p><?php _e( '<b>Stock Sync With Google Sheet for WooCommerce</b> makes it easy to configure your Google Sheet.<br>Press the button and follow the steps to sync your product with Google Sheet!', WSMGS_TEXT_DOMAIN ); ?></p>
        <button class="wsmgs_button get_started_btn"><?php _e( 'Get started → ', WSMGS_TEXT_DOMAIN ); ?></button>
    </div>

    <a href="https://www.youtube.com/watch?v=JPD5pW3XZSk" target="_blank" rel="noopener noreferrer" class="settings_screen"><?php _e( 'Watch Video Tutorial', WSMGS_TEXT_DOMAIN ); ?></a>
</div>

<div class="container wsmgs_wizard_container">

    <div id="smartwizard">
        <ul class="nav">
            <li>
                <a class="nav-link" href="#step-1"><?php _e( 'Set URL', WSMGS_TEXT_DOMAIN ); ?></a>
            </li>
            <li>
                <a class="nav-link" href="#step-2"><?php _e( 'Set ID', WSMGS_TEXT_DOMAIN ); ?></a>
            </li>
            <li>
                <a class="nav-link" href="#step-3"><?php _e( 'Set Script Code', WSMGS_TEXT_DOMAIN ); ?></a>
            </li>
            <li>
                <a class="nav-link" href="#step-4"><?php _e( 'Done', WSMGS_TEXT_DOMAIN ); ?></a>
            </li>
        </ul>

        <div class="tab-content">

            <div id="step-1" class="tab-pane" role="tabpanel">
                <div class="wsmgs_inputs">

                    <div class="wsmgs_input_container">
                        <h2><?php _e( 'Add Google Sheet URL', WSMGS_TEXT_DOMAIN ); ?>&nbsp;<i class="fa-solid fa-circle-info wsmgs_tooltip_element" data-bs-toggle="tooltip"
                                    data-bs-placement="right" title="
                                    <div class='tooltip_image_container'>
                                        <p><?php _e( 'Copy your Google Sheet URL & paste it below to get access your products into it', WSMGS_TEXT_DOMAIN ); ?></p>
                                        <img
                                            src='<?php echo WSMGS_BASE_URL . 'assets/public/images/tooltips/url-screenshot.png' ?>' />
                                        </div>
                                    ">
                                </i></h2>
                        <p><?php _e( 'Create a new blank Google Sheet. Copy the URL from the browser address bar and paste it here. <br>So that, our system can sync and add your WooCommerce products into the sheet.', WSMGS_TEXT_DOMAIN ); ?></p>
                        
                        <label class="input" for="sheetUrl">
                            <input class="input__field modal_sheet_url" type="text" name="sheetUrl" value=""
                                placeholder="<?php _e( 'Enter your Google Sheet URL', WSMGS_TEXT_DOMAIN ); ?>" />
                        </label>
                        
                    </div>

                    <div class="wsmgs_input_container">

                        <h2><?php _e( 'Enter Sheet Tab Name', WSMGS_TEXT_DOMAIN ); ?>&nbsp;<i class="fa-solid fa-circle-info wsmgs_tooltip_element" data-bs-toggle="tooltip"
                                    data-bs-placement="right" title="
                                    <div class='tooltip_image_container'>
                                        <p><?php _e( 'Copy the Tab Name & paste it here. Thus your products will be stored in this tab', WSMGS_TEXT_DOMAIN ); ?></p>
                                        <img
                                            src='<?php echo WSMGS_BASE_URL . 'assets/public/images/tooltips/tab-name.png' ?>' />
                                        </div>
                                    ">
                                </i></h2>
                        <p><?php _e( 'Copy your sheet tab name <code>(ex: Sheet1)</code> and paste it here. So that, the products can be stored in this particular sheet tab only.', WSMGS_TEXT_DOMAIN ); ?></p>

                        <label class="input" for="tabName">
                            <input class="input__field modal_tab_name" type="text" name="tabName" value=""
                                placeholder="<?php _e( 'Enter your sheet tab name (ex: Sheet1)', WSMGS_TEXT_DOMAIN ); ?>" />
                        </label>

                    </div>

                </div>
            </div><!-- /. end of the step 1 -->

            <div id="step-2" class="tab-pane" role="tabpanel">

                <div class="step2_content_wrapper">
                    <h2><?php _e( 'Get the ID to give <code>editor</code> access', WSMGS_TEXT_DOMAIN ); ?></h2>
                    <p><?php _e( 'You need to add this ID in your Google Sheet by giving <code>editor</code> access. Thus this
                        plugin
                        can control your sheet to sync your WooCommerce products.', WSMGS_TEXT_DOMAIN ); ?></p>
                    <ul class="bot_guidelines">
                        <li><?php _e( 'Copy the ID below', WSMGS_TEXT_DOMAIN ); ?></li>
                        <li><?php _e( 'Then, go to your Google Sheet & click <button class="share_btn_1">Share</button> button at
                            the top-right position', WSMGS_TEXT_DOMAIN ); ?></li>
                        <li><?php _e( 'Paste the ID that you copied and give <code>editor</code> access', WSMGS_TEXT_DOMAIN ); ?></li>
                        <li><?php _e( 'Uncheck the "Notify people" checkbox', WSMGS_TEXT_DOMAIN ); ?></li>
                        <li><?php _e( 'Then click the <button class="share_btn_2">Share</button> button to confirm', WSMGS_TEXT_DOMAIN ); ?></li>
                    </ul>

                    <div class="bot_id_container" title="Click to copy">

                        <div class="bot_info">
                            <code>wcsmgs@wc-stock-management-with-sheet.iam.gserviceaccount.com</code>
                        </div>

                        <button class="bot_copy_btn wsmgs_tooltip_element" data-bs-toggle="tooltip"
                            data-bs-placement="top" title="
                            <div class='tooltip_image_container'>
                                <p><?php _e( 'Copy the ID & paste it here. Give it editor access. So that, our system can export your products automatically', WSMGS_TEXT_DOMAIN ); ?></p>
                                <img
                                    src='<?php echo WSMGS_BASE_URL . 'assets/public/images/tooltips/editor-access.png' ?>' />
                                </div>
                            ">
                            Copy
                        </button>

                    </div>


                    <div class="checkbhox">
                        <input type="checkbox" name="gave_editor_access" id="gave_editor_access">
                        <label for="gave_editor_access"><?php _e( 'I\'ve given this ID "editor" access to my Google
                            Sheet', WSMGS_TEXT_DOMAIN ); ?></label>
                    </div>
                </div>

            </div><!-- /. end of the step 2 -->

            <div id="step-3" class="tab-pane" role="tabpanel">
                <div class="step3_content_wrapper">

                    <h2><?php _e( 'Apply the Script Code', WSMGS_TEXT_DOMAIN ); ?> <a class="ssgs-open-video-link" target="_blank" title="Watch video" href="https://www.youtube.com/watch?v=oVHmo4mt8QY"><i class="fa-solid fa-video"></i></a></h2>
                    <p><?php _e( 'You need to add the Script Code in <code>Apps Script</code> section of your Google Sheet.
                        This is our plugin code to manage all the activities provided by our plugin.
                        Please follow the steps mentioned below', WSMGS_TEXT_DOMAIN ); ?></p>

                    <div class="step-3-rules">
                        <h3><?php _e( 'How to set up Script', WSMGS_TEXT_DOMAIN ); ?></h3>

                        <ul class="bot_guidelines">
                            <li><?php _e( 'Copy the Script Code below', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Then, go to <code>Extension</code> menu of your Google Sheet', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Click on <code>Apps Script</code>', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Now remove the existing code and paste your script code here', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Go to <code>Triggers</code> & click <code>Add Trigger</code>', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Find the <code>Choose which function to run</code> dropdown menu, and select <code>atEdit</code> option.', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Find the <code>Select event type</code> dropdown menu, and select <code>On edit</code> option.', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Click save. If you are doing it for the first time, then Google will ask you
                                for permission', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Then, click "advance" & give the script permission to work properly', WSMGS_TEXT_DOMAIN ); ?></li>
                        </ul>
                    </div>

                    <div class="script_code_container">

                        <div class="placeholder script-copy-trigger">
                            <code><?php _e( '**This is your App Script code. Click to copy and paste accordingly with given instructions.**', WSMGS_TEXT_DOMAIN ); ?></code>
                        </div>

                        <button
                            class="script_copy_btn wsmgs_tooltip_element script-copy-trigger"
                            data-bs-toggle="tooltip"
                            data-bs-placement="top"
                            title=""
                        ><?php _e( 'Copy', WSMGS_TEXT_DOMAIN ); ?></button>

                    </div>

                    <div class="checkbhox">
                        <input type="checkbox" name="pasted_app_script" id="pasted_app_script">
                        <label for="pasted_app_script"><?php _e( 'I\'ve pasted the App Script Code as mentioned above & saved accordingly.', WSMGS_TEXT_DOMAIN ); ?></label>
                    </div>

                </div>

            </div><!-- /. end of the step 3 -->

            <div id="step-4" class="tab-pane" role="tabpanel">
                <div class="step4_content_wrapper">
                    <div class="sync-data-content">
                        <h1 class="text-center">Sync with Google Sheet</h1>
                        <p><?php _e( 'Press the button to sync your WooCommerce products with your given Google Sheet.<br>So that, all
                            products will be stored in your Google Sheet automatically.', WSMGS_TEXT_DOMAIN ); ?></p>
                        <button class="wsmgs_button sync_button"><?php _e( 'Sync with Google Sheet', WSMGS_TEXT_DOMAIN ); ?></button>
                    </div>
                    
                    <div class="congratulation_box">
                        <div class="congratulation-box-inner">
                            <span class="congratulation_icon">
                                <i class="fa-solid fa-check"></i>
                            </span>
                            <h1>Congratulations!</h1>
                            <p>Successfully synced in your Google Sheet</p>

                            <button class="redirection_button ssgs-button">Done</button>
                        </div>
                    </div>
                </div>
            </div><!-- /. end of the step 4 -->
            
        </div>

        <!-- bottom back was here -->

    </div>

</div>


<div class="bottom_back_settings_button">
    <?php if ( ! $configureMode ) : ?>
        <a class="settings-screen-back" href="<?php echo esc_url( admin_url( 'admin.php?page=wsmgs-page' ) ); ?>">←</a>&nbsp;
        <a class="settings_screen" href="<?php echo esc_url( admin_url( 'admin.php?page=wsmgs-page' ) ); ?>"><?php _e( 'Back to Settings Page', WSMGS_TEXT_DOMAIN ); ?></a>
    <?php endif; ?>
</div>