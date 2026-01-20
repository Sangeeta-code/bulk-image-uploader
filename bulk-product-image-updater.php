<?php
/**
 * Plugin Name: Bulk Product Image Updater
 * Plugin URI: https://example.com
 * Description: Bulk update WooCommerce product featured images via CSV upload
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://example.com
 * License: GPL v2 or later
 * Text Domain: bulk-product-image-updater
 * Requires at least: 5.0
 * Requires PHP: 7.2
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class Bulk_Product_Image_Updater {
    
    private $upload_dir;
    private $log_file;
    
    public function __construct() {
        $this->upload_dir = wp_upload_dir();
        $this->log_file = $this->upload_dir['basedir'] . '/bulk-image-update-log.txt';
        
        // Add admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Handle AJAX requests
        add_action('wp_ajax_process_image_updates', array($this, 'process_image_updates'));
        
        // Enqueue scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    public function add_admin_menu() {
        add_submenu_page(
            'tools.php',
            'Bulk Product Image Updater',
            'Bulk Image Updater',
            'manage_options',
            'bulk-product-image-updater',
            array($this, 'render_admin_page')
        );
    }
    
    public function enqueue_scripts($hook) {
        if ('tools_page_bulk-product-image-updater' !== $hook) {
            return;
        }
        
        wp_enqueue_style(
            'bulk-image-updater-style',
            plugin_dir_url(__FILE__) . 'css/style.css',
            array(),
            '1.0.0'
        );
        
        wp_enqueue_script(
            'bulk-image-updater-script',
            plugin_dir_url(__FILE__) . 'js/script.js',
            array('jquery'),
            '1.0.0',
            true
        );
        
        wp_localize_script('bulk-image-updater-script', 'bulkImageUpdater', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('bulk_image_updater_nonce')
        ));
    }
    
    public function render_admin_page() {
        ?>
        <div class="wrap">
            <h1>Bulk Product Image Updater</h1>
            
            <div class="card">
                <h2>Instructions</h2>
                <ol>
                    <li>Prepare a CSV file with two columns (no headers required)</li>
                    <li><strong>Column A:</strong> Product URL (e.g., https://yoursite.com/product/product-slug)</li>
                    <li><strong>Column B:</strong> New featured image URL (e.g., https://example.com/image.jpg)</li>
                    <li>Upload the CSV file below</li>
                    <li>Click "Process Updates" to start the bulk update</li>
                </ol>
                
                <h3>CSV Example:</h3>
                <pre>https://yoursite.com/product/blue-shirt,https://example.com/images/blue-shirt.jpg
https://yoursite.com/product/red-pants,https://example.com/images/red-pants.jpg</pre>
            </div>
            
            <div class="card">
                <h2>Upload CSV File</h2>
                <form id="bulk-image-updater-form" method="post" enctype="multipart/form-data">
                    <?php wp_nonce_field('bulk_image_updater_action', 'bulk_image_updater_nonce'); ?>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="csv_file">CSV File</label>
                            </th>
                            <td>
                                <input type="file" name="csv_file" id="csv_file" accept=".csv" required>
                                <p class="description">Select a CSV file containing product URLs and image URLs</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="download_images">Download Images</label>
                            </th>
                            <td>
                                <input type="checkbox" name="download_images" id="download_images" value="1" checked>
                                <label for="download_images">Download images to media library (recommended)</label>
                                <p class="description">If unchecked, will use external image URLs directly (not recommended)</p>
                            </td>
                        </tr>
                    </table>
                    
                    <p class="submit">
                        <button type="submit" class="button button-primary" id="process-updates-btn">
                            Process Updates
                        </button>
                    </p>
                </form>
            </div>
            
            <div id="update-progress" style="display:none;">
                <h2>Progress</h2>
                <div class="progress-bar-container">
                    <div class="progress-bar" id="progress-bar"></div>
                </div>
                <p id="progress-text">Processing: 0 of 0</p>
                <div id="progress-log"></div>
            </div>
            
            <div id="update-results" style="display:none;">
                <h2>Results</h2>
                <div id="results-summary"></div>
                <div id="results-details"></div>
            </div>
        </div>
        <?php
    }
    
    public function process_image_updates() {
        check_ajax_referer('bulk_image_updater_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Insufficient permissions'));
        }
        
        if (!isset($_FILES['csv_file'])) {
            wp_send_json_error(array('message' => 'No file uploaded'));
        }
        
        $csv_file = $_FILES['csv_file']['tmp_name'];
        $download_images = isset($_POST['download_images']) && $_POST['download_images'] === '1';
        
        if (!file_exists($csv_file)) {
            wp_send_json_error(array('message' => 'File upload failed'));
        }
        
        $results = $this->process_csv($csv_file, $download_images);
        
        wp_send_json_success($results);
    }
    
    private function process_csv($csv_file, $download_images = true) {
        $handle = fopen($csv_file, 'r');
        
        if (!$handle) {
            return array(
                'success' => false,
                'message' => 'Could not open CSV file'
            );
        }
        
        $results = array(
            'total' => 0,
            'success' => 0,
            'failed' => 0,
            'details' => array()
        );
        
        $this->log('Starting bulk image update process');
        
        while (($data = fgetcsv($handle)) !== false) {
            if (count($data) < 2) {
                continue; // Skip invalid rows
            }
            
            $product_url = trim($data[0]);
            $image_url = trim($data[1]);
            
            $results['total']++;
            
            $result = $this->update_product_image($product_url, $image_url, $download_images);
            
            if ($result['success']) {
                $results['success']++;
            } else {
                $results['failed']++;
            }
            
            $results['details'][] = $result;
        }
        
        fclose($handle);
        
        $this->log('Bulk update complete: ' . $results['success'] . ' succeeded, ' . $results['failed'] . ' failed');
        
        return $results;
    }
    
    private function update_product_image($product_url, $image_url, $download_images = true) {
        // Get product ID from URL
        $product_id = url_to_postid($product_url);
        
        if (!$product_id) {
            // Try to extract slug and find product
            $product_id = $this->get_product_id_by_url($product_url);
        }
        
        if (!$product_id) {
            $message = 'Product not found for URL: ' . $product_url;
            $this->log($message);
            return array(
                'success' => false,
                'product_url' => $product_url,
                'image_url' => $image_url,
                'message' => $message
            );
        }
        
        // Check if it's a WooCommerce product
        $product = wc_get_product($product_id);
        
        if (!$product) {
            $message = 'Not a valid WooCommerce product: ' . $product_url;
            $this->log($message);
            return array(
                'success' => false,
                'product_url' => $product_url,
                'image_url' => $image_url,
                'message' => $message
            );
        }
        
        if ($download_images) {
            // Download and attach image
            $attachment_id = $this->download_and_attach_image($image_url, $product_id);
            
            if (is_wp_error($attachment_id)) {
                $message = 'Failed to download image: ' . $attachment_id->get_error_message();
                $this->log($message);
                return array(
                    'success' => false,
                    'product_url' => $product_url,
                    'image_url' => $image_url,
                    'message' => $message
                );
            }
            
            // Set as featured image
            set_post_thumbnail($product_id, $attachment_id);
        } else {
            // Use external URL (not recommended)
            $attachment_id = $this->create_attachment_from_url($image_url, $product_id);
            
            if (is_wp_error($attachment_id)) {
                $message = 'Failed to set image: ' . $attachment_id->get_error_message();
                $this->log($message);
                return array(
                    'success' => false,
                    'product_url' => $product_url,
                    'image_url' => $image_url,
                    'message' => $message
                );
            }
            
            set_post_thumbnail($product_id, $attachment_id);
        }
        
        $message = 'Successfully updated product: ' . $product->get_name();
        $this->log($message);
        
        return array(
            'success' => true,
            'product_url' => $product_url,
            'product_name' => $product->get_name(),
            'image_url' => $image_url,
            'message' => $message
        );
    }
    
    private function get_product_id_by_url($url) {
        // Extract slug from URL
        $path = parse_url($url, PHP_URL_PATH);
        $slug = basename($path);
        
        // Try to find product by slug
        $args = array(
            'post_type' => 'product',
            'name' => $slug,
            'posts_per_page' => 1,
            'fields' => 'ids'
        );
        
        $products = get_posts($args);
        
        return !empty($products) ? $products[0] : 0;
    }
    
    private function download_and_attach_image($image_url, $post_id) {
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        
        // Download the file to a temp location
        $temp_file = download_url($image_url);
        
        if (is_wp_error($temp_file)) {
            return $temp_file;
        }
        
        // Get the filename
        $filename = basename($image_url);
        
        // Prepare file array
        $file_array = array(
            'name' => $filename,
            'tmp_name' => $temp_file
        );
        
        // Upload the file to the media library
        $attachment_id = media_handle_sideload($file_array, $post_id);
        
        // Clean up temp file
        if (!is_wp_error($attachment_id)) {
            @unlink($temp_file);
        }
        
        return $attachment_id;
    }
    
    private function create_attachment_from_url($image_url, $post_id) {
        // This creates an attachment without downloading (using external URL)
        // Not recommended as images won't be local
        
        $filename = basename($image_url);
        
        $attachment = array(
            'guid' => $image_url,
            'post_mime_type' => $this->get_mime_type($image_url),
            'post_title' => preg_replace('/\.[^.]+$/', '', $filename),
            'post_content' => '',
            'post_status' => 'inherit'
        );
        
        $attachment_id = wp_insert_attachment($attachment, $image_url, $post_id);
        
        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }
        
        return $attachment_id;
    }
    
    private function get_mime_type($url) {
        $extension = strtolower(pathinfo($url, PATHINFO_EXTENSION));
        
        $mime_types = array(
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp'
        );
        
        return isset($mime_types[$extension]) ? $mime_types[$extension] : 'image/jpeg';
    }
    
    private function log($message) {
        $timestamp = date('Y-m-d H:i:s');
        $log_message = "[{$timestamp}] {$message}\n";
        file_put_contents($this->log_file, $log_message, FILE_APPEND);
    }
}

// Initialize the plugin
new Bulk_Product_Image_Updater();
