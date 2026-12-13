<?php
if ( ! defined( 'ABSPATH' ) ) exit;

 global $WCFM, $wp_query;

 ?>
 <div class="collapse wcfm-collapse" id="wcfm_build_listing">
 	<div class="wcfm-page-headig">
         <span class="wcfmfa fa-comment-alt"></span>
 		<span class="wcfm-page-heading-text"></span>
 		
 	</div>
 	<div class="wcfm-collapse-content">
 		<div id="wcfm_page_load"></div>
 		<?php do_action( 'before_wcfm_build' ); ?>
 	  <div class="wcfm-clearfix"></div><br /> 
 		
 		<div class="wcfm-container1">
 			<div id="wcfm_build_listing_expander1" class="wcfm-content1">
 				
                 <?php
                 /**
                  * Load flexStock setting
                  *
                  * @version 1.0.0
                  */
                     do_action('flex_stock_vendor_setting');
                 ?> 
 			<div class="wcfm-clearfix"></div>
 		</div>
 	
 		<div class="wcfm-clearfix">
 		</div>
 		<?php
 		    do_action( 'after_wcfm_build' );
 		
 		?>
 	</div>
 </div>