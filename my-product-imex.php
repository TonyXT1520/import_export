<?php
/**
 * Plugin Name: My Product Import Export
 * Description: Import/Export sản phẩm WooCommerce (Simple + Variable). Hỗ trợ xuất media ZIP hoặc giữ URL. Import MVP cho Simple.
 * Version: 1.0.0
 * Author: Tony
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: my-product-imex
 */

if (!defined('ABSPATH')) exit;

add_action('plugins_loaded', function () {
  if (!class_exists('WooCommerce')) {
    add_action('admin_notices', function () {
      echo '<div class="notice notice-error"><p><strong>My Product IMEX</strong> cần WooCommerce để hoạt động.</p></div>';
    });
    return;
  }

  define('MY_IMEX_VER', '1.0.0');
  define('MY_IMEX_DIR', plugin_dir_path(__FILE__));
  define('MY_IMEX_URL', plugin_dir_url(__FILE__));

  require_once MY_IMEX_DIR . 'inc/helpers.php';
  require_once MY_IMEX_DIR . 'inc/exporter.php';
  require_once MY_IMEX_DIR . 'inc/importer.php';
  require_once MY_IMEX_DIR . 'admin/menu.php';
});
