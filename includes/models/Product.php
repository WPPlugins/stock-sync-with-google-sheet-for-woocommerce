<?php

/**
 * Class Product
 * includes/model/Product.php
 * 
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');

if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\Product")) {

    final class Product extends Base
    {

        /**
         * Utility Trait to use in all classes globally 
         */
        use Utilities;

        /**
         * Get RAW Data
         */
        public function get_raw_data(array $ids = null)
        {
            global $wpdb;

            $this->load_model('Column');

            $column = new Column();



            /**
             * From post table 
             */

            $fields = $column->get_queryable_fields();

            $mainTable = $wpdb->prefix . 'posts';

            $query = "SELECT ";
            $query .= implode(', ', array_map(function ($field) use ($mainTable) {
                return "$mainTable.$field";
            }, $fields));



            /**
             * From post meta table 
             */
            $postMetaTable = $wpdb->prefix . 'postmeta';
            $metaFields = $column->get_queryable_metas();


            if ($metaFields && count($metaFields) > 0) {
                $query .= ', ';

                $metaQuery = [];
                foreach ($metaFields as $metaFieldKey => $metaField) {
                    $metaFieldKeyName = str_replace('-', '_', $metaFieldKey);
                    $metaQuery[] = "(SELECT {$postMetaTable}.meta_value FROM $postMetaTable WHERE $postMetaTable.post_id = $mainTable.ID AND $postMetaTable.meta_key " . ($metaField['compare'] ?? '=') . " '$metaFieldKey' LIMIT 1) as $metaFieldKeyName";
                }

                $query .= implode(', ', $metaQuery);
            }

            /**
             * From taxonomy table 
             */

            $taxonomyFields = $column->get_queryable_taxonomies();

            if ($taxonomyFields && count($taxonomyFields) > 0) {
                $query .= ', ';
                $query .= implode(', ', array_map(function ($field) use ($mainTable, $wpdb) {
                    return "(SELECT GROUP_CONCAT(CONCAT_WS(':' , t.term_id, t.name)) FROM $wpdb->term_relationships tr INNER JOIN $wpdb->term_taxonomy tt ON tr.term_taxonomy_id = tt.term_taxonomy_id LEFT JOIN $wpdb->terms t ON t.term_id = tt.term_id WHERE tr.object_id = $mainTable.ID AND tt.taxonomy = '$field' LIMIT 1)  as $field";
                }, $taxonomyFields));
            }


            $query .= " FROM $mainTable";
            $query .= " WHERE $mainTable.post_type IN ('product', 'product_variation' )";

            // including variations 


            // not deleted 
            $query .= " AND $mainTable.post_status = 'publish' AND $mainTable.post_status != 'trash'";



            /**
             * Conditional by in ID
             */
            if ($ids && count($ids) > 0) {
                $query .= " AND $mainTable.ID IN (" . implode(',', $ids) . ")";
            }

            /**
             * Avoid duplicating IDs
             */
            $query .= " GROUP BY $mainTable.ID ";

            /**
             * Order and Order By
             */
            $order = apply_filters('ssgs_product_order', 'ASC');
            $orderBy = apply_filters('ssgs_product_order_by', 'post_date');

            $query .= "ORDER BY $mainTable.$orderBy $order";


            /**
             * Set limit 
             */
            $limit = apply_filters('ssgsw_product_limit', 20);
            if ($limit) {
                $query .= " LIMIT " . $limit;
            }

            // 			return $query;
            $query = $wpdb->prepare($query);

            $results = $wpdb->get_results($query);


            return $results;
        }

        /**
         * Get Formatted Data 
         */
        public function get_formatted_data(array $ids = null)
        {
            $rawData = $this->get_raw_data($ids);

            // return $rawData;

            if (!$rawData || count($rawData) == 0) {
                throw new \Exception('No product data found');
                return false;
            }

            $this->load_model('Column');

            $column = new Column();
            $keys = $column->get_column_keys();

            // return $keys;

            $formattedData = array_map(function ($row) use ($keys) {
                $formattedRow = array();
                foreach ($keys as $key) {
                    $formattedRow[$key] = apply_filters('ssgs_get_column', $row->$key, $key, $row);
                }
                if ('_stock_status' == $key) {
                    unset($formattedRow[$key]);
                }
                return $formattedRow;
            }, $rawData);

            $formattedData = array_map(function ($row) {
                return array_values((array) $row);
            }, $formattedData);

            return $formattedData;
        }

        /**
         * Get All Products 
         */

        public function get_all_products()
        {
            $formattedData = $this->get_formatted_data();

            $columns = new Column();
            $headers = $columns->get_column_names();

            // unshift 
            array_unshift($formattedData, $headers);

            return $formattedData;
        }

        /**
         * Sync all products 
         */

        public function sync_all()
        {

            if (did_action('ssgs_sync_all_products') > 0) {
                return;
            }

            do_action('ssgs_sync_all_products');

            /**
             * Check if plugin is ready to use
             */

            if ($this->app->is_plugin_ready() !== true) {
                /**
                 * Reason for commenting this code is It was giving a fatal error when someone trying to create a new product after installing our plugin but without
                 * completing the setup.
                 * 
                 * @todo: I think It's alright to return for now. later we can handle this exception.
                 */
                // throw new \Exception( 'Configure the plugin first.' );
                return false;
            }

            $data = $this->get_all_products();

            // return $data;

            $this->load_model('Sheet');

            $googleSheet = new Sheet();

            $updated = $googleSheet->update_values('A1', $data);

            return $updated;
        }

        /** Update products */

        public function bulk_update(array $products = [])
        {

            add_filter('ssgsw_skip_sync', '__return_true');

            $this->load_model('Column');
            $column = new Column();

            /**
             * Check if plugin is ready to use
             */

            $add_products_from_sheet = 1 == apply_filters('ssgsw_add_products_from_sheet', ssgsw_get_option('add_products_from_sheet'));


            foreach ($products as $data) {

                $data = (object) $data;

                $product = null;

                if (isset($data->ID) && $data->ID > 0) {
                    $product = wc_get_product($data->ID);
                } else {

                    if (!$add_products_from_sheet) {
                        throw new \Exception('Product cannot be created.');
                        return false;
                    }

                    // create new product type post 
                    $product = new \WC_Product();
                }

                if (!$product) {
                    throw new \Exception('Product not found');
                    return false;
                }

                if (!$product) continue;

                $isVariation = $product->is_type('variation');
                $isVariable = $product->is_type('variable');

                $variable = $isVariable ? $product : null;
                $variation = $isVariation ? $product : null;

                if ($isVariation) {
                    $variation = new \WC_Product_Variation($product->get_id());
                }

                if ($isVariable) {
                    $variable =  new \WC_Product_Variable($product->get_id());
                }

                /** Update name */
                if (isset($data->name)) {
                    // $product->set_name($data->name);

                    // set variation name 
                    $product->set_name($data->name);
                }

                /** Update excerpt */
                if (isset($data->excerpt)) {
                    if ($isVariation === true) {
                        $product->set_description($data->excerpt);
                    } else {
                        $product->set_short_description($data->excerpt);
                    }
                }

                /** Update regular price */
                if (isset($data->regularPrice)) {
                    if ($data->regularPrice > 0) {
                        $product->set_regular_price($data->regularPrice);
                    } else {
                        $product->set_regular_price('');
                    }
                }

                /** Update sale price */
                if (isset($data->salePrice)) {
                    if ($data->salePrice > 0) {
                        $product->set_sale_price($data->salePrice);
                    } else {
                        $product->set_sale_price('');
                    }
                }

                /** Update SKU */
                if (isset($data->sku) && $data->sku != $product->get_sku()) {
                    $product->set_sku($data->sku);
                }


                /** */
                if (isset($data->stock)) {

                    if (is_numeric($data->stock)) {
                        $product->set_manage_stock(true);
                        if ($data->stock > 0) {
                            $product->set_stock_quantity((int) $data->stock);
                        } else {
                            $product->set_stock_quantity(0);
                        }
                    } else {
                        $product->set_manage_stock(false);
                        $stock_status = $column->get_stock_status($data->stock, true);
                        $product->set_stock_status($stock_status);
                    }
                }


                /**
                 * update attributes  
                 */
                // if (isset($data->attributes)) {
                //     // 					return $data->attributes;
                //     try {

                //         // format attributes 
                //         $attributes = explode(',', $data->attributes);
                //         $attributes = array_map(function ($attribute) {
                //             $attribute = explode(':', $attribute);
                //             return [
                //                 'name' => trim($attribute[0]),
                //                 'values' => array_map('trim', explode('|', $attribute[1])),
                //             ];
                //         }, $attributes);



                //         $attributes = array_filter($attributes, function ($attribute) {
                //             return !empty($attribute['values']);
                //         });

                //         // return $attributes;


                //         $currentAttributes = $product->get_attributes();
                //         $updatedAttributes = [];


                //         // update attributes
                //         foreach ($attributes as $attribute) {

                //             // if(in_array($attribute['name'], ['pa_color', 'pa_size'])) {
                //             //     continue;
                //             // }

                //             $taxonomy = get_taxonomy($attribute['name']);
                //             // return [$taxonomy];


                //             if ($taxonomy) {

                //                     // this is taxonomy  


                //                 $terms = []; 
                //                 foreach ($attribute['values'] as $value) {

                //                     $term = get_term_by('name', $value, $attribute['name']);
                //                     //    return $term;
                //                     if ($term) {
                //                         $terms[] = $term->term_id;
                //                     } else {
                //                         $term = wp_insert_term($value, $attribute['name']);
                //                         $terms[] = $term->term_id;
                //                     }
                //                 }

                //                 // return $terms;

                //                 $attrObject =  new \WC_Product_Attribute();
                //                 $attrObject->set_name($attribute['name']);
                //                 $attrObject->set_options($terms);
                //                 $updatedAttributes[] = $attrObject; 


                //             } else {

                //                 $attrObject =  new \WC_Product_Attribute();
                //                 $attrObject->set_name($attribute['name']);
                //                 $attrObject->set_options($attribute['values']);



                //                 $updatedAttributes[] = $attrObject;
                //             }
                //         }

                //         // return $updatedAttributes;

                //         // update attributes
                //         $product->set_attributes($updatedAttributes);



                //         // $wpdb->query( $sql );
                //     } catch (\Exception $e) {
                //         // do nothing
                //     }
                // }

                /** Update */
                $product->save();
            }

            add_filter('ssgsw_skip_sync', '__return_false');

            $this->sync_all();

            return true;
        }
    }
}
