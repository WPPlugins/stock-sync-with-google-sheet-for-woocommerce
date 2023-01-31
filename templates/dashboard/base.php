<?php

/**
 * Base template for dashboard.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.0.0
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit();
?>
<section class="ssgsw-wrapper" x-data="dashboard">

	<?php ssgsw()->load_template( 'dashboard/header' ); ?>

	<?php ssgsw()->load_template( 'dashboard/overview' ); ?>

	<?php ssgsw()->load_template( 'dashboard/settings' ); ?>

</section>