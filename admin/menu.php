<?php
if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
  add_menu_page(
    'Product IMEX',
    'Product IMEX',
    'manage_woocommerce',
    'my-imex',
    'my_imex_page',
    'dashicons-migrate',
    56
  );
});

function my_imex_page() {
  if (!current_user_can('manage_woocommerce')) wp_die('Permission denied');

  $done = isset($_GET['import']) && $_GET['import'] === 'done' ? '<div class="notice notice-success"><p>Import hoàn tất.</p></div>' : '';
  echo $done;
  ?>
  <div class="wrap">
    <h1>Product Import / Export</h1>

    <h2>Export</h2>
    <form method="post">
      <?php wp_nonce_field('my_imex_export'); ?>
      <input type="hidden" name="my_imex_action" value="export">

      <p>
        <label>
          <input type="checkbox" name="export_media" value="1">
          Đóng gói media (ảnh) vào file ZIP (nếu bỏ chọn sẽ giữ URL ảnh trong CSV)
        </label>
      </p>

      <p>
        <button class="button button-primary">Export</button>
      </p>
    </form>

    <hr>

    <h2>Import</h2>
    <form method="post" enctype="multipart/form-data">
      <?php wp_nonce_field('my_imex_import'); ?>
      <input type="hidden" name="my_imex_action" value="import">

      <p>
        <input type="file" name="csv" accept=".csv,.zip" required>
      </p>

      <p>
        <label>
          <input type="checkbox" name="update_by_sku" value="1" checked>
          Cập nhật nếu trùng SKU
        </label>
      </p>

      <p><button class="button button-primary">Import</button></p>
      <p><em>MVP: import Simple (name, sku, price, stock, desc, categories, tags, images). Variable/Variations sẽ thêm ở bản sau.</em></p>
    </form>
  </div>
  <?php
}

// Bắt submit export/import
add_action('admin_init', function () {
  if (empty($_POST['my_imex_action'])) return;

  if ($_POST['my_imex_action'] === 'export') {
    check_admin_referer('my_imex_export');
    my_imex_export_csv(); // -> inc/exporter.php
    exit;
  }

  if ($_POST['my_imex_action'] === 'import') {
    check_admin_referer('my_imex_import');
    if (empty($_FILES['csv']['tmp_name'])) wp_die('Chưa chọn file CSV/ZIP');
    $update = !empty($_POST['update_by_sku']);
    my_imex_import_entry($_FILES['csv']['tmp_name'], $update); // -> inc/importer.php
    wp_safe_redirect(admin_url('admin.php?page=my-imex&import=done'));
    exit;
  }
});
