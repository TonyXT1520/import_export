<?php
if (!defined('ABSPATH')) exit;

function my_imex_rrmdir($dir) {
  if (!is_dir($dir)) return;
  foreach (scandir($dir) as $item) {
    if ($item === '.' || $item === '..') continue;
    $path = $dir . DIRECTORY_SEPARATOR . $item;
    if (is_dir($path)) my_imex_rrmdir($path);
    else @unlink($path);
  }
  @rmdir($dir);
}

function my_imex_term_names($pid, $tax) {
  return wp_get_post_terms($pid, $tax, ['fields' => 'names']);
}

function my_imex_term_slugs($pid, $tax) {
  return wp_get_post_terms($pid, $tax, ['fields' => 'slugs']);
}

/**
 * Tải ảnh vào thư mục làm việc (khi pack ZIP) hoặc trả về URL gốc.
 * Trả: nếu $pack = false => URL
 *      nếu $pack = true  => relative path "media/{attachid-filename.ext}" và ghi file vào $work_dir
 */
function my_imex_resolve_image($attach_id, $pack, $work_dir, &$media_files) {
  $url = wp_get_attachment_url($attach_id);
  if (!$url) return '';

  if (!$pack) return $url;

  $tmp = download_url($url);
  if (is_wp_error($tmp)) return '';

  $filename = basename(parse_url($url, PHP_URL_PATH));
  $rel = 'media/' . $attach_id . '-' . $filename;
  $abs = $work_dir . $rel;
  wp_mkdir_p(dirname($abs));
  @rename($tmp, $abs);
  $media_files[$abs] = $rel;

  return $rel;
}

/** Gom ảnh: trả về [featured, gallery[]] */
function my_imex_collect_images($product_id, array $gallery_ids, $pack, $work_dir, &$media_files, $override_featured_id = 0) {
  $f_id = $override_featured_id ?: get_post_thumbnail_id($product_id);
  $featured = '';
  $gallery  = [];

  if ($f_id) $featured = my_imex_resolve_image($f_id, $pack, $work_dir, $media_files);
  foreach ($gallery_ids as $gid) {
    $gallery[] = my_imex_resolve_image($gid, $pack, $work_dir, $media_files);
  }
  return [$featured, $gallery];
}
