<?php
/**
 * Run with "wp eval-file" on an isolated WordPress DB, never production.
 * Checks public AJAX request validation, limits and server-side booking slots.
 */
if (!defined('ABSPATH')) { fwrite(STDERR, "WordPress required\n"); exit(1); }
function psr_pf_assert($condition, $label) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$label}\n"); exit(1); }
    fwrite(STDOUT, "PASS: {$label}\n");
}
psr_pf_assert(function_exists('psr_booking_slot_available'), 'Server booking guard loaded');
psr_pf_assert(function_exists('psr_public_guard_rate_allow'), 'Public rate guard loaded');
psr_pf_assert(function_exists('psr_auth_lock'), 'Atomic authentication locks available');

foreach (array('2008-03-24', '2011-04-25', '2024-04-01', '2026-04-06', '2038-04-26', '2285-03-23') as $monday) {
    psr_pf_assert(dci_is_festivo_nazionale(new DateTime($monday, wp_timezone())), 'Easter Monday: ' . $monday);
}
foreach (array('2024-03-25', '2026-03-30', '2026-04-13', '2038-04-19') as $monday) {
    psr_pf_assert(!dci_is_festivo_nazionale(new DateTime($monday, wp_timezone())), 'Ordinary Monday: ' . $monday);
}

$now = new DateTime('now', psr_booking_timezone());
$first_day = (clone $now)->modify('-3 days');
$last_day = (clone $now)->modify('+70 days');
$office = wp_insert_post(array('post_type'=>'unita_organizzativa','post_status'=>'publish','post_title'=>'CI Booking Office'), true);
$hours = wp_insert_post(array('post_type'=>'post','post_status'=>'draft','post_title'=>'CI Booking Hours'), true);
psr_pf_assert(!is_wp_error($office) && !is_wp_error($hours) && $office > 0 && $hours > 0, 'Mock office and hours created');
try {
    update_post_meta($office, '_dci_unita_organizzativa_orario_uo', $hours);
    update_post_meta($hours, '_dci_orario_data_inizio', $first_day->format('d-m-Y'));
    update_post_meta($hours, '_dci_orario_data_fine', $last_day->format('d-m-Y'));
    foreach (array('lun','mar','mer','gio','ven','sab','dom') as $day) {
        update_post_meta($hours, '_dci_orario_' . $day . '_mattina', '08:00-12:00');
    }
    $place=wp_insert_post(array('post_type'=>'luogo','post_status'=>'publish','post_title'=>"Sede dell'ufficio"),true);
    $other_place=wp_insert_post(array('post_type'=>'luogo','post_status'=>'publish','post_title'=>'Altra sede non associata'),true);
    $service=wp_insert_post(array('post_type'=>'servizio','post_status'=>'publish','post_title'=>'Servizio CI'),true);
    psr_pf_assert(is_int($place)&&is_int($other_place)&&is_int($service),'Booking relationship fixtures created');
    $rest=new WP_REST_Request('GET','/wp/v2/sedi/ufficio');
    $rest->set_query_params(array('id'=>$office));
    $res=rest_do_request($rest);
    psr_pf_assert($res->get_status()===200&&$res->get_data()===array(),'No associated seat returns empty list, never all places: '.wp_json_encode($res->get_data()));
    update_post_meta($office,'_dci_unita_organizzativa_sede_principale',array($place));
    update_post_meta($office,'_dci_unita_organizzativa_altre_sedi',array($place));
    update_post_meta($place,'_dci_luogo_indirizzo','Via Roma');
    $res=rest_do_request($rest);
    $seats=$res->get_data();
    psr_pf_assert($res->get_status()===200&&count($seats)===1&&(int)(is_object($seats[0])?$seats[0]->ID:$seats[0]['ID'])===$place,'Public REST returns only the associated seat, with scalar/array compatibility: '.wp_json_encode($seats));
    update_post_meta($office,'_dci_unita_organizzativa_elenco_servizi_offerti',$service);
    $rest_service=new WP_REST_Request('GET','/wp/v2/servizi/ufficio');
    $rest_service->set_query_params(array('id'=>$office));
    $res=rest_do_request($rest_service);
    psr_pf_assert($res->get_status()===200&&count($res->get_data())===1,'Public REST supports a scalar service association');
    $request = new WP_REST_Request('GET', '/wp/v2/appuntamenti/ufficio/');
    $request->set_param('id', (int) $office);
    $request->set_param('month', (int) $now->format('n'));
    $request->set_param('year', (int) $now->format('Y'));
    $slots = dci_get_appuntamenti_ufficio($request);
    psr_pf_assert(is_array($slots) && count($slots)>0, 'Existing public calendar produces available slots');
    $slot = $slots[0];
    $start = DateTime::createFromFormat('!Y-m-d\TH:i', $slot['startDate'], psr_booking_timezone());
    psr_pf_assert($start instanceof DateTime && $start > $now, 'Calendar returns a future slot');
    $valid_office = array('id'=>(string)$office, 'name'=>'CI Booking Office');
    psr_pf_assert(psr_booking_slot_available($valid_office, $slot), 'Valid calendar slot is accepted');
    $fabricated = $slot;
    $fabricated['startDate'] = (clone $start)->modify('+1 minute')->format('Y-m-d\TH:i');
    psr_pf_assert(!psr_booking_slot_available($valid_office, $fabricated), 'Fabricated time is rejected');
    psr_pf_assert(!psr_booking_slot_available(array('id'=>$hours), $slot), 'Non-office content rejected');
    psr_pf_assert(!psr_booking_slot_available(array('id'=>0), $slot), 'Missing office rejected');
    psr_pf_assert(!psr_booking_slot_available($valid_office, array('startDate'=>'oops','endDate'=>'oops')), 'Malformed dates rejected');

    // Future-month caches must change immediately when an office schedule changes.
    $future = (clone $now)->modify('first day of next month');
    $request->set_param('year',(int)$future->format('Y'));
    $request->set_param('month',(int)$future->format('n'));
    $before = dci_get_appuntamenti_ufficio($request);
    psr_pf_assert(count($before)>0,'Future calendar is populated');
    foreach (array('lun','mar','mer','gio','ven','sab','dom') as $day) {
        update_post_meta($hours, '_dci_orario_' . $day . '_mattina', '15:00-17:00');
    }
    $after = dci_get_appuntamenti_ufficio($request);
    psr_pf_assert(count($after)>0 && $after!==$before && substr($after[0]['startDate'],11)==='15:00','Future calendar immediately reflects edited opening hours');
    psr_pf_assert(!psr_booking_slot_available($valid_office,$before[0]),'Server rejects a slot removed from previously cached schedule');
    delete_post_meta($office,'_dci_unita_organizzativa_orario_uo');
    psr_pf_assert(dci_get_appuntamenti_ufficio($request)===array(),'Removing office schedule invalidates availability immediately');
    update_post_meta($office,'_dci_unita_organizzativa_orario_uo',$hours);
    $request->set_param('year',10000);
    psr_pf_assert(dci_get_appuntamenti_ufficio($request)===array(),'Five-digit year safely rejected');
    $request->set_param('year',array(2026));
    psr_pf_assert(dci_get_appuntamenti_ufficio($request)===array(),'Array year safely rejected');
    $request->set_param('year',9999);
    psr_pf_assert(dci_get_appuntamenti_ufficio($request)===array(),'Dates beyond configured validity return no slots');
    $request->set_param('year',(int)$future->format('Y'));
    update_post_meta($hours,'_dci_orario_data_fine',array('invalid'));
    psr_pf_assert(dci_get_appuntamenti_ufficio($request)===array(),'Malformed stored validity is handled without fatal error');
    update_post_meta($hours,'_dci_orario_data_fine',$last_day->format('d-m-Y'));
    foreach (array('lun','mar','mer','gio','ven','sab','dom') as $day) {
        update_post_meta($hours, '_dci_orario_' . $day . '_mattina', '08:00-12:00');
    }

    // The same municipal wall time must be enforced even when WordPress runs in UTC.
    $utc_site = static function () { return 'UTC'; };
    add_filter('pre_option_timezone_string', $utc_site);
    try {
        update_post_meta($hours, '_dci_orario_data_inizio', '01-01-2026');
        update_post_meta($hours, '_dci_orario_data_fine', '03-01-2027');
        update_post_meta($hours, '_dci_orario_lun_mattina', '08:00-14:00');
        foreach (array('2026-12-07T11:01:00Z','2026-07-06T10:01:00Z') as $instant) {
            $clock = new DateTimeImmutable($instant);
            $civil = $clock->setTimezone(psr_booking_timezone());
            $date = $civil->format('Y-m-d');
            $request->set_param('year', (int) $civil->format('Y'));
            $request->set_param('month', (int) $civil->format('n'));
            $rows = dci_get_appuntamenti_ufficio($request, $clock);
            $today_slots = array_values(array_filter($rows, static function ($row) use ($date) {
                return substr($row['startDate'], 0, 10) === $date;
            }));
            psr_pf_assert(array_column($today_slots, 'startDate') === array($date.'T12:30', $date.'T13:15'), 'At 12:01 Italian time the first slot is 12:30 on '.$date);
            $upcoming = $today_slots[0];
            $slot_time = new DateTimeImmutable($upcoming['startDate'], psr_booking_timezone());
            psr_pf_assert($upcoming['startTimestamp'] === $slot_time->getTimestamp(), 'Public slot has the correct absolute start time in summer and winter');
            $expired = array('startDate'=>$date.'T11:45','endDate'=>$date.'T12:30');
            psr_pf_assert(!psr_booking_slot_available($valid_office, $expired, $clock), 'Submission rejects 11:45 even though the appointment would still be in progress');
            psr_pf_assert(psr_booking_slot_available($valid_office, $upcoming, $clock), '12:30 can still be booked at 12:01');
            psr_pf_assert(!psr_booking_slot_available($valid_office, $upcoming, $slot_time), 'Submission rejects a slot at its exact start');
        }
        $request->set_param('year', 0);
        $request->set_param('month', 0);
        $turn_of_year = dci_get_appuntamenti_ufficio($request, new DateTimeImmutable('2026-12-31T23:01:00Z'));
        psr_pf_assert($turn_of_year && substr($turn_of_year[0]['startDate'], 0, 7) === '2027-01', 'Default month and year turn over at Italian midnight');
    } finally {
        remove_filter('pre_option_timezone_string', $utc_site);
    }

    // Furci Siculo and Itala use different dashes when entering the same kind of office hours.
    $thursday_noon = new DateTimeImmutable('2026-12-10 12:01', psr_booking_timezone());
    $request->set_param('year', 2026);
    $request->set_param('month', 12);
    $expected_starts = array('12:30', '13:15', '15:00', '15:45', '16:30', '17:15');
    foreach (array('hyphen' => '-', 'en dash' => '–') as $format => $dash) {
        update_post_meta($hours, '_dci_orario_gio_mattina', "08:00 $dash 14:00");
        update_post_meta($hours, '_dci_orario_gio_pomeriggio', "15:00 $dash 18:00");
        $starts = array();
        foreach (dci_get_appuntamenti_ufficio($request, $thursday_noon) as $row) {
            if (substr($row['startDate'], 0, 10) === '2026-12-10') {
                $starts[] = substr($row['startDate'], 11);
            }
        }
        psr_pf_assert($starts === $expected_starts, "Morning, afternoon and lunch break with $format");
        $afternoon = array('startDate' => '2026-12-10T15:00', 'endDate' => '2026-12-10T15:45');
        $lunch = array('startDate' => '2026-12-10T14:00', 'endDate' => '2026-12-10T14:45');
        psr_pf_assert(psr_booking_slot_available($valid_office, $afternoon, $thursday_noon), "Submission accepts the afternoon opening with $format");
        psr_pf_assert(!psr_booking_slot_available($valid_office, $lunch, $thursday_noon), "Submission rejects the lunch break with $format");
    }
    foreach (array('Chiuso', '08:00 – 14:75', '14:00 – 08:00', '08:00 – 14:00 su richiesta') as $invalid_hours) {
        psr_pf_assert(dci_parse_orario_range($invalid_hours) === null, 'Not a bookable interval: ' . $invalid_hours);
    }

    $booking = array(
      'action'=>'save_appuntamento','privacy'=>'1',
      'name'=>'Giulia','surname'=>'Rossi', 'email'=>'giulia@example.test',
      'moreDetails'=>'Descrizione prova', 'office'=>wp_json_encode($valid_office),
      'appointment'=>wp_json_encode($slot),
      'service'=>wp_json_encode(array('id'=>5,'name'=>'Servizio di prova')),
    );
    $limits = psr_public_guard_limits();
    psr_pf_assert(psr_public_guard_valid_fields($booking, 'save_appuntamento', $limits), 'Unchanged booking form payload accepted');
    $booking['appointment']='not JSON';
    psr_pf_assert(!psr_public_guard_valid_fields($booking, 'save_appuntamento', $limits), 'Malformed booking request rejected');
    $assistance = array(
      'action'=>'save_richiesta_assistenza', 'nome'=>'Giulia','cognome'=>'Rossi',
      'email'=>'giulia@example.test','servizio'=>'Servizio',
      'privacyChecked'=>'1'
    );
    psr_pf_assert(psr_public_guard_valid_fields($assistance,'save_richiesta_assistenza',$limits), 'Existing assistance form accepted');
    psr_pf_assert(psr_public_guard_valid_fields(array('action'=>'save_rating','title'=>'Voto','star'=>'5'),'save_rating',$limits), 'Existing rating accepted');

    $old_ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $_SERVER['REMOTE_ADDR']='8.8.8.8';
    try {
        psr_pf_assert(psr_public_guard_rate_allow('psr_ci_booking_rate', 2, ''), 'First request permitted');
        psr_pf_assert(psr_public_guard_rate_allow('psr_ci_booking_rate', 2, ''), 'Second request permitted');
        psr_pf_assert(!psr_public_guard_rate_allow('psr_ci_booking_rate', 2, ''), 'Third request blocked');
        for ($i=0;$i<10;$i++) {
            psr_pf_assert(psr_public_guard_rate_allow('psr_ci_email',100,'ci@example.test'), 'Email limit request ' . ($i+1));
        }
        psr_pf_assert(!psr_public_guard_rate_allow('psr_ci_email',100,'ci@example.test'), 'Email abuse after ten requests blocked');
        psr_pf_assert(psr_public_guard_rate_allow('psr_ci_email',100,'different@example.test'), 'Unrelated email remains permitted');
    } finally {
        if ($old_ip===null) { unset($_SERVER['REMOTE_ADDR']); } else { $_SERVER['REMOTE_ADDR']=$old_ip; }
    }
} finally {
    foreach(array($place??0,$other_place??0,$service??0) as $fixture){if(is_int($fixture)&&$fixture>0){wp_delete_post($fixture,true);}}
    wp_delete_post($office, true);
    wp_delete_post($hours, true);
}
fwrite(STDOUT,"PSR public forms / booking smoke checks passed\n");
