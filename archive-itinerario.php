<?php
defined('ABSPATH') || exit;
get_header(); ?>
<main class="container py-4"><div class="psr-itin">
<div class="pit-hero"><span>Vivere il Comune</span><h1>Itinerari turistici</h1><p>Scopri il territorio, la sua storia e le sue bellezze.</p></div>
<nav class="pit-category-links" aria-label="Categorie itinerari">
<?php $current=isset($_GET['categoria'])&&is_string($_GET['categoria'])?sanitize_key($_GET['categoria']):'';$base=get_post_type_archive_link('itinerario');?>
<a href="<?php echo esc_url($base); ?>" <?php if(!$current){echo 'aria-current="true"';} ?>>Tutti</a>
<?php $terms=get_terms(array('taxonomy'=>'psr_itin_categoria','hide_empty'=>true));if(!is_wp_error($terms)):foreach($terms as $term): ?>
<a href="<?php echo esc_url(add_query_arg('categoria',$term->slug,$base)); ?>" <?php if($current===$term->slug){echo 'aria-current="true"';} ?>><?php echo esc_html($term->name); ?></a>
<?php endforeach;endif; ?></nav>
<div class="pit-cards"><?php $shown=0;while(have_posts()):the_post();$d=psr_itin_data(get_the_ID(),false);if(!$d){continue;}$shown++; ?>
<article class="pit-card"><?php if($d['immagine']): ?><img src="<?php echo esc_url($d['immagine']); ?>" alt="" loading="lazy"><?php else: ?><div class="pit-placeholder" aria-hidden="true">⌖</div><?php endif; ?>
<div class="pit-card-body"><?php if($d['in_evidenza']): ?><p class="pit-featured">In evidenza</p><?php endif; ?><small><?php echo esc_html($d['categoria']['nome']??'Itinerario'); ?></small><h2><a href="<?php echo esc_url($d['url']); ?>"><?php echo esc_html($d['titolo']); ?></a></h2>
<p><?php echo esc_html($d['descrizione_breve']); ?></p><div class="pit-summary"><?php echo (int)$d['numero_tappe']; ?> tappe · <?php echo (int)$d['durata_minuti']; ?> min<?php echo $d['durata_stimata']?' (stima)':''; ?></div>
<a class="pit-button" href="<?php echo esc_url($d['url']); ?>">Scopri l'itinerario</a> <a class="pit-guide-link" href="<?php echo esc_url($d['guida_url']); ?>">Inizia visita →</a></div></article>
<?php endwhile; ?></div><?php if(!$shown): ?><p>Non ci sono itinerari disponibili in questa pagina.</p><?php endif;the_posts_pagination(array('prev_text'=>'Precedente','next_text'=>'Successiva')); ?>
</div></main><?php get_footer();
