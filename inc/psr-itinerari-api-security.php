<?php
/** API itinerari: credential for server-to-server read only. Never authenticates a WP user. */
defined('ABSPATH') || exit;
function psr_itin_api_key_digest($key){
    return hash_hmac('sha256','psr-itin-read-v1|'.$key,wp_salt('auth'));
}
function psr_itin_api_key_record(){
    $r=get_option('psr_itin_read_key',array());
    return is_array($r)&&is_string($r['digest']??null)&&preg_match('/\A[a-f0-9]{64}\z/D',$r['digest'])?$r:null;
}
function psr_itin_api_key_generate(){
    $key=bin2hex(random_bytes(32));
    $record=array('digest'=>psr_itin_api_key_digest($key),'created'=>time(),'last4'=>substr($key,-4));
    return update_option('psr_itin_read_key',$record,false)?$key:false;
}
function psr_itin_api_key_revoke(){return delete_option('psr_itin_read_key');}
function psr_itin_api_error($code,$message,$status){return new WP_Error($code,$message,array('status'=>$status));}
function psr_itin_api_rate_allow(){
    // Same database-backed lock as PSR authentication, but an independent quota.
    if(!function_exists('psr_auth_lock')||!function_exists('psr_auth_unlock')){return null;}
    $lock=psr_auth_lock('itinerari_api_read_v1',250);
    if(!$lock){return null;}
    try{
        $minute=intdiv(time(),60);
        $state=get_option('psr_itin_api_rate',array());
        $count=is_array($state)&&($state['minute']??null)===$minute?(int)($state['count']??0):0;
        $maximum=defined('PSR_ITIN_API_READ_PER_MINUTE')?max(60,min(10000,(int)PSR_ITIN_API_READ_PER_MINUTE)):600;
        if($count>=$maximum){return false;}
        return update_option('psr_itin_api_rate',array('minute'=>$minute,'count'=>$count+1),false)?true:null;
    }finally{psr_auth_unlock($lock);}
}
function psr_itin_api_permission($request){
    if(!is_ssl()){return psr_itin_api_error('psr_itin_https_required','HTTPS obbligatorio.',403);}
    // No query credentials, WordPress session, user IDs, or administrative tickets.
    $key=$request->get_header('x-psr-itinerari-key');
    if(!is_string($key)||!preg_match('/\A[a-f0-9]{64}\z/D',$key)){
        return psr_itin_api_error('psr_itin_api_unauthorized','Credenziale API mancante o non valida.',401);
    }
    $record=psr_itin_api_key_record();
    if(!$record||!hash_equals($record['digest'],psr_itin_api_key_digest($key))){
        return psr_itin_api_error('psr_itin_api_unauthorized','Credenziale API mancante o non valida.',401);
    }
    $rate=psr_itin_api_rate_allow();
    if($rate===false){return psr_itin_api_error('psr_itin_api_rate_limited','Limite temporaneo richieste API raggiunto.',429);}
    if($rate===null){return psr_itin_api_error('psr_itin_api_busy','Servizio temporaneamente occupato.',503);}
    return true;
}
add_filter('rest_post_dispatch',static function($response,$server,$request){
    if(preg_match('~^/psr/v1/itinerari(?:/|$)~D',$request->get_route())){
        $response->header('Cache-Control','private, no-store, max-age=0');
        $response->header('Pragma','no-cache');
        $response->header('X-Content-Type-Options','nosniff');
        if($response->get_status()===429){$response->header('Retry-After',(string)(60-time()%60));}
    }
    return $response;
},20,3);
add_filter('rest_jsonp_enabled',static function($enabled){
    $route=$GLOBALS['wp']->query_vars['rest_route']??'';
    return is_string($route)&&preg_match('~^/psr/v1/itinerari(?:/|$)~D',$route)?false:$enabled;
});
function psr_itin_api_can_manage_key(){return (int)get_current_user_id()===1&&current_user_can('manage_options');}
function psr_itin_api_admin_panel(){
    if(!psr_itin_api_can_manage_key()){return;}
    $record=psr_itin_api_key_record();?>
    <details style="margin:12px 0"><summary><strong>API protette per WebApp / ComuneApp — <?php echo $record?'chiave configurata':'chiave non configurata'; ?></strong></summary>
    <p>Accesso HTTPS di sola lettura. Genera una chiave diversa per ogni ente e consegnala esclusivamente al backend WebApp. Non inserirla nel QR, nelle URL o nel codice dell'app.</p>
    <p><code><?php echo esc_html(rest_url('psr/v1/itinerari')); ?></code><br>Header: <code>X-PSR-Itinerari-Key</code></p>
    <?php if($record): ?><p>Chiave attiva: termina con <code><?php echo esc_html($record['last4']??''); ?></code>. Creata: <?php echo esc_html(wp_date('d/m/Y H:i',(int)($record['created']??0))); ?>.</p><?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('psr_itin_api_key_manage'); ?><input type="hidden" name="action" value="psr_itin_api_key_manage">
        <?php if($record): ?><label><input type="checkbox" name="confirm" value="1" required> Confermo che la chiave precedente sarà immediatamente revocata.</label><?php endif; ?>
        <p><button class="button button-primary" name="operation" value="generate"><?php echo $record?'Rigenera chiave':'Genera chiave API'; ?></button>
        <?php if($record): ?><button class="button" name="operation" value="revoke">Revoca chiave</button><?php endif; ?></p>
    </form></details><?php
}
add_action('admin_post_psr_itin_api_key_manage',static function(){
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!psr_itin_api_can_manage_key()||!is_ssl()){
        wp_die('Operazione non autorizzata.','',array('response'=>403));
    }
    check_admin_referer('psr_itin_api_key_manage');
    $operation=$_POST['operation']??'';
    if(!in_array($operation,array('generate','revoke'),true)){wp_die('Operazione non valida.','',array('response'=>400));}
    if(!function_exists('psr_auth_lock')||!function_exists('psr_auth_unlock')){wp_die('Protezione non disponibile.','',array('response'=>503));}
    $lock=psr_auth_lock('itinerari_api_key_manage',500);
    if(!$lock){wp_die('Operazione temporaneamente occupata.','',array('response'=>503));}
    $key=false;$error=false;$revoked=false;
    try{
        if(psr_itin_api_key_record()&&($_POST['confirm']??'')!=='1'){$error=true;}
        elseif($operation==='revoke'){$revoked=psr_itin_api_key_revoke();}
        else{$key=psr_itin_api_key_generate();}
    }finally{psr_auth_unlock($lock);}
    if($error){wp_die('Conferma la revoca della chiave precedente.','',array('response'=>400));}
    $back=admin_url('edit.php?post_type=itinerario');
    if($operation==='revoke'){
        if(!$revoked&&psr_itin_api_key_record()){wp_die('Impossibile revocare la chiave.','',array('response'=>503));}
        wp_safe_redirect($back);exit;
    }
    if(!$key){wp_die('Impossibile generare la chiave.','',array('response'=>503));}
    // Show once in a POST response. No query parameter, redirect, transient or plaintext storage.
    nocache_headers();header('Cache-Control: no-store, private, max-age=0');header('Referrer-Policy: no-referrer');
    wp_die('<h1>Chiave API itinerari</h1><p>Copia ora la chiave e conservala nel backend WebApp. Non sarà mostrata nuovamente.</p><p><code style="overflow-wrap:anywhere;user-select:all">'.esc_html($key).'</code></p><p><a href="'.esc_url($back).'">Torna agli itinerari</a></p>','Chiave API generata',array('response'=>200));
});
