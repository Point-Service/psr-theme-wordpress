<?php
/** QR code Google Maps for existing public places, independent of itineraries toggle. */
defined('ABSPATH') || exit;
function psr_luogo_maps_text($value){
    return is_scalar($value)?trim(preg_replace('/\s+/u',' ',wp_strip_all_tags((string)$value))??''):'';
}
function psr_luogo_google_maps_url($id,$require_public=true){
    $p=get_post(absint($id));
    if(!$p||$p->post_type!=='luogo'){return '';}
    if($require_public&&($p->post_status!=='publish'||$p->post_password!==''||
        (function_exists('dci_members_can_user_view_post')&&!dci_members_can_user_view_post(0,$p->ID)))){return '';}
    $gps=get_post_meta($p->ID,'_dci_luogo_posizione_gps',true);
    $lat=is_array($gps)?($gps['lat']??null):null;$lng=is_array($gps)?($gps['lng']??null):null;
    $query='';
    if(is_scalar($lat)&&is_scalar($lng)&&is_numeric($lat)&&is_numeric($lng)){
        $lat=(float)$lat;$lng=(float)$lng;
        if(is_finite($lat)&&is_finite($lng)&&abs($lat)<=90&&abs($lng)<=180&&($lat!=0.0||$lng!=0.0)){
            $query=number_format($lat,6,'.','').','.number_format($lng,6,'.','');
        }
    }
    if($query===''){
        $address=psr_luogo_maps_text(get_post_meta($p->ID,'_dci_luogo_indirizzo',true));
        $cap=psr_luogo_maps_text(get_post_meta($p->ID,'_dci_luogo_cap',true));
        $comune=psr_luogo_maps_text(function_exists('dci_get_option')?dci_get_option('nome_comune'):'');
        // An address-only search needs the actual civic address and a municipal context.
        if(strlen($address)<4||!preg_match('/\p{L}/u',$address)||preg_match('/^(?:n[.\/ ]?d[.]?|sconosciuto|non disponibile|da definire|nessuno|italia|sicilia)$/iu',$address)||!preg_match('/^\d{5}$/D',$cap)||$cap==='00000'||$comune===''){return '';}
        $query=$address;
        if(!preg_match('/\b'.preg_quote($cap,'/').'\b/u',$query)){$query.=', '.$cap;}
        if(stripos($query,$comune)===false){$query.=' '.$comune;}
        $query.=', Italia';
        if(strlen($query)>500){return '';}
    }
    return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query);
}
function psr_luogo_qr_assets(){
    $uri=get_template_directory_uri();
    wp_enqueue_style('psr-itin-style',$uri.'/assets/css/psr-itinerari.css',array(),filemtime(get_template_directory().'/assets/css/psr-itinerari.css'));
    wp_enqueue_script('psr-itin-qr',$uri.'/assets/js/psr-itinerari/qrcode.js',array(),'1',true);
    wp_enqueue_script('psr-itin-view',$uri.'/assets/js/psr-itinerari/view.js',array('psr-itin-qr'),filemtime(get_template_directory().'/assets/js/psr-itinerari/view.js'),true);
}
add_action('wp_enqueue_scripts',static function(){
    if(is_singular('luogo')&&psr_luogo_google_maps_url(get_queried_object_id())){psr_luogo_qr_assets();}
});
add_action('admin_enqueue_scripts',static function(){
    $screen=get_current_screen();if($screen&&$screen->base==='post'&&$screen->post_type==='luogo'){psr_luogo_qr_assets();}
});
function psr_luogo_qr_render($id,$admin=false){
    $url=psr_luogo_google_maps_url($id,!$admin);
    if(!$url){if($admin){echo '<p>Salva coordinate GPS valide oppure indirizzo e CAP completi nella scheda del luogo per generare il QR code.</p>';}return;}
    ?><div class="psr-itin pit-place-qr"><div class="pit-place-qr-content"><div><strong>Apri su Google Maps</strong><p>Inquadra il QR code per visualizzare la posizione del luogo sul tuo smartphone.</p><a class="pit-button" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">Apri Google Maps</a></div>
    <div data-pit-qr="<?php echo esc_attr($url); ?>" data-pit-filename="<?php echo esc_attr('luogo-'.absint($id).'-google-maps.png'); ?>"></div></div></div><?php
}
add_action('add_meta_boxes_luogo',static function($post){
    add_meta_box('psr_luogo_maps_qr','QR code Google Maps',static function($p){psr_luogo_qr_render($p->ID,true);},'luogo','normal','default');
});
