<?php
defined('ABSPATH') || exit;
$d=$args['itinerario']??null;
if (!is_array($d) || empty($d['url'])) { return; }
$heading=($args['heading']??'')==='h3'?'h3':'h2';
$modes=psr_itin_modes(); $levels=psr_itin_levels(); $access=psr_itin_access();
$distance=$d['distanza_metri']??$d['distanza_linea_aria_metri']??null;
$distance_label=$distance===null?'':($distance<1000?number_format_i18n($distance,0).' m':number_format_i18n($distance/1000,1).' km');
if ($distance_label!=='' && $d['distanza_metri']===null) { $distance_label.=' (linea d’aria)'; }
?>
<article class="pit-card pit-tour-card">
    <div class="pit-tour-image">
        <?php if(!empty($d['immagine'])): ?>
        <img src="<?php echo esc_url($d['immagine']); ?>" alt="" loading="lazy" decoding="async">
        <?php else: ?>
        <div class="pit-placeholder" aria-hidden="true"><svg viewBox="0 0 64 64" width="64" height="64" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M32 8v48M12 14h34l8 7-8 7H12zM52 34H18l-8 7 8 7h34zM23 56h18"/></svg></div>
        <?php endif; ?>
        <?php if(!empty($d['in_evidenza'])): ?><span class="pit-tour-feature">In evidenza</span><?php endif; ?>
    </div>
    <div class="pit-card-body">
        <span class="pit-kicker"><?php echo esc_html($d['categoria']['nome']??'Itinerario'); ?></span>
        <div class="pit-tour-title-row">
            <<?php echo $heading; ?> class="pit-tour-title"><a href="<?php echo esc_url($d['url']); ?>"><?php echo esc_html($d['titolo']); ?></a></<?php echo $heading; ?>>
            <?php if(function_exists('psr_home_tools_edit_post')){psr_home_tools_edit_post((int)$d['id']);} ?>
        </div>
        <?php if(!empty($d['descrizione_breve'])): ?><p class="pit-tour-description"><?php echo esc_html(wp_trim_words($d['descrizione_breve'],28,'…')); ?></p><?php endif; ?>
        <ul class="pit-tour-metrics" aria-label="Caratteristiche del percorso">
            <li><?php echo (int)$d['numero_tappe']; ?> tappe</li>
            <li><?php echo (int)$d['durata_minuti']; ?> min<?php echo $d['durata_stimata']?' (stima)':''; ?></li>
            <?php if($distance_label!==''): ?><li><?php echo esc_html($distance_label); ?></li><?php endif; ?>
            <li><?php echo esc_html($modes[$d['modalita']]??''); ?></li>
            <li><?php echo esc_html($levels[$d['difficolta']]??''); ?></li>
            <li><?php echo esc_html($access[$d['accessibilita']]??''); ?></li>
            <?php if($d['anello']): ?><li>Ad anello</li><?php endif; ?>
        </ul>
        <?php if($d['percorso_da_verificare']): ?><p class="pit-tour-warning">Percorso da verificare</p><?php endif; ?>
        <a class="pit-tour-action" href="<?php echo esc_url($d['url']); ?>" aria-label="<?php echo esc_attr('Esplora itinerario: '.$d['titolo']); ?>">Esplora itinerario <span aria-hidden="true">→</span></a>
    </div>
</article>
