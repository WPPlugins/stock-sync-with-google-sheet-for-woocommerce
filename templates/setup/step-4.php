<div class="ssgs-tab__pane" :class="{'active' : isStep(4), 'bounceInRight' : state.doingNext, 'bounceInLeft' : state.doingPrev}">
	<div class="place-code" :class="{'active' : isFirstScreen, 'bounceInRight' : state.doingNext, 'bounceInLeft' : state.doingPrev}">
		<div class="entry-title text-center">
			<h3 class="title"><?php esc_html_e( 'Add Script Code on Editor', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/copy-appscript.png'; ?>" alt="" /></span></span></h3>
		</div>

		<div class="ssgs-clipboard medium">
			<input type="text" readonly @click.prevent="copyAppsScript" value="**This is your Apps Script code. Click to copy and paste accordingly..." class="ssgs-input" id="clipboard-input-code">
			<span class="ssgs-tooltip">
				<button class="ssgs-btn" @click.prevent="copyAppsScript" @mouseover="state.copied_apps_script = false"><?php esc_html_e( 'Copy code', SSGSW_TEXT_DOMAIN ); ?></button>
				<span class="tooltiptext" id="tooltiptext-code" x-text="state.copied_apps_script ? '<?php esc_html_e( 'Copied to clipboard', SSGSW_TEXT_DOMAIN ); ?>' : '<?php esc_html_e( 'Copy to clipboard', SSGSW_TEXT_DOMAIN ); ?>'"></span>
			</span>
		</div>

		<div class="ssgs-row">
			<div class="ssgs-column">
				<div class="content">
					<ol>
						<li><?php esc_html_e( 'Copy the Script Code from the box', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/copy-appscript.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Go to your Google Sheet and click on the', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( 'Extension', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'menu', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/extenstion-menu.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Click on', SSGSW_TEXT_DOMAIN ); ?> <i class="ssgs-script"></i> <?php esc_html_e( 'Apps Script', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/click-appscript.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Now remove the existing code and paste the Script Code here', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/remove-existing-code.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Finally, don’t forget to', SSGSW_TEXT_DOMAIN ); ?> <strong>save</strong> <?php esc_html_e( 'the code. Then click on', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><i class="ssgs-run"></i> <?php esc_html_e( 'Run', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'button', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/click-save.png'; ?>" alt="" /></span></span></li>
					</ol>
				</div>
			</div>

			<div class="ssgs-column">
				<div class="ssgs-video-wrapper">
					<h4 class="title"><?php esc_html_e( 'How to add Apps Script?', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( '1:10', SSGSW_TEXT_DOMAIN ); ?></span></h4>

					<div class="sgss-video play-icon" data-play="https://www.youtube.com/watch?v=-vjgYEPnKY8">
						<img src="<?php echo SSGSW_PUBLIC  . '/images/video.jpg'; ?>" alt="">
					</div>
				</div>
			</div>
		</div>

		<div class="form-group">
			<label for="place_code"><input type="checkbox" name="place_code" id="place_code" x-model="state.pasted_apps_script"><?php esc_html_e( "I've placed the code and clicked on", SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><i class="ssgs-run"></i> <?php esc_html_e( 'Run', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'button', SSGSW_TEXT_DOMAIN ); ?></label>
		</div>
	</div><!-- /First Step - Place Code -->

	<div class="trigger-permissions" :class="{'active' : !isFirstScreen, 'bounceInRight' : state.doingNext, 'bounceInLeft' : state.doingPrev}">
		<div class="entry-title text-center">
			<h3 class="title"><?php esc_html_e( 'Add Trigger', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/add-trigger.png'; ?>" alt="" /></span></span></h3>
		</div>

		<div class="ssgs-row">
			<div class="ssgs-column">
				<div class="content">
					<ol>
						<li><?php esc_html_e( 'Go to', SSGSW_TEXT_DOMAIN ); ?><span class="ssgs-badge gray"><i class="ssgs-clock"></i> <?php esc_html_e( 'Triggers', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'menu', SSGSW_TEXT_DOMAIN ); ?><span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/add-trigger.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Click on', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge round"><?php esc_html_e( '+ Add Trigger', SSGSW_TEXT_DOMAIN ); ?> </span><?php esc_html_e( 'button', SSGSW_TEXT_DOMAIN ); ?><span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/go-to-trigger-menu.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Find the', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( 'Choose which function to run', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'dropdown menu, and select', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( 'onEdit', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'option', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/choose-on-edit.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Find the', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( 'Select event type', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'dropdown menu, and select', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( 'On edit', SSGSW_TEXT_DOMAIN ); ?></span> <?php esc_html_e( 'option', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/choose-on-edit-bottom.png'; ?>" alt="" /></span></span></li>
						<li><?php esc_html_e( 'Click', SSGSW_TEXT_DOMAIN ); ?> <strong><?php esc_html_e( 'Save', SSGSW_TEXT_DOMAIN ); ?></strong> <?php esc_html_e( 'button. If you are doing it for the first time, a popup will appear asking your permission. Make sure popups are not blocked in your browser', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-tooltip"><i class="ssgs-help"></i><span><img src="<?php echo SSGSW_PUBLIC  . '/images/save-trigger.png'; ?>" alt="" /></span></span></li>
					</ol>

					<h5><?php esc_html_e( 'Watch the video if you need', SSGSW_TEXT_DOMAIN ); ?></h5>
				</div>
			</div>

			<div class="ssgs-column">
				<div class="ssgs-video-wrapper">
					<h4 class="title"><?php esc_html_e( 'How to add Apps Script?', SSGSW_TEXT_DOMAIN ); ?> <span class="ssgs-badge gray"><?php esc_html_e( '1:10', SSGSW_TEXT_DOMAIN ); ?></span></h4>

					<div class="sgss-video play-icon" data-play="https://www.youtube.com/watch?v=vROnACbhfbw">
						<img src="<?php echo SSGSW_PUBLIC  . '/images/video.jpg'; ?>" alt="">
					</div>
				</div>
			</div>
		</div>

		<div class="form-group">
			<label for="trigger_permissions"><input type="checkbox" name="trigger_permissions" id="trigger_permissions" x-model="state.triggered_apps_script"><?php esc_html_e( 'I’ve added the trigger and gave permissions', SSGSW_TEXT_DOMAIN ); ?></label>
		</div>
	</div><!-- /Second Step - Add Trigger -->

</div><!-- /Configure Apps Script -->