<?php
/**
 * PSR: protect image-only media selectors without restricting document uploads
 * or changing fields that allow manually entered URLs.
 */
if (!defined('ABSPATH')) { exit; }

function psr_image_guard_only_images($types) {
    $types = (array) $types;
    if (!$types) { return false; }
    foreach ($types as $type) {
        if (!is_string($type) || ($type !== 'image' && strpos($type, 'image/') !== 0)) { return false; }
    }
    return true;
}

function psr_image_guard_field_args($args) {
    $type = $args['type'] ?? '';
    $id = (string) ($args['id'] ?? '');
    if (!in_array($type, array('file', 'file_list'), true) || substr($id, -3) === '_id') { return $args; }
    $types = $args['query_args']['type'] ?? array();
    // Legacy user and public-person photo fields lacked a media query.
    if (!$types && in_array($id, array('_dci_persona_foto', '_dci_persona_pubblica_foto'), true)) {
        $args['query_args']['type'] = 'image';
        $types = 'image';
    }
    if (!psr_image_guard_only_images($types)) { return $args; }
    // All image-only pickers may use any image MIME WordPress already accepts.
    // Do not change upload_mimes, SVG permissions or the manual URL input.
    $args['query_args']['type'] = 'image';
    // Leave manual URL fields and their existing sanitizers exactly as they are.
    if (empty($args['repeatable']) && ($type === 'file_list' || (isset($args['options']['url']) && false === $args['options']['url']))) {
        if (!isset($args['sanitization_cb']) || $args['sanitization_cb'] === 'dci_sanitize_elemento_trasparenza_immagine') {
            $args['sanitization_cb'] = 'psr_image_guard_sanitize';
        }
    }
    return $args;
}
add_filter('cmb2_field_arguments', 'psr_image_guard_field_args', 20);

function psr_image_guard_attachment($id, $url = null) {
    $id = absint($id);
    if (!$id || get_post_type($id) !== 'attachment') { return false; }
    $mime = (string) get_post_mime_type($id);
    if (strpos($mime, 'image/') !== 0) { return false; }
    $canonical = wp_get_attachment_url($id);
    if (!$canonical || ($url !== null && $url !== $canonical)) { return false; }
    // No remote HTTP requests. Check actual bytes for local raster files.
    $path = get_attached_file($id);
    if (is_string($path) && is_file($path) && is_readable($path)) {
        if (in_array($mime, array('image/svg+xml', 'image/svg'), true)) {
            // Keep the existing SVG upload policy. Verify image signature only.
            $head = file_get_contents($path, false, null, 0, 16384);
            if (!is_string($head)) { return false; }
            $head = preg_replace('/^\xEF\xBB\xBF/', '', $head);
            if (!preg_match('/^\s*(?:<\?xml[^?]*\?>\s*)?(?:(?:<!--.*?-->|<!DOCTYPE\s+svg[^>]*>)\s*)*<svg(?:\s|>)/is', $head)) { return false; }
        } else {
            $actual = wp_get_image_mime($path);
            if (!is_string($actual) || strpos($actual, 'image/') !== 0) {
                // Older PHP image libraries do not recognize every valid image
                // (e.g. HEIC, AVIF or PSD). Use fileinfo when available; reject
                // positively identified documents, not an unknown decoder result.
                $detected = function_exists('mime_content_type') ? @mime_content_type($path) : false;
                if (is_string($detected) && strpos($detected, 'image/') !== 0
                    && !in_array($detected, array('application/octet-stream', 'binary/octet-stream',
                        'application/x-unknown', 'application/vnd.adobe.photoshop', 'application/x-photoshop'), true)) {
                    return false;
                }
                // Independent signature check for PDF, even if fileinfo is absent.
                $header = @file_get_contents($path, false, null, 0, 1024);
                if (is_string($header) && strpos($header, '%PDF-') !== false) { return false; }
            }
        }
    }
    return $canonical;
}

function psr_image_guard_notice() {
    $user = get_current_user_id();
    if ($user) { set_transient('psr_image_guard_' . $user, 1, 180); }
}

function psr_image_guard_admin_notice() {
    $user = get_current_user_id();
    if (!$user || !get_transient('psr_image_guard_' . $user)) { return; }
    delete_transient('psr_image_guard_' . $user);
    echo '<div class="notice notice-error is-dismissible"><p><strong>File non compatibile.</strong> In questo campo sono ammesse esclusivamente immagini. Il file non è stato associato; il valore precedente è stato mantenuto, se presente. Per PDF, Word e altri documenti usa la sezione Allegati.</p></div>';
}
add_action('admin_notices', 'psr_image_guard_admin_notice');

