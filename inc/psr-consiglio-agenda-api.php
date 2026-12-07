<?php
/** Sedute del Consiglio comunale per l'Agenda della WebApp. */
defined('ABSPATH') || exit;

function psr_consiglio_register_agenda_routes() {
    $date_arg = array('type' => 'string', 'validate_callback' => 'psr_consiglio_valid_date');
    register_rest_route('psr/v1', '/consiglio-comunale', array(
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => 'psr_consiglio_agenda_list',
        'args' => array(
            'dal' => $date_arg,
            'al' => $date_arg,
            'page' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 10000, 'default' => 1),
            'per_page' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20),
        ),
    ));
    register_rest_route('psr/v1', '/consiglio-comunale/(?P<id>[1-9][0-9]{0,17})', array(
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => 'psr_consiglio_agenda_detail',
    ));
}

function psr_consiglio_valid_date($value) {
    return is_string($value) && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)
        && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function psr_consiglio_agenda_enabled() {
    return post_type_exists('consiglio') && dci_get_option('ck_portaleElencoConsigliComunali') === 'true';
}

// Members supporta sia i ruoli attuali sia la vecchia chiave dei siti già in esercizio.
function psr_consiglio_role_keys() {
    if (!function_exists('members_can_user_view_post')
        || (function_exists('members_content_permissions_enabled') && !members_content_permissions_enabled())) {
        return array();
    }
    return array('_members_access_role', '_role');
}

function psr_consiglio_agenda_time($value) {
    if (!is_string($value) || !preg_match('/^([01]?[0-9]|2[0-3]):([0-5][0-9])$/D', trim($value), $parts)) {
        return null;
    }
    return sprintf('%02d:%s', (int) $parts[1], $parts[2]);
}

function psr_consiglio_agenda_text($value) {
    if (!is_string($value)) {
        return '';
    }
    // Mantiene distinguibili i punti dell'ordine del giorno nel testo per la UI nativa.
    $value = preg_replace('~<br\b[^>]*>|</(?:p|div|li|h[1-6])\s*>~i', "\n", $value);
    $text = html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/[\r\n]+/', "\n", $text));
}

function psr_consiglio_agenda_item($post) {
    if (!($post instanceof WP_Post) || $post->post_type !== 'consiglio' || $post->post_status !== 'publish'
        || $post->post_password !== '') {
        return null;
    }
    foreach (psr_consiglio_role_keys() as $key) {
        if (metadata_exists('post', $post->ID, $key)) {
            return null;
        }
    }
    if (!dci_members_can_user_view_post(0, $post->ID)) {
        return null;
    }

    $timestamp = get_post_meta($post->ID, '_dci_consiglio_data', true);
    if (!$timestamp || filter_var($timestamp, FILTER_VALIDATE_INT) === false) {
        return null;
    }
    // La data CMB2 è un giorno civile. Usiamo lo stesso fuso PHP del campo e della scheda pubblica.
    return array(
        'id' => $post->ID,
        'titolo' => psr_consiglio_agenda_text($post->post_title),
        'descrizione_breve' => psr_consiglio_agenda_text(get_post_meta($post->ID, '_dci_consiglio_descrizione_breve', true)),
        'data' => date('Y-m-d', (int) $timestamp),
        'ora_inizio' => psr_consiglio_agenda_time(get_post_meta($post->ID, '_dci_consiglio_ora_inizio', true)),
        'ora_fine' => psr_consiglio_agenda_time(get_post_meta($post->ID, '_dci_consiglio_ora_fine', true)),
        'url' => get_permalink($post),
    );
}

function psr_consiglio_agenda_list($request) {
    // CMB2 salva a mezzanotte nel fuso PHP; "oggi" è il giorno corrente del Comune.
    $storage_timezone = new DateTimeZone(date_default_timezone_get());
    $to = $request['al'] === null ? null : new DateTimeImmutable($request['al'], $storage_timezone);
    $from = $request['dal'] === null
        ? ($to ? $to->modify('-29 days') : new DateTimeImmutable(wp_date('Y-m-d'), $storage_timezone))
        : new DateTimeImmutable($request['dal'], $storage_timezone);
    $to = $to ?: $from->modify('+29 days');
    if ($to < $from || $from->diff($to)->days > 365) {
        return new WP_Error('psr_consiglio_intervallo', 'Indicare un intervallo ordinato di massimo 366 giorni.', array('status' => 400));
    }

    $page = (int) $request['page'];
    $response = array(
        'schema_version' => 1,
        'enabled' => psr_consiglio_agenda_enabled(),
        'timezone' => wp_timezone_string(),
        'dal' => $from->format('Y-m-d'),
        'al' => $to->format('Y-m-d'),
        'page' => $page,
        'pages' => 0,
        'items' => array(),
    );
    if (!$response['enabled']) {
        return $response;
    }

    $metadata = array('giorno' => array(
        'key' => '_dci_consiglio_data',
        'value' => array($from->getTimestamp(), $to->modify('+1 day')->getTimestamp() - 1),
        'compare' => 'BETWEEN',
        'type' => 'NUMERIC',
    ));
    foreach (psr_consiglio_role_keys() as $key) {
        $metadata[] = array('key' => $key, 'compare' => 'NOT EXISTS');
    }
    $query = new WP_Query(array(
        'post_type' => 'consiglio',
        'post_status' => 'publish',
        'has_password' => false,
        'meta_query' => $metadata,
        'orderby' => array('giorno' => 'ASC', 'ID' => 'ASC'),
        'posts_per_page' => (int) $request['per_page'],
        'paged' => $page,
        'update_post_term_cache' => false,
    ));
    foreach ($query->posts as $post) {
        $item = psr_consiglio_agenda_item($post);
        if ($item !== null) {
            $response['items'][] = $item;
        }
    }
    $response['pages'] = (int) $query->max_num_pages;
    return $response;
}

function psr_consiglio_agenda_detail($request) {
    $id = (int) $request->get_url_params()['id'];
    $item = psr_consiglio_agenda_enabled() ? psr_consiglio_agenda_item(get_post($id)) : null;
    if ($item === null) {
        return new WP_Error('psr_consiglio_non_disponibile', 'Seduta non disponibile.', array('status' => 404));
    }
    $item['ordine_del_giorno'] = psr_consiglio_agenda_text(get_post_meta($id, '_dci_consiglio_ordini_giorno', true));
    $stream = get_post_meta($id, '_dci_consiglio_link_streaming', true);
    $item['url_streaming'] = null;
    if (is_string($stream) && wp_parse_url($stream, PHP_URL_HOST)
        && in_array(strtolower((string) wp_parse_url($stream, PHP_URL_SCHEME)), array('http', 'https'), true)) {
        $item['url_streaming'] = esc_url_raw($stream, array('http', 'https')) ?: null;
    }
    return $item;
}
