<?php
/** PSR - Gestione pratica comunale. Nessuna modifica alle capability esistenti. */
if (!defined('ABSPATH')) { exit; }
function psr_case_admin_allowed($id) {
    $p=get_post($id);
    return $p && psr_case_type($id)!=='' && ($p->post_status==='private' || ($p->post_type==='richiesta_assistenza' && $p->post_status==='publish'))
        && is_user_logged_in() && current_user_can('read_post',$id) && current_user_can('edit_post',$id);
}
/** Coordinate fornite dal cittadino, non certificate. Nessuna chiamata a Google prima del clic. */
function psr_case_admin_gps($id) {
    if (!psr_case_admin_allowed($id)) { return null; }
    $gps=json_decode(psr_case_meta($id,'_psr_case_gps'),true);
    if (!is_array($gps)) { return null; }
    $manual=($gps['source']??'')==='manual';
    if ($manual && (!array_key_exists('accuracy',$gps) || $gps['accuracy']!==null)) { return null; }
    foreach ($manual?array('lat'=>90,'lng'=>180):array('lat'=>90,'lng'=>180,'accuracy'=>100000) as $key=>$limit) {
        $n=$gps[$key]??null;
        if ((!is_int($n) && !is_float($n)) || !is_finite((float)$n) || abs($n)>$limit || ($key==='accuracy' && $n<0)) { return null; }
    }
    $gps['url']='https://www.google.com/maps/search/?api=1&query='.rawurlencode(number_format($gps['lat'],6,'.','').','.number_format($gps['lng'],6,'.',''));
    return $gps;
}
function psr_case_admin_gps_html($id) {
    $gps=psr_case_admin_gps($id);
    if (!$gps) { return ''; }
    return '<div style="border:1px solid #dcdcde;border-radius:8px;padding:12px;margin:12px 0"><p style="margin-top:0"><strong>Posizione indicata dal cittadino</strong><br>'.esc_html(number_format($gps['lat'],6,'.','').', '.number_format($gps['lng'],6,'.','')).'<br>'.(($gps['source']??'')==='manual'?'Coordinate inserite manualmente. Precisione non disponibile.':'Precisione stimata: '.esc_html((string)round($gps['accuracy'])).' m.').' Posizione non certificata.</p><a class="button button-secondary" href="'.esc_url($gps['url']).'" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">Apri in Google Maps</a><p class="description" style="margin-bottom:0">Aprendo la mappa, le sole coordinate vengono trasmesse a Google.</p></div>';
}
function psr_case_admin_url($id) {
    return add_query_arg(array('post_type'=>psr_case_type($id)?:'segnala_disservizio','page'=>'psr-case-manage','report_id'=>(int)$id),admin_url('edit.php'));
}
function psr_case_settings_url() { return add_query_arg(array('post_type'=>'segnala_disservizio','page'=>'psr-case-settings'),admin_url('edit.php')); }
function psr_case_admin_file_url($id,$file) {
    return add_query_arg(array('action'=>'psr_case_admin_file','report_id'=>$id,'file'=>$file,
        '_wpnonce'=>wp_create_nonce('psr_case_admin_file_'.$id.'_'.$file)),admin_url('admin-post.php'));
}
function psr_case_admin_menu() {
    add_submenu_page('edit.php?post_type=richiesta_assistenza','Configurazione assistenza','Configurazione tracciamento','manage_options','psr-case-settings','psr_case_settings_page');
    add_submenu_page('edit.php?post_type=segnala_disservizio','Configurazione segnalazioni','Configurazione tracciamento','manage_options','psr-case-settings','psr_case_settings_page');
    if (psr_case_options()['enabled']) {
        add_submenu_page('edit.php?post_type=richiesta_assistenza','Gestione pratica','Gestione pratica','edit_posts','psr-case-manage','psr_case_manage_page');
        add_submenu_page('edit.php?post_type=segnala_disservizio','Gestione pratica','Gestione pratica','edit_posts','psr-case-manage','psr_case_manage_page');
    }
}
add_action('admin_menu','psr_case_admin_menu',30);
function psr_case_settings_page() {
    if (!current_user_can('manage_options')) { wp_die('Accesso non consentito.', '',array('response'=>403)); }
    $o=psr_case_options();
    echo '<div class="wrap"><h1>Gestione segnalazioni e assistenza</h1><p>Configurazione PSR per questo Comune. Tutte le funzioni sono attive di default.</p>';
    if (isset($_GET['saved'])) { echo '<div class="notice notice-success"><p>Configurazione salvata.</p></div>'; }
    if (!is_ssl()) { echo '<div class="notice notice-warning"><p>Il servizio OTP richiede HTTPS. Verificare la configurazione del portale prima di utilizzarlo.</p></div>'; }
    if (defined('PSR_CASE_TRACKING_ENABLED') && PSR_CASE_TRACKING_ENABLED===false) {
        echo '<div class="notice notice-warning"><p>Modulo disabilitato dal parametro di emergenza PSR_CASE_TRACKING_ENABLED.</p></div>';
    }
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="max-width:760px;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:24px">';
    wp_nonce_field('psr_case_settings_save');
    echo '<input type="hidden" name="action" value="psr_case_settings_save">';
    $labels=array('enabled'=>'Abilita gestione e tracciamento di segnalazioni e assistenza','require_otp'=>'Richiedi verifica OTP per le nuove pratiche',
        'receipt'=>'Invia ricevuta di acquisizione tramite e-mail','updates'=>'Notifica il cittadino al cambio di stato','gps'=>'Proponi posizione GPS facoltativa da dispositivo mobile');
    foreach ($labels as $key=>$label) {
        echo '<p><label><input type="checkbox" name="psr_case_'.$key.'" value="1" '.checked($o[$key],true,false).'> '.esc_html($label).'</label></p>';
    }
    echo '<p class="description">La disattivazione del modulo ripristina il percorso di invio precedente. L’e-mail rimane obbligatoria. Le pratiche già acquisite non vengono eliminate.</p>';
    echo '<p class="description">L’OTP utilizza il trasporto già configurato per l’OTP amministrativo. Nessuna password aggiuntiva.</p>';
    echo '<p class="description">Le segnalazioni storiche senza e-mail verificata restano riservate agli uffici. Per le prenotazioni il nuovo flusso richiede sempre l’OTP quando il tracciamento è attivo.</p>';
    submit_button('Salva configurazione');
    echo '</form>';
    if (function_exists('psr_case_mail_preview_allowed') && psr_case_mail_preview_allowed()) {
        $preview=is_string($_GET['mail_preview']??null)?$_GET['mail_preview']:'';
        if ($preview==='rate') { echo '<div class="notice notice-warning"><p>Attendi prima di ripetere il test.</p></div>'; }
        elseif (preg_match('/^[01]{4}$/D',$preview)) {
            $labels=array('Comune','Ricevuta cittadino','OTP','Aggiornamento');
            echo '<div class="notice notice-info"><p>Esito del trasporto e-mail: ';
            foreach ($labels as $i=>$label) { echo esc_html($label.': '.($preview[$i]==='1'?'accettata':'non riuscita')).' · '; }
            echo 'Verificare la consegna nella casella destinataria.</p></div>';
        }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="max-width:760px;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:24px;margin-top:16px"><h2>Anteprima e-mail istituzionali</h2><p>Invia quattro modelli dimostrativi a tecnico@p-service.it. Nessun dato reale e nessun OTP di accesso valido.</p>';
        wp_nonce_field('psr_case_mail_preview_send');
        echo '<input type="hidden" name="action" value="psr_case_mail_preview_send">';
        submit_button('Invia e-mail di prova');
        echo '</form>';
    }
    echo '</div>';
}
function psr_case_settings_save() {
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_die('Accesso non consentito.', '',array('response'=>403)); }
    check_admin_referer('psr_case_settings_save');
    $o=array();
    foreach (array('enabled','require_otp','receipt','updates','gps') as $key) { $o[$key]=($_POST['psr_case_'.$key]??'')==='1'; }
    update_option('_psr_case_tracking_v1',$o,false);
    wp_safe_redirect(add_query_arg('saved','1',psr_case_settings_url())); exit;
}
add_action('admin_post_psr_case_settings_save','psr_case_settings_save');

