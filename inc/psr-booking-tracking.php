<?php
/** PSR - Esito prenotazioni: condivide OTP/sessione, non cambia il calendario legacy. */
if (!defined('ABSPATH')) { exit; }
function psr_booking_tracking_enabled() {
    return psr_case_options()['enabled'] && (!defined('PSR_BOOKING_TRACKING_ENABLED') || PSR_BOOKING_TRACKING_ENABLED!==false);
}
function psr_booking_ticket($id) { return 'APP-'.get_the_date('Ymd',$id).'-'.str_pad((string)$id,5,'0',STR_PAD_LEFT); }
function psr_booking_email($id) { return psr_case_email(psr_case_meta($id,'_dci_appuntamento_email_richiedente')); }
function psr_booking_owned($id,$email) {
    $p=get_post($id);
    $hash=psr_case_meta($id,'_psr_booking_verified');
    return $p && $p->post_type==='appuntamento' && $p->post_status==='publish' && $email!=='' && $email===psr_booking_email($id)
        && $hash!=='' && hash_equals($hash,psr_case_email_hash($email));
}
function psr_booking_labels() { return array('pending'=>'In attesa di conferma','accepted'=>'Accettata','rejected'=>'Rifiutata','cancelled'=>'Annullata'); }
function psr_booking_decision($id) {
    $raw=psr_case_meta($id,'_psr_booking_decision');
    $d=json_decode($raw,true);
    return is_array($d) && is_string($d['state']??null) && isset(psr_booking_labels()[$d['state']])?$d:array('state'=>'pending','message'=>'','date'=>'');
}
/**
 * Only the decision, its public message and the date belong in either history view.
 * Older decisions have a site-local date but no offset. Preserve their original text.
 */
function psr_booking_public_event($decision) {
    $labels = psr_booking_labels();
    $state = is_array($decision) ? ($decision['state'] ?? '') : '';
    if (!is_string($state) || $state === 'pending' || !isset($labels[$state])) {
        return null;
    }
    $date = is_string($decision['date'] ?? null) ? $decision['date'] : '';
    $local_time = isset($decision['timestamp']) && is_int($decision['timestamp']);
    if ($local_time) {
        $date = wp_date('Y-m-d H:i:s', $decision['timestamp'], psr_booking_timezone());
    }
    return array(
        'state' => $labels[$state],
        'date' => $date,
        'date_label' => $date === '' ? '' : $date . ($local_time ? ' (ora di Roma)' : ' (ora registrata dal sito)'),
        'message' => is_string($decision['message'] ?? null) ? $decision['message'] : '',
    );
}

function psr_booking_recorded_events($id) {
    global $wpdb;
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC",
        $id, '_psr_booking_history'
    ));
    if ($wpdb->last_error !== '') {
        return null;
    }
    $events = array();
    foreach ($rows as $raw) {
        $event = psr_booking_public_event(json_decode($raw, true));
        if ($event !== null) {
            $events[] = $event;
        }
    }
    return $events;
}

/** Called under the existing booking decision lock. Confirm what was actually persisted. */
function psr_booking_record_decision($id, $decision) {
    $event = psr_booking_public_event($decision);
    if ($event === null) {
        return true;
    }
    $recorded = psr_booking_recorded_events($id);
    if ($recorded === null) {
        return false;
    }
    if (in_array($event, $recorded, true)) {
        return true;
    }
    add_post_meta($id, '_psr_booking_history', wp_slash(wp_json_encode($decision)));
    $recorded = psr_booking_recorded_events($id);
    return $recorded !== null && in_array($event, $recorded, true);
}

