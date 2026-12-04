<?php
/** Public read-only itineraries; isolated anti-abuse limits, no credential. */
defined('ABSPATH') || exit;
function psr_itin_api_error($code,$message,$status){return new WP_Error($code,$message,array('status'=>$status));}
function psr_itin_api_route($route){return is_string($route)&&preg_match('~^/psr/v1/itinerari(?:/|$)~iD',$route);}
function psr_itin_api_counter($key,$minute,$max){
    global $wpdb;
    // Fixed non-autoloaded slots, bounded storage. Atomic SQL under concurrent requests.
    $name='_psr_itin_quota_'.$key;
    $insert=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$name,$minute.':0'));
    if($insert===false){return null;}
    $updated=$wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value=CONCAT(%d,':',IF(SUBSTRING_INDEX(option_value,':',1)=%s,CAST(SUBSTRING_INDEX(option_value,':',-1) AS UNSIGNED)+1,1)) WHERE option_name=%s AND (SUBSTRING_INDEX(option_value,':',1)<>%s OR CAST(SUBSTRING_INDEX(option_value,':',-1) AS UNSIGNED)<%d)",
        $minute,(string)$minute,$name,(string)$minute,$max));
    return $updated===false?null:($updated===1);
}
function psr_itin_api_ip_slot($ip){
    $packed=inet_pton($ip);
    if($packed===false){return null;}
    if(strlen($packed)===16){$packed=substr($packed,0,8);}
    return 'ip_'.(hexdec(substr(hash_hmac('sha256',$packed,wp_salt('auth')),0,4))%1024);
}
function psr_itin_api_rate_allow(){
    $minute=intdiv(time(),60);
    $ip=function_exists('psr_geo_public_ip')?psr_geo_public_ip():'';
    $per_ip=defined('PSR_ITIN_API_IP_PER_MINUTE')?max(60,min(10000,(int)PSR_ITIN_API_IP_PER_MINUTE)):240;
    $global=defined('PSR_ITIN_API_READ_PER_MINUTE')?max(240,min(20000,(int)PSR_ITIN_API_READ_PER_MINUTE)):2400;
    if($ip!==''){
        $slot=psr_itin_api_ip_slot($ip);
        if($slot!==null){$ok=psr_itin_api_counter($slot,$minute,$per_ip);if($ok!==true){return $ok;}}
    }
    return psr_itin_api_counter('global',$minute,$global);
}
function psr_itin_public_rest_guard($result,$server,$request){
    if(is_wp_error($result)||!psr_itin_api_route($request->get_route())){return $result;}
    $ip=function_exists('psr_geo_public_ip')?psr_geo_public_ip():'';
    if($ip!==''&&function_exists('psr_geo_ip_blacklisted')&&psr_geo_ip_blacklisted($ip)){return psr_itin_api_error('psr_itin_blocked','Richiesta non consentita.',403);}
    $rate=psr_itin_api_rate_allow();
    if($rate===false){return psr_itin_api_error('psr_itin_api_rate_limited','Troppe richieste. Riprova tra poco.',429);}
    if($rate===null){return psr_itin_api_error('psr_itin_api_busy','Servizio temporaneamente occupato.',503);}
    if(!in_array(strtoupper($request->get_method()),array('GET','HEAD','OPTIONS'),true)){return psr_itin_api_error('psr_itin_read_only','API di sola lettura.',405);}
    $route=rtrim($request->get_route(),'/');
    if(!preg_match('~^/psr/v1/itinerari(?:/(?:config|categorie|[1-9][0-9]{0,17}))?$~iD',$route)){return psr_itin_api_error('psr_itin_not_found','Risorsa non disponibile.',404);}
    $allowed=array('rest_route','_fields','_locale');
    if(strcasecmp($route,'/psr/v1/itinerari')===0){$allowed[]='page';$allowed[]='per_page';}
    foreach($request->get_query_params() as $field=>$value){
        if(!in_array($field,$allowed,true)||!is_scalar($value)||strlen((string)$value)>512){return psr_itin_api_error('psr_itin_invalid_query','Parametri non validi.',400);}
        if(in_array($field,array('page','per_page'),true)&&(!ctype_digit((string)$value)||(int)$value<1||(int)$value>($field==='page'?10000:50))){return psr_itin_api_error('psr_itin_invalid_query','Paginazione non valida.',400);}
    }
    if((string)$request->get_body()!==''){return psr_itin_api_error('psr_itin_invalid_query','Corpo della richiesta non consentito.',400);}
    return $result;
}
add_filter('rest_pre_dispatch','psr_itin_public_rest_guard',-40,3);
add_filter('rest_post_dispatch',static function($response,$server,$request){
    if(psr_itin_api_route($request->get_route())){
        $response->header('Cache-Control','no-store, max-age=0');
        $response->header('X-Content-Type-Options','nosniff');
        if($response->get_status()===429){$response->header('Retry-After',(string)(60-time()%60));}
    }
    return $response;
},20,3);
add_action('admin_init',static function(){
    if(!current_user_can('manage_options')||get_option('psr_itin_simple_v1')==='1'){return;}
    delete_option('psr_itin_read_key');delete_option('psr_itin_api_rate');delete_option('psr_itin_ors_key');
    update_option('psr_itin_simple_v1','1',false);
});
