<?php
/* Template Name: prenota-appuntamento
 *
 * Prenota appuntamento template file
 *
 * @package Design_Comuni_Italia
 */
global $post;




// Se esiste un link indirizza subito sulla loro pagina
$prenota_appuntamento = dci_get_option("prenota_appuntamento");

// Controlla se l'URL è presente
if (!empty($prenota_appuntamento)) {
    // Esegui il reindirizzamento immediato
    header("Location: $prenota_appuntamento");
    exit(); // Ferma l'esecuzione del codice per evitare output successivo
}



function dci_enqueue_dci_booking_script()  {
    $psr_civic_css = get_template_directory() . '/assets/css/psr-civic-forms.css';
    if (is_readable($psr_civic_css)) {
        wp_enqueue_style('psr-civic-forms', get_template_directory_uri() . '/assets/css/psr-civic-forms.css', array('dci-wp-style'), filemtime($psr_civic_css));
    }
    $booking_script_path = get_template_directory() . '/assets/js/booking.js';
    $booking_script_version = file_exists($booking_script_path) ? filemtime($booking_script_path) : null;
    wp_enqueue_script( 'dci-booking', get_template_directory_uri() . '/assets/js/booking.js', array(), $booking_script_version, true);
    wp_localize_script('dci-booking', 'psrBookingRoutes', array(
        'sedi'=>rest_url('wp/v2/sedi/ufficio/'),
        'servizi'=>rest_url('wp/v2/servizi/ufficio/'),
        'appuntamenti'=>rest_url('wp/v2/appuntamenti/ufficio/'),
    ));
    wp_localize_script('dci-booking', "url", [get_template_directory_uri() . '/assets/json/calendar.json']);
    wp_localize_script('dci-booking', "urlConfirm", [admin_url( 'admin-ajax.php' )]);
    if (function_exists('psr_booking_tracking_enabled') && psr_booking_tracking_enabled()) {
        $dir=get_template_directory();
        wp_enqueue_style('psr-case-tracking',get_template_directory_uri().'/assets/css/psr-case-tracking.css',array(),filemtime($dir.'/assets/css/psr-case-tracking.css'));
        wp_enqueue_script('psr-case-tracking',get_template_directory_uri().'/assets/js/psr-case-tracking.js',array('dci-booking'),filemtime($dir.'/assets/js/psr-case-tracking.js'),true);
        wp_localize_script('psr-case-tracking','psrCaseConfig',array('enabled'=>true,'caseType'=>'appuntamento','requireOtp'=>true,'gps'=>false,'gpsTypes'=>array(),'ajaxUrl'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('dci_segnalazione_disservizio')));
    }
}
add_action( 'wp_enqueue_scripts', 'dci_enqueue_dci_booking_script' );

get_header();

?>
	<main class="psr-civic-service psr-civic-booking">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
            <div class="container" id="main-container">
                <div class="row justify-content-center">
                    <div class="col-12 col-lg-10">
                        <?php get_template_part("template-parts/common/breadcrumb"); ?>
                    </div>
                </div>
            </div>
   <?php if (function_exists('psr_booking_tracking_enabled') && psr_booking_tracking_enabled()) : ?>
   <div class="container booking-tracking-container">
       <div class="row justify-content-center">
           <div class="col-12 col-lg-10">
               <section class="psr-case-panel" aria-labelledby="psr-case-area-title">
                   <div class="psr-case-panel-header">
                       <div>
                           <h2 id="psr-case-area-title">I miei appuntamenti</h2>
                           <p>Consulta lo stato delle richieste già inviate al Comune.</p>
                       </div>
                       <button type="button" class="btn btn-outline-primary psr-case-button" id="psr-case-area-toggle" aria-controls="psr-case-area-body" aria-expanded="false">Consulta appuntamenti</button>
                   </div>
                   <div id="psr-case-area-body" class="mt-3" hidden>
                       <div class="form-group cmp-input">
                           <label class="cmp-input__label" for="psr-case-area-email">E-mail utilizzata per le prenotazioni</label>
                           <input class="form-control" type="email" autocomplete="email" id="psr-case-area-email" maxlength="254" required>
                       </div>
                       <div id="psr-case-area-auth" class="psr-case-auth"></div>
                       <button type="button" id="psr-case-logout" class="btn btn-outline-primary psr-case-button mb-3" hidden>Esci dall’area riservata</button>
                       <p class="small mb-2" role="status" id="psr-case-area-status" aria-live="polite"></p>
                       <div id="psr-case-list" aria-live="polite"></div>
                   </div>
               </section>
           </div>
       </div>
   </div>
   <?php endif; ?>
            <div id="form-steps">
                <div class="container booking-desktop-heading">
                    <div class="row justify-content-center">
                        <div class="col-12 col-lg-10">
                            <div class="cmp-hero">
                                <div class="booking-eyebrow"><svg class="icon" aria-hidden="true"><use href="#it-calendar"></use></svg> Servizi comunali online</div>
                                <section class="it-hero-wrapper bg-white align-items-start">
                                    <div class="it-hero-text-wrapper pt-0 ps-0 pb-0">
                                        <h1 class="text-black hero-title" data-element="page-name">
                                            Prenotazione appuntamento
                                        </h1>
                                    </div>
                                </section>
                                <p class="booking-hero-description text-paragraph mb-0">
                                    Prenota un appuntamento con un ufficio comunale scegliendo sede, data e orario disponibili.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                <?php get_template_part("template-parts/prenotazione/tabs"); ?>
                <div class="container">
                    <div class="row justify-content-center"><div class="col-12 col-lg-10">
                    <div class="row booking-form-layout">
                        <?php get_template_part("template-parts/prenotazione/index"); ?>
                        <div class="col-12 col-lg-8 offset-lg-1 section-wrapper">
                            <div class="steppers-content" aria-live="polite">
                                <?php get_template_part("template-parts/prenotazione/content"); ?>
                                <p id="booking-submit-error" class="alert alert-danger" role="alert" hidden></p>
                                <?php get_template_part("template-parts/prenotazione/buttons-bar"); ?>
                            </div>
                        </div>
                    </div>
                    </div></div>
                </div>
            </div>
            <div id="final-step" class="d-none">
                <?php get_template_part("template-parts/prenotazione/final-step"); ?>
			    <?php get_template_part("template-parts/common/valuta-servizio"); ?>
            </div>


			<?php get_template_part("template-parts/common/assistenza-contatti"); ?>

		<?php
			endwhile; // End of the loop.
		?>
	</main>

<?php
get_footer();
