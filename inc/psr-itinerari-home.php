<?php
/** PSR: anteprima pubblica degli itinerari in homepage, senza interrogare REST. */
defined('ABSPATH') || exit;

function psr_itin_home_option($key,$default) {
    // Read the persisted option, not CMB2's request-local snapshot.
    $options=get_option('homepage',array());
    return is_array($options)&&array_key_exists($key,$options)?$options[$key]:$default;
}
function psr_itin_home_enabled() {
    return psr_itin_enabled() && in_array(psr_itin_home_option('ck_show_itinerari','true'), array('true',true,'1',1), true);
}
function psr_itin_home_items() {
    if (!psr_itin_home_enabled()) { return array(); }
    $limit = (int) psr_itin_home_option('numero_itinerari_home',3) === 6 ? 6 : 3;
    $items = array(); $seen = array();
    // In evidenza è già memorizzato come booleano nell'unico record PSR.
    // Nessun nuovo archivio: prima i contrassegnati, poi i più recenti.
    foreach (array(true,false) as $featured) {
        for ($page=1;$page<=4 && count($items)<$limit;$page++) {
            $args=array('post_type'=>'itinerario','post_status'=>'publish','has_password'=>false,
                'posts_per_page'=>25,'paged'=>$page,'no_found_rows'=>true,'ignore_sticky_posts'=>true,
                'orderby'=>array('date'=>'DESC','ID'=>'DESC'));
            if ($featured) {
                $args['meta_query']=array(array('key'=>'_psr_itin_data','value'=>'s:8:"evidenza";b:1;','compare'=>'LIKE'));
            }
            $query=new WP_Query($args);
            foreach ($query->posts as $post) {
                if (isset($seen[$post->ID])) { continue; }
                $seen[$post->ID]=true;
                $data=psr_itin_data($post->ID,false);
                if (!$data) { continue; }
                $items[]=$data;
                if (count($items)>=$limit) { break; }
            }
            if (count($query->posts)<25) { break; }
        }
        if (count($items)>=$limit) { break; }
    }
    return $items;
}
add_action('wp_enqueue_scripts',static function(){
    if (psr_itin_home_enabled() && (is_home() || is_front_page())) {
        $path='/assets/css/psr-itinerari.css';
        wp_enqueue_style('psr-itin-style',get_template_directory_uri().$path,array(),filemtime(get_template_directory().$path));
    }
},20);

/** CMB2 legge e salva lo stesso interruttore generale usato dal wizard PSR.
 * Non memorizzare un secondo flag nell'opzione homepage.
 */
add_filter('cmb2_override_ck_enable_itinerari_meta_value',static function($value,$object_id,$args){
    if (($args['type']??'')!=='options-page'||$object_id!=='homepage') { return $value; }
    return psr_itin_enabled()?'true':'false';
},10,3);
add_filter('cmb2_override_ck_enable_itinerari_meta_save',static function($override,$args){
    if (($args['type']??'')!=='options-page'||($args['id']??'')!=='homepage') { return $override; }
    if (!current_user_can('manage_options')||!in_array($args['value']??null,array('true','false'),true)) { return false; }
    return psr_itin_set_enabled($args['value']==='true');
},10,2);
// Se il campo manca dal POST non modificare l'impostazione generale.
add_filter('cmb2_override_ck_enable_itinerari_meta_remove',static function($override,$args){
    return (($args['type']??'')==='options-page'&&($args['id']??'')==='homepage')?false:$override;
},10,2);
