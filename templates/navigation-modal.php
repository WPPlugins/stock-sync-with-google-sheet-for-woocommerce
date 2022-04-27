<?php
    $configureMode = get_option( 'configureMode' ) ? true : false;

    if ( ! isSSGSProActive() ) {
        load_template(WSMGS_BASE_PATH . 'templates/promo_large.php', true);
    }
?>

<div class="container wsmgs_welcome_container">
    <h2 class="text-center"><?php _e( 'Welcome to Setup Page!', WSMGS_TEXT_DOMAIN ); ?></h2>

    <div class="welcome-meesage-wrap">
        <p><?php _e( '<b>Stock Sync With Google Sheet for WooCommerce</b> makes it easy to configure your Google Sheet.<br>Press the button and follow the steps to sync your product with Google Sheet!', WSMGS_TEXT_DOMAIN ); ?></p>
        <button class="wsmgs_button get_started_btn"><?php _e( 'Get started → ', WSMGS_TEXT_DOMAIN ); ?></button>
    </div>

    <a href="https://youtu.be/AE8lhjryLAc" target="_blank" rel="noopener noreferrer" class="settings_screen"><?php _e( 'Watch Video Tutorial', WSMGS_TEXT_DOMAIN ); ?></a>
</div>

<div class="container wsmgs_wizard_container">

    <div id="smartwizard">
        <ul class="nav">
            <li>
                <a class="nav-link" href="#step-1">
                    <div class="ssgs-wizard-step-serial">1</div>
                    <?php _e( 'Set URL', WSMGS_TEXT_DOMAIN ); ?>
                </a>
            </li>
            <li>
                <a class="nav-link" href="#step-2">
                    <div class="ssgs-wizard-step-serial">2</div>
                    <?php _e( 'Set ID', WSMGS_TEXT_DOMAIN ); ?>
                </a>
            </li>
            <li>
                <a class="nav-link" href="#step-3">
                    <div class="ssgs-wizard-step-serial">3</div>
                    <?php _e( 'Set Script Code', WSMGS_TEXT_DOMAIN ); ?>
                </a>
            </li>
            <li>
                <a class="nav-link" href="#step-4">
                    <div class="ssgs-wizard-step-serial">4</div>
                    <?php _e( 'Done', WSMGS_TEXT_DOMAIN ); ?>
                </a>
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

                    <h2><?php _e( 'Apply the Script Code', WSMGS_TEXT_DOMAIN ); ?> <a class="ssgs-open-video-link" target="_blank" title="Watch video" href="<?php echo SSGS_APP_SCRIPT_VIDEO_URL; ?>"><i class="fa-solid fa-video"></i></a></h2>
                    <p><?php _e( 'You need to add the Script Code in <code>Apps Script</code> section of your Google Sheet.
                        This is our plugin code to manage all the activities provided by our plugin.
                        Please follow the steps mentioned below', WSMGS_TEXT_DOMAIN ); ?></p>

                    <div class="step-3-rules">
                        <h3><?php _e( 'How to set up Script', WSMGS_TEXT_DOMAIN ); ?></h3>

                        <ul class="bot_guidelines">
                            <li><?php _e( 'Copy the Script Code below', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Then, go to <code>Extension</code> menu of your Google Sheet', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Click on <code>Apps Script</code>', WSMGS_TEXT_DOMAIN ); ?></li>
                            <li><?php _e( 'Now remove the existing code and paste your script code here & Save it.', WSMGS_TEXT_DOMAIN ); ?></li>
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
                            <div class="congratulations-icon-box">
                            <svg class="ssgs-conngo-done-icon scale-in-animator" viewBox="0 0 105 106" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <circle cx="52.412" cy="52.9291" r="52.2223" fill="#74D27D"/>
                                <path d="M71.6172 36.5869C71.8939 36.3046 72.2243 36.0802 72.5888 35.9271C72.9533 35.7739 73.3447 35.6951 73.7401 35.6951C74.1354 35.6951 74.5268 35.7739 74.8914 35.9271C75.2559 36.0802 75.5862 36.3046 75.8629 36.5869C77.0227 37.7589 77.0389 39.6526 75.9035 40.8448L51.9254 69.1902C51.6532 69.4892 51.3228 69.7295 50.9546 69.8963C50.5863 70.0632 50.1878 70.1532 49.7835 70.1608C49.3793 70.1684 48.9777 70.0934 48.6034 69.9405C48.2291 69.7876 47.89 69.5599 47.6067 69.2713L33.0163 54.4863C32.4536 53.9125 32.1384 53.1408 32.1384 52.3371C32.1384 51.5334 32.4536 50.7617 33.0163 50.1879C33.2931 49.9055 33.6234 49.6812 33.9879 49.528C34.3524 49.3749 34.7438 49.296 35.1392 49.296C35.5346 49.296 35.926 49.3749 36.2905 49.528C36.655 49.6812 36.9853 49.9055 37.2621 50.1879L49.6383 62.7304L71.5361 36.6761C71.5613 36.6448 71.5884 36.615 71.6172 36.5869Z" fill="white"/>
                            </svg>

                            <svg class="ssgs-conngo-pattern fade-in-animator" viewBox="0 0 328 282" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <g opacity="0.871591">
                                <path d="M214.84 53.0592L213.112 58.9982L218.11 62.4915L219.747 56.7179L214.84 53.0592Z" fill="#FFBB00"/>
                                </g>
                                <g opacity="0.387221">
                                <path d="M217.154 14.0396L211.353 11.8929L207.513 16.6296L213.155 18.6736L217.154 14.0396Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.766161">
                                <path d="M195.509 103.868L199.227 98.9245L195.788 93.8888L192.214 98.7096L195.509 103.868Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.871591">
                                <path d="M150.143 53.5002L150.084 59.6853L155.84 61.6979L155.856 55.6967L150.143 53.5002Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.576966">
                                <path d="M28.7181 81.1904L22.8923 83.2689L22.9893 89.3659L28.6275 87.3104L28.7181 81.1904Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.632723">
                                <path d="M120.036 2.4848L119.977 8.66992L125.733 10.6825L125.749 4.68133L120.036 2.4848Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.331689">
                                <path d="M315.483 84.0049L312.958 89.6518L317.432 93.7957L319.843 88.3003L315.483 84.0049Z" fill="#FFBB00"/>
                                </g>
                                <g opacity="0.975033">
                                <path d="M79.1209 125.162L83.587 129.441L88.9959 126.626L84.6343 122.504L79.1209 125.162Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.576966">
                                <path d="M231.155 111.568L226.699 115.858L229.295 121.376L233.589 117.184L231.155 111.568Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.476997">
                                <path d="M57.9204 93.5095L54.0134 98.3048L57.2541 103.47L61.0126 98.7917L57.9204 93.5095Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.971853">
                                <path d="M65.0114 24.8107L64.4043 30.9663L69.9594 33.4812L70.5072 27.505L65.0114 24.8107Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.331689">
                                <path d="M171.636 63.9334L169.111 69.5802L173.585 73.7242L175.996 68.2288L171.636 63.9334Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.995188">
                                <path d="M317.867 157.811L322.823 161.513L327.847 158.058L323.015 154.5L317.867 157.811Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.435251">
                                <path d="M72.9502 234.542L70.4259 240.189L74.8992 244.333L77.3106 238.837L72.9502 234.542Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.995188">
                                <path d="M0.371429 122.669L4.9961 126.776L10.2947 123.758L5.78043 119.804L0.371429 122.669Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.760369">
                                <path d="M302.439 195.481L298.697 200.406L302.111 205.459L305.709 200.655L302.439 195.481Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.970255">
                                <path d="M245.14 177.169L243.198 183.042L248.067 186.714L249.912 181.003L245.14 177.169Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.970255">
                                <path d="M40.2424 180.514L38.3003 186.387L43.1687 190.059L45.0137 184.348L40.2424 180.514Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.996879">
                                <path d="M85.4136 184.665L83.4162 190.519L88.2497 194.237L90.1485 188.544L85.4136 184.665Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.656623">
                                <path d="M89.5854 51.1611L92.1895 56.7716L98.252 56.1158L95.6879 50.6899L89.5854 51.1611Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.882281">
                                <path d="M122.292 214.474L119.774 220.123L124.251 224.263L126.657 218.765L122.292 214.474Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.760369">
                                <path d="M233.576 251.796L235.917 257.522L242.003 257.148L239.694 251.609L233.576 251.796Z" fill="#FFBB00"/>
                                </g>
                                <g opacity="0.539755">
                                <path d="M50.9151 215.332L45.0411 217.27L44.9912 223.368L50.6773 221.448L50.9151 215.332Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.28412">
                                <path d="M100.549 243.742L98.0245 249.389L102.498 253.533L104.909 248.037L100.549 243.742Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.241715">
                                <path d="M191.459 211.113L190.35 217.198L195.681 220.159L196.716 214.248L191.459 211.113Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.843544">
                                <path d="M186.942 244.181L186.883 250.366L192.639 252.378L192.655 246.377L186.942 244.181Z" fill="#FFBB00"/>
                                </g>
                                <g opacity="0.498525">
                                <path d="M254.441 193.271L250.438 188.555L244.768 190.8L248.683 195.348L254.441 193.271Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.966724">
                                <path d="M288.324 65.0984L293.929 67.7153L298.146 63.3108L292.691 60.8093L288.324 65.0984Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.896848">
                                <path d="M80.1909 13.6231L83.1322 19.0644L89.1434 18.0402L86.2533 12.7807L80.1909 13.6231Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.967725">
                                <path d="M2.20087 191.012L5.48619 196.253L11.419 194.844L8.1966 189.781L2.20087 191.012Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.981895">
                                <path d="M316.245 171.259L314.203 177.098L319.008 180.852L320.95 175.174L316.245 171.259Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.981895">
                                <path d="M72.0406 80.9369L69.9986 86.7755L74.8036 90.5298L76.7457 84.8516L72.0406 80.9369Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.996879">
                                <path d="M318.667 117.742L313.28 122.388L315.913 128.887L321.108 124.344L318.667 117.742Z" fill="#FFBB00"/>
                                </g>
                                <g opacity="0.996879">
                                <path d="M41.0094 142.832L35.6227 147.477L38.2552 153.977L43.4503 149.434L41.0094 142.832Z" fill="#FFBB00"/>
                                </g>
                                <g opacity="0.708654">
                                <path d="M122.877 86.769L126.48 80.6355L121.893 75.3309L118.439 81.3056L122.877 86.769Z" fill="#FFBB00"/>
                                </g>
                                <g opacity="0.400611">
                                <path d="M126.375 135.775L130.695 140.202L136.196 137.57L131.975 133.304L126.375 135.775Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.99617">
                                <path d="M246.691 86.8549L248.186 93.1751L254.561 93.779L253.067 87.6572L246.691 86.8549Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.918299">
                                <path d="M163.677 11.8595L169.034 8.76758L167.843 2.78729L162.666 5.82287L163.677 11.8595Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.760369">
                                <path d="M265.306 32.9006L260.915 37.257L263.593 42.7354L267.824 38.4794L265.306 32.9006Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.615954">
                                <path d="M259.775 131.638L263.079 136.867L269.007 135.436L265.766 130.385L259.775 131.638Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.700782">
                                <path d="M281.03 224.174L277.308 228.314L279.995 233.099L283.578 229.058L281.03 224.174Z" fill="#FF3363"/>
                                </g>
                                <g opacity="0.882281">
                                <path d="M34.8445 221.527L28.5202 224.783L29.5584 231.718L35.6726 228.517L34.8445 221.527Z" fill="#FFBB00"/>
                                </g>
                                <g opacity="0.843544">
                                <path d="M150.814 242.319L151.479 246.91L155.976 247.743L155.3 243.293L150.814 242.319Z" fill="#EAECFF"/>
                                </g>
                                <g opacity="0.424734">
                                <path d="M36.1521 43.0254L33.6278 48.6723L38.1011 52.8162L40.5125 47.3208L36.1521 43.0254Z" fill="#5E68C2"/>
                                </g>
                                <g opacity="0.450085">
                                <path d="M262.39 271.728L258.879 276.821L262.523 281.71L265.895 276.746L262.39 271.728Z" fill="#EAECFF"/>
                                </g>
                                </svg>
                            </div>
                            <h1><?php esc_html_e( 'Congratulations', WSMGS_TEXT_DOMAIN ); ?></h1>
                            <p class="sub-title"><?php esc_html_e( 'Successfully synced in your Google Sheet', WSMGS_TEXT_DOMAIN ); ?></p>

                            <button class="redirection_button ssgs-button"><?php esc_html_e( 'Done', WSMGS_TEXT_DOMAIN ); ?></button>

                            <?php if ( ! isSSGSProActive() ) : ?>
                                <p class="second-sub-title"><?php esc_html_e( 'Only 20 products can be synced with your current plan', WSMGS_TEXT_DOMAIN ); ?></p>
                                <p class="go-pro-link">
                                    <span class="display-promo"><?php esc_html_e( 'Sync Unlimited Products with Premium Features', WSMGS_TEXT_DOMAIN ); ?></span>
                                </p>
                            <?php endif; ?>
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