<?php
defined('ABSPATH') || exit;
$itin=$args['itinerario']??null;
if(!is_array($itin)||empty($itin['tappe'])){return;}
$payload=array('id'=>(int)$itin['id'],'url'=>$itin['url'],'lingua'=>$itin['lingua'],'modalita'=>$itin['modalita'],
    'anello'=>!empty($itin['anello']),'tracciato'=>$itin['tracciato'],'tappe'=>$itin['tappe']);
?>
<section id="guida" class="pit-panel pit-guide" aria-labelledby="pit-guide-heading" data-pit-guide="<?php echo esc_attr(wp_json_encode($payload)); ?>">
    <div class="pit-guide-intro">
        <span class="pit-guide-kicker">Esplora il territorio</span>
        <h2 id="pit-guide-heading">La tua guida turistica</h2>
        <p>Segui le tappe nell'ordine consigliato, scopri la storia dei luoghi e raggiungi la prossima destinazione. Non serve installare un'app.</p>
        <button type="button" class="pit-button pit-guide-start" data-guide-start hidden>Inizia itinerario</button>
        <noscript><p>Per la visita interattiva attiva JavaScript. Puoi comunque consultare le tappe e le indicazioni nella pagina.</p></noscript>
    </div>
    <div data-guide-body hidden>
        <div class="pit-guide-progress-head"><strong data-guide-counter aria-live="polite"></strong><span data-guide-count></span></div>
        <progress data-guide-progress max="1" value="0" aria-label="Avanzamento itinerario"></progress>
        <div data-guide-active>
            <div class="pit-guide-photo" data-guide-photo hidden><img alt="" data-guide-image></div>
            <div class="pit-guide-current">
                <span class="pit-guide-kicker" data-guide-step-label></span>
                <h3 data-guide-title tabindex="-1"></h3>
                <p data-guide-address></p><p data-guide-time></p>
                <div class="pit-guide-location">
                    <p data-guide-distance role="status">Attiva il GPS per conoscere la distanza dalla tappa.</p>
                    <button type="button" class="pit-outline" data-guide-gps aria-pressed="false">Attiva posizione GPS</button>
                    <p class="pit-guide-small">Facoltativo. La posizione viene elaborata nel browser, non inviata a WordPress né salvata. La distanza è in linea d'aria, non lungo le strade.</p>
                </div>
                <a class="pit-button pit-guide-nav" data-guide-nav target="_blank" rel="noopener noreferrer">Indicazioni su Google Maps ↗</a>
                <div class="pit-guide-map pit-map" data-guide-map role="region" aria-label="Mappa della visita" hidden></div>
                <p class="pit-guide-small" data-guide-map-note hidden>La mappa usa OpenStreetMap; il tracciato è indicativo e non sostituisce le indicazioni del navigatore.</p>
                <div class="pit-guide-story">
                    <h4>Scopri questo luogo</h4>
                    <p data-guide-description></p>
                    <p data-guide-note hidden></p>
                    <details data-guide-details hidden><summary>Approfondisci la storia del luogo</summary><p data-guide-long></p></details>
                    <p data-guide-hours hidden></p><p data-guide-access hidden></p>
                    <div class="pit-guide-audio"><button type="button" class="pit-outline" data-guide-audio hidden>Ascolta la guida</button><button type="button" class="pit-outline" data-guide-audio-stop hidden>Interrompi audio</button></div>
                    <p data-guide-audio-status role="status" class="pit-guide-small"></p>
                    <a data-guide-place>Apri la scheda completa del luogo →</a>
                </div>
                <div class="pit-guide-actions">
                    <button type="button" class="pit-outline" data-guide-prev>← Tappa precedente</button>
                    <button type="button" class="pit-button" data-guide-next>Ho visitato la tappa →</button>
                </div>
                <p class="pit-guide-small">Conferma la visita quando hai finito. Il GPS non cambia tappa automaticamente. Fermati in un luogo sicuro prima di usare il telefono.</p>
            </div>
        </div>
        <div class="pit-guide-finish" data-guide-finish hidden>
            <span aria-hidden="true">✓</span><h3 tabindex="-1" data-guide-done>Itinerario completato!</h3><p>Hai raggiunto la fine del percorso. Puoi rivedere le tappe o ricominciare la visita.</p>
            <button type="button" class="pit-outline" data-guide-review>Rivedi ultima tappa</button>
        </div>
        <details class="pit-guide-list"><summary>Tutte le tappe della visita</summary><ol data-guide-list></ol></details>
        <div class="pit-guide-footer"><button type="button" class="pit-outline" data-guide-pause>Metti in pausa</button><button type="button" class="pit-outline" data-guide-reset>Ricomincia</button></div>
        <p class="pit-guide-small">L'avanzamento viene ricordato su questo dispositivo se il browser consente la memoria locale. Non serve alcuna registrazione.</p>
    </div>
</section>
