<?php
/**
 * PSR - Segnalazioni: verifica e-mail e sessioni cittadino.
 * Non crea utenti, non modifica login, ruoli, SMTP o sessioni WordPress.
 */
if (!defined('ABSPATH')) { exit; }
if (is_readable(__DIR__.'/psr-case-mail.php')) { require_once __DIR__.'/psr-case-mail.php'; }

function psr_case_options() {
    $saved = get_option('_psr_case_tracking_v1', array());
    $defaults = array('enabled'=>true,'require_otp'=>true,'receipt'=>true,'updates'=>true,'gps'=>true);
    $out = $defaults;
    foreach ($defaults as $key=>$value) {
        if (is_array($saved) && array_key_exists($key,$saved)) { $out[$key] = $saved[$key] === true || $saved[$key] === 1 || $saved[$key] === '1'; }
    }
    if (defined('PSR_CASE_TRACKING_ENABLED') && PSR_CASE_TRACKING_ENABLED === false) { $out['enabled']=false; }
    return $out;
}
function psr_case_email($raw) {
    if (!is_string($raw)) { return ''; }
    $raw=trim($raw);
    if (strlen($raw)>254 || !is_email($raw) || sanitize_email($raw)!==$raw) { return ''; }
    $at=strrpos($raw,'@');
    // Il dominio non distingue le maiuscole; la parte locale non viene fusa con altre caselle.
    return substr($raw,0,$at).'@'.strtolower(substr($raw,$at+1));
}
function psr_case_email_hash($email) { return hash('sha256','psr-case-email-v1|'.$email); }
function psr_case_key($kind,$value) {
    return 'psrcase_'.$kind.'_'.hash_hmac('sha256',(string)$value,wp_salt('auth'));
}
function psr_case_cookie_name($kind) { return '__Host-psrcase_'.$kind.'_'.substr(hash('sha256',home_url('/')),0,12); }
function psr_case_cookie($kind) {
    $value=$_COOKIE[psr_case_cookie_name($kind)]??'';
    return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/D',$value) ? $value : '';
}
function psr_case_set_cookie($kind,$value,$expires=0) {
    if (!is_ssl() || headers_sent()) { return false; }
    return setcookie(psr_case_cookie_name($kind),$value,array('expires'=>$expires,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict'));
}
function psr_case_fresh($key) {
    return function_exists('psr_auth_fresh_transient') ? psr_auth_fresh_transient($key) : false;
}
function psr_case_lock($key) {
    return function_exists('psr_auth_lock') && function_exists('psr_auth_unlock') && function_exists('psr_auth_fresh_transient')
        ? psr_auth_lock('citizen_case|'.$key,250) : false;
}
function psr_case_session($touch=true) {
    if (!psr_case_options()['enabled'] || !is_ssl()) { return null; }
    $token=psr_case_cookie('session');
    if ($token==='') { return null; }
    $key=psr_case_key('session',$token); $lock=psr_case_lock($key);
    if (!$lock) { return null; }
    try {
        $state=psr_case_fresh($key); $now=time();
        if (!is_array($state) || empty($state['email']) || psr_case_email($state['email'])!==$state['email']
            || (int)($state['expires']??0)<=$now || (int)($state['idle']??0)<=$now) { return null; }
        if ($touch) {
            $state['idle']=min($now+900,(int)$state['expires']);
            set_transient($key,$state,max(1,$state['idle']-$now));
        }
        return $state;
    } finally { psr_auth_unlock($lock); }
}
function psr_case_revoke_session() {
    $token=psr_case_cookie('session');
    if ($token==='') { return true; }
    $key=psr_case_key('session',$token); $lock=psr_case_lock($key);
    if (!$lock) { return false; }
    try {
        if (psr_case_fresh($key)!==false && !delete_transient($key)) { return false; }
        return true;
    } finally { psr_auth_unlock($lock); }
}
function psr_case_rate($kind,$email='') {
    // Quote indipendenti dall'OTP amministrativo; lock DB anche con richieste concorrenti.
    $now=time(); $ip=$_SERVER['REMOTE_ADDR']??'';
    if (!is_string($ip) || !filter_var($ip,FILTER_VALIDATE_IP)) { $ip='unknown'; }
    $scopes=array();
    if ($kind==='send') {
        $scopes=array(
            array('mail|'.$email,1800,3),
            array('ip|'.$ip,600,12),
            array('site',600,120),
            array('cooldown|'.$email,60,1)
        );
    } elseif ($kind==='verify') {
        $scopes=array(array('mail|'.$email,1800,12),array('ip|'.$ip,600,40),array('site',600,300));
    } else {
        $scopes=array(array('ip|'.$ip,60,90),array('site',60,600));
    }
    $limits=array(); $locks=array(); $counts=array();
    foreach ($scopes as $scope) {
        $cooldown=strpos($scope[0],'cooldown|')===0;
        $key=psr_case_key('rate',$kind.'|'.$scope[0].($cooldown?'':'|'.(int)floor($now/$scope[1])));
        $limits[$key]=array($scope[1],$scope[2],$cooldown?$scope[1]:$scope[1]*2);
    }
    ksort($limits);
    try {
        foreach ($limits as $key=>$limit) {
            $lock=psr_case_lock($key);
            if (!$lock) { return false; }
            $locks[]=$lock;
        }
        foreach ($limits as $key=>$limit) {
            $count=(int)psr_case_fresh($key);
            if ($count >= $limit[1]) { return false; }
            $counts[$key]=$count+1;
        }
        foreach ($limits as $key=>$limit) {
            if (!set_transient($key,$counts[$key],$limit[2])) { return false; }
        }
        return true;
    } finally { foreach (array_reverse($locks) as $lock) { psr_auth_unlock($lock); } }
}
function psr_case_public_error($message,$status=400) { wp_send_json_error(array('message'=>$message),$status); }
function psr_case_public_guard() {
    nocache_headers();
    header('Cache-Control: private, no-store, max-age=0',true);
    if (!psr_case_options()['enabled']) { psr_case_public_error('Servizio non disponibile.',503); }
    if (!is_ssl() || ($_SERVER['REQUEST_METHOD']??'')!=='POST' || ($_SERVER['HTTP_X_PSR_CASE']??'')!=='1'
        || !check_ajax_referer('dci_segnalazione_disservizio','nonce',false)) { psr_case_public_error('Sessione non valida. Ricarica la pagina.',403); }
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>16384 || !empty($_FILES) || count($_POST)>10) { psr_case_public_error('Richiesta non valida.',413); }
    foreach ($_POST as $v) { if (!is_string($v) || strlen($v)>1024) { psr_case_public_error('Richiesta non valida.',422); } }
    $origin=$_SERVER['HTTP_ORIGIN']??'';
    if ($origin!=='') {
        $p=wp_parse_url(home_url('/'));
        $expected=isset($p['scheme'],$p['host']) ? $p['scheme'].'://'.$p['host'].(isset($p['port'])?':'.$p['port']:'') : '';
        if (!is_string($origin) || $origin!==$expected) { psr_case_public_error('Origine non consentita.',403); }
    }
}
function psr_case_post($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : ''; }
function psr_case_mail_otp($email,$code) {
    if (function_exists('psr_case_mail_build') && function_exists('psr_case_mail_send_html')) {
        $m=psr_case_mail_build('otp',$code);
        if (function_exists('psr_otp_smtp_enabled') && psr_otp_smtp_enabled()) {
            return function_exists('psr_otp_smtp_send') && psr_otp_smtp_send($email,$m['subject'],$m['html'],null,true,$m['plain'])===true;
        }
        return psr_case_mail_send_html($email,$m);
    }
    $subject='['.wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES).'] Codice verifica segnalazioni';
    $body="Codice di verifica: ".$code."\n\nScade dopo 5 minuti. Non condividere il codice. Se non hai richiesto l'accesso, ignora questo messaggio.";
    // Identico percorso di trasporto dell'OTP PSR, ma nessun coinvolgimento dell'account amministrativo.
    if (function_exists('psr_otp_smtp_enabled') && psr_otp_smtp_enabled()) {
        return function_exists('psr_otp_smtp_send') && psr_otp_smtp_send($email,$subject,$body)===true;
    }
    return wp_mail($email,$subject,$body)===true;
}
function psr_case_request_otp() {
    psr_case_public_guard();
    $email=psr_case_email(psr_case_post('email'));
    if ($email==='') { psr_case_public_error('Inserisci un indirizzo e-mail valido.',422); }
    if (!psr_case_rate('send',$email)) { psr_case_public_error('Troppi tentativi. Attendi prima di richiedere un altro codice.',429); }
    $browser=psr_case_cookie('challenge');
    if ($browser==='') { $browser=bin2hex(random_bytes(32)); }
    $key=psr_case_key('challenge',$browser); $lock=psr_case_lock($key);
    if (!$lock) { psr_case_public_error('Riprova tra qualche secondo.',429); }
    $ok=false; $error='Invio del codice non riuscito. Riprova tra qualche minuto.';
    try {
        $old=psr_case_fresh($key);
        if (is_array($old) && (int)($old['sent']??0)>time()-60) {
            $error='Attendi almeno 60 secondi prima di richiedere un nuovo codice.';
        } else {
            $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
            $state=array('email'=>$email,'digest'=>hash_hmac('sha256',$browser.'|'.$email.'|'.$code,wp_salt('nonce')),
                'expires'=>time()+300,'sent'=>time(),'attempts'=>3);
            if (psr_case_set_cookie('challenge',$browser,time()+600) && set_transient($key,$state,300)) {
                if (psr_case_mail_otp($email,$code)) { $ok=true; }
                else { delete_transient($key); }
            }
        }
    } catch (Throwable $e) { delete_transient($key); }
    finally { psr_auth_unlock($lock); }
    if (!$ok) { psr_case_public_error($error,503); }
    wp_send_json_success(array('message'=>'Se l’indirizzo è corretto, riceverai un codice di verifica. Controlla anche la posta indesiderata.'));
}
function psr_case_verify_otp() {
    psr_case_public_guard();
    $email=psr_case_email(psr_case_post('email')); $code=psr_case_post('code');
    $browser=psr_case_cookie('challenge');
    if ($email==='' || !preg_match('/\A[0-9]{6}\z/D',$code) || $browser==='') { psr_case_public_error('Codice non valido o scaduto.',403); }
    if (!psr_case_rate('verify',$email)) { psr_case_public_error('Troppi tentativi. Riprova più tardi.',429); }
    $key=psr_case_key('challenge',$browser); $lock=psr_case_lock($key);
    if (!$lock) { psr_case_public_error('Riprova tra qualche secondo.',429); }
    $ok=false;
    try {
        $state=psr_case_fresh($key);
        if (is_array($state) && ($state['email']??'')===$email && (int)($state['expires']??0)>time() && (int)($state['attempts']??0)>0) {
            $digest=hash_hmac('sha256',$browser.'|'.$email.'|'.$code,wp_salt('nonce'));
            if (hash_equals((string)$state['digest'],$digest)) {
                // Il codice viene consumato sotto lock prima di creare una sessione nuova.
                if (delete_transient($key) && psr_case_revoke_session()) {
                    $token=bin2hex(random_bytes(32)); $now=time(); $session_key=psr_case_key('session',$token);
                    if (set_transient($session_key,array('email'=>$email,'expires'=>$now+3600,'idle'=>$now+900),900)) {
                        $ok=psr_case_set_cookie('session',$token,$now+3600);
                        if (!$ok) { delete_transient($session_key); }
                    }
                    psr_case_set_cookie('challenge','',time()-3600);
                }
            } else {
                $state['attempts']--;
                if ($state['attempts']<=0) { delete_transient($key); }
                else { set_transient($key,$state,max(1,(int)$state['expires']-time())); }
            }
        }
    } finally { psr_auth_unlock($lock); }
    if (!$ok) { psr_case_public_error('Codice non valido o scaduto. Se necessario richiedine uno nuovo.',403); }
    wp_send_json_success(array('email'=>$email,'expires_in'=>900));
}
function psr_case_session_endpoint() {
    psr_case_public_guard();
    if (!psr_case_rate('read')) { psr_case_public_error('Riprova più tardi.',429); }
    $s=psr_case_session();
    wp_send_json_success(array('email'=>$s?$s['email']:'','expires_in'=>$s?max(0,min($s['idle'],$s['expires'])-time()):0));
}
function psr_case_logout() {
    psr_case_public_guard();
    if (!psr_case_revoke_session()) { psr_case_public_error('Riprova tra qualche secondo.',503); }
    $browser=psr_case_cookie('challenge');
    if ($browser!=='') {
        $key=psr_case_key('challenge',$browser); $lock=psr_case_lock($key);
        if (!$lock) { psr_case_public_error('Riprova tra qualche secondo.',503); }
        try { delete_transient($key); } finally { psr_auth_unlock($lock); }
    }
    psr_case_set_cookie('challenge','',time()-3600);
    psr_case_set_cookie('session','',time()-3600);
    wp_send_json_success();
}
function psr_case_gps_types() {
    return array('Danneggiamento luogo pubblico','Illuminazione pubblica non funzionante','Buche o dissesto stradale','Segnaletica stradale danneggiata o mancante','Semaforo non funzionante','Rifiuti abbandonati o mancata raccolta','Verde pubblico e alberature','Arredo urbano danneggiato','Barriere architettoniche o problemi di accessibilità','Perdita d’acqua o problema alla rete idrica','Fognatura o caditoia ostruita','Animali vaganti o problematiche igienico-sanitarie');
}
function psr_case_coordinates($params,$type) {
    if (!psr_case_options()['gps'] || ($type!=='richiesta_assistenza' && ($params['luogo_id']??'')!=='altro' && !in_array($type,psr_case_gps_types(),true)) || ($params['psr_gps_consent']??'')!=='1') { return null; }
    $source=$params['psr_gps_source']??'gps';
    if (!in_array($source,array('gps','manual'),true)) { return null; }
    $v=array();
    $limits=$source==='manual'?array('lat'=>90,'lng'=>180):array('lat'=>90,'lng'=>180,'accuracy'=>100000);
    foreach ($limits as $k=>$max) {
        $raw=$params['psr_gps_'.$k]??null;
        if (!is_string($raw) || strlen($raw)>30 || !is_numeric($raw)) { return null; }
        $n=(float)$raw;
        if (!is_finite($n) || abs($n)>$max || ($k==='accuracy' && $n<0)) { return null; }
        $v[$k]=round($n,$k==='accuracy'?0:6);
    }
    if ($source==='manual') { $v['source']='manual'; $v['accuracy']=null; }
    return $v;
}
function psr_case_submission_context($email,$params,$type) {
    $o=psr_case_options();
    if (!$o['enabled']) { return null; }
    $canonical=psr_case_email($email);
    $s=psr_case_session();
    $verified=$canonical!=='' && $s && hash_equals($s['email'],$canonical);
    if ($o['require_otp'] && !$verified) { psr_case_public_error('Verifica l’indirizzo e-mail con il codice OTP prima di inviare la richiesta.',403); }
    return array('email'=>$canonical,'verified'=>(bool)$verified,'gps'=>psr_case_coordinates($params,$type));
}
function psr_case_record_submission($id,$context) {
    if (!is_array($context)) { return true; }
    if ($context['verified']) {
        if (psr_case_email(psr_case_meta($id,psr_case_prefix($id).'email'))!==$context['email']
            || !add_post_meta($id,'_psr_case_verified_email',psr_case_email_hash($context['email']),true)) { return false; }
    }
    if ($context['gps']!==null) {
        if (!add_post_meta($id,'_psr_case_gps',wp_slash(wp_json_encode($context['gps'])),true)) { return false; }
    }
    return true;
}
function psr_case_receipt($context,$ticket,$params=array(),$photos=array()) {
    if (!is_array($context) || !$context['verified'] || !psr_case_options()['receipt']) { return null; }
    if (function_exists('psr_case_mail_copy_receipt')) {
        if (!empty($context['gps']) && is_array($context['gps'])) {
            $params['gps']=$context['gps']['lat'].', '.$context['gps']['lng'].(($context['gps']['source']??'')==='manual'?' (coordinate inserite manualmente)':' (precisione circa '.$context['gps']['accuracy'].' m)');
        }
        return psr_case_mail_copy_receipt($context['email'],$ticket,$params,$photos);
    }
    return wp_mail($context['email'],'Segnalazione acquisita - '.$ticket,
        "La tua segnalazione è stata acquisita dal Comune.\nCodice: ".$ticket."\n\nPuoi consultarla dal servizio Segnala disservizio > Le mie segnalazioni del portale istituzionale.")===true;
}
function psr_case_states() { return array('received'=>'Ricevuta','assigned'=>'Presa in carico','working'=>'In lavorazione','waiting'=>'In attesa','resolved'=>'Risolta','closed'=>'Chiusa'); }
function psr_case_priorities() { return array('normal'=>'Normale','high'=>'Alta','urgent'=>'Urgente'); }
// Lettura selettiva: non caricare gli allegati base64 quando si elencano pratiche.
function psr_case_meta($id,$key) {
    global $wpdb;
    $v=$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s ORDER BY meta_id ASC LIMIT 1",(int)$id,$key));
    return is_string($v)?$v:'';
}
function psr_case_events($id) {
    global $wpdb;
    $rows=$wpdb->get_col($wpdb->prepare("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s ORDER BY meta_id DESC LIMIT 100",(int)$id,'_psr_case_event'));
    $out=array();
    foreach ((array)$rows as $row) {
        $v=json_decode($row,true);
        if (is_array($v) && isset(psr_case_states()[$v['state']??''])) { $out[]=$v; }
    }
    return $out;
}
function psr_case_current($id) {
    $events=psr_case_events($id);
    return $events[0]??array('state'=>'received','office'=>0,'priority'=>'normal');
}
function psr_case_type($id) {
    $type=get_post_type($id);
    return in_array($type,array('segnala_disservizio','richiesta_assistenza'),true)?$type:'';
}
function psr_case_prefix($id) {
    $type=psr_case_type($id);
    return $type!==''?'_dci_'.$type.'_':'';
}
function psr_case_owned($id,$email) {
    $p=get_post($id);
    $stored=psr_case_meta($id,'_psr_case_verified_email');
    return $p && psr_case_type($id)!=='' && $p->post_status==='private' && $stored!==''
        && psr_case_email(psr_case_meta($id,psr_case_prefix($id).'email'))===$email
        && hash_equals($stored,psr_case_email_hash($email));
}
function psr_case_list_endpoint() {
    psr_case_public_guard();
    if (!psr_case_rate('read')) { psr_case_public_error('Riprova più tardi.',429); }
    $s=psr_case_session();
    if (!$s) { psr_case_public_error('Sessione scaduta. Verifica nuovamente l’e-mail.',403); }
    $page=max(1,min(1000,absint(psr_case_post('page'))));
    if (psr_case_post('case_type')==='appuntamento') {
        if (!function_exists('psr_booking_tracking_enabled') || !psr_booking_tracking_enabled()) { psr_case_public_error('Servizio non disponibile.',503); }
        psr_booking_list($s['email'],$page);
    }
    $type=psr_case_post('case_type')==='richiesta_assistenza'?'richiesta_assistenza':'segnala_disservizio';
    $q=new WP_Query(array('post_type'=>$type,'post_status'=>'private','posts_per_page'=>10,'paged'=>$page,
        'meta_key'=>'_psr_case_verified_email','meta_value'=>psr_case_email_hash($s['email']),'orderby'=>'date','order'=>'DESC',
        'update_post_meta_cache'=>false,'update_post_term_cache'=>false,'ignore_sticky_posts'=>true,'fields'=>'ids'));
    $items=array();
    foreach ($q->posts as $id) {
        if (!psr_case_owned($id,$s['email'])) { continue; }
        $events=psr_case_events($id); $current=$events[0]??array('state'=>'received');
        $public=array();
        foreach ($events as $e) {
            if (isset($e['visible']) && !$e['visible']) { continue; }
            $item=array('date'=>sanitize_text_field($e['date']??''),'state'=>psr_case_states()[$e['state']],
                'message'=>sanitize_textarea_field($e['public']??''));
            if (!empty($e['shared']) && isset($e['file']) && is_string($e['file']) && preg_match('/\A[a-f0-9]{32}\z/D',$e['file'])) {
                $item['file']=$e['file']; $item['file_label']=sanitize_file_name($e['file_label']??'Allegato');
            }
            $public[]=$item;
        }
        $items[]=array('id'=>$id,'ticket'=>get_post_field('post_title',$id,'raw'),'date'=>get_the_date('d/m/Y',$id),'state'=>psr_case_states()[$current['state']],
            'category'=>psr_case_meta($id,psr_case_prefix($id).($type==='richiesta_assistenza'?'categoria_servizio':'tipologia')),
            'reason'=>psr_case_meta($id,psr_case_prefix($id).($type==='richiesta_assistenza'?'servizio':'motivo')),
            'place'=>psr_case_meta($id,psr_case_prefix($id).'luogo'),'details'=>psr_case_meta($id,psr_case_prefix($id).'dettagli'),'events'=>$public);
    }
    wp_send_json_success(array('items'=>$items,'pages'=>(int)$q->max_num_pages,'page'=>$page));
}
foreach (array('request_otp','verify_otp','session_endpoint','logout','list_endpoint') as $psr_case_action) {
    add_action('wp_ajax_psr_case_'.$psr_case_action,'psr_case_'.$psr_case_action);
    add_action('wp_ajax_nopriv_psr_case_'.$psr_case_action,'psr_case_'.$psr_case_action);
}
unset($psr_case_action);
