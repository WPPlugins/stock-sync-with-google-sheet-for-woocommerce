<div class="ssgs-tab__pane" :class="{'active' : isStep(3), 'bounceInRight' : state.doingNext, 'bounceInLeft' : state.doingPrev}">
	<div class="access-email-id">
		<div class="entry-title text-center">
			<h3 class="title">
				<?php
					printf(
						'%1$s <span class="ssgs-badge gray">%2$s</span> %3$s <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="%4$s" alt="" /></span></span>',
						__( 'Give', SSGSW_TEXT_DOMAIN ),
						__( 'Editor', SSGSW_TEXT_DOMAIN ),
						__( 'access to the following ID', SSGSW_TEXT_DOMAIN ),
						SSGSW_PUBLIC  . '/images/give-editor-access.png'
					);
				?>
			</h3>
		</div>

		<div class="ssgs-clipboard">
			<input type="text" readonly @click.prevent="copyServiceAccountEmail" :value="credentials ? credentials.client_email : false" class="ssgs-input" id="clipboard-input-id">
			<span class="ssgs-tooltip">
				<button class="ssgs-btn" @click.prevent="copyServiceAccountEmail" @mouseover="state.copied_client_email = false"><?php esc_html_e( 'Copy', SSGSW_TEXT_DOMAIN ); ?></button>
				<span class="tooltiptext" id="tooltiptext-id" x-text="state.copied_client_email ? '<?php esc_html_e( 'Copied to Clipboard', SSGSW_TEXT_DOMAIN ); ?>' : '<?php esc_html_e( 'Copy to clipboard', SSGSW_TEXT_DOMAIN ); ?>'"></span>
			</span>
		</div>

		<div class="ssgs-row align-items-center">
			<div class="ssgs-column">
				<div class="content">
					<ol>
						<li><?php esc_html_e( 'Copy the email ID from the box', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/give-editor-access.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Then, go to your Google Sheet & click', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge green"><i class="ssgs-link-share"></i> <?php esc_html_e( 'Share', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'button at the top-right position', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/share-access.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Paste the Email ID that you copied and give', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( 'Editor', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'access', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/paste-email-to-editor-access.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Then, click the', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge"><?php esc_html_e( 'Send', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'or', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge"><?php esc_html_e( 'Share', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'button to confirm', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/click-send-button.png'; ?>" alt="" /></span></span></li>
					</ol>
				</div>
			</div>

			<div class="ssgs-column">
				<div class="ssgs-video-wrapper">
					<h4 class="title"><?php esc_html_e( 'How to set editor access?', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( '1:10', SSGSW_TEXT_DOMAIN ); ?></span></h4>

					<div class="sgss-video play-icon" data-play="https://youtu.be/bUL4tJFc7kY">
					<img src="<?php echo SSGSW_PUBLIC  . '/images/thumbnails/editor-access.png'; ?>" alt="">
					</div>
				</div>
			</div>
		</div>

		<div class="form-group">
			<label for="access_email_id"><input type="checkbox" name="access_email_id" id="access_email_id" x-model="state.given_editor_access"><?php esc_html_e( "I've given", SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( 'Editor', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'access to this email ID', SSGSW_TEXT_DOMAIN ); ?></label>
		</div>
	</div>
</div><!-- /Set ID -->