<!-- Tab header  -->
<div class="ssgs-admin">
    <div class="ssgs-dashboard__header">
        <ul class="ssgs-dashboard__nav">
            <li class="ssgs-dashboard__nav-link" :class="{'active' : 'dashboard' === state.currentTab }" @click.prevent="setTab('dashboard')"><a href="#"><i class="ssgs-dashboard"></i><?php _e('Dashboard', SSGSW_TEXT_DOMAIN); ?></a></li>
            <li class="ssgs-dashboard__nav-link" :class="{'active' : 'settings' === state.currentTab }" @click.prevent="setTab('settings')"><a href="#"><i class="ssgs-settings"></i><?php _e('Settings', SSGSW_TEXT_DOMAIN); ?></a></li>
        </ul>

        <ul class="ssgs-dashboard-help">
            <li><a href="https://www.youtube.com/watch?v=JPD5pW3XZSk&list=PLd6WEu38CQSw6ZVvXL_UlR7ZIzlFL_uLx" target="_blank"><i class="ssgs-video"></i><?php _e('Video tutorial', SSGSW_TEXT_DOMAIN); ?></a></li>
            <li class="gradient force-flex" :class="{'no-padding' : isPro}">
                <a href="javascript:;" class="ssgsw_changelogs_trigger" @click.prevent="toggleChangelogs">🤩 <?php _e('What\'s new?', SSGSW_TEXT_DOMAIN); ?> </a>
                <div id="ssgsw_changelogs"></div>
            </li>
        </ul>
    </div>
</div>