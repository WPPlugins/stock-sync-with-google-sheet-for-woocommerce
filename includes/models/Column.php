<?php

/**
 * Class Column
 * includes/model/Column.php
 * 
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');

if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\Column")) {

    final class Column extends Base
    {

        /**
         * Column properties 
         */

        public function get_all_columns()
        {
            $columns = [
                'ID' => [
                    'label' => __('ID', SSGSW_TEXT_DOMAIN),
                    'type' => 'field',
                ],
                'product_type' => [
                    'label' => __('Type', SSGSW_TEXT_DOMAIN),                   
                    'type' => 'term',
                ],
                'post_title' => [
                    'label' => __('Name', SSGSW_TEXT_DOMAIN), 
                    'type' => 'field',
                ],
                '_stock' => [
                    'label' => __('Stock', SSGSW_TEXT_DOMAIN), 
                    'type' => 'meta',
                ],
                '_stock_status' => [
                    'label' => __('Stock Status', SSGSW_TEXT_DOMAIN),
                    'column' => false,
                    'type' => 'meta',
                ],                
                '_regular_price' => [
                    'label' => __('Regular price', SSGSW_TEXT_DOMAIN),
                    'update' => true,
                    'type' => 'meta',
                ],
                '_sale_price' => [
                    'label' => __('Sale price', SSGSW_TEXT_DOMAIN), 
                    'type' => 'meta',
                ],

            ];

            return apply_filters('ssgsw_columns', $columns);
        }

        /**
         * Get Editable Columns 
         */
        public function get_columns()
        {
            $columns = $this->get_all_columns();


            $show_short_description    = true == (bool) ssgsw_get_option('show_short_description');
            $show_product_category    = true == (bool) ssgsw_get_option('show_product_category');
            $show_total_sales = true == (bool) ssgsw_get_option('show_total_sales');
            $show_sku = true == (bool) ssgsw_get_option('show_sku');
            $show_attributes = true == (bool) ssgsw_get_option('show_attributes');

            // return $columns;

            if (!$this->app->is_ultimate_license_activated() || !$show_short_description) {
                unset($columns['post_excerpt']);
            }

            if (!$this->app->is_ultimate_license_activated() || !$show_product_category) {
                unset($columns['product_cat']);
            }

            if (!$this->app->is_ultimate_license_activated() || !$show_total_sales) {
                unset($columns['total_sales']);
            }

            if (!$this->app->is_ultimate_license_activated() || !$show_sku) {
                unset($columns['_sku']);
            }

            if (!$this->app->is_ultimate_license_activated() || !$show_attributes) {
                unset($columns['_product_attributes']);
            }

            return $columns;
        }


        /**
         * Get Editable Column Keys
         */

        public function get_column_keys()
        {
            $columns = array_filter($this->get_columns(), function ($column) {
                return $column['column'] !== false;
            });

            $keys = array_keys($columns);

            return $keys;
        }

        /**
         * Get Editable Column Values
         */

        public function get_column_names()
        {
            $columns = array_filter($this->get_columns(), function ($column) {
                return $column['column'] !== false;
            });

            $values = array_column(array_values($columns), 'label');

            return $values;
        }

        /**
         * Get column keys for query
         */

        public function get_queryable_columns()
        {
            $columns = $this->get_columns(); 

            $columns = array_filter($columns, function ($column) {
                return $column['query'] !== false;
            });

            return $columns;
        }

        /**
         * Get column keys for query
         */

        public function get_queryable_column_keys()
        {
            $columns = $this->get_queryable_columns();

            $keys = array_keys($columns);

            return $keys;
        }


        /**
         * Get queryable fields
         */

        public function get_queryable_fields()
        {
            $columns = $this->get_queryable_columns();

            $columns = array_filter($columns, function ($column) {
                return 'field' == $column['type'];
            });

            return array_keys($columns);
        }

        /**
         * Get queryable meta fields
         */

        public function get_queryable_metas()
        {
            $columns = $this->get_queryable_columns();

            $columns = array_filter($columns, function ($column) {
                return 'meta' == $column['type'];
            });
 

            return apply_filters('ssgsw_queryable_metas', $columns);
        }

        /**
         * Get queryable term fields
         */

        public function get_queryable_taxonomies()
        {
            $columns = $this->get_queryable_columns();

            $columns = array_filter($columns, function ($column) {
                return 'term' == $column['type'];
            });

            return array_keys($columns);
        }

        /**
         * Init Getter and Setter Hooks
         */

        public function get_stock_status($stockId = 'instock', $reverse = false)
        {
            if (is_numeric($stockId)) return (int) $stockId;

            if ($reverse) {
                $stockId = strtolower($stockId);
                return str_replace(' ', '', $stockId);
            }

            $stocks = [
                'instock' => __('In Stock', SSGSW_TEXT_DOMAIN),
                'outofstock' => __('Out of Stock', SSGSW_TEXT_DOMAIN),
                'onbackorder' => __('On Backorder', SSGSW_TEXT_DOMAIN),
            ];



            return $stocks[$stockId] ?? $stockId;
        }

        /**
         * get first term
         */

        public function get_first_term($categories = 0)
        {
            $categories = explode(',', $categories);
            $firstCategory = explode(':', $categories[0]);

            return $firstCategory[1] ?? '';
        }

        /**
         * get product type 
         */

        public function get_product_type($productType = 'simple')
        {
            $productType = $this->get_first_term($productType);

            $types = [
                'simple' => __('Simple', SSGSW_TEXT_DOMAIN),
                'variable' => __('Variable', SSGSW_TEXT_DOMAIN),
                'grouped' => __('Grouped', SSGSW_TEXT_DOMAIN),
                'external' => __('External', SSGSW_TEXT_DOMAIN),
            ];

            return array_key_exists($productType, $types) ? $types[$productType] : (empty($productType) ? __('Variation', SSGSW_TEXT_DOMAIN) : $productType);
        }
    }
}
