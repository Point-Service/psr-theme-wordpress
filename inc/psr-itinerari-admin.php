<?php
defined('ABSPATH') || exit;
function psr_itin_wizard_url($id=0) {
    return add_query_arg(array('post_type'=>'itinerario','page'=>'psr-itin-wizard','id'=>absint($id)),admin_url('edit.php'));
}
add_action('admin_menu',static function(){
    add_submenu_page('edit.php?post_type=itinerario','Wizard itinerari','Wizard itinerari','edit_itinerari','psr-itin-wizard','psr_itin_wizard');
});
add_action('load-post-new.php',static function(){
    if (isset($_GET['post_type'])&&$_GET['post_type']==='itinerario') { wp_safe_redirect(psr_itin_wizard_url()); exit; }
});
add_action('load-post.php',static function(){
    $id=isset($_GET['post'])&&is_scalar($_GET['post'])?absint($_GET['post']):0;
    if ($id && get_post_type($id)==='itinerario' && (!isset($_GET['action'])||$_GET['action']==='edit')) {
        if (!current_user_can('edit_post',$id)) { wp_die('Non autorizzato.','',array('response'=>403)); }
        wp_safe_redirect(psr_itin_wizard_url($id));exit;
    }
});
add_filter('post_row_actions',static function($actions,$p){
    if($p->post_type==='itinerario'){
        unset($actions['inline hide-if-no-js']);
        if(current_user_can('edit_post',$p->ID)){
            $actions['edit']='<a href="'.esc_url(psr_itin_wizard_url($p->ID)).'">Modifica con wizard</a>';
            if($p->post_status==='publish'){$actions['psr_qr']='<a href="'.esc_url(psr_itin_wizard_url($p->ID).'#pit-qr').'">QR code</a>';}
            if(current_user_can('edit_itinerari')&&$p->post_status!=='trash'){
                $url=wp_nonce_url(add_query_arg(array('action'=>'psr_itin_duplicate','id'=>$p->ID),admin_url('admin-post.php')),'psr_itin_duplicate_'.$p->ID);
                $actions['psr_duplicate']='<a href="'.esc_url($url).'">Duplica in bozza</a>';
            }
        }
        if(!psr_itin_enabled()){unset($actions['view']);}
    }
    return $actions;
},10,2);
add_filter('bulk_actions-edit-itinerario',static function($a){unset($a['edit']);return $a;});
add_action('admin_notices',static function(){
    $screen=get_current_screen();
    if(!$screen||$screen->id!=='edit-itinerario'||!current_user_can('manage_options')){return;}
    ?>
    <div class="notice notice-info"><p><strong>Itinerari turistici PSR</strong> — <?php echo psr_itin_enabled()?'Modulo pubblico attivo.':'Modulo pubblico disattivato. Puoi preparare gli itinerari senza mostrarli ai cittadini.'; ?>
    <a href="<?php echo esc_url(psr_itin_wizard_url()); ?>">Crea itinerario</a>
    <?php if(psr_itin_enabled()): ?> · <a href="<?php echo esc_url(get_post_type_archive_link('itinerario')); ?>">Pagina pubblica</a><?php endif; ?></p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('psr_itin_toggle'); ?><input type="hidden" name="action" value="psr_itin_toggle">
        <input type="hidden" name="enabled" value="<?php echo psr_itin_enabled()?'0':'1'; ?>">
        <p><button class="button"><?php echo psr_itin_enabled()?'Disattiva sito e API':'Attiva sito e API'; ?></button></p>
    </form><p>Le API pubbliche sono disponibili automaticamente quando il modulo è attivo. <code><?php echo esc_html(rest_url('psr/v1/itinerari')); ?></code></p></div><?php
});
function psr_itin_set_enabled($enabled) {
    if (!current_user_can('manage_options')) { return false; }
    $changed=update_option('psr_itin_enabled',$enabled?'1':'0',false);
    if($changed){delete_option('rewrite_rules');}
    return $changed;
}
add_action('admin_post_psr_itin_toggle',static function(){
    if(!current_user_can('manage_options')||($_SERVER['REQUEST_METHOD']??'')!=='POST'){wp_die('Non autorizzato.','',array('response'=>403));}
    check_admin_referer('psr_itin_toggle');
    psr_itin_set_enabled(isset($_POST['enabled'])&&$_POST['enabled']==='1');
    wp_safe_redirect(admin_url('edit.php?post_type=itinerario'));exit;
});
add_action('wp_ajax_psr_itin_places',static function(){
    if(!current_user_can('edit_itinerari')){wp_send_json_error('Non autorizzato',403);}
    check_ajax_referer('psr_itin_places','nonce');
    $q=isset($_POST['q'])&&is_string($_POST['q'])?sanitize_text_field(substr(wp_unslash($_POST['q']),0,120)):'';
    $places=get_posts(array('post_type'=>'luogo','post_status'=>'publish','has_password'=>false,'s'=>$q,'posts_per_page'=>25,'orderby'=>'title','order'=>'ASC'));
    $out=array();foreach($places as $p){if($d=psr_itin_place($p->ID)){$out[]=$d;}}
    wp_send_json_success($out);
});
function psr_itin_wizard() {
    if(!current_user_can('edit_itinerari')){wp_die('Non autorizzato.');}
    $id=isset($_GET['id'])&&is_scalar($_GET['id'])?absint($_GET['id']):0;$p=$id?get_post($id):null;
    if($id&&(!$p||$p->post_type!=='itinerario'||!current_user_can('edit_post',$id))){wp_die('Itinerario non disponibile.');}
    $m=$id?get_post_meta($id,'_psr_itin_data',true):array();$m=is_array($m)?$m:array();
    $rows=psr_itin_stops($m['tappe']??array());$stops=array();
    foreach($rows as $row){$place=psr_itin_place($row['luogo_id']);$stops[]=array_merge($place?:array('titolo'=>'Luogo non disponibile','lat'=>null,'lng'=>null),$row);}
    $stale=$id&&$rows&&($m['firma']??'')!==psr_itin_signature($stops);
    $saved_path=!$stale?psr_itin_path($m['percorso']??array()):array();
    if($stale){$m['distanza_metri']=null;$m['durata_minuti']=null;$m['accessibilita']='unknown';$m['difficolta']='unknown';}
    $terms=get_terms(array('taxonomy'=>'psr_itin_categoria','hide_empty'=>false));$selected=$id?wp_get_object_terms($id,'psr_itin_categoria',array('fields'=>'ids')):array();
    $selected=is_array($selected)&&$selected?(int)$selected[0]:0;
    $cover=$id?get_post_thumbnail_id($id):0;
    $field=static function($name,$label,$choices,$value){echo '<label>'.esc_html($label).'<select name="'.esc_attr($name).'">';foreach($choices as $key=>$title){echo '<option value="'.esc_attr($key).'" '.selected($value,$key,false).'>'.esc_html($title).'</option>';}echo '</select></label>';};
    ?>
    <div class="wrap psr-itin">
    <div class="pit-hero"><span>PSR · Servizi e territorio</span><h1><?php echo $id?'Modifica itinerario':'Crea un itinerario turistico'; ?></h1><p>Seleziona i luoghi già presenti nel sito. Il wizard prepara mappa, riepilogo, copertina e QR code.</p><a href="<?php echo esc_url(admin_url('edit.php?post_type=itinerario')); ?>">← Tutti gli itinerari</a></div>
    <?php if(isset($_GET['saved'])): ?><div class="pit-admin-alert pit-admin-alert-success" role="status"><p><strong>Itinerario salvato.</strong></p></div><?php endif; ?>
    <?php if($stale): ?><div class="pit-admin-alert pit-admin-alert-warning" role="status"><p><strong>Percorso da verificare.</strong> Una o più tappe sono cambiate: controlla nuovamente tracciato, difficoltà e accessibilità prima di pubblicare.</p></div><?php endif; ?>
    <form id="pit-wizard" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('psr_itin_save_'.$id); ?><input type="hidden" name="action" value="psr_itin_save"><input type="hidden" name="id" value="<?php echo (int)$id; ?>">
    <input type="hidden" name="tappe" id="pit-stops-json" value="<?php echo esc_attr(wp_json_encode($stops)); ?>">
    <input type="hidden" name="percorso" id="pit-path-json" value="<?php echo esc_attr(wp_json_encode($saved_path)); ?>">
    <input type="hidden" name="origine_tracciato" id="pit-origin" value="<?php echo esc_attr($saved_path?($m['origine_tracciato']??'manuale'):''); ?>">
    <noscript><p>Per utilizzare il wizard è necessario attivare JavaScript.</p></noscript>
    <ol class="pit-steps" aria-label="Passaggi"><li>1. Luoghi</li><li>2. Percorso</li><li>3. Informazioni</li><li>4. Pubblicazione</li></ol>
    <section class="pit-panel" data-step="0">
        <h2>Seleziona le tappe</h2><p>Ricerca un luogo e aggiungilo con un clic. Le informazioni saranno riprese direttamente dalla sua scheda.</p>
        <label for="pit-search">Cerca nell'archivio luoghi</label><input id="pit-search" type="search" placeholder="Es. chiesa, museo, piazza…" autocomplete="off">
        <div id="pit-results" class="pit-results" aria-live="polite"></div>
        <a href="<?php echo esc_url(admin_url('post-new.php?post_type=luogo')); ?>" target="_blank" rel="noopener">+ Crea un nuovo luogo (in una nuova scheda)</a>
        <h3>Tappe selezionate</h3><div id="pit-stops"></div><button type="button" class="button" id="pit-optimize">Suggerisci ordine più vicino</button>
    </section>
    <section class="pit-panel" data-step="1">
        <h2>Controlla il percorso</h2><p>Le tappe vengono collegate automaticamente nell'ordine scelto, con distanza in linea d'aria e durata orientativa. Puoi continuare senza configurare nulla.</p>
        <div id="pit-map" class="pit-map" role="region" aria-label="Mappa delle tappe"></div>
        <label class="pit-check"><input type="checkbox" name="anello" value="1" <?php checked(!empty($m['anello'])); ?>> Ritorno al luogo di partenza (percorso ad anello)</label>
        <details><summary>Tracciato preciso (facoltativo)</summary>
          <p>Se conosci già il percorso reale, puoi disegnarlo o importare un GPX. Altrimenti non occorre fare nulla: ogni tappa sarà raggiungibile con Google Maps.</p>
          <div class="pit-actions"><button type="button" class="button" id="pit-draw" aria-pressed="false">Disegna tracciato</button><button type="button" class="button" id="pit-undo">Annulla ultimo punto</button><button type="button" class="button" id="pit-clear">Cancella tracciato</button></div>
          <label>Importa tracciato GPX <input type="file" id="pit-gpx" accept=".gpx,application/gpx+xml"></label>
          <p id="pit-route-status" role="status">Il GPX viene elaborato nel browser. Verifica che il tracciato corrisponda alle tappe.</p>
        </details>
        <div id="pit-metrics" class="pit-summary" aria-live="polite"></div>
        <div class="pit-grid">
        <?php $field('modalita','Modalità di percorrenza',psr_itin_modes(),$m['modalita']??'walking');$field('difficolta','Difficoltà',psr_itin_levels(),$m['difficolta']??'unknown');$field('accessibilita','Accessibilità',psr_itin_access(),$m['accessibilita']??'unknown'); ?>
        <label>Distanza verificata (metri, facoltativa)<input type="number" min="0" max="10000000" name="distanza_metri" value="<?php echo esc_attr($m['distanza_metri']??''); ?>"></label>
        <label>Durata totale verificata (minuti, facoltativa)<input type="number" min="0" max="10080" name="durata_minuti" value="<?php echo esc_attr($m['durata_minuti']??''); ?>"></label>
        </div><p>Se non indichi una durata, viene calcolata una stima usando le tappe e la modalità di percorrenza. Non è un tempo di navigazione garantito.</p>
    </section>
    <section class="pit-panel" data-step="2">
        <h2>Completa le informazioni</h2>
        <button type="button" class="button" id="pit-suggest">Suggerisci titolo e descrizione dalle tappe</button>
        <label>Titolo<input name="titolo" maxlength="160" value="<?php echo esc_attr($p&&$p->post_title!=='Itinerario senza titolo'?$p->post_title:''); ?>"></label>
        <label>Categoria<select name="categoria"><option value="0">Seleziona una categoria</option><?php if(!is_wp_error($terms)):foreach($terms as $term): ?><option value="<?php echo (int)$term->term_id; ?>" <?php selected($selected,$term->term_id); ?>><?php echo esc_html($term->name); ?></option><?php endforeach;endif; ?></select></label>
        <label>Descrizione breve<textarea name="descrizione_breve" rows="3" maxlength="600"><?php echo esc_textarea($p?$p->post_excerpt:''); ?></textarea></label>
        <details><summary>Informazioni aggiuntive (facoltative)</summary><label>Descrizione estesa<textarea name="descrizione" rows="5"><?php echo esc_textarea($p?$p->post_content:''); ?></textarea></label><label>Avvertenze e consigli<textarea name="avvertenze" rows="3"><?php echo esc_textarea($m['avvertenze']??''); ?></textarea></label></details>
        <h3>Copertina</h3><p>Se non scegli una fotografia, viene utilizzata la prima foto disponibile nelle tappe.</p>
        <input type="hidden" name="cover" id="pit-cover" value="<?php echo (int)$cover; ?>"><img id="pit-cover-img" alt="Anteprima copertina" src="<?php echo esc_url($cover?wp_get_attachment_image_url($cover,'medium'):''); ?>" <?php if(!$cover){echo 'hidden';} ?>>
        <div class="pit-actions"><button type="button" class="button" id="pit-media">Scegli fotografia</button><button type="button" class="button" id="pit-auto-cover">Usa copertina automatica</button></div>
    </section>
    <section class="pit-panel" data-step="3">
        <h2>Anteprima e pubblicazione</h2>
        <div class="pit-card pit-review-card"><img id="pit-preview-img" alt="" hidden><div id="pit-preview-placeholder" class="pit-placeholder" aria-hidden="true">⌖</div><div class="pit-card-body"><small id="pit-preview-category"></small><h3 id="pit-preview-title"></h3><p id="pit-preview-description"></p><div id="pit-review" class="pit-summary" aria-live="polite"></div><ol id="pit-preview-stops"></ol></div></div>
        <label class="pit-check"><input type="checkbox" name="app" value="1" <?php checked(!$id||get_post_meta($id,'_psr_itin_app',true)==='1'); ?>> Disponibile anche per WebApp e ComuneApp</label>
        <label class="pit-check"><input type="checkbox" name="evidenza" value="1" <?php checked(!empty($m['evidenza'])); ?>> Metti in evidenza</label>
        <p>Il QR code viene generato automaticamente dopo il salvataggio, con un indirizzo stabile.</p>
        <?php if(!psr_itin_enabled()): ?><p><strong>Il modulo pubblico è disattivato.</strong> L'amministratore può attivarlo dall'elenco degli itinerari.</p><?php endif; ?>
        <div class="pit-actions"><button type="submit" class="button" name="status" value="draft">Salva bozza</button><?php if(current_user_can('publish_itinerari')): ?><button type="submit" class="button button-primary" name="status" value="publish">Pubblica itinerario</button><?php endif; ?></div>
    </section>
    <div class="pit-actions pit-navigation"><button type="button" class="button" id="pit-prev">Indietro</button><button type="submit" class="button" name="status" value="draft" id="pit-quick-draft">Salva bozza</button><button type="button" class="button button-primary" id="pit-next">Continua</button></div>
    </form>
    <?php if($p&&$p->post_status==='publish'): ?><section class="pit-panel" id="pit-qr"><h2>QR code automatico</h2><div data-pit-qr="<?php echo esc_attr(psr_itin_stable_url($id)); ?>"></div><p><a href="<?php echo esc_url(psr_itin_stable_url($id)); ?>">Apri pagina itinerario</a></p></section><?php endif; ?>
    </div><?php
}
function psr_itin_save_error($message){wp_die(esc_html($message),'Itinerario non salvato',array('response'=>400,'back_link'=>true));}
add_action('admin_post_psr_itin_save',static function(){
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('edit_itinerari')){wp_die('Non autorizzato.','',array('response'=>403));}
    $id=isset($_POST['id'])&&is_scalar($_POST['id'])?absint($_POST['id']):0;check_admin_referer('psr_itin_save_'.$id);
    if($id&&(get_post_type($id)!=='itinerario'||!current_user_can('edit_post',$id))){wp_die('Non autorizzato.','',array('response'=>403));}
    $get=static function($key,$max=16000){return isset($_POST[$key])&&is_string($_POST[$key])?substr(wp_unslash($_POST[$key]),0,$max):'';};
    $publish=$get('status')==='publish';if($publish&&!current_user_can('publish_itinerari')){wp_die('Non autorizzato.','',array('response'=>403));}
    $raw=json_decode($get('tappe',240000),true);$rows=psr_itin_stops($raw);
    if(!is_array($raw)||count($raw)>40||count($rows)!==count($raw)){psr_itin_save_error('Tappe non valide (massimo 40).');}
    $places=array();foreach($rows as $row){$place=psr_itin_place($row['luogo_id']);if(!$place||$place['lat']===null){if($publish){psr_itin_save_error('Ogni tappa deve essere un luogo pubblicato con coordinate GPS valide.');}continue;}$places[]=$place;}
    if($publish&&!psr_itin_points_match($raw,$places)){psr_itin_save_error('Le coordinate delle tappe sono cambiate durante la modifica. Ricarica il wizard e verifica il percorso.');}
    $path_raw=json_decode($get('percorso',200000),true);$path=psr_itin_path($path_raw);
    if(!is_array($path_raw)||($path_raw&&!$path)){psr_itin_save_error('Tracciato non valido (almeno 2 e massimo 3000 punti).');}
    $title=sanitize_text_field($get('titolo',640));$short=sanitize_textarea_field($get('descrizione_breve',2400));
    $category=absint($get('categoria'));$term=$category?get_term($category,'psr_itin_categoria'):null;
    if($publish&&(!$title||!$short||!$places||!$term||is_wp_error($term))){psr_itin_save_error('Per pubblicare, completa titolo, descrizione breve, categoria e almeno una tappa valida.');}
    $cover=absint($get('cover'));
    if($cover){
        // Fall back to the native check if an update has not yet copied the optional module.
        $valid_cover=function_exists('psr_image_guard_attachment') ? psr_image_guard_attachment($cover) : wp_attachment_is_image($cover);
        if(!$valid_cover||!current_user_can('read_post',$cover)){psr_itin_save_error('Copertina non valida: in questo campo sono ammesse esclusivamente immagini.');}
    }
    $mode=psr_itin_enum($get('modalita'),psr_itin_modes(),'walking');
    $ring=$get('anello')==='1'&&count($places)>1;
    if(!$publish&&!psr_itin_points_match($raw,$places)){$path=array();}
    $previous=$id?get_post_meta($id,'_psr_itin_data',true):array();
    $is_ors=$path && ((is_array($previous)&&($previous['origine_tracciato']??'')==='ors'&&($previous['modalita']??'')===$mode&&(!empty($previous['anello'])===$ring)&&($previous['firma']??'')===psr_itin_signature($places)&&psr_itin_path($previous['percorso']??array())===$path));
    $m=array('tappe'=>$rows,'percorso'=>$path,'anello'=>$ring,'origine_tracciato'=>$path?($is_ors?'ors':'manuale'):'','firma'=>psr_itin_points_match($raw,$places)?psr_itin_signature($places):'',
        'modalita'=>psr_itin_enum($get('modalita'),psr_itin_modes(),'walking'),'difficolta'=>psr_itin_enum($get('difficolta'),psr_itin_levels(),'unknown'),
        'accessibilita'=>psr_itin_enum($get('accessibilita'),psr_itin_access(),'unknown'),'distanza_metri'=>psr_itin_number($get('distanza_metri'),10000000),
        'durata_minuti'=>psr_itin_number($get('durata_minuti'),10080),'durata_proposta'=>$is_ors,'avvertenze'=>sanitize_textarea_field($get('avvertenze',12000)),
        'evidenza'=>$get('evidenza')==='1');
    $post=array('post_type'=>'itinerario','post_title'=>$title?:'Itinerario senza titolo','post_excerpt'=>$short,'post_content'=>sanitize_textarea_field($get('descrizione',32000)),
        'post_status'=>$id&&get_post_status($id)==='publish'&&$publish?'publish':'draft');
    if($id){$post['ID']=$id;}
    $saved=wp_insert_post(wp_slash($post),true);if(is_wp_error($saved)||!$saved){psr_itin_save_error('Errore durante il salvataggio WordPress.');}
    update_post_meta($saved,'_psr_itin_data',wp_slash($m));
    psr_itin_reindex($saved,$rows);
    update_post_meta($saved,'_psr_itin_app',$get('app')==='1'?'1':'0');
    if($cover){set_post_thumbnail($saved,$cover);}else{delete_post_thumbnail($saved);}
    $res=wp_set_object_terms($saved,$term&&!is_wp_error($term)?array($category):array(),'psr_itin_categoria');
    if(is_wp_error($res)){psr_itin_save_error('Errore durante il salvataggio della categoria.');}
    if($publish&&get_post_status($saved)!=='publish'){$res=wp_update_post(array('ID'=>$saved,'post_status'=>'publish'),true);if(is_wp_error($res)){psr_itin_save_error('Impossibile pubblicare.');}}
    wp_safe_redirect(add_query_arg('saved','1',psr_itin_wizard_url($saved)));exit;
});

