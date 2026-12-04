<?php
/** Optional OpenRouteService routing. Server-side only; no public routing endpoint. */
defined('ABSPATH') || exit;
function psr_itin_route_key() {
    $key=defined('PSR_ITIN_ORS_KEY')?PSR_ITIN_ORS_KEY:get_option('psr_itin_ors_key','');
    return is_string($key)?trim($key):'';
}
function psr_itin_route_profiles(){return array('walking'=>'foot-walking','cycling'=>'cycling-regular','driving'=>'driving-car');}
function psr_itin_route_config(){
    if(!current_user_can('manage_options')){return;}
    $configured=psr_itin_route_key()!=='';
    ?>
    <details style="margin:12px 0"><summary><strong>Calcolo automatico dei percorsi: <?php echo $configured?'configurato':'non configurato'; ?></strong></summary>
    <p>Facoltativo. Con una chiave OpenRouteService il wizard calcola itinerari a piedi, in bici e in auto sulla rete stradale. Senza chiave rimangono disponibili tappe e disegno manuale. La chiave resta sul server; vengono trasmesse al servizio soltanto le coordinate dei luoghi pubblici e la modalità di viaggio.</p>
    <p><a href="https://openrouteservice.org/" target="_blank" rel="noopener noreferrer">Crea una chiave OpenRouteService</a> (verifica condizioni e quote del piano scelto).</p>
    <?php if(!defined('PSR_ITIN_ORS_KEY')): ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('psr_itin_route_config'); ?><input type="hidden" name="action" value="psr_itin_route_config">
      <label>Nuova chiave API <input type="password" name="key" maxlength="256" autocomplete="new-password" placeholder="<?php echo $configured?'Chiave già salvata':'Inserisci chiave'; ?>"></label>
      <button class="button" name="operation" value="save">Salva</button>
      <?php if($configured): ?><button class="button" name="operation" value="delete">Rimuovi chiave</button><?php endif; ?>
    </form>
    <?php else: ?><p>Configurazione gestita da wp-config.php.</p><?php endif; ?></details>
    <?php
}
add_action('admin_post_psr_itin_route_config',static function(){
    if(!current_user_can('manage_options')||($_SERVER['REQUEST_METHOD']??'')!=='POST'||defined('PSR_ITIN_ORS_KEY')){wp_die('Non autorizzato.','',array('response'=>403));}
    check_admin_referer('psr_itin_route_config');
    $operation=$_POST['operation']??'';
    if($operation==='delete'){delete_option('psr_itin_ors_key');}
    elseif($operation==='save'){
        $key=isset($_POST['key'])&&is_string($_POST['key'])?trim(wp_unslash($_POST['key'])):'';
        if($key!==''&&strlen($key)<=256&&preg_match('/^[A-Za-z0-9._+\/=-]+$/D',$key)){update_option('psr_itin_ors_key',$key,false);}
        elseif($key!==''){wp_die('Formato chiave non valido.','',array('response'=>400,'back_link'=>true));}
    }
    wp_safe_redirect(admin_url('edit.php?post_type=itinerario'));exit;
});
function psr_itin_route_geometry($coordinates){
    if(!is_array($coordinates)||count($coordinates)<2||count($coordinates)>100000){return array();}
    // Preserve all vertices up to storage limit. Larger routes must be simplified by the service/operator, not silently distorted.
    if(count($coordinates)>3000){return array();}
    $path=array();
    foreach($coordinates as $p){
        if(!is_array($p)||!($q=psr_itin_point($p[1]??null,$p[0]??null))){return array();}
        $path[]=$q;
    }
    return $path;
}
function psr_itin_route_result($body){
    $f=$body['features'][0]??null;
    if(!is_array($f)||($f['geometry']['type']??'')!=='LineString'){return null;}
    $path=psr_itin_route_geometry($f['geometry']['coordinates']??null);
    $summary=$f['properties']['summary']??array();
    $distance=psr_itin_number($summary['distance']??null,10000000);
    $seconds=psr_itin_number($summary['duration']??null,604800);
    if(!$path||$distance===null||$seconds===null){return null;}
    return array('path'=>$path,'distance'=>(int)round($distance),'travel_minutes'=>(int)ceil($seconds/60));
}
function psr_itin_route_cache_key($places,$mode){return 'psr_itin_ors_'.substr(hash('sha256',$mode.'|'.psr_itin_signature($places)),0,40);}
add_action('wp_ajax_psr_itin_route',static function(){
    if(!current_user_can('edit_itinerari')){wp_send_json_error('Non autorizzato.',403);}
    check_ajax_referer('psr_itin_route','nonce');
    $key=psr_itin_route_key();if($key===''){wp_send_json_error('Calcolo automatico non configurato. Puoi usare la mappa manualmente.',503);}
    $mode=psr_itin_enum($_POST['mode']??null,psr_itin_modes(),'walking');
    $rows=isset($_POST['ids'])&&is_string($_POST['ids'])?json_decode(wp_unslash($_POST['ids']),true):null;
    if(!is_array($rows)||count($rows)<2||count($rows)>41){wp_send_json_error('Seleziona da 2 a 40 tappe valide, incluso il possibile ritorno.',400);}
    $places=array();$coords=array();
    foreach($rows as $id){if(!is_scalar($id)||!($p=psr_itin_place($id))||$p['lat']===null){wp_send_json_error('Una tappa non è più disponibile.',400);}$places[]=$p;$coords[]=array($p['lng'],$p['lat']);}
    $cache=psr_itin_route_cache_key($places,$mode);
    $result=get_transient($cache);if(is_array($result)){wp_send_json_success($result);}
    $lock='psr_itin_route_rate_'.get_current_user_id();
    if(get_transient($lock)){wp_send_json_error('Attendi alcuni secondi prima di riprovare.',429);}
    set_transient($lock,1,8);
    $response=wp_safe_remote_post('https://api.openrouteservice.org/v2/directions/'.psr_itin_route_profiles()[$mode].'/geojson',array(
        'timeout'=>20,'redirection'=>0,'limit_response_size'=>2*1024*1024,
        'headers'=>array('Authorization'=>$key,'Content-Type'=>'application/json','Accept'=>'application/geo+json, application/json'),
        'body'=>wp_json_encode(array('coordinates'=>$coords,'instructions'=>false,'geometry_simplify'=>true))));
    if(is_wp_error($response)||wp_remote_retrieve_response_code($response)!==200){wp_send_json_error('Calcolo non disponibile: verifica la chiave, la quota o le tappe. Puoi disegnare il percorso manualmente.',502);}
    $result=psr_itin_route_result(json_decode(wp_remote_retrieve_body($response),true));
    if(!$result){wp_send_json_error('Percorso non valido o troppo dettagliato. Riduci il numero di tappe o usa il disegno manuale.',422);}
    set_transient($cache,$result,30*MINUTE_IN_SECONDS);
    wp_send_json_success($result);
});
