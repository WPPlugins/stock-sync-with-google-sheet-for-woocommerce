<!-- when woocommerce is not installed or activated  -->
<div class="ssgs-popup bg-none" style="display: none" x-show="!is_woocommerce_activated">
    <div class="popup-overlay">
    </div>
    <div class="content text-center">

        <figure class="media">
            <img src="<?php echo SSGSW_PUBLIC . 'images/woo.svg'; ?>" alt="">
        </figure>

        <h3 x-show="!state.activatingWooCommerce" class="title" x-text="(is_woocommerce_installed ? '<?php esc_html_e( 'Activate', SSGSW_TEXT_DOMAIN ); ?>' : '<?php esc_html_e( 'Install and activate', SSGSW_TEXT_DOMAIN ); ?>') + ' WooCommerce'"><?php esc_html_e( 'Install and activate WooCommerce', SSGSW_TEXT_DOMAIN ); ?></h3>

        <div class="text" x-show="!state.activatingWooCommerce">
            <p><?php esc_html_e( 'The plugin only works when WooCommerce is', SSGSW_TEXT_DOMAIN ); ?> <span x-show="!is_woocommerce_installed"><strong><?php esc_html_e( 'installed and', SSGSW_TEXT_DOMAIN ); ?></strong></span>
            <strong><?php esc_html_e( 'activated', SSGSW_TEXT_DOMAIN ); ?></strong></p>
        </div>

        <div x-show="state.activatingWooCommerce" class="ssgsw_flex_loader">
            <div>
                <div class="loader"></div>
            </div><?php _e( 'Activating WooCommerce... <br> This may take a couple of seconds.', SSGSW_TEXT_DOMAIN ); ?><span x-show="is_woocommerce_activated">✔</span>
        </div>

        <a x-show="!state.activatingWooCommerce" href="#" @click.prevent="activateWooCommerce()" class="ssgs-btn flex-button" x-html="(is_woocommerce_installed ? '<?php esc_html_e( 'Activate', SSGSW_TEXT_DOMAIN ); ?>' : '<?php esc_html_e( 'Install & activate', SSGSW_TEXT_DOMAIN ); ?>')"></a>
    </div>
</div>