<?php
/** PSR - Email istituzionali per segnalazioni, con contenuti esclusivamente escapati. */
if (!defined('ABSPATH')) { exit; }
function psr_case_mail_municipality() {
    $name=function_exists('dci_get_option')?dci_get_option('nome_comune'):'';
    if (!is_string($name) || trim($name)==='') { $name=get_bloginfo('name'); }
    $name=trim(wp_strip_all_tags(wp_specialchars_decode((string)$name,ENT_QUOTES)));
    $name=preg_replace('/[\r\n\x00-\x1f]+/',' ',$name);
    return $name!==''?$name:'Comune';
}
function psr_case_mail_public_url() {
    $url=function_exists('dci_get_template_page_url')?dci_get_template_page_url('page-templates/segnala-disservizio.php'):'';
    if (!is_string($url) || $url==='' || !wp_validate_redirect($url,false)) { $url=home_url('/segnala-disservizio/'); }
    return $url.'#psr-case-area-title';
}
function psr_case_mail_admin_target($id) {
    if ($id && function_exists('psr_case_admin_url') && psr_case_options()['enabled']) { return psr_case_admin_url($id); }
    return $id?admin_url('post.php?post='.(int)$id.'&action=edit'):admin_url('edit.php?post_type=segnala_disservizio');
}
function psr_case_mail_template($kind,$ticket='',$params=array(),$id=0,$state='',$code='',$demo=false) {
    $municipality=psr_case_mail_municipality();
    $title=''; $intro=''; $rows=array(); $button=''; $url=''; $note=''; $steps=''; $secret='';
    if ($kind==='office') {
        $title='Nuova segnalazione di disservizio';
        $intro='È stata acquisita una nuova segnalazione. Accedi al pannello riservato per esaminare la pratica e gestire gli aggiornamenti.';
        $rows=array('Codice pratica'=>$ticket,'Categoria'=>$params['servizio']??'','Luogo'=>$params['luogo']??'','Riferimento'=>$params['riferimento_luogo']??'','Motivo'=>$params['motivo']??'',
            'Richiedente'=>trim(($params['nome']??'').' '.($params['cognome']??'')),
            'E-mail'=>$params['email']??'','Telefono'=>$params['telefono']??'','Dettagli'=>$params['dettagli']??'');
        $button='Gestisci la segnalazione'; $url=psr_case_mail_admin_target($id);
        $note='Il collegamento richiede l’autenticazione WordPress e i permessi sulla pratica. I dettagli completi e gli allegati sono disponibili nell’area riservata.';
    } elseif ($kind==='otp') {
        $title='Verifica il tuo indirizzo e-mail';
        $intro='Hai richiesto un codice di verifica per il servizio Segnala disservizio. Inserisci il codice nella schermata che hai aperto sul portale.';
        $secret=$code;
        $note=$demo?'Esempio grafico: questo codice non è valido per accedere.':'Il codice scade dopo 5 minuti, è utilizzabile una sola volta e non deve essere condiviso. Se non hai richiesto la verifica, ignora questo messaggio.';
    } else {
        $is_update=$kind==='update';
        $title=$is_update?'Aggiornamento della tua segnalazione':'Segnalazione acquisita';
        $intro=$is_update?'Il Comune ha aggiornato la tua segnalazione. Consulta lo stato, le comunicazioni e gli eventuali allegati condivisi.':'La tua segnalazione è stata acquisita correttamente. Conserva il codice della pratica per eventuali comunicazioni.';
        $rows=array('Codice pratica'=>$ticket,'Stato'=>$is_update?$state:'Ricevuta');
        if (!$is_update && $params) {
            $rows+=array(
                'Richiedente'=>trim(($params['nome']??'').' '.($params['cognome']??'')),
                'E-mail'=>$params['email']??'','Telefono'=>$params['telefono']??'',
                'Categoria'=>$params['servizio']??'','Luogo'=>$params['luogo']??'',
                'Indirizzo o riferimento'=>$params['riferimento_luogo']??'',
                'Motivo'=>$params['motivo']??'','Dettagli'=>$params['dettagli']??'',
                'Posizione GPS'=>$params['gps']??'',
                'File allegati'=>isset($params['attachment_count'])?(string)(int)$params['attachment_count']:''
            );
            $intro.=' Di seguito trovi la copia dei dati trasmessi e, se presenti, i file allegati acquisiti dal portale.';
        }
        $button='Consulta le mie segnalazioni'; $url=psr_case_mail_public_url();
        $steps='Apri il servizio Le mie segnalazioni, inserisci l’indirizzo e-mail usato per la richiesta e conferma il codice OTP ricevuto. Potrai consultare tutte le pratiche associate alla tua e-mail verificata.';
        $note='Non è necessario registrarsi al portale o utilizzare SPID. Il servizio non costituisce un canale per le emergenze.';
    }
    $subject=($demo?'[ANTEPRIMA] ':'').'['.$municipality.'] '.($kind==='otp'?'Codice verifica segnalazioni':$title.($ticket!==''?' - '.$ticket:''));
    $plain=$municipality."\n".$title."\n\n".$intro."\n";
    $e=static function($v){return esc_html(is_scalar($v)?(string)$v:'');};
    $html='<!doctype html><html lang="it"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;padding:0;background:#f1f5f9;color:#23364a;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.55">';
    $html.='<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#f1f5f9"><tr><td align="center" style="padding:24px 12px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:620px;background:#ffffff;border:1px solid #dce5ed;border-radius:16px;overflow:hidden">';
    $html.='<tr><td style="background:#164a78;color:#ffffff;padding:24px 28px"><p style="font-size:12px;letter-spacing:1.6px;text-transform:uppercase;margin:0 0 7px;color:#dcecff">Servizi comunali online</p><p style="font-size:23px;font-weight:bold;margin:0;line-height:1.3">'.$e($municipality).'</p></td></tr>';
    $html.='<tr><td style="padding:26px 28px">';
    if ($demo) { $html.='<p style="padding:10px 12px;border:1px solid #e1cc93;background:#fff8e6;color:#745511;border-radius:8px;font-size:13px;font-weight:bold;margin:0 0 18px">ANTEPRIMA GRAFICA · DATI DIMOSTRATIVI</p>'; $plain.="ANTEPRIMA GRAFICA - DATI DIMOSTRATIVI\n"; }
    $html.='<p style="font-size:12px;font-weight:bold;color:#356d9d;letter-spacing:1px;text-transform:uppercase;margin:0 0 8px">Segnala disservizio</p><h1 style="font-size:26px;line-height:1.2;color:#123b60;margin:0 0 16px">'.$e($title).'</h1><p style="margin:0 0 20px">'.$e($intro).'</p>';
    if ($secret!=='') {
        // Keep the label and code adjacent in the HTML text for accessibility and plain fallback.
        $html.='<div style="background:#edf5fc;border:1px solid #c9dced;border-radius:12px;padding:20px;text-align:center;margin:0 0 20px"><p style="font-size:14px;color:#365e81;margin:0 0 8px">Codice di verifica: '.$e($secret).'</p><p style="font-size:34px;font-weight:bold;letter-spacing:6px;color:#123b60;margin:0;line-height:1.4">'.$e($secret).'</p><p style="margin:8px 0 0;font-size:13px;color:#365e81">Validità: 5 minuti</p></div>';
        $plain.='Codice di verifica: '.$secret."\n";
    }
    if ($rows) {
        $html.='<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid #dce5ed;background:#f7fafc;border-radius:10px;margin-bottom:22px">';
        foreach ($rows as $label=>$value) {
            if (!is_scalar($value) || trim((string)$value)==='') { continue; }
            $html.='<tr><td style="padding:10px 16px;border-bottom:1px solid #e3ebf2"><span style="display:block;font-size:12px;color:#465c70">'.$e($label).'</span><strong style="font-size:16px;color:#163d60;overflow-wrap:anywhere;word-break:break-word">'.nl2br($e($value),false).'</strong></td></tr>';
            $plain.=$label.': '.$value."\n";
        }
        $html.='</table>';
    }
    if ($button!=='' && $url!=='') {
        $html.='<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:0 0 20px"><tr><td align="center" bgcolor="#164a78" style="border-radius:8px"><a href="'.esc_url($url).'" style="display:block;text-decoration:none;color:#ffffff;font-weight:bold;padding:14px 18px;font-size:16px">'.$e($button).'</a></td></tr></table>';
        $plain.="\n".$button.': '.$url."\n";
    }
    if ($steps!=='') {
        $html.='<h2 style="font-size:18px;color:#163d60;margin:0 0 8px">Come consultare l’esito</h2><p style="margin:0 0 20px">'.$e($steps).'</p>';
        $plain.="\n".$steps."\n";
    }
    $html.='<div style="padding:14px 16px;background:#f4f7fa;border-left:3px solid #91aac1;border-radius:4px;color:#40566c;font-size:14px">'.$e($note).'</div></td></tr>';
    $html.='<tr><td style="background:#f7fafc;border-top:1px solid #e0e8ef;padding:18px 28px;font-size:12px;color:#465c70"><strong>'.$e($municipality).'</strong><br>Comunicazione automatica del servizio Segnala disservizio.<br><a href="'.esc_url(home_url('/')).'" style="color:#164a78">Portale istituzionale</a></td></tr></table></td></tr></table></body></html>';
    $plain.="\n".$note."\n".$municipality."\n".home_url('/');
    return array('subject'=>$subject,'html'=>$html,'plain'=>$plain,'url'=>$url);
}
function psr_case_mail_send($email,$message,$headers=array(),$otp=false) {
    if (!is_string($email) || !is_email($email)) { return false; }
    if ($otp && function_exists('psr_otp_smtp_enabled') && psr_otp_smtp_enabled()) {
        if (function_exists('psr_otp_smtp_send_html')) { return psr_otp_smtp_send_html($email,$message['subject'],$message['html'],$message['plain'])===true; }
        return function_exists('psr_otp_smtp_send') && psr_otp_smtp_send($email,$message['subject'],$message['plain'])===true;
    }
    $headers[]='Content-Type: text/html; charset=UTF-8';
    return wp_mail($email,$message['subject'],$message['html'],$headers)===true;
}
/**
 * Copia dei soli allegati validati nella richiesta corrente. WordPress richiede
 * percorsi locali per wp_mail: directory privata temporanea, nessun upload pubblico.
 * Il fallimento della posta non elimina la segnalazione già acquisita.
 */
