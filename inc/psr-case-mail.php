<?php
/** PSR - Email istituzionali delle segnalazioni, con copie al solo indirizzo verificato. */
if (!defined('ABSPATH')) { exit; }
function psr_case_mail_comune() {
    $name=function_exists('dci_get_option')?dci_get_option('nome_comune'):'';
    $name=is_string($name)?trim(wp_strip_all_tags($name)):'';
    if ($name==='') { $name=wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES); }
    return sanitize_text_field($name);
}
function psr_case_mail_portal($assistance=false) {
    $url=function_exists('dci_get_template_page_url')?dci_get_template_page_url($assistance?'page-templates/assistenza.php':'page-templates/segnala-disservizio.php'):'';
    return esc_url_raw(($url?:home_url($assistance?'/assistenza/':'/segnala-disservizio/')).'#psr-case-area-title',array('http','https'));
}
function psr_case_mail_rows($data) {
    $html='';
    foreach ($data as $label=>$value) {
        if (!is_scalar($value) || trim((string)$value)==='') { continue; }
        $html.='<tr><td style="padding:10px 0;border-bottom:1px solid #e1e8ef;color:#536579;font-size:13px;width:34%;vertical-align:top">'.esc_html($label).'</td><td style="padding:10px 0 10px 12px;border-bottom:1px solid #e1e8ef;color:#19354f;font-size:14px;word-break:break-word">'.nl2br(esc_html((string)$value)).'</td></tr>';
    }
    return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse">'.$html.'</table>';
}
function psr_case_mail_person($p) {
    return array('Nome'=>$p['nome']??'','Cognome'=>$p['cognome']??'','E-mail'=>$p['email']??'','Telefono'=>$p['telefono']??'');
}
function psr_case_mail_box($title,$value,$sub='') {
    return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#edf4fa;border:1px solid #d6e5f1;border-radius:12px"><tr><td style="padding:20px"><div style="font-size:12px;font-weight:bold;text-transform:uppercase;letter-spacing:1px;color:#365b7d">'.esc_html($title).'</div><div style="font-size:25px;line-height:1.35;font-weight:bold;color:#174575;margin:6px 0;word-break:break-word">'.esc_html($value).'</div><div style="font-size:13px;color:#536579">'.esc_html($sub).'</div></td></tr></table>';
}
function psr_case_mail_button($url,$label) {
    return '<table role="presentation" cellspacing="0" cellpadding="0" width="100%" style="margin:22px 0"><tr><td align="center" bgcolor="#24558a" style="border-radius:8px"><a href="'.esc_url($url).'" style="display:block;padding:15px 20px;font-size:16px;line-height:1.4;color:#fff;text-decoration:none;font-weight:bold">'.esc_html($label).'</a></td></tr></table>';
}
function psr_case_mail_layout($title,$subtitle,$content,$preview=false) {
    $name=psr_case_mail_comune();
    $banner=$preview?'<p style="padding:10px;background:#fff5da;color:#634d17;border-radius:6px;font-size:13px"><strong>ANTEPRIMA DI TEST</strong> — Dati completamente dimostrativi.</p>':'';
    return '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.esc_html($title).'</title></head><body style="margin:0;padding:0;background:#f0f4f8;color:#24374a;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f0f4f8"><tr><td align="center" style="padding:20px 10px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;background:#fff;border:1px solid #dbe5ed;border-radius:14px;overflow:hidden"><tr><td bgcolor="#24558a" style="padding:25px 24px;color:#fff"><div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;font-weight:bold;color:#e0ecf7">'.esc_html($name).'</div><h1 style="font-size:24px;line-height:1.3;margin:10px 0 6px;color:#fff">'.esc_html($title).'</h1><p style="margin:0;color:#e0ecf7;font-size:14px">'.esc_html($subtitle).'</p></td></tr><tr><td style="padding:24px">'.$banner.$content.'</td></tr><tr><td style="padding:16px 24px;background:#f6f8fa;border-top:1px solid #e1e8ef;text-align:center;color:#536579;font-size:12px">'.esc_html($name).' · Servizi digitali<br><a style="color:#24558a" href="'.esc_url(home_url('/')).'">Portale istituzionale</a><br>Comunicazione automatica di servizio.</td></tr></table></td></tr></table></body></html>';
}
function psr_case_mail_subject($text,$preview=false) {
    return ($preview?'[TEST] ':'').'['.psr_case_mail_comune().'] '.sanitize_text_field($text);
}
function psr_case_mail_instruction($assistance=false) {
    $html='<h2 style="font-size:18px;margin:22px 0 8px;color:#174575">Come consultare la segnalazione</h2><p style="margin:0">Apri Le mie segnalazioni, inserisci l’indirizzo e-mail utilizzato per l’invio e conferma il codice OTP ricevuto. Potrai vedere lo stato della pratica, gli aggiornamenti del Comune e gli eventuali allegati condivisi.</p>'.psr_case_mail_button(psr_case_mail_portal($assistance),$assistance?'Consulta le mie richieste':'Consulta le mie segnalazioni').'<p style="font-size:13px;color:#536579">Non occorre registrarsi né utilizzare SPID. Il codice della pratica non è una password.</p>';
    return $assistance?str_replace(array('la segnalazione','Le mie segnalazioni'),array('la richiesta','Le mie richieste'),$html):$html;
}
function psr_case_mail_build($kind,$ticket,$p=array(),$id=0,$state='Ricevuta',$preview=false) {
    $assistance=($p['case_type']??'')==='richiesta_assistenza' || ($id && get_post_type($id)==='richiesta_assistenza');
    $subtitle=$assistance?'Servizio richieste di assistenza':'Servizio segnalazioni e disservizi';
    $person=psr_case_mail_person($p);
    if ($kind==='otp') {
        $code=(string)$ticket;
        $title='Verifica il tuo indirizzo e-mail';
        $content='<p>Utilizza il codice seguente per verificare l’indirizzo e-mail nel servizio segnalazioni del Comune.</p>'.
            psr_case_mail_box('Codice di verifica','Codice di verifica: '.$code,'Valido per 5 minuti · utilizzabile una sola volta').
            '<p style="margin-top:20px">Inseriscilo nella stessa pagina in cui lo hai richiesto. Non condividere il codice con altre persone.</p><p style="font-size:13px;color:#536579">Se non hai richiesto la verifica, ignora questo messaggio.</p>';
        return array('subject'=>psr_case_mail_subject('Codice verifica segnalazioni',$preview),'html'=>psr_case_mail_layout($title,'Verifica di sicurezza',$content,$preview),'plain'=>"Codice di verifica: ".$code."\nValido per 5 minuti. Non condividere il codice.");
    }
    $box=psr_case_mail_box('Codice pratica',$ticket,'Stato: '.$state);
    $person_block='<h2 style="font-size:18px;margin:22px 0 8px;color:#174575">Dati del richiedente</h2>'.psr_case_mail_rows($person);
    $details='<h2 style="font-size:18px;margin:22px 0 8px;color:#174575">Riepilogo della segnalazione</h2>'.
        psr_case_mail_rows(array('Categoria'=>($assistance?($p['categoria_servizio']??''):($p['servizio']??'')),'Servizio'=>$assistance?($p['servizio']??''):'','Luogo'=>$p['luogo']??'','Indirizzo o riferimento'=>$p['riferimento_luogo']??'','Motivo'=>$p['motivo']??'','Dettagli'=>$p['dettagli']??'','Posizione indicata'=>$p['gps']??''));
    if ($kind==='office') {
        $title=$assistance?'Nuova richiesta di assistenza':'Nuova segnalazione ricevuta';
        $url=$id && function_exists('psr_case_admin_url') && psr_case_options()['enabled']?psr_case_admin_url($id):($id?admin_url('post.php?post='.(int)$id.'&action=edit'):admin_url('edit.php?post_type=segnala_disservizio'));
        $content='<p>Gentile operatore, è stata acquisita una nuova segnalazione da valutare e prendere in carico.</p>'.$box.$person_block.$details.
            psr_case_mail_button($url,'Accedi alla gestione della pratica').
            '<p style="font-size:13px;color:#536579">È necessario autenticarsi nel pannello WordPress. I dati e gli allegati sono riservati agli operatori autorizzati.</p>';
        return array('subject'=>psr_case_mail_subject(($assistance?'Nuova richiesta assistenza - ':'Nuova segnalazione disservizio - ').$ticket,$preview),'html'=>psr_case_mail_layout($title,$subtitle,$content,$preview));
    }
    $update=$kind==='update';
    $title=$assistance?($update?'Aggiornamento della richiesta':'Richiesta assistenza acquisita'):($update?'Aggiornamento della segnalazione':'Segnalazione acquisita');
    $name=trim(($person['Nome']??'').' '.($person['Cognome']??''));
    $greeting='Gentile '.($name!==''?$name:'cittadino').',';
    $content='<p>'.esc_html($greeting).'</p><p>'.($update?'il Comune ha aggiornato lo stato della tua segnalazione.':'la tua segnalazione è stata ricevuta correttamente. Ti ringraziamo per la collaborazione. Questa e-mail contiene una copia della richiesta inviata.').'</p>'.$box.$person_block;
    if ($assistance) { $content=str_replace(array('tua segnalazione','nuova segnalazione','della segnalazione'),array('tua richiesta','nuova richiesta','della richiesta'),$content); $details=str_replace('della segnalazione','della richiesta',$details); }
    if (!$update) {
        $content.=$details;
        $n=(int)($p['attachment_count']??0);
        if ($n>0) { $content.='<p><strong>File allegati alla ricevuta:</strong> '.esc_html((string)$n).'. Conserva questa e-mail insieme alla copia degli allegati acquisiti dal Comune.</p>'; }
    }
    $content.=psr_case_mail_instruction($assistance);
    if (!$update && function_exists('psr_case_options') && psr_case_options()['updates']) { $content.='<p>Riceverai una comunicazione quando il Comune invierà un aggiornamento della pratica.</p>'; }
    return array('subject'=>psr_case_mail_subject(($assistance?($update?'Aggiornamento richiesta assistenza - ':'Richiesta assistenza acquisita - '):($update?'Aggiornamento segnalazione - ':'Segnalazione acquisita - ')).$ticket,$preview),'html'=>psr_case_mail_layout($title,$subtitle,$content,$preview));
}
function psr_case_mail_send_html($to,$mail,$headers=array(),$attachments=array()) {
    if (!is_email($to)) { return false; }
    $headers=array_values(array_filter($headers,static function($h){return is_string($h) && stripos($h,'Content-Type:')!==0;}));
    $headers[]='Content-Type: text/html; charset=UTF-8';
    return wp_mail($to,$mail['subject'],$mail['html'],$headers,$attachments)===true;
}
/** Copies only already validated/re-encoded report files to a private temporary directory.
 * Fail closed on any invalid file or unavailable private storage; never publish files under uploads.
 */
