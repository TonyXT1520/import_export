<?php
if (!defined('ABSPATH')) exit;

function my_imex_export_csv() {
  if (!class_exists('WC_Product')) wp_die('WooCommerce required');

  $pack_media = !empty($_POST['export_media']);
  $datetime   = date('Ymd-His');
  $base_name  = "products-{$datetime}";
  $upload_dir = wp_get_upload_dir();
  $work_dir   = trailingslashit($upload_dir['basedir']) . "my-imex/{$base_name}/";
  wp_mkdir_p($work_dir);

  $csv_path   = $work_dir . "products.csv";
  $out        = fopen($csv_path, 'w');

  // Header theo danh sách cột bạn gửi (một số để trống khi không áp dụng)
  $header = [
    'ID','Type','SKU','GTIN, UPC, EAN, or ISBN','Name','Published','Is featured?','Visibility in catalog',
    'Short description','Description','Date sale price starts','Date sale price ends','Tax status','Tax class',
    'In stock?','Stock','Low stock amount','Backorders allowed?','Sold individually?','Weight (kg)',
    'Length (cm)','Width (cm)','Height (cm)','Allow customer reviews?','Purchase note',
    'Sale price','Regular price','Categories','Tags','Shipping class','Images','Download limit','Download expiry days',
    'Parent','Grouped products','Upsells','Cross-sells','External URL','Button text','Position','Brands',
    'Attribute 1 name','Attribute 1 value(s)','Attribute 1 visible','Attribute 1 global',
    'Attribute 2 name','Attribute 2 value(s)','Attribute 2 visible','Attribute 2 global',
    'Attribute 1 default'
  ];
  fputcsv($out, $header);

  $args = [
    'limit'  => -1,
    'return' => 'ids',
    'type'   => ['simple','variable'],
    'status' => ['publish','pending','draft','private']
  ];
  $ids = wc_get_products($args);

  $media_files = [];

  foreach ($ids as $pid) {
    $product = wc_get_product($pid);
    if (!$product) continue;

    if ($product->is_type('simple')) {
      $rows = my_imex_export_row_simple($product, $pack_media, $work_dir, $media_files);
      foreach ($rows as $row) fputcsv($out, $row);
    } elseif ($product->is_type('variable')) {
      $rows = my_imex_export_rows_variable($product, $pack_media, $work_dir, $media_files);
      foreach ($rows as $row) fputcsv($out, $row);
    }
  }

  fclose($out);

  if ($pack_media) {
    $zip_path = trailingslashit($work_dir) . "{$base_name}.zip";
    $zip = new ZipArchive();
    if ($zip->open($zip_path, ZipArchive::CREATE) === true) {
      $zip->addFile($csv_path, 'products.csv');
      foreach ($media_files as $abs => $rel) {
        if (file_exists($abs)) $zip->addFile($abs, $rel);
      }
      $zip->close();

      header('Content-Type: application/zip');
      header('Content-Disposition: attachment; filename="'.basename($zip_path).'"');
      header('Content-Length: ' . filesize($zip_path));
      readfile($zip_path);
      my_imex_rrmdir($work_dir);
      exit;
    }
    wp_die('Không thể tạo ZIP');
  } else {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$base_name.'.csv"');
    readfile($csv_path);
    my_imex_rrmdir($work_dir);
    exit;
  }
}

function my_imex_bool($v) { return $v ? '1' : '0'; }
function my_imex_join($arr, $sep=',') {
  $arr = array_filter(array_map('trim', (array)$arr), fn($x)=>$x!=='');
  return implode($sep, $arr);
}

