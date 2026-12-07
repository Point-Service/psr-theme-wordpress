<?php
defined('ABSPATH') || exit;
$items=psr_itin_home_items();
if (!$items) { return; }
$archive=get_post_type_archive_link('itinerario');
if (!$archive) { return; }
?>
<section id="itinerari-home" class="pit-home-section" aria-labelledby="pit-home-heading">
    <div class="container psr-itin pit-home">
        <div class="pit-section-head">
            <div>
                <span class="pit-kicker">Vivere il Comune</span>
                <h2 id="pit-home-heading">Itinerari turistici</h2>
                <p>Scopri il territorio, una tappa alla volta. Esplora i percorsi, le storie e i luoghi da visitare.</p>
            </div>
            <a class="pit-button pit-all" href="<?php echo esc_url($archive); ?>">Tutti gli itinerari <span aria-hidden="true">→</span></a>
        </div>
        <div class="pit-cards pit-catalog">
            <?php foreach($items as $item){ get_template_part('template-parts/itinerario/card',null,array('itinerario'=>$item,'heading'=>'h3')); } ?>
        </div>
    </div>
</section>
