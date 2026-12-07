<?php
/** Run with WP-CLI in the isolated browser-test database. */
if (!defined('WP_CLI') || !WP_CLI) { exit(1); }

foreach (array('PSR CI anagrafe' => 101, 'PSR CI autorizzazioni' => 1) as $name => $count) {
    $term = wp_insert_term($name, 'categorie_servizio');
    if (is_wp_error($term)) { throw new RuntimeException($term->get_error_message()); }
    for ($i = 1; $i <= $count; $i++) {
        $id = wp_insert_post(array(
            'post_type' => 'servizio',
            'post_status' => 'publish',
            'post_title' => sprintf('%s %03d', $name, $i),
        ), true);
        if (is_wp_error($id)) { throw new RuntimeException($id->get_error_message()); }
        $result = wp_set_object_terms($id, (int) $term['term_id'], 'categorie_servizio');
        if (is_wp_error($result)) { throw new RuntimeException($result->get_error_message()); }
    }
}
