<?php
defined('ABSPATH') || exit;
get_header(); ?>
<main class="container py-4" id="main-container"><div class="psr-itin pit-archive">
<div class="pit-hero"><span>Vivere il Comune</span><h1>Itinerari turistici</h1><p>Scopri il territorio, la sua storia e le sue bellezze. Consulta tutte le tappe prima di iniziare la visita.</p></div>
<?php if(function_exists('psr_home_tools_section')){psr_home_tools_section('itineraries');} ?>
<nav class="pit-category-links" aria-label="Categorie itinerari">
<?php $current=isset($_GET['categoria'])&&is_string($_GET['categoria'])?sanitize_key($_GET['categoria']):'';$base=get_post_type_archive_link('itinerario');?>
<a href="<?php echo esc_url($base); ?>" <?php if(!$current){echo 'aria-current="true"';} ?>>Tutti</a>
<?php $terms=get_terms(array('taxonomy'=>'psr_itin_categoria','hide_empty'=>true));if(!is_wp_error($terms)):foreach($terms as $term): ?>
<a href="<?php echo esc_url(add_query_arg('categoria',$term->slug,$base)); ?>" <?php if($current===$term->slug){echo 'aria-current="true"';} ?>><?php echo esc_html($term->name); ?></a>
<?php endforeach;endif; ?></nav>
<div class="pit-cards pit-catalog"><?php $shown=0;while(have_posts()):the_post();$d=psr_itin_data(get_the_ID(),false);if(!$d){continue;}$shown++;
get_template_part('template-parts/itinerario/card',null,array('itinerario'=>$d,'heading'=>'h2'));
endwhile; ?></div><?php if(!$shown): ?><p>Non ci sono itinerari disponibili in questa pagina.</p><?php endif;the_posts_pagination(array('prev_text'=>'Precedente','next_text'=>'Successiva','add_args'=>$current?array('categoria'=>$current):array())); ?>
</div></main><?php get_footer();