/** SIMPLE rows */
function my_imex_export_row_simple(WC_Product $p, $pack, $work_dir, &$media_files) {
  $pid   = $p->get_id();
  $cats  = my_imex_term_names($pid, 'product_cat');
  $tags  = my_imex_term_names($pid, 'product_tag');
  $ship  = wc_get_product_shipping_class($pid);
  $ups   = $p->get_upsell_ids();
  $crs   = $p->get_cross_sell_ids();

  [$feat, $gal] = my_imex_collect_images($pid, $p->get_gallery_image_ids(), $pack, $work_dir, $media_files);

  // Woo style Images = featured + gallery, ngăn cách bằng dấu phẩy
  $images_col = my_imex_join(array_filter(array_merge([$feat], $gal)), ',');
  $published  = $p->get_status() === 'publish' ? '1' : '0';
  $featured   = my_imex_bool($p->get_featured());
  $vis        = $p->get_catalog_visibility(); // visible, catalog, search, hidden

  $row = [
    $pid,                              // ID
    'simple',                          // Type
    $p->get_sku(),                     // SKU
    '',                                // GTIN/UPC/EAN/ISBN (tùy bạn lưu meta riêng)
    $p->get_name(),                    // Name
    $published,                        // Published
    $featured,                         // Is featured?
    $vis,                              // Visibility
    $p->get_short_description(),       // Short desc
    $p->get_description(),             // Description
    get_post_meta($pid, '_sale_price_dates_from', true) ?: '', // Date sale start (timestamp)
    get_post_meta($pid, '_sale_price_dates_to', true) ?: '',   // Date sale end (timestamp)
    get_post_meta($pid, '_tax_status', true) ?: 'taxable',     // Tax status
    get_post_meta($pid, '_tax_class', true) ?: '',             // Tax class
    my_imex_bool($p->is_in_stock()),   // In stock?
    $p->get_stock_quantity(),          // Stock
    get_post_meta($pid, '_low_stock_amount', true) ?: '',      // Low stock amount
    get_post_meta($pid, '_backorders', true) ?: 'no',          // Backorders
    get_post_meta($pid, '_sold_individually', true) ? '1':'0', // Sold individually?
    $p->get_weight(),                  // Weight kg
    $p->get_length(),                  // Length cm
    $p->get_width(),                   // Width cm
    $p->get_height(),                  // Height cm
    my_imex_bool($p->get_reviews_allowed()), // Allow reviews
    get_post_meta($pid, '_purchase_note', true) ?: '',         // Purchase note
    $p->get_sale_price(),              // Sale price
    $p->get_regular_price(),           // Regular price
    my_imex_join($cats, ', '),         // Categories
    my_imex_join($tags, ', '),         // Tags
    $ship ?: '',                       // Shipping class (slug)
    $images_col,                       // Images
    '',                                // Download limit
    '',                                // Download expiry days
    '',                                // Parent
    '',                                // Grouped products
    my_imex_join($ups, ', '),          // Upsells (IDs)
    my_imex_join($crs, ', '),          // Cross-sells (IDs)
    '',                                // External URL
    '',                                // Button text
    $p->get_menu_order(),              // Position
    '',                                // Brands (nếu có taxonomy brand bạn tự thêm)
    '', '', '', '',                    // Attribute 1 name/value/visible/global
    '', '', '', '',                    // Attribute 2 ...
    ''                                 // Attribute 1 default
  ];

  return [$row];
}

