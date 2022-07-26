<!-- welcome screen  -->
<div class="start-setup text-center" x-show="!state.setupStarted" x-transition.delay>
	<figure class="media">
		<img src="<?php echo SSGSW_PUBLIC  . '/images/welcome.png'; ?>" alt="">
	</figure>

	<div class="content">
		<h3 class="title"><?php esc_html_e('Welcome to setup page', SSGSW_TEXT_DOMAIN); ?></h3>
		<p class="description"><?php esc_html_e('Stock Sync with Google Sheet for WooCommerce makes it easy to configure your Google Sheet. Press the button and follow the steps to sync your products with Google Sheet', SSGSW_TEXT_DOMAIN); ?></p>
		<button @click.prevent="state.setupStarted = true" class="ssgs-btn blue"><?php esc_html_e('Start setup', SSGSW_TEXT_DOMAIN); ?></button>

		<div class="setup-video-link">
			<a target="_blank" href="https://www.youtube.com/watch?v=9KJCbed6N8U"><?php echo esc_html__('Watch video tutorial', SSGSW_TEXT_DOMAIN); ?></a>
		</div>
	</div>
</div><!-- First Setup Widget -->