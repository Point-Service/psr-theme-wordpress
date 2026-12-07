<?php
/** PSR - Itinerari turistici. Modulo indipendente, disabilitato al pubblico per default. */
defined('ABSPATH') || exit;

function psr_itin_enabled() { return get_option('psr_itin_enabled', '0') === '1'; }
function psr_itin_modes() { return array('walking'=>'A piedi','cycling'=>'In bicicletta','driving'=>'In auto'); }
function psr_itin_levels() { return array('unknown'=>'Non classificata','easy'=>'Facile','medium'=>'Media','hard'=>'Impegnativa'); }
function psr_itin_access() { return array('unknown'=>'Da verificare','yes'=>'Accessibile','partial'=>'Parzialmente accessibile','no'=>'Non accessibile'); }
function psr_itin_register() {
    register_post_type('itinerario', array(
        'labels'=>array('name'=>'Itinerari turistici','singular_name'=>'Itinerario','add_new'=>'Crea itinerario','add_new_item'=>'Crea itinerario','edit_item'=>'Modifica itinerario'),
        'public'=>true,'publicly_queryable'=>psr_itin_enabled(),'show_ui'=>true,'show_in_rest'=>false,'exclude_from_search'=>true,
        'has_archive'=>'itinerari-turistici','rewrite'=>array('slug'=>'itinerari-turistici','with_front'=>false),
        'supports'=>array('title','excerpt','editor','thumbnail'),'menu_icon'=>'dashicons-location-alt',
        'menu_position'=>6,'capability_type'=>array('itinerario','itinerari'),'map_meta_cap'=>true
    ));
    register_taxonomy('psr_itin_categoria','itinerario',array(
        'labels'=>array('name'=>'Categorie itinerari','singular_name'=>'Categoria itinerario'),
        'public'=>false,'show_ui'=>true,'show_admin_column'=>true,'show_in_rest'=>false,'rewrite'=>false,
        'capabilities'=>array('manage_terms'=>'manage_options','edit_terms'=>'manage_options','delete_terms'=>'manage_options','assign_terms'=>'edit_itinerari')
    ));
}
add_action('init','psr_itin_register');
function psr_itin_install() {
    if (!current_user_can('manage_options') || get_option('psr_itin_schema') === '1') { return; }
    $role=get_role('administrator');
    if (!$role) { return; }
    foreach (array('edit','edit_others','publish','read_private','delete','delete_private','delete_published','delete_others','edit_private','edit_published') as $cap) {
        $role->add_cap($cap.'_itinerari');
    }
    wp_get_current_user()->get_role_caps(); // Refresh capabilities in the same request.
    foreach (array('passeggiate'=>'Passeggiate','cultura'=>'Storia e cultura','natura'=>'Natura','religioso'=>'Turismo religioso','enogastronomia'=>'Enogastronomia','mare'=>'Mare','trekking'=>'Trekking') as $slug=>$name) {
        if (!term_exists($slug,'psr_itin_categoria')) { $term=wp_insert_term($name,'psr_itin_categoria',array('slug'=>$slug)); if (is_wp_error($term)) { return; } }
    }
    flush_rewrite_rules(false);
    update_option('psr_itin_schema','1',false);
}
add_action('admin_init','psr_itin_install',5);

