<?php

/**
 * Class Sheet
 * includes/model/Sheet.php
 * 
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

use Google\Service\Analytics\Columns;

defined('ABSPATH') or die('No script kiddies please!');

if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\Sheet")) {

    class Sheet extends Base
    {

        protected $credentials = null;
        protected $sheet_id = null;
        protected $sheet_tab = null;

        /**
         * Sheet constructor.
         */

        public function __construct($sheet_id = null, $sheet_tab = null)
        {

            /**
             * Check if plugin is ready to use
             */

            if (ssgsw()->is_plugin_ready() == false) {
                throw new \Exception('Plugin is not ready to use.');
                return false;
            }


            /**
             * Default credentials 
             */
            $this->credentials = ssgsw_get_option('credentials');
            /**
             * The Spreadsheet  
             */

            $this->spreadsheet_id = $sheet_id ?? ssgsw_get_option('spreadsheet_id');

            /**
             * Single Sheet
             */
            $this->sheet_tab = $sheet_tab ?? ssgsw_get_option('sheet_tab');
            $this->sheet_id = $sheet_tab ?? ssgsw_get_option('sheet_id');
        }

        /**
         * Set Sheet ID
         */

        public function setID($spreadsheet_id = null)
        {
            if ($spreadsheet_id) $this->spreadsheet_id = $spreadsheet_id;

            return $this;
        }

        /**
         * Set Sheet Tab 
         */

        public function setTab($sheet_tab = null)
        {
            if ($sheet_tab) $this->sheet_tab = $sheet_tab;

            return $this;
        }

        /**
         * Instantiate Google Cloud API Client Service
         */
        protected function GoogleService()
        {


            try { 
                $client = new \Google_Client();
                $client->setApplicationName('Stock Sync With Google Sheet For Woocommerce 2');
                $client->setScopes(\Google_Service_Sheets::SPREADSHEETS);
                $client->setAuthConfig($this->credentials);
                $client->setAccessType('offline');

                $service = new \Google_Service_Sheets($client);

                return $service;
            } catch (\Throwable $error) {

                return $error;
                // return false;
            }
        }

        /**
         * Get ranged values from google sheet
         */
        public function get_values($range = null, $dimension = "ROWS", $sheet_tab = null)
        {

            if (!$range) return false;

            if (!$sheet_tab) $sheet_tab = $this->sheet_tab;
            else $this->sheet_tab = $sheet_tab;

            try {
                $range =  $this->sheet_tab . '!' . $range;
                $service =  $this->GoogleService();
                $response = $service->spreadsheets_values->get($this->spreadsheet_id, $range, ['majorDimension' => $dimension]);
                $values = $response->getValues();
                return $values;
            } catch (\Throwable $error) {
                return false;
            }
        }

        /**
         * Get a single value from google sheet 
         */
        function get_rows($range = null, $sheet_tab = null)
        {
            if (!$range) return false;
            return $this->get_values($range, "ROWS", $sheet_tab);
        }

        /**
         * Get a single value from google sheet 
         */
        function get_columns($range = null, $sheet_tab = null)
        {
            if (!$range) return false;
            return $this->get_values($range, "COLUMNS", $sheet_tab);
        }

        /**
         * Update values in google sheet
         */
        public function update_values($range = null, $values = null, $dimension = null)
        {

            if (!$range || !$values) return false;
 
            try {

                $service = $this->GoogleService();

                // clear sheet

                $clear_range = $this->sheet_tab . '!A1:Z';
                $clear_body = new \Google_Service_Sheets_ClearValuesRequest();
                $clear_response = $service->spreadsheets_values->clear($this->spreadsheet_id, $clear_range, $clear_body);


                // update values
                $body = new \Google_Service_Sheets_ValueRange([
                    'values' => $values,
                ]);

                $params = [
                    'valueInputOption' => 'RAW',
                ];

                if ($dimension) $body->setMajorDimension($dimension);

                $range = $this->sheet_tab . '!' . $range;
                $response = $service->spreadsheets_values->update($this->spreadsheet_id, $range, $body, $params);

                return $response;
            } catch (\Throwable $error) {
                return $error;
            }
        }

        /**
         * Update a single value in google sheet
         */

        public function update_row_values($range = null, $values = null)
        {

            if (!$range || !$values) return false; 
 
            return $this->update_values($range, $values, "ROWS");
        }

        /**
         * Update a single value in google sheet
         */

        public function update_row_columns($range = null, $values = null)
        {
            if (!$range || !$values) return false;
            return $this->update_values($range, $values, "COLUMNS");
        }



        /**
         * Initialize Google Sheet
         */
        function initialize()
        {

            $service = $this->GoogleService(); 

           

            try { 

                $response = $service->spreadsheets->get($this->spreadsheet_id);
               

                # get all sheet from the spreadsheet
                try {
                    $sheets = $response->getSheets();
                } catch (\Throwable $error) {
                    return $error;
                }
 
                $sheet = array_filter($sheets, function ($sheet) {
                    return $sheet->properties->title == $this->sheet_tab;
                });

                /**
                 * Getting Sheet ID of working sheet
                 */
                if (!$sheet) {

                    // if no sheet title matched, create new one with the title of the sheet
                    $response = $this->create_sheet_tab($this->sheet_tab);

                    $sheet = $response->replies[0]->addSheet;
                } else {
                    $sheet = array_values($sheet)[0];
                } 

                /**
                 * Save working Sheet ID to database for later use
                 */

                ssgsw_update_option('sheet_id', $sheet->properties->sheetId);
                // return $sheet->properties->sheetId;


                $updated = $this->sync_sheet_headers($this->sheet_tab);
                return $updated;

                // return $sheets;
            } catch (\Exception $e) {
                throw new \Exception(__("Unable to access Google Sheet. Please check required permissions.", SSGSW_TEXT_DOMAIN));
                error_log($e->getMessage()); 
            }
        }

        /**
         * Create a new sheet
         */

        function create_sheet_tab($sheetName = null)
        {
            if (!$sheetName) $sheetName = $this->sheet_tab;

            $service = $this->GoogleService();

            try {

                $response = $service->spreadsheets->batchUpdate($this->spreadsheet_id, new \Google_Service_Sheets_BatchUpdateSpreadsheetRequest([
                    'requests' => [
                        new \Google_Service_Sheets_Request([
                            'addSheet' => new \Google_Service_Sheets_AddSheetRequest([
                                'properties' => new \Google_Service_Sheets_SheetProperties([
                                    'title' => $sheetName
                                ])
                            ]),
                        ])
                    ]
                ]));

                return $response;
            } catch (\Exception $e) {
                return false;
            }
        }

        /**
         * Update sheet headers
         */

        function sync_sheet_headers()
        { 
            try {

                $this->load_model('Column');
                $column = new Column;
                $keys = $column->get_column_names();

                $response = $this->update_row_values('A1', [$keys]);

                return $response;
            } catch (\Exception $e) {
                return false;
            }
        }

        /**
         * Reset sheet
         */

        function reset_sheet()
        {
            try {
                // clear all values
                $service = $this->GoogleService();
                $requestBody = new \Google_Service_Sheets_ClearValuesRequest();
                $response = $service->spreadsheets_values->clear($this->spreadsheet_id, $this->sheet_tab . '!A2:Z', $requestBody);

                return $response;
            } catch (\Exception $e) {
                return $e;
            }
        }

        /**
         * Freeze headers 
         */

        function freeze_headers($freeze = true)
        {
            // return $this->sheet_tab;
            try {
                $service = $this->GoogleService();
                $requestBody = new \Google_Service_Sheets_UpdateSheetPropertiesRequest([
                    'properties' => new \Google_Service_Sheets_SheetProperties([
                        'sheetId' => $this->sheet_id,
                        'gridProperties' => new \Google_Service_Sheets_GridProperties([
                            'frozenRowCount' => $freeze ? 1 : 0,
                            'frozenColumnCount' => $freeze ? 1 : 0
                        ])
                    ]),
                    'fields' => 'gridProperties.frozenRowCount,gridProperties.frozenColumnCount'
                ]);

                $response = $service->spreadsheets->batchUpdate($this->spreadsheet_id, new \Google_Service_Sheets_BatchUpdateSpreadsheetRequest([
                    'requests' => [
                        new \Google_Service_Sheets_Request([
                            'updateSheetProperties' => $requestBody
                        ])
                    ]
                ]));
                return $response;
            } catch (\Exception $e) {
                return $e;
            }
        }
    }
}