function psr_image_guard_sanitize($value, $args, $field) {
    $sanitizer = new CMB2_Sanitize($field, $value);
    $old = $field->get_data();
    if ($args['type'] === 'file_list') {
        if (empty($value)) { return $sanitizer->file_list(); }
        if (!is_array($value)) { psr_image_guard_notice(); return is_array($old) ? $old : array(); }
        $valid = array();
        foreach ($value as $id => $url) {
            $url = is_string($url) ? esc_url_raw(wp_unslash($url)) : '';
            // Never rewrite or re-scan unchanged gallery entries (including migrated URLs).
            if (is_int($id) && is_array($old) && isset($old[$id]) && $url && $url === $old[$id]) {
                $valid[$id] = $old[$id];
                continue;
            }
            // A new library selection is identified by its attachment ID. Store only
            // WordPress's canonical URL; never trust a different submitted URL.
            $canonical = is_int($id) && $url ? psr_image_guard_attachment($id) : false;
            if (!$canonical) {
                psr_image_guard_notice();
                return is_array($old) ? $old : array();
            }
            $valid[$id] = $canonical;
        }
        $sanitizer->value = $valid;
        return $sanitizer->file_list();
    }

    $key = $field->id(true) . '_id';
    $group = $field->group;
    if ($group) {
        $rows = $group->get_data();
        $row = is_array($rows) ? ($rows[$group->index] ?? array()) : array();
        $old_id = $row[$key] ?? '';
        $base = $group->id(true);
        $submitted = $group->data_to_save[$base][$group->index][$key] ?? 0;
    } else {
        $old_id = $field->get_data($key);
        $submitted = $field->data_to_save[$key] ?? 0;
    }
    $restore = static function () use ($group, $old, $old_id, $key) {
        if ($group) {
            return array('value' => is_string($old) ? $old : '', 'supporting_field_value' => $old_id, 'supporting_field_id' => $key);
        }
        return is_string($old) ? $old : '';
    };
    if ($value === null || $value === false || $value === '') {
        // Clearing the image must clear its supporting attachment ID too.
        if ($group) { $group->data_to_save[$base][$group->index][$key] = 0; }
        else { $field->data_to_save[$key] = 0; }
        $sanitizer->value = '';
        return $sanitizer->file();
    }
    $url = is_string($value) ? esc_url_raw(wp_unslash($value)) : '';
    $id = is_scalar($submitted) ? absint($submitted) : 0;
    // Keep an unchanged stored value and its ID, even after a domain migration.
    if ($url && $url === $old && (!$submitted || $id === absint($old_id))) { return $restore(); }
    if (!$id && $url) { $id = attachment_url_to_postid($url); }
    $canonical = $url ? psr_image_guard_attachment($id) : false;
    if (!$canonical) {
        psr_image_guard_notice();
        return $restore();
    }
    $sanitizer->value = $canonical;
    if ($group) {
        $group->data_to_save[$base][$group->index][$key] = $id;
    } else {
        $field->data_to_save[$key] = $id;
    }
    return $sanitizer->file();
}

// A PDF may have a WordPress preview thumbnail, but is not a featured image.
function psr_image_guard_thumbnail($check, $object_id, $meta_key, $value) {
    if ($check !== null || $meta_key !== '_thumbnail_id') { return $check; }
    if (!is_scalar($value)) { return false; }
    if ((int) $value <= 0) { return $check; }
    if (psr_image_guard_attachment($value)) { return $check; }
    if ((int) get_post_meta($object_id, '_thumbnail_id', true) === (int) $value) { return $check; }
    psr_image_guard_notice();
    return false;
}
add_filter('add_post_metadata', 'psr_image_guard_thumbnail', 10, 4);
add_filter('update_post_metadata', 'psr_image_guard_thumbnail', 10, 4);

function psr_image_guard_enqueue() {
    if (!wp_script_is('media-editor', 'enqueued') && !wp_script_is('media-views', 'enqueued')) { return; }
    $relative = '/inc/admin-js/psr-image-guard.js';
    $path = get_template_directory() . $relative;
    if (is_readable($path)) {
        wp_enqueue_script('psr-image-guard', get_template_directory_uri() . $relative,
            array('jquery', 'media-views'), (string) filemtime($path), true);
    }
}
// Media can be enqueued by metaboxes after admin_enqueue_scripts.
add_action('admin_footer', 'psr_image_guard_enqueue', 1);