function psr_itin_enum($value,$choices,$fallback) {
    return is_string($value) && array_key_exists($value,$choices) ? $value : $fallback;
}
function psr_itin_number($value,$max) {
    if (!is_scalar($value) || !is_numeric($value)) { return null; }
    $n=(float)$value;
    return is_finite($n) && $n>=0 && $n<=$max ? $n : null;
}
function psr_itin_point($lat,$lng) {
    if (!is_scalar($lat) || !is_scalar($lng) || !is_numeric($lat) || !is_numeric($lng)) { return null; }
    $lat=(float)$lat; $lng=(float)$lng;
    if (!is_finite($lat)||!is_finite($lng)||abs($lat)>90||abs($lng)>180) { return null; }
    return array(round($lat,6),round($lng,6));
}
function psr_itin_public_post($post,$type) {
    return $post instanceof WP_Post && $post->post_type===$type && $post->post_status==='publish' && $post->post_password==='' && (!function_exists('dci_members_can_user_view_post') || dci_members_can_user_view_post(0,$post->ID));
}
function psr_itin_place($id,$full=true) {
    $p=get_post(absint($id));
    if (!psr_itin_public_post($p,'luogo')) { return null; }
    $gps=get_post_meta($p->ID,'_dci_luogo_posizione_gps',true);
    $point=is_array($gps)?psr_itin_point($gps['lat']??null,$gps['lng']??null):null;
    if($point&&$point[0]==0.0&&$point[1]==0.0){$point=null;}
    $base=array('luogo_id'=>$p->ID,'titolo'=>get_the_title($p),'url'=>get_permalink($p),
        'immagine'=>get_the_post_thumbnail_url($p,'medium_large')?:null,
        'lat'=>$point?$point[0]:null,'lng'=>$point?$point[1]:null,
        'aggiornato_gmt'=>get_post_modified_time('c',true,$p));
    if(!$full){return $base;}
    return $base+array(
        'nome_alternativo'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_dci_luogo_nome_alternativo',true)),
        'cap'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_dci_luogo_cap',true)),
        'ulteriori_informazioni'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_dci_luogo_ulteriori_informazioni',true)),
        'indirizzo'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_dci_luogo_indirizzo',true)),
        'descrizione'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_dci_luogo_descrizione_breve',true)),
        'descrizione_estesa'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_dci_luogo_descrizione_estesa',true)),
        'orari'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_dci_luogo_orario_pubblico',true)),
        'accesso'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_dci_luogo_modalita_accesso',true)),
        'google_maps_url'=>function_exists('psr_luogo_google_maps_url')?psr_luogo_google_maps_url($p->ID):'');
}
function psr_itin_stops($rows) {
    $out=array();
    foreach (array_slice(is_array($rows)?$rows:array(),0,40) as $row) {
        if (!is_array($row) || !isset($row['luogo_id']) || !is_scalar($row['luogo_id'])) { continue; }
        $id=absint($row['luogo_id']);
        if (!$id) { continue; }
        $minutes=psr_itin_number($row['visita_minuti']??null,1440);
        $out[]=array('luogo_id'=>$id,'visita_minuti'=>$minutes===null?10:(int)$minutes,
            'nota'=>is_string($row['nota']??null)?sanitize_textarea_field(substr($row['nota'],0,1500)):'');
    }
    return $out;
}
function psr_itin_path($rows) {
    if (!is_array($rows)||count($rows)>3000) { return array(); }
    $out=array();
    foreach ($rows as $row) {
        if (!is_array($row) || !($p=psr_itin_point($row[0]??null,$row[1]??null))) { return array(); }
        $out[]=$p;
    }
    return count($out)>=2?$out:array();
}
function psr_itin_metres($points) {
    $sum=0; $prev=null;
    foreach ($points as $p) {
        if ($prev!==null) {
            $a=deg2rad($p[0]-$prev[0]); $b=deg2rad($p[1]-$prev[1]);
            $h=sin($a/2)**2+cos(deg2rad($prev[0]))*cos(deg2rad($p[0]))*sin($b/2)**2;
            $sum+=6371000*2*asin(sqrt(max(0,min(1,$h))));
        }
        $prev=$p;
    }
    return (int)round($sum);
}
function psr_itin_signature($stops) {
    $points=array();
    foreach ($stops as $s) { $points[]=array($s['luogo_id'],$s['lat'],$s['lng']); }
    return hash('sha256',wp_json_encode($points));
}
// Compare the coordinates observed by the editor with the current source places.
function psr_itin_points_match($raw,$places){
    if(!is_array($raw)||count($raw)!==count($places)){return false;}
    foreach($places as $i=>$p){
        $r=$raw[$i]??null;
        if(!is_array($r)||!is_scalar($r['luogo_id']??null)||absint($r['luogo_id'])!==(int)$p['luogo_id']){return false;}
        $point=psr_itin_point($r['lat']??null,$r['lng']??null);
        if(!$point||$point!==psr_itin_point($p['lat'],$p['lng'])){return false;}
    }
    return true;
}
function psr_itin_stable_url($id) { return add_query_arg('psr_itinerario_id',absint($id),home_url('/')); }
function psr_itin_guide_url($id) { return get_permalink($id).'#guida'; }
function psr_itin_data($id,$include_stops=true,$api_compact=false) {
    $p=get_post($id);
    if (!psr_itin_public_post($p,'itinerario')) { return null; }
    $m=get_post_meta($p->ID,'_psr_itin_data',true);
    if (!is_array($m)) { return null; }
    $rows=psr_itin_stops($m['tappe']??array()); $stops=array(); $points=array(); $cover=null;
    foreach ($rows as $row) {
        $place=psr_itin_place($row['luogo_id'],$include_stops&&!$api_compact);
        if (!$place || $place['lat']===null) { continue; }
        if($api_compact&&$include_stops){
            // Not returned by the existing places REST field; useful for a guided visit.
            $place['orari']=wp_strip_all_tags((string)get_post_meta($row['luogo_id'],'_dci_luogo_orario_pubblico',true));
            $place['accesso']=wp_strip_all_tags((string)get_post_meta($row['luogo_id'],'_dci_luogo_modalita_accesso',true));
        }
        $stops[]=array_merge($place,$row,array('ordine'=>count($stops)+1));
        $points[]=array($place['lat'],$place['lng']);
        if (!$cover && $place['immagine']) { $cover=$place['immagine']; }
    }
    if (!$stops) { return null; }
    $complete=count($stops)===count($rows);
    $verified=$complete && ($m['firma']??'')===psr_itin_signature($stops);
    $path=$verified?psr_itin_path($m['percorso']??array()):array();
    $mode=psr_itin_enum($m['modalita']??null,psr_itin_modes(),'walking');
    $ring=$verified&&!empty($m['anello'])&&count($points)>1;
    $straight_points=$points;if($ring){$straight_points[]=$points[0];}
    $straight=$complete && count($points)>1?psr_itin_metres($straight_points):null;
    $distance=$path?psr_itin_metres($path):null;
    $manual=psr_itin_number($m['distanza_metri']??null,10000000);
    if ($verified && $manual!==null && $manual>0) { $distance=(int)$manual; }
    $visit=array_sum(array_column($stops,'visita_minuti'));
    $duration=$verified?psr_itin_number($m['durata_minuti']??null,10080):null;
    $estimated=$duration===null || $duration===0;
    $speeds=array('walking'=>4000,'cycling'=>12000,'driving'=>30000);
    if ($estimated) { $duration=$visit+(int)ceil(($distance??$straight??0)/$speeds[$mode]*60); }
    $terms=wp_get_object_terms($p->ID,'psr_itin_categoria');
    $category=null;
    if (!is_wp_error($terms)&&$terms) { $category=array('slug'=>$terms[0]->slug,'nome'=>$terms[0]->name); }
    $updated=get_post_modified_time('c',true,$p);
    foreach($stops as $stop){if(strtotime($stop['aggiornato_gmt'])>strtotime($updated)){$updated=$stop['aggiornato_gmt'];}}
    $data=array('id'=>$p->ID,'titolo'=>get_the_title($p),'descrizione_breve'=>wp_strip_all_tags($p->post_excerpt),
        'descrizione'=>wp_strip_all_tags($p->post_content),'url'=>get_permalink($p),'qr_url'=>psr_itin_stable_url($p->ID),'guida_url'=>psr_itin_guide_url($p->ID),
        'immagine'=>get_the_post_thumbnail_url($p,'large')?:$cover,'categoria'=>$category,
        'modalita'=>$mode,'difficolta'=>$verified?psr_itin_enum($m['difficolta']??null,psr_itin_levels(),'unknown'):'unknown',
        'accessibilita'=>$verified?psr_itin_enum($m['accessibilita']??null,psr_itin_access(),'unknown'):'unknown',
        'durata_minuti'=>(int)$duration,'durata_stimata'=>$estimated||!empty($m['durata_proposta']),
        'distanza_metri'=>$distance,'distanza_linea_aria_metri'=>$straight,
        'numero_tappe'=>count($stops),'percorso_da_verificare'=>!$verified,'anello'=>$ring,
        'in_evidenza'=>!empty($m['evidenza']),'aggiornato_gmt'=>$updated,
        'lingua'=>get_bloginfo('language'),'origine_tracciato'=>$path?(($m['origine_tracciato']??'')==='ors'?'ors':'manuale'):null,
        'app'=>get_post_meta($p->ID,'_psr_itin_app',true)==='1',
        'avvertenze'=>is_string($m['avvertenze']??null)?$m['avvertenze']:'');
    if ($include_stops) {
        $data['tappe']=$stops;
        $data['tracciato']=$path?array('type'=>'LineString','coordinates'=>array_map(static function($q){return array($q[1],$q[0]);},$path)):null;
    }
    return $data;
}