function psr_booking_history($id, $decision) {
    $received = get_post_datetime($id, 'date', 'gmt');
    $date = $received ? wp_date('Y-m-d H:i:s', $received->getTimestamp(), psr_booking_timezone()) : get_post_field('post_date', $id, 'raw');
    $receipt = array(
        'state' => psr_booking_labels()['pending'],
        'date' => $date,
        'date_label' => $date . ($received ? ' (ora di Roma)' : ' (ora registrata dal sito)'),
        'message' => 'Richiesta di appuntamento ricevuta.',
    );
    $events = psr_booking_recorded_events($id) ?? array();
    $current = psr_booking_public_event($decision);
    // Include the authoritative decision even if its journal write has to be retried.
    if ($current !== null && !in_array($current, $events, true)) {
        $events[] = $current;
    }
    array_unshift($events, $receipt);
    return $events;
}
function psr_booking_data($id) {
    $p='_dci_appuntamento_';
    return array('Ufficio'=>psr_case_meta($id,$p.'unita_organizzativa'),'Servizio'=>psr_case_meta($id,$p.'servizio'),
        'Sede'=>psr_case_meta($id,'_psr_booking_place'),'Inizio richiesto'=>psr_case_meta($id,$p.'data_ora_inizio_appuntamento'),
        'Fine richiesta'=>psr_case_meta($id,$p.'data_ora_fine_appuntamento'));
}
function psr_booking_portal() {
    $url=dci_get_template_page_url('page-templates/prenota-appuntamento.php');
    return ($url?:home_url('/prenota-appuntamento/')).'#psr-case-area-title';
}
function psr_booking_admin_url($id) {
    return add_query_arg(array('post_type'=>'appuntamento','page'=>'psr-booking-decision','booking_id'=>(int)$id),admin_url('edit.php'));
}
function psr_booking_can_manage($id) {
    $p=get_post($id);
    return $p && $p->post_type==='appuntamento' && $p->post_status==='publish' && is_user_logged_in()
        && current_user_can('read_post',$id) && current_user_can('edit_post',$id);
}
function psr_booking_mail($id,$kind,$to) {
    $d=psr_booking_decision($id); $state=$d['state']; $ticket=psr_booking_ticket($id);
    if ($kind!=='office' && !psr_booking_owned($id,$to)) { return false; }
    $titles=array('pending'=>'Richiesta appuntamento ricevuta','accepted'=>'Appuntamento confermato','rejected'=>'Richiesta appuntamento rifiutata','cancelled'=>'Appuntamento annullato');
    $title=$kind==='office'?'Nuova richiesta prenotazione appuntamento':$titles[$state];
    $intro=$kind==='office'?'Una nuova richiesta attende la valutazione dell’ufficio.':($state==='pending'?'La richiesta è stata ricevuta. Attendi la conferma del Comune prima di recarti in ufficio.':($state==='accepted'?'Il Comune ha accettato la richiesta. L’appuntamento è confermato.':'Il Comune ha aggiornato l’esito della richiesta.'));
    $data=psr_booking_data($id);
    if ($kind==='office') { $data['Richiedente']=get_post_field('post_title',$id,'raw'); $data['E-mail']=psr_booking_email($id); $data['Telefono']=psr_case_meta($id,'_dci_appuntamento_telefono_richiedente'); $data['Dettagli']=psr_case_meta($id,'_dci_appuntamento_dettaglio_richiesta'); }
    $html='<p>'.esc_html($intro).'</p>';
    $url=$kind==='office'?psr_booking_admin_url($id):psr_booking_portal();
    if (function_exists('psr_case_mail_layout')) {
        $html.=psr_case_mail_box('Codice prenotazione',$ticket,'Esito: '.psr_booking_labels()[$state]).psr_case_mail_rows($data);
        if (!empty($d['message'])) { $html.='<p><strong>Comunicazione del Comune:</strong><br>'.nl2br(esc_html($d['message'])).'</p>'; }
        $html.=psr_case_mail_button($url,$kind==='office'?'Gestisci la prenotazione':'Consulta i miei appuntamenti');
        $html.='<p style="font-size:13px;color:#536579">'.($kind==='office'?'Accedi con il tuo account amministrativo e i permessi sulla pratica.':'Inserisci la tua e-mail e il codice OTP per consultare lo stato della prenotazione.').'</p>';
        $headers=array();
        if ($kind==='office') {
            $from=dci_get_option('email_principale'); $reply=psr_booking_email($id);
            if (is_email($from)) { $headers[]='From: '.psr_case_mail_comune().' <'.$from.'>'; }
            if (is_email($reply)) { $headers[]='Reply-To: '.$reply; }
        }
        return psr_case_mail_send_html($to,array('subject'=>psr_case_mail_subject($title.' - '.$ticket),'html'=>psr_case_mail_layout($title,'Servizio Prenota appuntamento',$html)),$headers);
    }
    return wp_mail($to,'['.get_bloginfo('name').'] '.$title.' - '.$ticket,$intro."\n".implode("\n",$data)."\n".($d['message']??'')."\n".$url)===true;
}
function psr_booking_list($email,$page) {
    $q=new WP_Query(array('post_type'=>'appuntamento','post_status'=>'publish','posts_per_page'=>10,'paged'=>$page,
        'meta_key'=>'_psr_booking_verified','meta_value'=>psr_case_email_hash($email),'orderby'=>'date','order'=>'DESC','fields'=>'ids',
        'update_post_meta_cache'=>false,'update_post_term_cache'=>false,'ignore_sticky_posts'=>true));
    $items=array();
    foreach ($q->posts as $id) {
        if (!psr_booking_owned($id,$email)) { continue; }
        $d=psr_booking_decision($id); $data=psr_booking_data($id);
        $items[]=array('id'=>$id,'ticket'=>psr_booking_ticket($id),'date'=>get_the_date('d/m/Y',$id),
            'state'=>psr_booking_labels()[$d['state']],'category'=>$data['Ufficio'],'reason'=>$data['Servizio']?:'Appuntamento',
            'place'=>$data['Sede'],'details'=>implode(' · ',array_filter(array($data['Inizio richiesto'],$data['Fine richiesta']))),
            'events'=>psr_booking_history($id,$d));
    }
    wp_send_json_success(array('items'=>$items,'pages'=>(int)$q->max_num_pages,'page'=>$page));
}
add_action('admin_menu',static function() {
    if (psr_booking_tracking_enabled()) {
        add_submenu_page('edit.php?post_type=appuntamento','Esito prenotazione','Gestione esito','edit_appuntamenti','psr-booking-decision','psr_booking_admin_page');
    }
},35);
add_filter('manage_appuntamento_posts_columns',static function($c) {
    if (psr_booking_tracking_enabled()) { $c['psr_booking_status']='Esito'; }
    return $c;
},99);
add_action('manage_appuntamento_posts_custom_column',static function($col,$id) {
    if ($col!=='psr_booking_status' || !psr_booking_can_manage($id)) { return; }
    if (!psr_booking_owned($id,psr_booking_email($id))) { echo 'Storica / non verificata'; return; }
    $d=psr_booking_decision($id);
    echo esc_html(psr_booking_labels()[$d['state']]).'<br><a href="'.esc_url(psr_booking_admin_url($id)).'">Gestisci esito</a>';
},10,2);
add_action('add_meta_boxes_appuntamento',static function($post) {
    if (!psr_booking_tracking_enabled() || !psr_booking_can_manage($post->ID) || !psr_booking_owned($post->ID,psr_booking_email($post->ID))) { return; }
    add_meta_box('psr-booking-status','Esito prenotazione',static function($p) {
        echo '<p>'.esc_html(psr_booking_labels()[psr_booking_decision($p->ID)['state']]).'</p><a class="button button-primary" href="'.esc_url(psr_booking_admin_url($p->ID)).'">Gestisci esito</a>';
    },'appuntamento','side','high');
});
function psr_booking_admin_page() {
    $id=isset($_GET['booking_id']) && is_string($_GET['booking_id'])?absint($_GET['booking_id']):0;
    echo '<div class="wrap"><h1>Gestione esito appuntamento</h1><p><a href="'.esc_url(admin_url('edit.php?post_type=appuntamento')).'">← Tutti gli appuntamenti</a></p>';
    if (!$id) { echo '<p>Seleziona una prenotazione dall’elenco.</p></div>'; return; }
    if (!psr_booking_tracking_enabled() || !psr_booking_can_manage($id) || !psr_booking_owned($id,psr_booking_email($id))) { wp_die('Pratica non disponibile.', '',array('response'=>403)); }
    $d=psr_booking_decision($id);
    $result=is_string($_GET['result']??null)?$_GET['result']:'';
    $msgs=array('history_blocked'=>'Operazione sospesa: impossibile conservare la comunicazione precedente. Riprova.',
        'history_retry'=>'Esito registrato. Per completare lo storico e inviare la comunicazione, scegli Riprova notifica.',
        'ok'=>'Esito registrato e notifica accettata dal trasporto di posta.','mail'=>'Esito registrato, ma invio e-mail non riuscito. Usa Riprova notifica.','stale'=>'La pratica è stata aggiornata. Controlla l’esito corrente.','invalid'=>'Operazione non consentita o dati non validi.','busy'=>'Pratica in aggiornamento, riprova.');
    if (isset($msgs[$result])) { echo '<div class="notice notice-info"><p>'.esc_html($msgs[$result]).'</p></div>'; }
    echo '<div style="max-width:760px;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:24px"><h2>'.esc_html(psr_booking_ticket($id)).'</h2><p><strong>'.esc_html(psr_booking_labels()[$d['state']]).'</strong></p><p>'.esc_html(get_post_field('post_title',$id,'raw')).' · '.esc_html(psr_booking_email($id)).'</p>';
    foreach (psr_booking_data($id) as $k=>$v) { echo '<p><strong>'.esc_html($k).':</strong> '.esc_html($v).'</p>'; }
    echo '<h3>Storico dell’appuntamento</h3><ol class="psr-booking-history">';
    foreach (psr_booking_history($id, $d) as $event) {
        echo '<li><strong>'.esc_html($event['state']).'</strong> · '.esc_html($event['date_label']);
        if ($event['message'] !== '') {
            echo '<p>'.nl2br(esc_html($event['message'])).'</p>';
        }
        echo '</li>';
    }
    echo '</ol>';
    echo '<p><a href="'.esc_url(get_edit_post_link($id,'raw')).'">Dettagli originali della richiesta</a></p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('psr_booking_decide_'.$id);
    echo '<input type="hidden" name="action" value="psr_booking_decide"><input type="hidden" name="booking_id" value="'.esc_attr($id).'"><input type="hidden" name="expected" value="'.esc_attr($d['state']).'"><p><label for="psr-booking-msg">Comunicazione al cittadino (obbligatoria per rifiuto o annullamento)</label><br><textarea id="psr-booking-msg" name="message" rows="4" maxlength="2000" style="width:100%"></textarea></p>';
    if ($d['state']==='pending') { echo '<button class="button button-primary" name="decision" value="accepted">Accetta e conferma</button> <button class="button" name="decision" value="rejected">Rifiuta richiesta</button>'; }
    if ($d['state']==='accepted') { echo '<button class="button" name="decision" value="cancelled">Annulla appuntamento</button>'; }
    if ($d['state']!=='pending') { echo ' <button class="button" name="decision" value="retry">Riprova notifica</button>'; }
    echo '</form></div></div>';
}
function psr_booking_apply_decision($id,$expected,$next,$message) {
    if (!psr_booking_tracking_enabled() || !psr_booking_can_manage($id) || !psr_booking_owned($id,psr_booking_email($id))) { return 'invalid'; }
    $lock=psr_case_lock('booking-decision|'.$id);
    if (!$lock) { return 'busy'; }
    try {
        $d=psr_booking_decision($id);
        if ($d['state']!==$expected) { return 'stale'; }
        if ($next==='retry' && $d['state']!=='pending') {
            if (!psr_booking_record_decision($id, $d)) { return 'history_retry'; }
            $last=(int)psr_case_fresh(psr_case_key('booking_retry',$id));
            if ($last && $last>time()-60) { return 'busy'; }
            if (!set_transient(psr_case_key('booking_retry',$id),time(),60)) { return 'busy'; }
        } else {
            if (!(($expected==='pending' && in_array($next,array('accepted','rejected'),true)) || ($expected==='accepted' && $next==='cancelled'))) { return 'invalid'; }
            if (!is_string($message) || strlen($message)>8000 || (in_array($next,array('rejected','cancelled'),true) && trim($message)==='')) { return 'invalid'; }
            if ($next==='accepted') {
                $start=psr_case_meta($id,'_dci_appuntamento_data_ora_inizio_appuntamento');
                $date=DateTime::createFromFormat('!Y-m-d\TH:i',$start,psr_booking_timezone());
                if (!$date || $date<=new DateTime('now',psr_booking_timezone())) { return 'invalid'; }
            }
            // Protect a legacy or partially recorded decision before replacing the authoritative snapshot.
            if (!psr_booking_record_decision($id, $d)) { return 'history_blocked'; }
            $timestamp = time();
            $new=array('state'=>$next,'message'=>sanitize_textarea_field($message),'date'=>wp_date('Y-m-d H:i:s',$timestamp,psr_booking_timezone()),'timestamp'=>$timestamp,'operator'=>get_current_user_id());
            update_post_meta($id,'_psr_booking_decision',wp_slash(wp_json_encode($new)));
            if (psr_booking_decision($id) !== $new) { return 'invalid'; }
            if (!psr_booking_record_decision($id, $new)) { return 'history_retry'; }
        }
        try { $sent=psr_booking_mail($id,'decision',psr_booking_email($id)); } catch (Throwable $e) { $sent=false; }
        return $sent?'ok':'mail';
    } finally { psr_auth_unlock($lock); }
}
add_action('admin_post_psr_booking_decide',static function() {
    $id=absint(psr_case_post('booking_id'));
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !psr_booking_can_manage($id)) { wp_die('Accesso non consentito.', '',array('response'=>403)); }
    check_admin_referer('psr_booking_decide_'.$id);
    $result=psr_booking_apply_decision($id,psr_case_post('expected'),psr_case_post('decision'),sanitize_textarea_field(psr_case_post('message')));
    wp_safe_redirect(add_query_arg('result',$result,psr_booking_admin_url($id))); exit;
});
