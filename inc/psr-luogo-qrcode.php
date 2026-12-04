<?php
/** QR code Google Maps for existing public places, independent of itineraries toggle. */
defined('ABSPATH') || exit;
function psr_luogo_google_maps_url($id,$require_public=true){
    $p=get_post(absint($id));
    if(!$p||$p->post_type!=='luogo'||($require_public&&!psr_itin_public_post($p,'luogo'))){return '';}
    $gps=get_post_meta($p->ID,'_dci_luogo_posizione_gps',true);
    $point=is_array($gps)?psr_itin_point($gps['lat']??null,$gps['lng']??null):null;
    if(!$point||($point[0]===0.0&&$point[1]===0.0)){return '';}
    return add_query_arg(array('api'=>'1','query'=>rawurlencode(number_format($point[0],6,'.','').','.number_format($point[1],6,'.',''))),'https://www.google.com/maps/search/');
}
function psr_luogo_qr_assets(){
    $uri=get_template_directory_uri();
    wp_enqueue_style('psr-itin-style',$uri.'/assets/css/psr-itinerari.css',array(),'1.1.0');
    wp_enqueue_script('psr-itin-qr',$uri.'/assets/js/psr-itinerari/qrcode.js',array(),'1',true);
    wp_enqueue_script('psr-itin-view',$uri.'/assets/js/psr-itinerari/view.js',array('psr-itin-qr'),'1.1.0',true);
}
add_action('wp_enqueue_scripts',static function(){
    if(is_singular('luogo')&&psr_luogo_google_maps_url(get_queried_object_id())){psr_luogo_qr_assets();}
});
add_action('admin_enqueue_scripts',static function(){
    $screen=get_current_screen();if($screen&&$screen->base==='post'&&$screen->post_type==='luogo'){psr_luogo_qr_assets();}
});
function psr_luogo_qr_render($id,$admin=false){
    $url=psr_luogo_google_maps_url($id,!$admin);
    if(!$url){if($admin){echo '<p>Salva coordinate GPS valide nella scheda del luogo per generare il QR code.</p>';}return;}
    ?><div class="psr-itin pit-place-qr"><div class="pit-place-qr-content"><div><strong>Apri su Google Maps</strong><p>Inquadra il QR code per visualizzare la posizione del luogo sul tuo smartphone.</p><a class="pit-button" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">Apri Google Maps</a></div>
    <div data-pit-qr="<?php echo esc_attr($url); ?>" data-pit-filename="<?php echo esc_attr('luogo-'.absint($id).'-google-maps.png'); ?>"></div></div></div><?php
}
add_action('add_meta_boxes_luogo',static function($post){
    add_meta_box('psr_luogo_maps_qr','QR code Google Maps',static function($p){psr_luogo_qr_render($p->ID,true);},'luogo','normal','default');
});