/** REST projections: do not expose fields merely because the web template uses them. */
function psr_itin_api_summary($data){
    $out=array_intersect_key($data,array_flip(array('id','titolo','descrizione_breve','immagine','categoria','modalita','difficolta','accessibilita','durata_minuti','durata_stimata','numero_tappe','anello','in_evidenza','aggiornato_gmt','percorso_da_verificare')));
    // One distance value with its meaning, not two competing numbers.
    $out['distanza_metri']=$data['distanza_metri']??$data['distanza_linea_aria_metri'];
    $out['distanza_tipo']=$data['distanza_metri']!==null?'percorso':($data['distanza_linea_aria_metri']!==null?'linea_aria':null);
    return $out;
}
function psr_itin_api_detail($data){
    $out=psr_itin_api_summary($data);
    $out['descrizione']=$data['descrizione'];
    $out['avvertenze']=$data['avvertenze'];
    $out['qr_url']=$data['qr_url'];
    $out['tracciato']=$data['tracciato'];
    $out['tappe']=array();
    foreach($data['tappe'] as $s){
        // Authoritative current coordinates are retained to avoid relying on an older places API cache.
        $out['tappe'][]=array_intersect_key($s,array_flip(array('ordine','luogo_id','lat','lng','visita_minuti','nota','orari','accesso')));
    }
    return $out;
}
function psr_itin_api() {
    $permission='__return_true';
    register_rest_route('psr/v1','/itinerari/config',array('methods'=>'GET','permission_callback'=>$permission,
        'callback'=>static function(){return array('enabled'=>psr_itin_enabled(),'archive_url'=>psr_itin_enabled()?get_post_type_archive_link('itinerario'):null,'schema_version'=>2,'auth'=>'public','site_url'=>home_url('/'),'lingua'=>get_bloginfo('language'),'comune'=>dci_get_option('nome_comune')?:get_bloginfo('name'),'per_page_max'=>50,'luoghi_api_url'=>rest_url('wp/v2/luoghi'),'valori'=>array('modalita'=>psr_itin_modes(),'difficolta'=>psr_itin_levels(),'accessibilita'=>psr_itin_access()));}));
    register_rest_route('psr/v1','/itinerari/categorie',array('methods'=>'GET','permission_callback'=>$permission,
        'callback'=>static function(){
            if (!psr_itin_enabled()) { return array(); }
            $terms=get_terms(array('taxonomy'=>'psr_itin_categoria','hide_empty'=>false));
            return is_wp_error($terms)?array():array_map(static function($t){return array('slug'=>$t->slug,'nome'=>$t->name);},$terms);
        }));
    register_rest_route('psr/v1','/itinerari',array('methods'=>'GET','permission_callback'=>$permission,
        'args'=>array('page'=>array('type'=>'integer','minimum'=>1,'maximum'=>10000,'default'=>1),'per_page'=>array('type'=>'integer','minimum'=>1,'maximum'=>50,'default'=>20)),
        'callback'=>static function($request){
            if (!psr_itin_enabled()) { return array('items'=>array(),'page'=>1,'pages'=>0); }
            $q=new WP_Query(array('post_type'=>'itinerario','post_status'=>'publish','has_password'=>false,
                'posts_per_page'=>(int)$request['per_page'],'paged'=>(int)$request['page'],
                'meta_key'=>'_psr_itin_app','meta_value'=>'1','orderby'=>array('date'=>'DESC','ID'=>'DESC')));
            $items=array();
            foreach ($q->posts as $p) { if ($data=psr_itin_data($p->ID,false,true)) { $items[]=psr_itin_api_summary($data); } }
            return array('items'=>$items,'page'=>(int)$request['page'],'pages'=>(int)$q->max_num_pages);
        }));
    register_rest_route('psr/v1','/itinerari/(?P<id>[0-9]+)',array('methods'=>'GET','permission_callback'=>$permission,
        'callback'=>static function($request){
            $data=psr_itin_enabled()?psr_itin_data((int)$request['id'],true,true):null;
            return $data&&!empty($data['app'])?psr_itin_api_detail($data):new WP_Error('psr_itin_not_found','Itinerario non disponibile.',array('status'=>404));
        }));
}
add_action('rest_api_init','psr_itin_api');