/** VARIABLE rows: gồm 1 row parent + nhiều row variation */
function my_imex_export_rows_variable(WC_Product_Variable $p, $pack, $work_dir, &$media_files) {
  $rows = [];
  $pid   = $p->get_id();
  $cats  = my_imex_term_names($pid, 'product_cat');
  $tags  = my_imex_term_names($pid, 'product_tag');
  $ship  = wc_get_product_shipping_class($pid);
  $ups   = $p->get_upsell_ids();
  $crs   = $p->get_cross_sell_ids();

  [$feat, $gal] = my_imex_collect_images($pid, $p->get_gallery_image_ids(), $pack, $work_dir, $media_files);
  $images_col = my_imex_join(array_filter(array_merge([$feat], $gal)), ',');

  $published  = $p->get_status() === 'publish' ? '1' : '0';
  $featured   = my_imex_bool($p->get_featured());
  $vis        = $p->get_catalog_visibility();

  // Chuẩn bị 2 attributes đầu để khớp với cột "Attribute 1/2 ..." (đơn giản hoá)
  $attrs = $p->get_attributes(); // WC_Product_Attribute[]
  $attr_pairs = [];
  foreach ($attrs as $taxonomy => $attr) {
    $is_tax = $attr->is_taxonomy();
    $name   = $is_tax ? $taxonomy : $attr->get_name(); // giữ slug taxonomy (pa_color)
    $values = [];
    if ($is_tax) {
      foreach ($attr->get_options() as $tid) {
        $t = get_term($tid, $taxonomy);
        if ($t && !is_wp_error($t)) $values[] = $t->slug; // dùng slug để import chắc
      }
    } else {
      $values = array_map('trim', explode('|', $attr->get_options()));
    }
    $attr_pairs[] = [$name, my_imex_join($values, ' | '), '1', $is_tax ? '1':'0'];
  }
  // đảm bảo đủ 2 bộ cột
  for ($i = count($attr_pairs); $i < 2; $i++) $attr_pairs[] = ['', '', '', ''];

  $row_parent = [
    $pid, 'variable', $p->get_sku(), '', $p->get_name(),
    $published, $featured, $vis,
    $p->get_short_description(), $p->get_description(),
    get_post_meta($pid, '_sale_price_dates_from', true) ?: '',
    get_post_meta($pid, '_sale_price_dates_to', true) ?: '',
    get_post_meta($pid, '_tax_status', true) ?: 'taxable',
    get_post_meta($pid, '_tax_class', true) ?: '',
    my_imex_bool($p->is_in_stock()),
    $p->get_stock_quantity(),
    get_post_meta($pid, '_low_stock_amount', true) ?: '',
    get_post_meta($pid, '_backorders', true) ?: 'no',
    get_post_meta($pid, '_sold_individually', true) ? '1':'0',
    $p->get_weight(), $p->get_length(), $p->get_width(), $p->get_height(),
    my_imex_bool($p->get_reviews_allowed()),
    get_post_meta($pid, '_purchase_note', true) ?: '',
    $p->get_sale_price(), $p->get_regular_price(),
    my_imex_join($cats, ', '), my_imex_join($tags, ', '),
    $ship ?: '', $images_col, '', '',
    '', '', my_imex_join($ups, ', '), my_imex_join($crs, ', '),
    '', '', $p->get_menu_order(), '',
    // Attr 1 (name, values, visible, global)
    $attr_pairs[0][0], $attr_pairs[0][1], $attr_pairs[0][2], $attr_pairs[0][3],
    // Attr 2
    $attr_pairs[1][0], $attr_pairs[1][1], $attr_pairs[1][2], $attr_pairs[1][3],
    '' // Attribute 1 default
  ];
  $rows[] = $row_parent;

  // Variations
  foreach ($p->get_children() as $vid) {
    $v = wc_get_product($vid);
    if (!$v) continue;

    $v_feat = '';
    if ($v->get_image_id()) {
      [$v_feat] = my_imex_collect_images($pid, [], $pack, $work_dir, $media_files, $v->get_image_id());
    }
    $v_images_col = my_imex_join(array_filter([$v_feat]), ',');

    // map 2 attr đầu cho columns
    $vmap = $v->get_attributes(); // ['pa_color'=>'blue', 'pa_size'=>'m', ...]
    $var_values = [];
    foreach ($attr_pairs as $i => $pair) {
      $nm = $pair[0];
      $val = ($nm && isset($vmap[$nm])) ? (string)$vmap[$nm] : '';
      $var_values[$i] = $val;
    }

    $row_v = [
      $vid, 'variation', $v->get_sku(), '', $v->get_name(),
      $p->get_status() === 'publish' ? '1' : '0', // Published theo parent
      my_imex_bool($p->get_featured()),
      $p->get_catalog_visibility(),
      '', '', '', '', // Short/Desc/Date sale from/to (thường để trống ở variation)
      get_post_meta($vid, '_tax_status', true) ?: 'taxable',
      get_post_meta($vid, '_tax_class', true) ?: '',
      my_imex_bool($v->is_in_stock()),
      $v->get_stock_quantity(),
      get_post_meta($vid, '_low_stock_amount', true) ?: '',
      get_post_meta($vid, '_backorders', true) ?: 'no',
      get_post_meta($vid, '_sold_individually', true) ? '1':'0',
      $v->get_weight(), $v->get_length(), $v->get_width(), $v->get_height(),
      my_imex_bool($p->get_reviews_allowed()), // reviews kế thừa
      '', // purchase note
      $v->get_sale_price(), $v->get_regular_price(),
      '', '', // categories, tags (kế thừa từ parent)
      '',     // shipping class
      $v_images_col,
      '', '', // download limit/expiry
      $pid,   // Parent
      '',     // Grouped
      '', '', // upsell/cross-sell
      '', '', // External URL/Button
      $v->get_menu_order(),
      '',     // Brands
      // Attr 1/2 lặp lại name/value cho variation? Woo thường dùng cột meta `_variation` riêng,
      // ở schema này ta để Name/Visible/Global theo parent, giá trị variation đi vào "Attribute 1 default"
      $attr_pairs[0][0], $attr_pairs[0][1], $attr_pairs[0][2], $attr_pairs[0][3],
      $attr_pairs[1][0], $attr_pairs[1][1], $attr_pairs[1][2], $attr_pairs[1][3],
      $var_values[0] ?? '' // Attribute 1 default (giá trị của attr1 cho variation)
    ];
    $rows[] = $row_v;
  }

  return $rows;
}