add_action('admin_post_psr_itin_duplicate',static function(){
    $id=isset($_GET['id'])&&is_string($_GET['id'])?absint($_GET['id']):0;
    check_admin_referer('psr_itin_duplicate_'.$id);
    $p=$id?get_post($id):null;
    if(!$p||$p->post_type!=='itinerario'||$p->post_status==='trash'||!current_user_can('edit_itinerari')||!current_user_can('edit_post',$id)){
        wp_die('Non autorizzato.','',array('response'=>403));
    }
    $new=wp_insert_post(wp_slash(array('post_type'=>'itinerario','post_status'=>'draft','post_title'=>$p->post_title.' - copia','post_excerpt'=>$p->post_excerpt,'post_content'=>$p->post_content)),true);
    if(is_wp_error($new)||!$new){psr_itin_save_error('Impossibile duplicare.');}
    $m=get_post_meta($id,'_psr_itin_data',true);
    if(is_array($m)){ $m['evidenza']=false;update_post_meta($new,'_psr_itin_data',wp_slash($m));psr_itin_reindex($new,$m['tappe']??array()); }
    update_post_meta($new,'_psr_itin_app',get_post_meta($id,'_psr_itin_app',true)==='1'?'1':'0');
    $terms=wp_get_object_terms($id,'psr_itin_categoria',array('fields'=>'ids'));
    if(!is_wp_error($terms)){wp_set_object_terms($new,array_map('intval',$terms),'psr_itin_categoria');}
    $cover=get_post_thumbnail_id($id);if($cover&&current_user_can('read_post',$cover)){set_post_thumbnail($new,$cover);}
    wp_safe_redirect(psr_itin_wizard_url($new));exit;
});
