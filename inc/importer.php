<?php
if (!defined('ABSPATH')) exit;

function my_imex_import_entry($path, $update_by_sku) {
  // Nếu là ZIP: giải nén, tìm products.csv
  $tmpdir = '';
  $csv = $path;

  $mime = mime_content_type($path);
  if (preg_match('/zip/i', $mime) || preg_match('/\.zip$/i', $path)) {
    $upload_dir = wp_get_upload_dir();
    $tmpdir = trailingslashit($upload_dir['basedir']) . 'my-imex/import-' . time() . '/';
    wp_mkdir_p($tmpdir);
    $zip = new ZipArchive();
    if ($zip->open($path) === true) {
      $zip->extractTo($tmpdir);
      $zip->close();
      $csv = $tmpdir . 'products.csv';
      if (!file_exists($csv)) wp_die('Không tìm thấy products.csv trong ZIP');
    } else {
      wp_die('Không giải nén được ZIP');
    }
  }

  my_imex_import_csv_simple($csv, $update_by_sku);

  if ($tmpdir) my_imex_rrmdir($tmpdir);
}

function my_imex_import_csv_simple($csv_path, $update_by_sku) {
  if (!file_exists($csv_path)) wp_die('Không mở được file CSV');
  $h = fopen($csv_path, 'r');
  if (!$h) wp_die('Không mở được file CSV');

  $header = fgetcsv($h);
  $idx = array_flip($header);

  $get = function($row, $key, $default = '') use ($idx) {
    return isset($idx[$key]) ? trim($row[$idx[$key]] ?? '') : $default;
  };

  require_once ABSPATH.'wp-admin/includes/file.php';
  require_once ABSPATH.'wp-admin/includes/media.php';
  require_once ABSPATH.'wp-admin/includes/image.php';

  while (($row = fgetcsv($h)) !== false) {
    $type = strtolower($get($row, 'Type'));
    if ($type !== 'simple') continue; // MVP: chỉ xử lý Simple

    $name  = $get($row, 'Name');
    $sku   = $get($row, 'SKU');
    $rprice= $get($row, 'Regular price');
    $sprice= $get($row, 'Sale price');
    $stock = $get($row, 'Stock');
    $desc  = $get($row, 'Description');
    $sdesc = $get($row, 'Short description');
    $cats  = array_filter(array_map('trim', explode(',', $get($row, 'Categories'))));
    $tags  = array_filter(array_map('trim', explode(',', $get($row, 'Tags'))));
    $images= array_filter(array_map('trim', explode(',', $get($row, 'Images'))));
    $published = $get($row, 'Published') === '1' ? 'publish' : 'draft';

    // tìm product bằng SKU nếu update
    $product = null; $pid = 0;
    if ($update_by_sku && $sku) {
      $pid = wc_get_product_id_by_sku($sku);
      if ($pid) $product = wc_get_product($pid);
    }
    if (!$product) $product = new WC_Product_Simple();

    $product->set_name($name);
    if ($sku) $product->set_sku($sku);
    if ($rprice !== '') $product->set_regular_price($rprice);
    if ($sprice !== '') $product->set_sale_price($sprice);
    if ($stock !== '')  { $product->set_manage_stock(true); $product->set_stock_quantity((int)$stock); }
    $product->set_description($desc);
    $product->set_short_description($sdesc);
    $product->set_status($published);
    $product->set_catalog_visibility('visible');

    $pid = $product->save();

    // Categories
    if ($cats) {
      $cat_ids = [];
      foreach ($cats as $cname) {
        $term = term_exists($cname, 'product_cat');
        if (!$term) $term = wp_insert_term($cname, 'product_cat');
        if (!is_wp_error($term)) $cat_ids[] = (int)$term['term_id'];
      }
      wp_set_object_terms($pid, $cat_ids, 'product_cat', false);
    }

    // Tags
    if ($tags) {
      $tag_ids = [];
      foreach ($tags as $tname) {
        $term = term_exists($tname, 'product_tag');
        if (!$term) $term = wp_insert_term($tname, 'product_tag');
        if (!is_wp_error($term)) $tag_ids[] = (int)$term['term_id'];
      }
      wp_set_object_terms($pid, $tag_ids, 'product_tag', false);
    }

    // Images (URL). Trường hợp ZIP media local sẽ được bổ sung ở V2.
    if ($images) {
      $thumb_set = false; $gallery_ids = [];
      foreach ($images as $u) {
        if (!$u) continue;
        // Nếu link local (sẽ thêm ở V2): kiểm tra file_exists để dùng wp_upload_bits()
        $id = media_sideload_image($u, $pid, null, 'id');
        if (is_wp_error($id)) continue;
        if (!$thumb_set) { set_post_thumbnail($pid, $id); $thumb_set = true; }
        else $gallery_ids[] = $id;
      }
      update_post_meta($pid, '_product_image_gallery', implode(',', $gallery_ids));
    }
  }

  fclose($h);
}
