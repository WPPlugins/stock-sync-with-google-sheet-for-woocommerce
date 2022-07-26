<!-- settings tab  -->
<div class="ssgs-dashboard__tab bounceInRight" :class="{'active': isTab('settings')}">
    <div class="ssgs-admin">
        <div class="ssgs-dashboard__block">
            <h4 class="title"><?php _e('Preference', SSGSW_TEXT_DOMAIN); ?></h4>

            <div class="form-group">
                <label :class="forUltimate">
                    <div class="ssgs-check">
                        <input :disabled="!isPro" type="checkbox" name="add_products_from_sheet" class="check" x-model="option.add_products_from_sheet" :checked="option.add_products_from_sheet == 1" @change="save_checkbox_settings('add_products_from_sheet')">
                        <span class="switch"></span>
                    </div>
                    <span class="label-text"><?php _e('Add new products from Google Sheet', SSGSW_TEXT_DOMAIN); ?></span>
                    <span x-show="!isPro" class="ssgs-badge purple ssgsw-promo"><?php _e('Ultimate', SSGSW_TEXT_DOMAIN); ?></span>
                    
                </label>

                <div class="description">
                    <p><?php _e('Enable this feature to add new products from Google Sheet', SSGSW_TEXT_DOMAIN); ?></p>
                </div>
            </div>

            <!-- <div class="form-group">
                <label>
                    <div class="ssgs-check">
                        <input :disabled="!isPro" type="checkbox" name="feeze" class="check" x-model="option.freeze_headers" :checked="option.freeze_headers == 1" @change="save_checkbox_settings('freeze_headers')">
                        <span class="switch"></span>
                    </div>
                    <span :class="forUltimate" class="label-text"><?php _e('Freeze header on Google Sheet', SSGSW_TEXT_DOMAIN); ?></span>
                    <span x-show="!isPro" class="ssgs-badge purple ssgsw-promo"><?php _e('Ultimate', SSGSW_TEXT_DOMAIN); ?></span>
                    <span class="ssgs-badge green"><?php _e('New', SSGSW_TEXT_DOMAIN); ?></span>
                </label>

                <div class="description">
                    <p><?php _e('Enable this button to freeze the header of your connected Google Sheet', SSGSW_TEXT_DOMAIN); ?></p>
                </div>
            </div> -->
        </div>

        <div class="ssgs-dashboard__block">
            <h4 class="title"><?php _e('Google Sheet columns', SSGSW_TEXT_DOMAIN); ?></h4>

            <div class="form-group">
                <label :class="forUltimate">
                    <div class="ssgs-check">
                        <input :disabled="!isPro" type="checkbox" name="show_sku" class="check" x-model="option.show_sku" :checked="option.show_sku == 1" @change="save_checkbox_settings('show_sku')">
                        <span class="switch"></span>
                    </div>
                    <span class="label-text"><?php _e('Show SKU', SSGSW_TEXT_DOMAIN); ?></span>
                    <span x-show="!isPro" class="ssgs-badge purple"><?php _e('Ultimate', SSGSW_TEXT_DOMAIN); ?></span>
                   
                </label>

                <div class="description">
                    <p><?php _e('Enable this button to show the short SKU of the product in a column on the Google Sheets', SSGSW_TEXT_DOMAIN); ?></p>
                </div>
            </div>

            <div class="form-group">
                <label :class="forUltimate">
                    <div class="ssgs-check">
                        <input :disabled="!isPro" type="checkbox" name="show_short_description" class="check" x-model="option.show_short_description" :checked="option.show_short_description == 1" @change="save_checkbox_settings('show_short_description')">
                        <span class="switch"></span>
                    </div>
                    <span class="label-text"><?php _e('Show short description', SSGSW_TEXT_DOMAIN); ?></span>
                    <span x-show="!isPro" class="ssgs-badge purple"><?php _e('Ultimate', SSGSW_TEXT_DOMAIN); ?></span>
                   
                </label>

                <div class="description">
                    <p><?php _e('Enable this button to show the short description of the product in a column on the Google Sheets', SSGSW_TEXT_DOMAIN); ?></p>
                </div>
            </div>

            <div class="form-group">
                <label :class="forUltimate">
                    <div class="ssgs-check">
                        <input :disabled="!isPro" type="checkbox" name="show_attributes" class="check" x-model="option.show_attributes" :checked="option.show_attributes == 1" @change="save_checkbox_settings('show_attributes')">
                        <span class="switch"></span>
                    </div>
                    <span class="label-text"><?php _e('Show attributes', SSGSW_TEXT_DOMAIN); ?></span>
                    <span x-show="!isPro" class="ssgs-badge purple"><?php _e('Ultimate', SSGSW_TEXT_DOMAIN); ?></span>
                    <span class="ssgs-badge green"><?php _e('New', SSGSW_TEXT_DOMAIN); ?></span>
                </label>

                <div class="description">
                    <p><?php _e('Enable this button to show the product attributes in a column on the Google Sheets', SSGSW_TEXT_DOMAIN); ?></p>
                </div>
            </div>

            <div class="form-group">
                <label>
                    <div class="ssgs-check">
                        <input disabled type="checkbox" name="show_product_category" class="check" x-model="option.show_product_category" :checked="option.show_product_category == 1" @change="save_checkbox_settings('show_product_category')">
                        <span class="switch"></span>
                    </div>
                    <span  class="label-text"><?php _e('Show product category', SSGSW_TEXT_DOMAIN); ?></span>
                    <span x-show="!isPro" class="ssgs-badge purple"> <?php _e('Ultimate', SSGSW_TEXT_DOMAIN); ?></span>
                    <span class="ssgs-badge border-orange"><?php _e('Upcoming', SSGSW_TEXT_DOMAIN); ?></span>
                </label>

                <div class="description">
                    <p><?php _e('Enable this button to show the category of the product in a column on the Google Sheets', SSGSW_TEXT_DOMAIN); ?></p>
                </div>
            </div>

            <div class="form-group">
                <label>
                    <div class="ssgs-check">
                        <input disabled type="checkbox" name="show_total_sales" class="check" x-model="option.show_total_sales" :checked="option.show_total_sales == 1" @change="save_checkbox_settings('show_total_sales')">
                        <span class="switch"></span>
                    </div>
                    <span class="label-text"><?php _e('Show total sales count', SSGSW_TEXT_DOMAIN); ?></span>
                    <span x-show="!isPro" class="ssgs-badge purple"> <?php _e('Ultimate', SSGSW_TEXT_DOMAIN); ?></span>
                    <span class="ssgs-badge border-orange "><?php _e('Upcoming', SSGSW_TEXT_DOMAIN); ?></span>
                </label>

                <div class="description">
                    <p><?php _e('Enable this button to show the category of the product in a column on the Google Sheets', SSGSW_TEXT_DOMAIN); ?></p>
                </div>
            </div>
        </div>
    </div>
</div>