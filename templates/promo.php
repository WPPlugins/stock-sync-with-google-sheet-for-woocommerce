<div class="ssgsw-wrapper">
	<div id="ssgsw-promo" class="ssgs-popup" style="display: none">
		<div class="popup-overlay close-promo"></div>
		<div class="content text-center">
			<button class="ssgs-close close-promo" @click="open = false"></button>

			<div class="special-offer"><?php esc_html_e('Special Offer', SSGSW_TEXT_DOMAIN); ?></div>

			<h2 class="title"><?php esc_html_e('Unlock all features', SSGSW_TEXT_DOMAIN); ?></h2>

			<figure class="popup">
				<div class="text">
					<span class="discount-text">
					<?php echo esc_html($offer['discount'] ?? 85); ?>
					</span>
					<div class="additional-text">
						<span>%</span>
						<span><?php esc_html_e('OFF', SSGSW_TEXT_DOMAIN); ?></span>
					</div>
				</div>
			</figure>

			<div id="ssgsw_counter" data-validity="<?php echo esc_html($offer['counter_time']); ?>"></div>

			<a href="https://go.wppool.dev/dr8d" target="_blank" class="ssgs-btn gradient"><?php esc_html_e('Get Ultimate', SSGSW_TEXT_DOMAIN); ?></a>
		</div>
	</div>
</div>