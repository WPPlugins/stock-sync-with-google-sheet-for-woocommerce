<?php

if ( ! class_exists( '\WPPOOL\Product' ) ) {
    require_once WSMGS_BASE_PATH . 'includes/lib/wppool.product.php';
}

$tableSync = new \WPPOOL\Product( 'stock_sync_with_google_sheet_for_woocommerce' );
$data      = $tableSync->offer();

$discountPercentage = '';

if ( ! empty( $data ) ) {
    $date = date( 'Y-m-d-H-i', strtotime( $data['counter_time'] ) );
    $date_parts = explode( '-', $date );

    $countdown_time = [
        'year'   => $date_parts[0],
        'month'  => $date_parts[1],
        'day'    => $date_parts[2],
        'hour'   => $date_parts[3],
        'minute' => $date_parts[4]
    ];

    $discountPercentage = $data['discount'];
}
?>


<div class="promo_large" style="opacity: 0; transition: all 0.5s ease-in-out;">
    <div class="promo_inner">

        <div class="popup-box">

            <div class="promo-header-icon">
                <img src="<?php echo WSMGS_BASE_URL . 'assets/public/images/promo/envelope.svg'; ?>" alt="">
            </div>

            <span class="large_promo_close">
                <?php require WSMGS_BASE_PATH . 'assets/public/images/promo/close.svg'?>
            </span>

            <div class="popup-content">
                <h2 class="promo-title-1"><?php esc_html_e( 'Unlock all features', '' ); ?></h2>

                <div class="promo-title-3" style="background-image: url(<?php echo WSMGS_BASE_URL . 'assets/public/images/promo/header-bg.svg'; ?>);">
                    <h4>up to</h4>
                    <h2><?php if ( 0 != $discountPercentage ) : ?>-<?php endif; ?> <span><?php echo esc_html($discountPercentage) ?></span>% OFF</h2>
                </div>

                <div class="promo-countdown">
                    <h3 class="promo-countdown-title">Deal ends in</h3>

                    <div id="offer_limit" data-limit="<?php echo $data['counter_time']; ?>">
                        <ul>
                            <li>
                                <p class="time">00</p>
                                <span>Days</span>
                            </li>
                            <li>
                                <p class="time">00</p>
                                <span>Hours</span>
                            </li>
                            <li>
                                <p class="time">00</p>
                                <span>Minutes</span>
                            </li>
                            <li>
                                <p class="time">00</p>
                                <span>Seconds</span>
                            </li>
                        </ul>
                    </div>

                    <a href="https://go.wppool.dev/dr8d" target="_blank" class="popup-button">Upgrade now</a>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
</style>


<?php if (!empty($countdown_time)) {?>
<script>
/* ****** new with fixt tiem ****** */
const offerTime = document.querySelector('#offer_limit').getAttribute('data-limit');
// formage days/hours/minutes/seconds
const newInterval = 3 * 24 * 60 * 60 * 1000;
let countDownTime = new Date(offerTime).getTime();
setInterval(() => {
    let now = new Date().getTime();
    let time = countDownTime - now;
    if (time <= 0) {
        countDownTime = countDownTime + newInterval
    }
}, 1);
setInterval(() => {
    let now = new Date().getTime();
    let time = countDownTime - now;
    let days = Math.floor(time / (1000 * 60 * 60 * 24));
    let hours = Math.floor((time % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
    let minutes = Math.floor((time % (1000 * 60 * 60)) / (1000 * 60));
    let seconds = Math.floor((time % (1000 * 60)) / 1000);
    const FormatMe = (n) => (n < 10) ? '0' + n : n;
    if (document.getElementById("offer_limit")) {
        document.getElementById("offer_limit").innerHTML = `
    <ul>
        <li><p class='time'>${FormatMe(days)}</p> <span>Days</span></li>
        <li><p class='time'>${FormatMe(hours)}</p> <span>Hours</span></li>
        <li><p class='time'>${FormatMe(minutes)}</p> <span>Minutes</span></li>
        <li><p class='time'>${FormatMe(seconds)}</p> <span>Seconds</span></li>
    </ul>
    `;
    }
}, 1000);
</script>

<?php }?>