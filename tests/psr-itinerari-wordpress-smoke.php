<?php
/** Isolated WordPress integration test; run through wp eval-file. */
function pit_assert($ok,$msg){if(!$ok){throw new RuntimeException($msg);}}
pit_assert(post_type_exists('itinerario'),'CPT registration missing');
$admins=get_users(array('role'=>'administrator','number'=>1));
wp_set_current_user($admins[0]->ID);
psr_itin_install();
pit_assert(current_user_can('edit_itinerari'),'Existing administrator missing capabilities');
pit_assert(!psr_itin_enabled(),'Module must default to off');
$a=wp_insert_post(array('post_type'=>'luogo','post_status'=>'publish','post_title'=>'Piazza test'),true);
$b=wp_insert_post(array('post_type'=>'luogo','post_status'=>'publish','post_title'=>'Chiesa test'),true);
pit_assert(is_int($a)&&is_int($b)&&$a&&$b,'Could not create test places');
update_post_meta($a,'_dci_luogo_posizione_gps',array('lat'=>37.9,'lng'=>15.2));
update_post_meta($b,'_dci_luogo_posizione_gps',array('lat'=>37.91,'lng'=>15.21));
$pa=psr_itin_place($a);$pb=psr_itin_place($b);
pit_assert($pa&&$pb,'Places could not be resolved');
$id=wp_insert_post(array('post_type'=>'itinerario','post_status'=>'publish','post_title'=>'Itinerario test','post_excerpt'=>'Test'),true);
pit_assert(is_int($id)&&$id,'Could not create itinerary');
$m=array('tappe'=>array(array('luogo_id'=>$a,'visita_minuti'=>5),array('luogo_id'=>$b,'visita_minuti'=>10)),
    'firma'=>psr_itin_signature(array($pa,$pb)),'percorso'=>array(array(37.9,15.2),array(37.91,15.21)),'accessibilita'=>'yes','modalita'=>'walking');
update_post_meta($id,'_psr_itin_data',$m);update_post_meta($id,'_psr_itin_app','1');
wp_set_current_user(0);
$api=static function($url){return rest_do_request(new WP_REST_Request('GET','/psr/v1/itinerari'.$url));};
pit_assert($api('/config')->get_data()['enabled']===false,'Disabled configuration incorrect');
pit_assert($api('/'.$id)->get_status()===404,'Disabled API exposed itinerary');
update_option('psr_itin_enabled','1');
$detail=$api('/'.$id);$data=$detail->get_data();
pit_assert($detail->get_status()===200&&count($data['tappe'])===2,'Detail missing stops');
pit_assert($data['tracciato']['coordinates'][0]===array(15.2,37.9),'GeoJSON order must be longitude,latitude');
pit_assert($data['distanza_metri']>0&&$data['durata_minuti']>=15,'Metrics incorrect');
pit_assert(strpos($data['qr_url'],'psr_itinerario_id='.$id)!==false,'Missing stable QR URL');
pit_assert(count($api('')->get_data()['items'])===1,'List does not contain itinerary');
update_post_meta($b,'_dci_luogo_posizione_gps',array('lat'=>37.92,'lng'=>15.22));
$data=$api('/'.$id)->get_data();
pit_assert($data['tracciato']===null&&$data['percorso_da_verificare']&&$data['accessibilita']==='unknown','Stale route exposed');
wp_update_post(array('ID'=>$b,'post_status'=>'draft'));
$data=$api('/'.$id)->get_data();
pit_assert(count($data['tappe'])===1,'Unpublished place exposed');
update_post_meta($id,'_psr_itin_app','0');
pit_assert($api('/'.$id)->get_status()===404,'App-disabled itinerary exposed');
wp_update_post(array('ID'=>$id,'post_status'=>'draft'));
pit_assert(psr_itin_data($id)===null,'Draft itinerary exposed');
pit_assert(psr_itin_point(91,0)===null&&psr_itin_point(0,0)===array(0.0,0.0),'Coordinate validation incorrect');
echo "PSR itineraries WordPress smoke passed\n";
