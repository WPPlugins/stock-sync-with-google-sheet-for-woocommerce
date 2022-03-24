<?php global $wsmgsGlobal;?>

<div class="wsmgs_description">
    <div class="bot-code-container-header">
        <h2><?php _e( 'Get the ID to give <code>editor</code> access', WSMGS_TEXT_DOMAIN ); ?></h2>
        <p><?php _e( 'You need to add this ID in your Google Sheet by giving <code>editor</code> access. Thus this plugin can control your sheet to sync<br/> your WooCommerce products.', WSMGS_TEXT_DOMAIN ); ?></p>
    </div>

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
</div>


<div class="wsmgs_description">
    <div class="script-container-header">
        <h2><?php _e( 'Apply the Script Code', WSMGS_TEXT_DOMAIN ); ?> 
            <a class="ssgs-open-video-link" target="_blank" title="Watch video" href="https://www.youtube.com/watch?v=oVHmo4mt8QY">
                <i class="fa-solid fa-video"></i>
            </a>
        </h2>
        <p><?php _e( 'You need to add the Script Code in <code>Apps Script</code> section of your Google Sheet.
            This is our plugin code to manage all the activities provided by our plugin.
            <br/>Please follow the steps mentioned below', WSMGS_TEXT_DOMAIN ); ?></p>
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
</div>