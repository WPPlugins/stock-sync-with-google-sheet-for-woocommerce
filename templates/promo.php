<div class="ssgsw-wrapper">
	<div id="ssgsw-promo" class="ssgs-popup" style="display: none">
		<div class="popup-overlay close-promo"></div>
		<div class="content text-center">
			<button class="ssgs-close close-promo" @click="open = false"></button>

			<div class="special-offer">Special Offer</div>

			<h2 class="title">Unlock all features</h2>

			<figure class="media">
				<?php if ($offer['campaign'] == 1) : ?>
					<img src="<?php echo empty($offer['campaign_image']) ? SSGSW_PUBLIC . '/images/offers.png' : $offer['campaign_image']; ?>" alt="">
				<?php else : ?>
					<img src="<?php echo empty($offer['discount_image']) ? SSGSW_PUBLIC . '/images/offers.png' : $offer['discount_image']; ?>" alt="">
				<?php endif; ?>
			</figure>

			<div id="ssgsw_counter" data-validity="<?php echo $offer['counter_time']; ?>"></div>

			<a href="https://go.wppool.dev/dr8d" target="_blank" class="ssgs-btn gradient">Get Ultimate</a>
		</div>
	</div>
</div>