function psr_case_columns($columns) {
    if (psr_case_options()['enabled']) { $columns['psr_case_state']='Stato pratica'; $columns['psr_case_office']='Ufficio'; }
    return $columns;
}
function psr_case_column($column,$id) {
    if (!in_array($column,array('psr_case_state','psr_case_office'),true) || !psr_case_admin_allowed($id)) { return; }
    $c=psr_case_current($id);
    if ($column==='psr_case_state') {
        echo '<strong>'.esc_html(psr_case_states()[$c['state']]??'Ricevuta').'</strong><br><a href="'.esc_url(psr_case_admin_url($id)).'">Gestisci pratica</a>';
    } else {
        $office=absint($c['office']??0);
        echo esc_html($office?get_the_title($office):'Da assegnare');
    }
}
foreach (array('segnala_disservizio','richiesta_assistenza') as $case_type) {
    add_filter('manage_'.$case_type.'_posts_columns','psr_case_columns');
    add_action('manage_'.$case_type.'_posts_custom_column','psr_case_column',10,2);
}
add_filter('post_row_actions',static function($actions,$post) {
    if (psr_case_options()['enabled'] && psr_case_type($post->ID)!=='' && psr_case_admin_allowed($post->ID)) {
        $actions['psr_case_manage']='<a href="'.esc_url(psr_case_admin_url($post->ID)).'">Gestisci pratica</a>';
    }
    return $actions;
},20,2);
function psr_case_add_workflow_box($post) {
    if (!psr_case_options()['enabled']) { return; }
    add_meta_box('psr-case-workflow','Gestione pratica',static function($post) {
        if (!psr_case_admin_allowed($post->ID)) { return; }
        $c=psr_case_current($post->ID);
        echo '<p>Stato: <strong>'.esc_html(psr_case_states()[$c['state']]??'Ricevuta').'</strong></p><p><a class="button button-primary" href="'.esc_url(psr_case_admin_url($post->ID)).'">Gestisci pratica e allegati</a></p>';
        echo psr_case_admin_gps_html($post->ID);
    },$post->post_type,'side','high');
}
add_action('add_meta_boxes_segnala_disservizio','psr_case_add_workflow_box');
add_action('add_meta_boxes_richiesta_assistenza','psr_case_add_workflow_box');
function psr_case_admin_offices() {
    return get_posts(array('post_type'=>'unita_organizzativa','post_status'=>'publish','posts_per_page'=>200,'orderby'=>'title','order'=>'ASC','update_post_meta_cache'=>false,'update_post_term_cache'=>false));
}
function psr_case_manage_page() {
    if (!psr_case_options()['enabled']) { wp_die('Modulo non attivo.'); }
    $id=isset($_GET['report_id']) && is_string($_GET['report_id'])?absint($_GET['report_id']):0;
    echo '<div class="wrap"><h1>Gestione pratica</h1><p><a href="'.esc_url(admin_url('edit.php?post_type='.(psr_case_type($id)?:'segnala_disservizio'))).'">← Tutte le pratiche</a></p>';
    if (!$id) { echo '<p>Seleziona «Gestisci pratica» dalla lista delle segnalazioni.</p></div>'; return; }
    if (!psr_case_admin_allowed($id)) { wp_die('Accesso non consentito.', '',array('response'=>403)); }
    $p=get_post($id); $events=psr_case_events($id); $c=$events[0]??array('state'=>'received','office'=>0,'priority'=>'normal');
    $prefix=psr_case_prefix($id);
    $email=psr_case_email(psr_case_meta($id,$prefix.'email'));
    $verified=$email!=='' && psr_case_owned($id,$email);
    $notice=is_string($_GET['result']??null)?sanitize_key($_GET['result']):'';
    $notices=array('saved'=>'Aggiornamento registrato.','mail_failed'=>'Aggiornamento registrato; invio e-mail non riuscito.','duplicate'=>'Aggiornamento già registrato.',
        'invalid'=>'Controllare i dati, l’ufficio e l’eventuale allegato. Nessuna modifica registrata.','busy'=>'Pratica in aggiornamento. Riprova.','storage'=>'Salvataggio non riuscito. Riprova.','file_limit'=>'Limite di otto allegati di lavorazione raggiunto.');
    if (isset($notices[$notice])) {
        echo '<div class="notice notice-'.(in_array($notice,array('saved','duplicate'),true)?'success':'warning').'"><p>'.esc_html($notices[$notice]).'</p></div>';
    }
    echo '<div style="max-width:1000px;display:grid;gap:16px"><section style="background:white;padding:20px;border:1px solid #dcdcde;border-radius:12px">';
    echo '<h2 style="margin-top:0">'.esc_html($p->post_title).' — '.esc_html(psr_case_meta($id,$prefix.($p->post_type==='richiesta_assistenza'?'servizio':'tipologia'))).'</h2>';
    echo '<p><strong>Stato:</strong> '.esc_html(psr_case_states()[$c['state']]??'Ricevuta').'</p>';
    echo '<p><strong>Richiedente:</strong> '.esc_html(psr_case_meta($id,$prefix.'nome').' '.psr_case_meta($id,$prefix.'cognome')).'<br><strong>E-mail:</strong> '.esc_html($email).' — '.($verified?'verificata':'non verificata').'</p>';
    echo '<p><strong>Luogo:</strong> '.esc_html(psr_case_meta($id,$prefix.'luogo')).' '.esc_html(psr_case_meta($id,$prefix.'riferimento_luogo')).'</p>';
    echo '<p>'.nl2br(esc_html(psr_case_meta($id,$prefix.'dettagli'))).'</p>';
    echo psr_case_admin_gps_html($id);
    echo '<p><a href="'.esc_url(get_edit_post_link($id,'raw')).'">Dati originali e allegati del cittadino</a></p></section>';
    echo '<section style="background:white;padding:20px;border:1px solid #dcdcde;border-radius:12px"><h2 style="margin-top:0">Aggiorna la pratica</h2>';
    echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('psr_case_save_'.$id);
    echo '<input type="hidden" name="action" value="psr_case_save"><input type="hidden" name="report_id" value="'.esc_attr($id).'"><input type="hidden" name="event_id" value="'.esc_attr(bin2hex(random_bytes(16))).'">';
    echo '<p><label for="psr-case-state"><strong>Stato</strong></label><br><select id="psr-case-state" name="state" style="width:100%;max-width:420px">';
    foreach (psr_case_states() as $key=>$label) { echo '<option value="'.esc_attr($key).'" '.selected($c['state'],$key,false).'>'.esc_html($label).'</option>'; }
    echo '</select></p><p><label for="psr-case-office"><strong>Ufficio competente</strong></label><br><select name="office" id="psr-case-office" style="width:100%;max-width:420px"><option value="0">Da assegnare</option>';
    foreach (psr_case_admin_offices() as $office) { echo '<option value="'.esc_attr($office->ID).'" '.selected((int)($c['office']??0),$office->ID,false).'>'.esc_html($office->post_title).'</option>'; }
    echo '</select></p><p><label for="psr-case-priority"><strong>Priorità</strong></label><br><select id="psr-case-priority" name="priority" style="width:100%;max-width:420px">';
    foreach (psr_case_priorities() as $key=>$label) { echo '<option value="'.esc_attr($key).'" '.selected($c['priority']??'normal',$key,false).'>'.esc_html($label).'</option>'; }
    echo '</select></p><p><label for="psr-case-public"><strong>Comunicazione al cittadino</strong></label><br><textarea id="psr-case-public" name="public_message" rows="4" maxlength="4000" style="width:100%" placeholder="Visibile nell’area riservata del cittadino"></textarea></p>';
    echo '<p><label for="psr-case-internal"><strong>Note interne</strong></label><br><textarea id="psr-case-internal" name="internal_note" rows="4" maxlength="4000" style="width:100%" placeholder="Riservate agli operatori"></textarea></p>';
    echo '<p><label for="psr-case-file"><strong>Allegato di lavorazione (facoltativo)</strong></label><br><input type="file" id="psr-case-file" name="case_file" accept="image/jpeg,image/png,image/webp,application/pdf" style="max-width:100%"><br><span class="description">JPEG, PNG, WebP o PDF semplice, massimo 2 MB; massimo otto allegati di lavorazione per pratica.</span></p>';
    echo '<p><label><input type="checkbox" name="share_file" value="1"> Rendi l’allegato disponibile anche al cittadino verificato</label></p>';
    echo '<p><label><input type="checkbox" name="notify" value="1" '.checked(psr_case_options()['updates'],true,false).'> Invia notifica di aggiornamento al cittadino verificato</label></p>';
    submit_button('Salva aggiornamento');
    echo '</form></section><section style="background:white;padding:20px;border:1px solid #dcdcde;border-radius:12px"><h2 style="margin-top:0">Storico della pratica</h2><p class="description">Ultimi 100 aggiornamenti, in ordine decrescente. Le note interne non vengono pubblicate.</p>';
    if (!$events) { echo '<p>Nessun aggiornamento registrato.</p>'; }
    foreach ($events as $e) {
        $user=get_userdata((int)($e['operator']??0));
        echo '<article style="border-top:1px solid #dcdcde;padding:12px 0"><strong>'.esc_html(psr_case_states()[$e['state']]).'</strong> · '.esc_html($e['date']??'').' · '.esc_html($user?$user->display_name:'Operatore').'<br>';
        if (!empty($e['public'])) { echo '<p><strong>Comunicazione:</strong><br>'.nl2br(esc_html($e['public'])).'</p>'; }
        if (!empty($e['internal'])) { echo '<p><strong>Nota interna:</strong><br>'.nl2br(esc_html($e['internal'])).'</p>'; }
        if (!empty($e['file'])) { echo '<p><a href="'.esc_url(psr_case_admin_file_url($id,$e['file'])).'">'.esc_html($e['file_label']??'Scarica allegato').'</a> · '.(!empty($e['shared'])?'Condiviso':'Riservato').'</p>'; }
        echo '</article>';
    }
    echo '</section></div></div>';
}
function psr_case_redirect_result($id,$result) {
    wp_safe_redirect(add_query_arg('result',$result,psr_case_admin_url($id))); exit;
}
function psr_case_file_count($id) {
    global $wpdb;
    return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $wpdb->postmeta WHERE post_id=%d AND meta_key LIKE %s",$id,$wpdb->esc_like('_psr_case_file_').'%'));
}
function psr_case_encode_admin_file($file) {
    if (!is_array($file) || ($file['error']??null)!==UPLOAD_ERR_OK || !is_string($file['tmp_name']??null)
        || !is_uploaded_file($file['tmp_name']) || !is_int($file['size']??null) || $file['size']<1 || $file['size']>2097152) { return false; }
    if (!function_exists('psr_report_photo_encode') || !function_exists('psr_report_pdf_encode')) { return false; }
    $path=$file['tmp_name'];
    $encoded=@file_get_contents($path,false,null,0,5)==='%PDF-'?psr_report_pdf_encode($path):psr_report_photo_encode($path);
    return is_string($encoded)?$encoded:false;
}
function psr_case_save_admin() {
    $id=absint(psr_case_post('report_id'));
    if (!psr_case_options()['enabled'] || ($_SERVER['REQUEST_METHOD']??'')!=='POST' || !$id || !psr_case_admin_allowed($id)) {
        wp_die('Accesso non consentito.', '',array('response'=>403));
    }
    check_admin_referer('psr_case_save_'.$id);
    $state=psr_case_post('state'); $priority=psr_case_post('priority'); $office_raw=psr_case_post('office');
    $event_id=psr_case_post('event_id');
    $public=sanitize_textarea_field(psr_case_post('public_message'));
    $internal=sanitize_textarea_field(psr_case_post('internal_note'));
    if (!isset(psr_case_states()[$state],psr_case_priorities()[$priority]) || !ctype_digit($office_raw)
        || !preg_match('/\A[a-f0-9]{32}\z/D',$event_id) || strlen($public)>16000 || strlen($internal)>16000
        || (int)($_SERVER['CONTENT_LENGTH']??0)>2300000) { psr_case_redirect_result($id,'invalid'); }
    $office=(int)$office_raw;
    if ($office) {
        $p=get_post($office);
        if (!$p || $p->post_type!=='unita_organizzativa' || $p->post_status!=='publish') { psr_case_redirect_result($id,'invalid'); }
    }
    $file=$_FILES['case_file']??null; $encoded=null; $label='';
    if ($file!==null && (!is_array($file) || ($file['error']??null)!==UPLOAD_ERR_NO_FILE)) {
        $encoded=psr_case_encode_admin_file($file);
        if ($encoded===false) { psr_case_redirect_result($id,'invalid'); }
        $label=strpos($encoded,'pdf:')===0?'Documento di lavorazione.pdf':'Immagine di lavorazione.jpg';
    }
    $lock=psr_case_lock('workflow|'.$id);
    if (!$lock) { psr_case_redirect_result($id,'busy'); }
    $result='storage'; $notify=false; $email='';
    try {
        $events=psr_case_events($id);
        $current=$events[0]??array('state'=>'received','office'=>0,'priority'=>'normal');
        $duplicate=false;
        foreach ($events as $e) { if (($e['event_id']??'')===$event_id) { $duplicate=true; break; } }
        if ($duplicate) { $result='duplicate'; }
        elseif ($encoded!==null && psr_case_file_count($id)>=8) { $result='file_limit'; }
        else {
            $file_id=$encoded===null?'':bin2hex(random_bytes(16));
            $key='_psr_case_file_'.$file_id;
            if ($encoded===null || add_post_meta($id,$key,$encoded,true)) {
                $shared=$file_id!=='' && psr_case_post('share_file')==='1';
                $visible=$state!==$current['state'] || $public!=='' || $shared;
                $event=array('event_id'=>$event_id,'date'=>current_time('Y-m-d H:i:s'),'operator'=>get_current_user_id(),
                    'state'=>$state,'office'=>$office,'priority'=>$priority,'public'=>$public,'internal'=>$internal,
                    'file'=>$file_id,'file_label'=>$label,'shared'=>$shared,'visible'=>$visible);
                $json=wp_json_encode($event);
                if (is_string($json) && add_post_meta($id,'_psr_case_event',wp_slash($json),false)) {
                    $result='saved';
                    $email=psr_case_email(psr_case_meta($id,psr_case_prefix($id).'email'));
                    $notify=$visible && psr_case_options()['updates'] && psr_case_post('notify')==='1' && $email!=='' && psr_case_owned($id,$email);
                } elseif ($file_id!=='') { delete_post_meta($id,$key); }
            }
        }
    } finally { psr_auth_unlock($lock); }
    if ($notify) {
        try {
            if (function_exists('psr_case_mail_build')) {
                $sent=psr_case_mail_send_html($email,psr_case_mail_build('update',get_post_field('post_title',$id,'raw'),psr_case_mail_report_data($id),$id,psr_case_states()[$state]));
            } else {
                $sent=wp_mail($email,'Aggiornamento segnalazione - '.get_the_title($id),
                    "Il Comune ha aggiornato la tua segnalazione.\nAccedi a Le mie segnalazioni nel portale istituzionale per consultare lo stato e gli eventuali allegati.");
            }
        } catch (Throwable $e) { $sent=false; }
        if (!$sent) { $result='mail_failed'; }
    }
    psr_case_redirect_result($id,$result);
}
add_action('admin_post_psr_case_save','psr_case_save_admin');
function psr_case_find_file_event($id,$file) {
    if (!is_string($file) || !preg_match('/\A[a-f0-9]{32}\z/D',$file)) { return null; }
    // Gli otto allegati possono precedere gli ultimi cento eventi; ricerca puntuale senza caricare i blob.
    global $wpdb;
    $rows=$wpdb->get_col($wpdb->prepare("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s AND meta_value LIKE %s ORDER BY meta_id DESC LIMIT 10",
        $id,'_psr_case_event','%'.$wpdb->esc_like('"file":"'.$file.'"').'%'));
    foreach ((array)$rows as $raw) {
        $e=json_decode($raw,true);
        if (is_array($e) && ($e['file']??'')===$file) { return $e; }
    }
    return null;
}
function psr_case_emit_file($id,$file) {
    $encoded=psr_case_meta($id,'_psr_case_file_'.$file);
    $pdf=strpos($encoded,'pdf:')===0;
    $raw=$pdf?substr($encoded,4):$encoded;
    $data=strlen($raw)<=($pdf?2796204:655360)?base64_decode($raw,true):false;
    if (!$data || ($pdf?(strlen($data)>2097152 || substr($data,0,5)!=='%PDF-'):(substr($data,0,3)!=="\xFF\xD8\xFF"))) {
        wp_die('Allegato non disponibile.', '',array('response'=>404));
    }
    nocache_headers();
    header('Cache-Control: private, no-store, max-age=0',true);
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: sandbox; default-src 'none'");
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="allegato-disservizio-'.(int)$id.($pdf?'.pdf':'.jpg').'"');
    header('Content-Length: '.strlen($data));
    echo $data; exit;
}
function psr_case_admin_file() {
    $id=isset($_GET['report_id']) && is_string($_GET['report_id'])?absint($_GET['report_id']):0;
    $file=$_GET['file']??'';
    if (!psr_case_options()['enabled'] || !$id || !psr_case_admin_allowed($id) || !psr_case_find_file_event($id,$file)) { wp_die('Accesso non consentito.', '',array('response'=>403)); }
    check_admin_referer('psr_case_admin_file_'.$id.'_'.$file);
    psr_case_emit_file($id,$file);
}
add_action('admin_post_psr_case_admin_file','psr_case_admin_file');
function psr_case_download() {
    psr_case_public_guard();
    if (!psr_case_rate('read')) { psr_case_public_error('Riprova più tardi.',429); }
    $s=psr_case_session(); $id=absint(psr_case_post('report_id')); $file=psr_case_post('file');
    if (!$s || !$id || !psr_case_owned($id,$s['email'])) { psr_case_public_error('Accesso non consentito.',403); }
    $e=psr_case_find_file_event($id,$file);
    if (!$e || empty($e['shared'])) { psr_case_public_error('Accesso non consentito.',403); }
    psr_case_emit_file($id,$file);
}
add_action('wp_ajax_psr_case_download','psr_case_download');
add_action('wp_ajax_nopriv_psr_case_download','psr_case_download');