function psr_case_mail_attachment_dir() {
    $base=realpath(sys_get_temp_dir());
    $root=realpath(ABSPATH);
    $doc=isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT']!==''?realpath($_SERVER['DOCUMENT_ROOT']):false;
    if (!$base || !$root || !is_dir($base) || !is_writable($base)) { return false; }
    $path=wp_normalize_path($base).'/';
    foreach (array($root,$doc) as $webroot) {
        if ($webroot && strpos($path,rtrim(wp_normalize_path($webroot),'/').'/')===0) { return false; }
    }
    $dir=$base.DIRECTORY_SEPARATOR.'psr-case-'.bin2hex(random_bytes(24));
    return @mkdir($dir,0700) && @chmod($dir,0700)?$dir:false;
}
function psr_case_mail_copy_receipt($email,$ticket,$p,$photos) {
    if (!is_email($email) || !is_array($photos) || count($photos)>3) { return false; }
    $dir=null; $paths=array();
    try {
        if ($photos) {
            $dir=psr_case_mail_attachment_dir();
            if (!$dir) { return false; }
            foreach (array_values($photos) as $i=>$stored) {
                if (!is_string($stored)) { return false; }
                $pdf=strpos($stored,'pdf:')===0;
                $encoded=$pdf?substr($stored,4):$stored;
                if (strlen($encoded)>($pdf?2796204:655360)) { return false; }
                $raw=base64_decode($encoded,true);
                if (!$raw || ($pdf?(strlen($raw)>2097152 || substr($raw,0,5)!=='%PDF-'):(strlen($raw)>491520 || substr($raw,0,3)!=="\xFF\xD8\xFF"))) { return false; }
                $file=$dir.DIRECTORY_SEPARATOR.($pdf?'documento-':'foto-').($i+1).($pdf?'.pdf':'.jpg');
                $paths[]=$file;
                $handle=@fopen($file,'xb');
                if (!$handle) { return false; }
                try { $written=fwrite($handle,$raw); }
                finally { fclose($handle); }
                if ($written!==strlen($raw) || !@chmod($file,0600)) { return false; }
                unset($raw);
            }
        }
        $p['attachment_count']=count($paths);
        return psr_case_mail_send_html($email,psr_case_mail_build('receipt',$ticket,$p),array(),$paths);
    } finally {
        foreach ($paths as $file) { if (is_file($file)) { @unlink($file); } }
        if ($dir) { @rmdir($dir); }
    }
}
function psr_case_mail_report_data($id) {
    $p=array('case_type'=>get_post_type($id));
    foreach (array('nome','cognome','email','telefono','luogo','riferimento_luogo','motivo','dettagli','tipologia') as $k) {
        $p[$k==='tipologia'?'servizio':$k]=psr_case_meta($id,'_dci_segnala_disservizio_'.$k);
    }
    if ($p['case_type']==='richiesta_assistenza') { foreach (array('nome','cognome','email','telefono','categoria_servizio','servizio','dettagli') as $k) { $p[$k]=psr_case_meta($id,'_dci_richiesta_assistenza_'.$k); } }
    return $p;
}
function psr_case_mail_preview_allowed() {
    return is_ssl() && (int)get_current_user_id()===1 && current_user_can('manage_options')
        && function_exists('psr_login_privilege_authorized') && psr_login_privilege_authorized();
}
function psr_case_mail_preview_send() {
    if (!psr_case_mail_preview_allowed() || ($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_die('Accesso non consentito.', '',array('response'=>403)); }
    check_admin_referer('psr_case_mail_preview_send');
    if (!psr_case_rate('send','tecnico@p-service.it')) {
        wp_safe_redirect(add_query_arg('mail_preview','rate',psr_case_settings_url())); exit;
    }
    $to='tecnico@p-service.it';
    $p=array('nome'=>'Mario','cognome'=>'Rossi (esempio)','email'=>'cittadino@example.test','telefono'=>'000 0000000','servizio'=>'Buche o dissesto stradale','luogo'=>'Via Roma (esempio)','motivo'=>'Buca sul manto stradale','dettagli'=>'Segnalazione dimostrativa: nessun dato reale.');
    $ticket='SEG-TEST-00001';
    $result=array();
    foreach (array('office','receipt','otp','update') as $kind) {
        $m=psr_case_mail_build($kind,$kind==='otp'?'482619':$ticket,$p,0,$kind==='update'?'In lavorazione':'Ricevuta',true);
        try {
            if ($kind==='otp' && function_exists('psr_otp_smtp_enabled') && psr_otp_smtp_enabled()) {
                $sent=psr_otp_smtp_send($to,$m['subject'],$m['html'],null,true,$m['plain'])===true;
            } else { $sent=psr_case_mail_send_html($to,$m); }
        } catch (Throwable $e) { $sent=false; }
        $result[]=$sent?'1':'0';
    }
    wp_safe_redirect(add_query_arg('mail_preview',implode('',$result),psr_case_settings_url())); exit;
}
add_action('admin_post_psr_case_mail_preview_send','psr_case_mail_preview_send');
