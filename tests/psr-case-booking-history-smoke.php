<?php
/** Run via wp eval-file in the isolated CI installation. */
if (!defined('ABSPATH')) {
    exit(1);
}

$id = wp_insert_post(array(
    'post_type' => 'appuntamento',
    'post_status' => 'publish',
    'post_title' => 'Fixture storica',
    'post_date' => '2026-07-01 10:15:00',
    'post_date_gmt' => '2026-07-01 10:15:00',
), true);
if (is_wp_error($id) || !$id) {
    throw new RuntimeException('Cannot create test appointment');
}
$previous_user = get_current_user_id();
try {
    // Two replies in the same second, with the text date of an older UTC-configured site.
    $accepted = array('state'=>'accepted','date'=>'2026-07-01 10:17:00','message'=>'Confermato','operator'=>41);
    $cancelled = array('state'=>'cancelled','date'=>'2026-07-01 10:17:00','message'=>"Chiusura\nstraordinaria",'operator'=>42);
    add_post_meta($id, '_psr_booking_history', wp_slash(wp_json_encode($accepted)));
    add_post_meta($id, '_psr_booking_history', wp_slash(wp_json_encode($cancelled)));
    $events = psr_booking_history($id, $cancelled);
    if (array_column($events,'state') !== array('In attesa di conferma','Accettata','Annullata')
        || array_column($events,'date') !== array('2026-07-01 12:15:00','2026-07-01 10:17:00','2026-07-01 10:17:00')
        || array_column($events,'message') !== array('Richiesta di appuntamento ricevuta.','Confermato',"Chiusura\nstraordinaria")) {
        throw new RuntimeException('Missing decision, duplicate current decision or legacy date changed');
    }
    if ($events[0]['date_label'] !== '2026-07-01 12:15:00 (ora di Roma)' || $events[1]['date_label'] !== '2026-07-01 10:17:00 (ora registrata dal sito)') {
        throw new RuntimeException('Distinguish the original site clock from known Rome civil time');
    }
    foreach ($events as $event) {
        if (array_keys($event) !== array('state','date','date_label','message')) {
            throw new RuntimeException('Non-public event data in booking history');
        }
    }
    delete_post_meta($id, '_psr_booking_history');
    $cancelled['timestamp'] = strtotime('2026-07-01 10:18:00 UTC');
    $events = psr_booking_history($id, $cancelled);
    if (array_column($events,'state') !== array('In attesa di conferma','Annullata') || $events[1]['date'] !== '2026-07-01 12:18:00') {
        throw new RuntimeException('Fallback for a booking with only its current decision');
    }
    wp_set_current_user(1);
    $email = 'test-booking-history@example.test';
    update_post_meta($id, '_dci_appuntamento_email_richiedente', $email);
    update_post_meta($id, '_psr_booking_verified', psr_case_email_hash($email));
    update_post_meta($id, '_psr_booking_decision', wp_slash(wp_json_encode($accepted)));

    // A short-circuit metadata filter can report success without writing anything.
    $blocked_state = 'accepted';
    $no_write = static function ($check, $object_id, $key, $value) use ($id, &$blocked_state) {
        if ($object_id === $id && $key === '_psr_booking_history' && (json_decode($value, true)['state'] ?? '') === $blocked_state) {
            return true;
        }
        return $check;
    };
    add_filter('add_post_metadata', $no_write, 10, 4);
    try {
        if (psr_booking_apply_decision($id, 'accepted', 'cancelled', 'Chiusura definitiva') !== 'history_blocked'
            || psr_booking_decision($id) !== $accepted || psr_booking_recorded_events($id) !== array()) {
            throw new RuntimeException('Never overwrite a legacy decision until it is in the journal');
        }
        $blocked_state = 'cancelled';
        if (psr_booking_apply_decision($id, 'accepted', 'cancelled', 'Chiusura definitiva') !== 'history_retry') {
            throw new RuntimeException('A missing journal write must be visible to the operator');
        }
        $current = psr_booking_decision($id);
        $events = psr_booking_history($id, $current);
        if ($current['state'] !== 'cancelled' || count(psr_booking_recorded_events($id)) !== 1
            || array_column($events,'message') !== array('Richiesta di appuntamento ricevuta.','Confermato','Chiusura definitiva')) {
            throw new RuntimeException('A partial journal write must preserve the legacy message and the latest outcome');
        }
    } finally {
        remove_filter('add_post_metadata', $no_write, 10);
    }
    if (psr_booking_apply_decision($id, 'cancelled', 'retry', '') !== 'ok'
        || count(psr_booking_recorded_events($id)) !== 2
        || psr_booking_history($id, psr_booking_decision($id)) !== $events
        || !psr_booking_record_decision($id, $current) || count(psr_booking_recorded_events($id)) !== 2) {
        throw new RuntimeException('Retry must repair the journal exactly once without losing an earlier reply');
    }
    echo "PASS: full booking history, legacy upgrade, same-second order, clock labels and journal repair\n";
} finally {
    wp_set_current_user($previous_user);
    wp_delete_post($id, true);
}
