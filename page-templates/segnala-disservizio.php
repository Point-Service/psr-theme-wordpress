<?php
   /* Template Name: segnala-disservizio
    *
    * Segnala disservizio template file
    *
    * @package Design_Comuni_Italia
    *
    */
  global $post;

function dci_enqueue_segnalazione_disservizio_script()  {
    $psr_civic_css = get_template_directory() . '/assets/css/psr-civic-forms.css';
    if (is_readable($psr_civic_css)) {
        wp_enqueue_style('psr-civic-forms', get_template_directory_uri() . '/assets/css/psr-civic-forms.css', array('dci-wp-style'), filemtime($psr_civic_css));
    }
    $camera_script = get_template_directory() . '/assets/js/psr-camera.js';
    $camera_deps = array();
    if (is_readable($camera_script)) {
        wp_enqueue_script('psr-camera', get_template_directory_uri() . '/assets/js/psr-camera.js', array(), filemtime($camera_script), true);
        $camera_deps[] = 'psr-camera';
    }
    $script_path = get_template_directory() . '/assets/js/segnalazione.js';
    wp_enqueue_script(
        'dci-segnalazione',
        get_template_directory_uri() . '/assets/js/segnalazione.js',
        $camera_deps,
        file_exists($script_path) ? filemtime($script_path) : null,
        true
    );
    wp_localize_script('dci-segnalazione', 'dciSegnalazione', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('dci_segnalazione_disservizio'),
    ));
    if (function_exists('psr_case_options') && psr_case_options()['enabled']) {
        $case_options = psr_case_options();
        $case_script = get_template_directory() . '/assets/js/psr-case-tracking.js';
        $case_style = get_template_directory() . '/assets/css/psr-case-tracking.css';
        wp_enqueue_style('psr-case-tracking', get_template_directory_uri() . '/assets/css/psr-case-tracking.css', array(), filemtime($case_style));
        wp_enqueue_script('psr-case-tracking', get_template_directory_uri() . '/assets/js/psr-case-tracking.js', array('dci-segnalazione'), filemtime($case_script), true);
        wp_localize_script('psr-case-tracking', 'psrCaseConfig', array(
            'enabled' => true,
            'requireOtp' => $case_options['require_otp'],
            'gps' => $case_options['gps'],
            'gpsTypes' => psr_case_gps_types(),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('dci_segnalazione_disservizio'),
        ));
    }
}
add_action( 'wp_enqueue_scripts', 'dci_enqueue_segnalazione_disservizio_script' );
   
    get_header();
   
   ?>
<main class="psr-civic-service psr-civic-report">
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
   <?php if (function_exists('psr_case_options') && psr_case_options()['enabled']) : ?>
   <div class="container">
       <div class="row justify-content-center">
           <div class="col-12 col-lg-10">
               <section class="psr-case-panel" aria-labelledby="psr-case-area-title">
                   <div class="psr-case-panel-header">
                       <div>
                           <h2 id="psr-case-area-title">Le mie segnalazioni</h2>
                           <p>Consulta lo stato delle richieste già inviate al Comune.</p>
                       </div>
                       <button type="button" class="btn btn-outline-primary psr-case-button" id="psr-case-area-toggle" aria-controls="psr-case-area-body" aria-expanded="false">Consulta segnalazioni</button>
                   </div>
                   <div id="psr-case-area-body" class="mt-3" hidden>
                       <div class="form-group cmp-input">
                           <label class="cmp-input__label" for="psr-case-area-email">E-mail utilizzata per le segnalazioni</label>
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
      <div class="container">
                    <div class="row justify-content-center">
                        <div class="col-12 col-lg-10">
                            <div class="cmp-hero">
                                <section class="it-hero-wrapper bg-white align-items-start">
                                    <div class="it-hero-text-wrapper pt-0 ps-0 pb-3 pb-lg-4">
                                        <h1 class="text-black hero-title" data-element="page-name">
                                            Segnala disservizio
                                        </h1>
                                        <p class="hero-text text-paragraph mb-0">
                                            Comunica al Comune un problema riscontrato sul territorio o nell’utilizzo dei servizi,
                                            indicando il luogo e le informazioni utili per consentirne la verifica.
                                        </p>
                                    </div>
                                </section>
                            </div>
                        </div>
                    </div>
                </div>
              <?php get_template_part("template-parts/segnalazione/tabs"); ?>
              <div class="container">
                    <div class="row report-form-layout">
                        <?php get_template_part("template-parts/segnalazione/index"); ?>
                        <div class="col-12 col-lg-8 offset-lg-1 section-wrapper">
                            <div class="steppers-content" aria-live="polite">
                                <?php get_template_part("template-parts/segnalazione/content"); ?>
                                <?php get_template_part("template-parts/segnalazione/buttons-bar"); ?>
                            </div>
                        </div>
                    </div>
                </div>
   </div>
   <section id="report-success" class="container d-none" aria-live="polite" tabindex="-1">
      <div class="row justify-content-center">
         <div class="col-12 col-lg-10">
            <div class="report-success-heading">
               <p class="text-uppercase title-xsmall-semi-bold t-primary mb-2">Segnala disservizio</p>
               <h1 class="title-xxlarge mb-2">Esito della segnalazione</h1>
               <p class="text-paragraph mb-4">
                  La procedura di segnalazione del disservizio è stata completata.
               </p>
            </div>
            <div class="alert alert-success cmp-disclaimer rounded p-4" role="status">
               <h2 class="title-large mb-2">Segnalazione inviata correttamente</h2>
               <p class="mb-2">
                  Grazie. La segnalazione è stata acquisita con il codice
                  <strong id="report-ticket-code"></strong>.
               </p>
               <p class="mb-0">Il Comune potrà contattarti ai recapiti indicati se serviranno ulteriori informazioni.</p>
               <p id="psr-case-receipt-status" class="mt-3 mb-0" hidden></p>
            </div>
         </div>
      </div>
   </section>
   <?php get_template_part("template-parts/common/valuta-servizio"); ?>
   <?php
      $visualizza_contatto = dci_get_option('visualizzaContatto', 'footer');
      if ($visualizza_contatto == 'visible') {
         get_template_part("template-parts/common/assistenza-contatti");
      }
   ?>
   <?php
      endwhile; // End of the loop.
      ?>
</main>
<?php
get_footer();