function psr_case_mail_send_receipt($email,$message,$photos) {
    if (!is_string($email) || !is_email($email) || !is_array($photos) || count($photos)>3) { return false; }
    if (!$photos) { return psr_case_mail_send($email,$message); }
    $tmp=realpath(sys_get_temp_dir());
    if ($tmp===false || !is_dir($tmp) || !is_writable($tmp)) { return false; }
    foreach (array(ABSPATH,$_SERVER['DOCUMENT_ROOT']??'') as $root) {
        if (!is_string($root) || $root==='') { continue; }
        $root=realpath($root);
        if ($root!==false && ($tmp===$root || strpos($tmp.DIRECTORY_SEPARATOR,rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)===0)) { return false; }
    }
    $dir=$tmp.DIRECTORY_SEPARATOR.'psr-case-'.bin2hex(random_bytes(24));
    if (!@mkdir($dir,0700)) { return false; }
    $files=array();
    $cleanup=static function() use (&$files,$dir) {
        foreach ($files as $file) { if (is_file($file)) { @unlink($file); } }
        if (is_dir($dir)) { @rmdir($dir); }
    };
    register_shutdown_function($cleanup);
    try {
        $index=0; $pdfs=0;
        foreach ($photos as $encoded) {
            $index++;
            if (!is_string($encoded)) { return false; }
            $pdf=strpos($encoded,'pdf:')===0;
            if ($pdf && ++$pdfs>1) { return false; }
            $raw=$pdf?substr($encoded,4):$encoded;
            if (strlen($raw)>($pdf?2796204:655360)) { return false; }
            $data=base64_decode($raw,true);
            if ($data===false || ($pdf?(strlen($data)>2097152 || substr($data,0,5)!=='%PDF-'):(strlen($data)>491520 || substr($data,0,3)!=="\xFF\xD8\xFF"))) { return false; }
            $file=$dir.DIRECTORY_SEPARATOR.($pdf?'documento-':'foto-').$index.($pdf?'.pdf':'.jpg');
            $files[]=$file;
            if (file_put_contents($file,$data,LOCK_EX)!==strlen($data) || !@chmod($file,0600)) { return false; }
        }
        return wp_mail($email,$message['subject'],$message['html'],array('Content-Type: text/html; charset=UTF-8'),$files)===true;
    } finally { $cleanup(); }
}
function psr_case_mail_preview_authorized() {
    return is_ssl() && (int)get_current_user_id()===1 && current_user_can('manage_options')
        && function_exists('psr_login_privilege_authorized') && psr_login_privilege_authorized();
}
function psr_case_mail_preview_panel() {
    if (!psr_case_mail_preview_authorized()) { return; }
    echo '<div style="max-width:760px;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:24px;margin-top:18px"><h2>Anteprima delle e-mail</h2><p>Invia tre messaggi dimostrativi: ufficio comunale, ricevuta cittadino e OTP. Non vengono create pratiche reali e il codice OTP di esempio non consente l’accesso.</p>';
    $result=isset($_GET['psr_mail_preview']) && is_string($_GET['psr_mail_preview'])?$_GET['psr_mail_preview']:'';
    if (in_array($result,array('ok','partial','busy','invalid'),true)) {
        $messages=array('ok'=>'Tutti e tre i messaggi sono stati accettati dal trasporto di posta. Verifica la ricezione.','partial'=>'Uno o più messaggi non sono stati accettati dal trasporto di posta. Verifica la configurazione SMTP.','busy'=>'Attendi almeno 5 minuti prima di un nuovo invio.','invalid'=>'Indirizzo e-mail non valido.');
        echo '<p role="status"><strong>'.esc_html($messages[$result]).'</strong></p>';
    }
    $user=wp_get_current_user();
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="psr_case_mail_preview">';
    wp_nonce_field('psr_case_mail_preview');
    echo '<p><label for="psr-case-preview-email">Destinatario delle bozze</label><br><input type="email" name="preview_email" id="psr-case-preview-email" required maxlength="254" value="'.esc_attr($user->user_email).'" style="width:100%;max-width:420px"></p>';
    submit_button('Invia 3 e-mail di prova','secondary','submit',false);
    echo '</form></div>';
}
function psr_case_mail_preview_submit() {
    if (!psr_case_mail_preview_authorized() || ($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_die('Accesso non consentito.', '',array('response'=>403)); }
    check_admin_referer('psr_case_mail_preview');
    $email=psr_case_email(psr_case_post('preview_email'));
    $result='invalid';
    if ($email!=='') {
        $lock=psr_case_lock('mail-preview');
        if (!$lock) { $result='busy'; }
        else {
            try {
                $key=psr_case_key('preview','site');
                if (psr_case_fresh($key) || !set_transient($key,1,300)) { $result='busy'; }
                else {
                    $params=array('servizio'=>'Buche o dissesto stradale','luogo'=>'Via di esempio','riferimento_luogo'=>'Vicino al municipio','motivo'=>'Manto stradale danneggiato','nome'=>'Mario','cognome'=>'Rossi');
                    $ok=true;
                    foreach (array('office','receipt','otp') as $kind) {
                        try {
                            $message=psr_case_mail_template($kind,$kind==='otp'?'':'SEG-DEMO-00001',$params,0,'',$kind==='otp'?'000000':'',true);
                            if (!psr_case_mail_send($email,$message,array(),$kind==='otp')) { $ok=false; }
                        } catch (Throwable $e) { $ok=false; }
                    }
                    $result=$ok?'ok':'partial';
                }
            } finally { psr_auth_unlock($lock); }
        }
    }
    wp_safe_redirect(add_query_arg('psr_mail_preview',$result,psr_case_settings_url())); exit;
}
add_action('admin_post_psr_case_mail_preview','psr_case_mail_preview_submit');
