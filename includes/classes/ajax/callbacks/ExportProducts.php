<?php
namespace WSMGS\classes\ajax\callbacks;

defined('ABSPATH') || wp_die(__('You can\'t access this page', 'wsmgs'));

use WSMGS\classes\GlobalClass;

class ExportProducts {

    /**
     * @var array
     */
    public $output = [
        'status'  => 'error',
        'message' => "Server error"
    ];

    /**
     * @var mixed
     */
    public $reqData;

    /**
     * @var mixed
     */
    private $methods;

    private function isProActive() {
        return defined( 'SSGS_PRO_PLUGIN_VERSION' );
    }

    public function exportProducts() {

        try {
            if (sanitize_text_field($_POST['action']) !== 'wsmgs_export_product') {
                $this->output['status'] = 'error';
                $this->output['message'] = esc_html__('Action is not valid', WSMGS_TEXT_DOMAIN);
                wp_send_json_error($this->output, 400);
                wp_die();
            }

            // check if the google sheet is connected or not.
            if ( empty( get_option( 'sheetUrl' ) ) ) {
                $this->output['status'] = 'error';
                $this->output['message'] = esc_html__('Google Sheet is not connected.', WSMGS_TEXT_DOMAIN);
                wp_send_json_error($this->output, 400);
                wp_die();
            }

            // Assigne the global class to use its methods
            $this->methods = new GlobalClass();

            $this->reqData = $this->methods->sanitizeData($_POST);

            if (!wp_verify_nonce($this->reqData['wpNonce'], 'wsmgs_nonce')) {
                $this->output['status'] = 'error';
                $this->output['message'] = esc_html__('Invalid nonce', WSMGS_TEXT_DOMAIN);
                wp_send_json_error($this->output, 403);
                wp_die();
            };

            $failedAt = get_transient( 'wsmgs_export_sync_failed_at' );
            if ( $failedAt ) {
                throw new \Exception('Export products failed');
            }

            $this->initExport();
            delete_transient( 'wsmgs_export_products_failed' );
        } catch (\Throwable $error) {
            $failedAt = get_transient( 'wsmgs_export_sync_failed_at' );

            if ( ! $failedAt ) {
                $now = current_time( 'mysql' );
                $remaining = date( 'Y-m-d H:i:s', strtotime( $now ) + 300 );
                set_transient( 'wsmgs_export_sync_failed_at', $remaining, 300 );
                $failedAt = get_transient( 'wsmgs_export_sync_failed_at' );
            }

            $this->output['failedAt'] = $failedAt;
            $this->output['status'] = 'error';
            $this->output['message'] = __( 'The server is too busy please try again after few minutes.', WSMGS_TEXT_DOMAIN );
            wp_send_json_error($this->output, 429);
            wp_die();
        }
    }

    // Initialize the export of products in google sheet
    public function initExport() {
        $this->addSheetColumn();
        $this->insertProducts();
    }

    /**
     * Add the defined column in google sheet if first row is not found
     */
    public function addSheetColumn() {

        $args = [
            'sheetID' => $this->methods->getSheetId(get_option('sheetURL')),
            'tabName' => get_option('tabName')
        ];

        $columns = $this->methods->sheetColumns();
        $columns = array_values($columns);

        $sheetColumn = $this->methods->getSheetColumn($args);

        if (is_array($sheetColumn)) {
            $sheetColumn = array_merge(...$sheetColumn);
        }

        // if column is empty or column value is less then 8 then update the column
        if (empty($sheetColumn) || count($sheetColumn) < count($columns)) {

            $args['values'] = [$columns];

            $response = $this->methods->updateColumn($args);

            return $response;
        }

    }

    public function insertProducts() {
        if ( $this->isProActive() ) {
            require_once SSGS_PRO_PLUGIN_PATH . 'includes/Products.php';
            $products = new \SSGS\PRO\Products();
        } else {
            $products = new \WSMGS\classes\Products();
        }
        $products = $products->get();

        if (!$products || count($products) < 1) {
            $this->output['status'] = 'error';
            $this->output['message'] = esc_html__('Products not found to insert', WSMGS_TEXT_DOMAIN);
            wp_send_json_error($this->output, 400);
            wp_die();
        }

        $insertionValues = $this->methods->organizeInsertionValues($products);

        $productCount = count($insertionValues);

        $args = [
            'sheetID' => $this->methods->getSheetId(get_option('sheetUrl')),
            'tabName' => get_option('tabName'),
            'values'  => $insertionValues
        ];

        try {

            $response = $this->methods->insertData($args);

            $this->output['status'] = 'success';

            $this->output['message'] = esc_html__($productCount . ' products exported in google sheet', WSMGS_TEXT_DOMAIN);

            if ($productCount === 0) {
                $this->output['message'] = esc_html__('Successful', WSMGS_TEXT_DOMAIN);
            }

            wp_send_json_success($this->output, 201);
            wp_die();

        } catch (\Throwable $error) {
            $this->output['message'] = $error->getMessage();
            wp_send_json_error($this->output, $error->getCode());
        }
    }
}