function psr_itin_public_guard() {
    if (isset($_GET['psr_itinerario_id'])) {
        $raw=$_GET['psr_itinerario_id'];
        $id=is_string($raw)&&ctype_digit($raw)?absint($raw):0;
        if ($id && psr_itin_enabled() && psr_itin_data($id,false)) { wp_safe_redirect(psr_itin_guide_url($id),302); exit; }
        global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); return;
    }
    if ((is_post_type_archive('itinerario')||is_singular('itinerario')) &&
        (!psr_itin_enabled() || (is_singular('itinerario')&&!psr_itin_data(get_queried_object_id(),false)))) {
        global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers();
    }
}
add_action('template_redirect','psr_itin_public_guard',1);
add_filter('wp_sitemaps_post_types',static function($types){if(!psr_itin_enabled()){unset($types['itinerario']);}return $types;});
add_action('pre_get_posts',static function($q){
    if(!is_admin()&&$q->is_main_query()&&!psr_itin_enabled()&&$q->get('post_type')==='itinerario'){$q->set('post__in',array(0));}
    if (!is_admin()&&$q->is_main_query()&&$q->is_post_type_archive('itinerario')) {
        $q->set('post_status','publish');$q->set('has_password',false);$q->set('posts_per_page',12);
        $category=isset($_GET['categoria'])&&is_string($_GET['categoria'])?sanitize_key($_GET['categoria']):'';
        if($category){$q->set('tax_query',array(array('taxonomy'=>'psr_itin_categoria','field'=>'slug','terms'=>$category)));}
    }
});
// A small reverse index avoids scanning serialized itinerary metadata on each place page.
function psr_itin_reindex($id,$rows){
    delete_post_meta($id,'_psr_itin_place_id');
    foreach(array_unique(array_column(psr_itin_stops($rows),'luogo_id')) as $place_id){add_post_meta($id,'_psr_itin_place_id',(int)$place_id);}
}
function psr_itin_related($place_id){
    if(!psr_itin_enabled()||!psr_itin_place($place_id)){return array();}
    $posts=get_posts(array('post_type'=>'itinerario','post_status'=>'publish','has_password'=>false,'posts_per_page'=>12,'meta_key'=>'_psr_itin_place_id','meta_value'=>(int)$place_id));
    $result=array();
    foreach($posts as $p){$d=psr_itin_data($p->ID);if($d&&in_array((int)$place_id,array_map('intval',array_column($d['tappe'],'luogo_id')),true)){$result[]=$d;}}
    return $result;
}
function psr_itin_reindex_migration(){
    if(!current_user_can('manage_options')||get_option('psr_itin_index_v1')==='1'){return;}
    $cursor=(int)get_option('psr_itin_index_cursor',0);
    global $wpdb;
    $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND ID>%d ORDER BY ID ASC LIMIT 100",'itinerario',$cursor));
    foreach($ids as $id){$m=get_post_meta($id,'_psr_itin_data',true);psr_itin_reindex($id,is_array($m)?($m['tappe']??array()):array());}
    if(count($ids)<100){update_option('psr_itin_index_v1','1',false);delete_option('psr_itin_index_cursor');}
    elseif($ids){update_option('psr_itin_index_cursor',(int)end($ids),false);}
}
add_action('admin_init','psr_itin_reindex_migration',6);
function psr_itin_theme_assets() {
    $uri=get_template_directory_uri();$dir=get_template_directory();
    wp_enqueue_style('psr-itin-style',$uri.'/assets/css/psr-itinerari.css',array(),filemtime($dir.'/assets/css/psr-itinerari.css'));
    wp_enqueue_script('psr-itin-theme',$uri.'/assets/js/psr-itinerari/theme.js',array(),filemtime($dir.'/assets/js/psr-itinerari/theme.js'),true);
}
function psr_itin_assets($admin=false) {
    psr_itin_theme_assets();
    $uri=get_template_directory_uri();
    wp_enqueue_style('psr-itin-leaflet',$uri.'/assets/js/components/leaflet/leaflet.css',array(),'1');
    $leaflet=wp_script_is('dci-leaflet-js','enqueued')?'dci-leaflet-js':'psr-itin-leaflet';
    if($leaflet==='psr-itin-leaflet'){wp_enqueue_script($leaflet,$uri.'/assets/js/components/leaflet/leaflet.js',array(),'1',true);}
    wp_enqueue_script('psr-itin-qr',$uri.'/assets/js/psr-itinerari/qrcode.js',array(),'1',true);
    wp_enqueue_script('psr-itin-view',$uri.'/assets/js/psr-itinerari/view.js',array($leaflet,'psr-itin-qr','psr-itin-theme'),filemtime(get_template_directory().'/assets/js/psr-itinerari/view.js'),true);
    if(!$admin&&is_singular('itinerario')){wp_enqueue_script('psr-itin-guide',$uri.'/assets/js/psr-itinerari/guide.js',array('psr-itin-view'),filemtime(get_template_directory().'/assets/js/psr-itinerari/guide.js'),true);}
    if($admin){
        wp_enqueue_media();
        wp_enqueue_script('psr-itin-wizard',$uri.'/assets/js/psr-itinerari/wizard.js',array('psr-itin-view'),filemtime(get_template_directory().'/assets/js/psr-itinerari/wizard.js'),true);
        wp_localize_script('psr-itin-wizard','psrItin',array('ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('psr_itin_places')));
    }
}
add_action('wp_enqueue_scripts',static function(){if(psr_itin_enabled()&&(is_singular('itinerario')||is_post_type_archive('itinerario'))){psr_itin_assets();}},20);
add_action('admin_enqueue_scripts',static function(){if(isset($_GET['page'])&&$_GET['page']==='psr-itin-wizard'){psr_itin_assets(true);}});
require_once get_template_directory().'/inc/psr-itinerari-api-security.php';
require_once get_template_directory().'/inc/psr-itinerari-admin.php';
require_once get_template_directory().'/inc/psr-itinerari-home.php';

