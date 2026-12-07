<?php
defined('ABSPATH') || exit;
get_header();$d=psr_itin_data(get_queried_object_id());if($d): ?>
<main class="container py-4"><div class="psr-itin">
<?php if(function_exists('psr_home_tools_section')){psr_home_tools_section('itineraries');} ?>
<p><a href="<?php echo esc_url(get_post_type_archive_link('itinerario')); ?>">← Tutti gli itinerari turistici</a></p>
<div class="pit-hero"><span><?php echo esc_html($d['categoria']['nome']??'Itinerario turistico'); ?></span><h1><?php echo esc_html($d['titolo']); ?> <?php if(function_exists('psr_home_tools_edit_post')){psr_home_tools_edit_post((int)$d['id']);} ?></h1><p><?php echo esc_html($d['descrizione_breve']); ?></p></div>
<?php if($d['immagine']): ?><img class="pit-cover" src="<?php echo esc_url($d['immagine']); ?>" alt=""><?php endif; ?>
<?php get_template_part('template-parts/itinerario/guida',null,array('itinerario'=>$d)); ?>
<section class="pit-panel"><h2>Informazioni sul percorso</h2><div class="pit-grid">
<div><strong>Durata</strong><p><?php echo (int)$d['durata_minuti']; ?> minuti<?php echo $d['durata_stimata']?' (stima)':''; ?></p></div>
<div><strong>Distanza</strong><p><?php if($d['distanza_metri']!==null){echo esc_html(number_format_i18n($d['distanza_metri']/1000,2).' km');}elseif($d['distanza_linea_aria_metri']!==null){echo esc_html(number_format_i18n($d['distanza_linea_aria_metri']/1000,2).' km (linea d’aria)');}else{echo 'Non disponibile';} ?></p></div>
<div><strong>Difficoltà</strong><p><?php echo esc_html(psr_itin_levels()[$d['difficolta']]); ?></p></div>
<div><strong>Accessibilità</strong><p><?php echo esc_html(psr_itin_access()[$d['accessibilita']]); ?></p></div>
<div><strong>Modalità</strong><p><?php echo esc_html(psr_itin_modes()[$d['modalita']]); ?></p></div><?php if(!empty($d['anello'])): ?><div><strong>Tipo percorso</strong><p>Ad anello, ritorno al punto di partenza</p></div><?php endif; ?></div>
<?php if($d['descrizione']): ?><p><?php echo nl2br(esc_html($d['descrizione'])); ?></p><?php endif; ?>
<?php if($d['avvertenze']): ?><p><strong>Avvertenze:</strong> <?php echo nl2br(esc_html($d['avvertenze'])); ?></p><?php endif; ?>
<?php if($d['percorso_da_verificare']): ?><p class="pit-warning">Il percorso è in fase di verifica. Controlla le informazioni delle singole tappe.</p><?php endif; ?></section>
<section class="pit-panel"><h2>Mappa del percorso</h2><div class="pit-map" role="region" aria-label="Mappa delle tappe" data-pit-map="<?php echo esc_attr(wp_json_encode(array('tappe'=>$d['tappe'],'tracciato'=>$d['tracciato'],'anello'=>$d['anello']))); ?>"></div><p><?php echo $d['tracciato']?($d['origine_tracciato']==='ors'?'Tracciato proposto da OpenRouteService, controlla le condizioni prima di partire.':'Tracciato inserito dal Comune. Verifica le condizioni del percorso prima di partire.'):'I collegamenti tratteggiati indicano soltanto l’ordine delle tappe, non un percorso stradale.'; ?></p></section>
<section class="pit-panel"><h2>Le tappe</h2><?php foreach($d['tappe'] as $s): ?>
<article class="pit-public-stop"><span class="pit-number"><?php echo (int)$s['ordine']; ?></span><?php if($s['immagine']): ?><img src="<?php echo esc_url($s['immagine']); ?>" alt="" loading="lazy"><?php endif; ?>
<div><h3><a href="<?php echo esc_url($s['url']); ?>"><?php echo esc_html($s['titolo']); ?></a></h3><p><?php echo esc_html($s['indirizzo']); ?> · <?php echo (int)$s['visita_minuti']; ?> min di visita</p><p><?php echo esc_html($s['descrizione']); ?></p><?php if($s['nota']): ?><p><?php echo esc_html($s['nota']); ?></p><?php endif; ?><a href="<?php echo esc_url(add_query_arg(array('api'=>1,'destination'=>$s['lat'].','.$s['lng']), 'https://www.google.com/maps/dir/')); ?>">Indicazioni per questa tappa</a></div></article>
<?php endforeach; ?></section>
<section class="pit-panel"><h2>Condividi la guida turistica</h2><p>Inquadra il QR per aprire la visita guidata sul tuo smartphone.</p><div data-pit-qr="<?php echo esc_attr($d['qr_url']); ?>"></div><p><a href="<?php echo esc_url($d['qr_url']); ?>">Link permanente dell'itinerario</a></p></section>
</div></main><?php endif;get_footer();
