<?php
/**
 * PSR WebApp - v3.1 ticket monouso, verifica automatica su WordPress ufficiale.
 * Nessuna chiave condivisa con ASP e nessun segreto pubblicato nel tema.
 * La verifica si basa sull'origine WordPress gia' registrata nel database AppComuni.
 */
if (!defined('ABSPATH')) { exit; }
if (!defined('DCI_WEBAPP_CAP')) { define('DCI_WEBAPP_CAP', 'dci_manage_webapp_mobile'); }
if (!defined('DCI_WEBAPP_OPT')) { define('DCI_WEBAPP_OPT', 'dci_webapp_mobile_url'); }

add_action('init', static function () {
    $role = get_role('administrator');
    if ($role && !$role->has_cap(DCI_WEBAPP_CAP)) { $role->add_cap(DCI_WEBAPP_CAP); }
}, 20);
add_action('admin_menu', static function () {
    add_menu_page('Gestione WebApp mobile', 'Gestione WebApp mobile', DCI_WEBAPP_CAP,
        'dci_webapp_mobile', 'dci_webapp_mobile_page', 'dashicons-smartphone', 58);
});

/** La destinazione e' un pannello ASP HTTPS con un unico parametro Ente. */
function psr_webapp_v3_url($url) {
    $url = trim((string)$url);
    if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url)) { return false; }
    $parts = wp_parse_url($url);
    if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['fragment']) || (isset($parts['port']) && (int)$parts['port'] !== 443)
        || !preg_match('~/appcomuni/pannello_admin\.asp$~iD', (string)($parts['path'] ?? ''))
        || !isset($parts['query'])) { return false; }
    $host=(string)$parts['host'];
    if (!preg_match('/\A(?=.{4,253}\z)[a-z0-9][a-z0-9.-]*\.[a-z]{2,24}\z/iD', $host)) { return false; }
    $query = explode('&', $parts['query']);
    if (count($query) !== 1) { return false; }
    $pair = explode('=', $query[0], 2);
    if (count($pair) !== 2 || strcasecmp(rawurldecode($pair[0]), 'Ente') !== 0) { return false; }
    $ente = rawurldecode(str_replace('+', ' ', $pair[1]));
    if (!preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $ente)) { return false; }
    return array('url'=>$url, 'ente'=>$ente);
}

add_action('admin_init', static function () {
    register_setting('dci_webapp_mobile_group', DCI_WEBAPP_OPT, array(
        'type'=>'string',
        'sanitize_callback'=>static function ($url) {
            if ((int)get_current_user_id() !== 1 || !current_user_can('manage_options')) {
                return (string)get_option(DCI_WEBAPP_OPT, '');
            }
            $url=trim((string)$url);
            if ($url==='') { return ''; }
            $parsed=psr_webapp_v3_url($url);
            if (!$parsed) {
                add_settings_error(DCI_WEBAPP_OPT, 'invalid_url',
                    'URL WebApp non valido. Esempio: https://www.webapp.servizipa.cloud/appcomuni/pannello_admin.asp?Ente=codice', 'error');
                return (string)get_option(DCI_WEBAPP_OPT, '');
            }
            return esc_url_raw($parsed['url'], array('https'));
        },
        'default'=>'',
    ));
});

/**
 * Crea ticket a elevata entropia e ne salva SOLO l'hash sul WordPress dell'ente.
 * La scadenza e' controllata sul server emittente; un ticket non puo' essere riutilizzato.
 */
function psr_webapp_v3_issue_ticket($tenant) {
    for ($i=0; $i<3; $i++) {
        $ticket=bin2hex(random_bytes(32));
        $key='_psr_webapp_v3_' . hash('sha256', $ticket);
        $value=(string)(time()+90) . '|' . $tenant . '|' . (int)get_current_user_id();
        if (add_option($key, $value, '', false)) { return $ticket; }
    }
    return false;
}

/**
 * La richiesta viene dal server AppComuni verso il WordPress ufficiale nel DB Access.
 * Non accetta alcun URL del chiamante. L'eliminazione condizionata e' atomica su MySQL.
 */
function psr_webapp_v3_verify_ticket() {
    nocache_headers();
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    // Diagnostic code only: never include ticket, tenant, PIN or user identifiers.
    $deny=static function ($code='INVALID') {
        status_header(403);
        if (!headers_sent()) { header('X-PSR-Webapp-Deny: ' . $code); }
        echo 'DENIED';
        exit;
    };
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { $deny('METHOD'); }
    $ticket=isset($_POST['ticket']) && is_string($_POST['ticket']) ? wp_unslash($_POST['ticket']) : '';
    $tenant=isset($_POST['ente']) && is_string($_POST['ente']) ? wp_unslash($_POST['ente']) : '';
    if (!preg_match('/\A[a-f0-9]{64}\z/D', $ticket)
        || !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $tenant)) { $deny('FORMAT'); }
    global $wpdb;
    $option='_psr_webapp_v3_' . hash('sha256', $ticket);
    // Bypass non-authoritative object caches: claim uses DB conditional DELETE.
    $stored=$wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $option));
    if (!is_string($stored)) { $deny('NOT_FOUND'); }
    // A ticket cannot outlive or change the administrator-configured tenant.
    $current_destination=psr_webapp_v3_url((string)get_option(DCI_WEBAPP_OPT, ''));
    if (!$current_destination || !hash_equals((string)$current_destination['ente'], $tenant)) { $deny('DESTINATION'); }
    $components=explode('|', $stored);
    if (count($components)!==3 || !ctype_digit($components[0])
        || (int)$components[0] < time() || (int)$components[0] > time()+90
        || !hash_equals((string)$components[1], $tenant) || (int)$components[2]<1
        || !user_can((int)$components[2], DCI_WEBAPP_CAP)) { $deny('EXPIRED_OR_RIGHTS'); }
    $deleted=$wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s LIMIT 1",
        $option, $stored));
    if ($deleted!==1) { $deny('ALREADY_USED'); }
    wp_cache_delete($option, 'options');
    // Owner identity is derived server-side from the consumed ticket, never from URL/POST.
    // Restrict automatic PIN bypass to the site's original ID 1 administrator.
    $is_owner = ((int)$components[2] === 1) && user_can(1, 'manage_options');
    // Exact transport-level proof from the same HTTPS origin, after one-time
    // atomic claim. ASP validates the entire value, never substrings.
    $grant='PSR-WEBAPP-V3-OK:' . $tenant . ($is_owner ? ':OWNER' : ':USER');
    status_header(200);
    if (!headers_sent()) { header('X-PSR-Webapp-Grant: ' . $grant); }
    echo $grant;
    exit;
}
add_action('wp_ajax_psr_webapp_v3_verify', 'psr_webapp_v3_verify_ticket');
add_action('wp_ajax_nopriv_psr_webapp_v3_verify', 'psr_webapp_v3_verify_ticket');

/** The REST endpoint is another transport for the SAME one-time ticket claim.
 * It never accepts a browser session as evidence or skips the SQL DELETE gate.
 * A missing/invalid ticket still returns HTTP 403; no anonymous authorization.
 */
add_action('rest_api_init', static function () {
    register_rest_route('psr-webapp/v3', '/verify', array(
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => static function () { psr_webapp_v3_verify_ticket(); },
    ));
});

/**
 * Percorso pubblico alternativo per la verifica server-to-server.
 * Alcuni hosting limitano POST anonimi a wp-admin/admin-ajax.php.
 * Non e' un bypass: usa LO STESSO verificatore con DELETE atomica del ticket.
 * Non concede accesso in assenza di un ticket valido e monouso.
 */
add_action('init', static function () {
    if (!isset($_GET['psr_webapp_verify']) || !is_string($_GET['psr_webapp_verify'])
        || $_GET['psr_webapp_verify'] !== '1') { return; }
    psr_webapp_v3_verify_ticket();
}, 20);


/** Eventual tickets never consumed are removed during the normal WP-Cron schedule. */
function psr_webapp_v3_cleanup() {
    global $wpdb;
    $like=$wpdb->esc_like('_psr_webapp_v3_') . '%';
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND "
       . "CAST(SUBSTRING_INDEX(option_value, '|', 1) AS UNSIGNED) < %d LIMIT 250",
        $like, time()));
}
add_action('psr_webapp_v3_cleanup', 'psr_webapp_v3_cleanup');
add_action('admin_init', static function () {
    if (current_user_can(DCI_WEBAPP_CAP) && !wp_next_scheduled('psr_webapp_v3_cleanup')) {
        wp_schedule_event(time()+HOUR_IN_SECONDS, 'daily', 'psr_webapp_v3_cleanup');
    }
});

add_action('admin_post_dci_webapp_open', static function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Metodo non consentito.', 'Gestione WebApp', array('response'=>405));
    }
    if (!current_user_can(DCI_WEBAPP_CAP)) {
        wp_die('Non autorizzato.', 'Gestione WebApp', array('response'=>403));
    }
    check_admin_referer('dci_webapp_open_v3', 'dci_webapp_nonce');
    $url=psr_webapp_v3_url((string)get_option(DCI_WEBAPP_OPT, ''));
    if (!$url) {
        wp_die('Indirizzo WebApp non configurato o non sicuro.', 'Gestione WebApp', array('response'=>400));
    }
    $ticket=psr_webapp_v3_issue_ticket($url['ente']);
    if (!$ticket) { wp_die('Impossibile creare il ticket di accesso.', 'Gestione WebApp', array('response'=>503)); }
    $target=add_query_arg(array('v'=>'3','ticket'=>$ticket), $url['url']);
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    wp_redirect($target, 303, 'PSR WebApp');
    exit;
});

function dci_webapp_mobile_page() {
    if (!current_user_can(DCI_WEBAPP_CAP)) {
        wp_die('Non hai i permessi per accedere a questa pagina.', 'Gestione WebApp', array('response'=>403));
    }
    $url=(string)get_option(DCI_WEBAPP_OPT, '');
    $valid=psr_webapp_v3_url($url);
    $can_edit=(int)get_current_user_id()===1 && current_user_can('manage_options');
    $site_name=(string)get_bloginfo('name');
    ?>
    <div class="wrap psr-wa">
      <style>
      .psr-wa{--wa-deep:#142f4f;--wa-ink:#193551;--wa-muted:#5d7086;--wa-border:#dce6f0;--wa-blue:#285cc7;--wa-bg:#f1f6fc;color:var(--wa-ink);max-width:1160px;margin:24px 24px 40px 0;font-family:inherit;font-size:15px;line-height:1.5}
      .psr-wa *{box-sizing:border-box}
      .psr-wa .wa-hero{position:relative;overflow:hidden;border-radius:20px;padding:32px 36px;background:linear-gradient(116deg,#193858 0%,#284d76 66%,#305b87 100%);color:#fff;box-shadow:0 9px 28px rgba(28,62,103,.13)}
      .psr-wa .wa-hero:after{content:"";position:absolute;right:-45px;top:-85px;width:285px;height:285px;border:1px solid rgba(255,255,255,.14);border-radius:50%;box-shadow:0 0 0 45px rgba(255,255,255,.035),0 0 0 92px rgba(255,255,255,.025);pointer-events:none}
      .psr-wa .wa-eyebrow{display:flex;align-items:center;gap:9px;font-size:14px;font-weight:750;letter-spacing:1px;text-transform:uppercase;color:#f2f8ff}
      .psr-wa .wa-hero h1{color:#fff;font-size:31px;font-weight:760;line-height:1.25;margin:14px 0 12px;padding:0;color:#fff!important}
      .psr-wa .wa-hero p{font-size:16px;line-height:1.6;color:#f1f7ff!important;max-width:690px;margin:0}
      .psr-wa .wa-stamps{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:20px}
      .psr-wa .wa-stamp{border:1px solid rgba(255,255,255,.2);color:#e4f0fc;padding:7px 12px;border-radius:99px;background:rgba(255,255,255,.15);font-size:13px;font-weight:700;line-height:1.4}
      .psr-wa .wa-grid{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(275px,.8fr);gap:18px;margin-top:20px}
      .psr-wa .wa-card{border:1px solid var(--wa-border);border-radius:18px;background:#fff;padding:26px 28px;box-shadow:0 5px 18px rgba(26,60,92,.045);min-width:0}
      .psr-wa .wa-card-head{display:flex;gap:13px;align-items:center;margin-bottom:15px}
      .psr-wa .wa-icon{flex:0 0 44px;width:44px;height:44px;border-radius:13px;display:flex;align-items:center;justify-content:center;background:#e9f1ff;color:#285cc7}
      .psr-wa .wa-icon .dashicons{font-size:23px;width:23px;height:23px}
      .psr-wa h2{font-size:20px;font-weight:760;margin:0;line-height:1.35;color:#142f4a}
      .psr-wa .wa-card p{margin:7px 0 0;line-height:1.65;font-size:15px;color:#324d67}
      .psr-wa .wa-access-status{padding:11px 13px;border-radius:10px;display:flex;gap:9px;align-items:flex-start;color:#216148;background:#e7f6ed;border:1px solid #c5e8d4;font-weight:650;font-size:14px;line-height:1.5;margin:21px 0}
      .psr-wa .wa-access-status .dashicons{flex:0 0 19px}
      .psr-wa .wa-open{display:inline-flex;align-items:center;justify-content:center;gap:10px;min-height:48px;padding:0 24px!important;font-size:16px!important;font-weight:750!important;line-height:1.35!important;border-radius:11px!important;background:#285cc7!important;border:1px solid #285cc7!important;color:#fff!important;box-shadow:0 5px 12px rgba(40,92,199,.17);transition:transform .15s,background .15s;text-decoration:none}
      .psr-wa .wa-open:hover{background:#19418f!important;color:#fff!important;transform:translateY(-1px)}
      .psr-wa .wa-open:focus{outline:2px solid #204a9d;outline-offset:3px}
      .psr-wa .wa-open .dashicons{margin:0;font-size:19px;height:19px;width:19px}
      .psr-wa .wa-hint{font-size:14px!important;line-height:1.55!important;margin-top:13px!important;color:#33536e!important}
      .psr-wa .wa-row{display:flex;gap:10px;align-items:center;font-size:14px;line-height:1.55;padding:12px 0;border-bottom:1px solid #eaf0f5;color:#203b55}
      .psr-wa .wa-row:last-child{border-bottom:0}
      .psr-wa .wa-row .dashicons{color:#5087a8}
      .psr-wa .wa-setting{margin-top:20px}
      .psr-wa .wa-setting label{display:block;font-size:14px;font-weight:750;color:#203e5b;margin:0 0 9px}
      .psr-wa .wa-setting input[type=url]{display:block;width:100%;max-width:100%;border:1px solid #c9d6e3;border-radius:10px;padding:12px;min-height:47px;font-size:15px;color:#1c364f;background:#fff;box-shadow:none}
      .psr-wa .wa-setting input[type=url]:focus{border-color:#5285d6;box-shadow:0 0 0 3px rgba(80,133,214,.12)}
      .psr-wa .wa-setting .button{border-radius:9px;padding:6px 16px;min-height:36px;margin:14px 0 0;font-weight:650;font-size:14px}
      .psr-wa .wa-footnote{margin-top:13px!important;font-size:14px!important;line-height:1.55!important;color:#36526c!important}
      .psr-wa .wa-url-read{overflow-wrap:anywhere;background:#f2f6fa;border:1px solid #e1eaf1;border-radius:10px;padding:13px;font-size:14px;line-height:1.55;color:#2a4762;margin-top:16px}
      .psr-wa .wa-note{margin-top:18px;padding:14px 17px;background:#edf4fd;border-radius:11px;border-left:3px solid #5689ce;color:#2b4963;font-size:14px;line-height:1.6}
      .psr-wa .wa-warning{margin:17px 0 0;border:1px solid #f0d9b5;background:#fff8ed;color:#785520;border-radius:10px;padding:13px 15px;font-size:14px;line-height:1.55}
      .psr-wa .wa-meta{margin-top:16px;color:#354f68;font-size:14px;line-height:1.55;display:flex;gap:8px;align-items:center}
      @media(max-width:960px){.psr-wa .wa-grid{grid-template-columns:1fr}}
      @media(max-width:600px){.psr-wa{margin:12px 12px 25px 0}.psr-wa .wa-hero{padding:25px 22px;border-radius:14px}.psr-wa .wa-hero h1{font-size:24px}.psr-wa .wa-card{padding:22px 19px;border-radius:14px}.psr-wa .wa-open{width:100%}.psr-wa .wa-hero p{font-size:15px}.psr-wa .wa-stamp{font-size:12px}}
      /* Contrast safeguards scoped to this screen only: leave the WP admin UI untouched. */
      .psr-wa .wa-card,.psr-wa .wa-card-head,.psr-wa .wa-card-head div{color:#173651}
      .psr-wa .wa-hero .wa-eyebrow,.psr-wa .wa-hero .wa-eyebrow .dashicons{color:#f2f8ff!important}
      .psr-wa .wa-hero .wa-stamp{color:#fff!important}
      .psr-wa .wa-open,.psr-wa .wa-open .dashicons{color:#fff!important}
      .psr-wa .wa-card .wa-access-status,.psr-wa .wa-card .wa-access-status span{color:#18543a!important}
      .psr-wa .wa-card h2,.psr-wa .wa-setting label{opacity:1}
      .psr-wa .wa-row .dashicons,.psr-wa .wa-meta .dashicons{color:#315e81}
      /* Fix V3.7.2: WordPress can inject admin notices after this screen's H1,
         inside the blue hero. Override the hero's white paragraph rule ONLY
         for real WordPress admin notices; never change security behavior. */
      .psr-wa .wa-hero .notice,
      .psr-wa .wa-hero .updated,
      .psr-wa .wa-hero .error,
      .psr-wa .wa-hero .update-nag {
        position:relative;z-index:1;
        margin:16px 0 18px!important;padding:12px 16px!important;
        background:#fff8e9!important;color:#573c17!important;
        border:1px solid #ebd4a5!important;border-left:4px solid #d59b2b!important;
        border-radius:8px!important;box-shadow:none!important;
      }
      .psr-wa .wa-hero .notice p,
      .psr-wa .wa-hero .updated p,
      .psr-wa .wa-hero .error p,
      .psr-wa .wa-hero .update-nag p,
      .psr-wa .notice p {
        color:#573c17!important;opacity:1!important;
        font-size:14px!important;line-height:1.6!important;
        font-weight:500!important;margin:0!important;max-width:none!important;
      }
      .psr-wa .wa-hero .notice a,
      .psr-wa .wa-hero .updated a,
      .psr-wa .wa-hero .error a {color:#164a8c!important;text-decoration:underline}
      @media(prefers-reduced-motion:reduce){.psr-wa .wa-open{transition:none}}
      /* PSR WebApp: restyling locale, nessuna dipendenza esterna. */
      .psr-wa{max-width:1480px;--wa-blue:#1859bd}
      .psr-wa [hidden]{display:none!important}
      .psr-wa .wa-hero{isolation:isolate;padding:32px 36px;background:radial-gradient(ellipse at 86% 0%,#238bce 0%,transparent 46%),linear-gradient(115deg,#10345c,#124c88 60%,#176ab6);box-shadow:0 10px 24px rgba(22,65,112,.15)}
      .psr-wa .wa-hero:after{z-index:-1;right:-110px;top:auto;bottom:-260px;width:580px;height:370px;background:rgba(91,189,239,.22);transform:rotate(-25deg);box-shadow:none}
      .psr-wa .wa-hero-copy{position:relative;max-width:calc(100% - 180px)}
      .psr-wa .wa-hero .wa-title{font-size:clamp(26px,2.4vw,36px);font-weight:750;line-height:1.2;margin:12px 0 10px;color:#fff!important}
      .psr-wa .wa-eyebrow{font-size:12px;letter-spacing:1.1px}
      .psr-wa .wa-phone{position:absolute;right:52px;top:50%;transform:translateY(-50%) rotate(10deg);width:104px;height:174px;border:3px solid rgba(204,239,255,.82);border-radius:23px;background:linear-gradient(150deg,rgba(160,226,255,.28),rgba(4,42,99,.25));box-shadow:0 14px 35px rgba(4,31,76,.28),inset 0 0 0 4px rgba(255,255,255,.07);display:grid;grid-template-columns:repeat(2,1fr);align-content:center;gap:8px;padding:17px;pointer-events:none}
      .psr-wa .wa-phone:before{content:"";position:absolute;left:36%;top:9px;width:28%;height:4px;border-radius:6px;background:#aee3fd}
      .psr-wa .wa-phone span{height:28px;border-radius:8px;background:linear-gradient(140deg,#b2e8ff,#438fe0);box-shadow:0 3px 8px #12487c55}
      .psr-wa .wa-phone span:nth-child(2n){opacity:.7}
      .psr-wa .wa-stamp{display:inline-flex;align-items:center;gap:6px;font-size:12px}
      .psr-wa .wa-stamp .dashicons{width:16px;height:16px;font-size:16px}
      .psr-wa .wa-grid{grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:20px;margin-top:22px}
      .psr-wa .wa-card{box-shadow:0 5px 20px rgba(23,54,87,.06)}
      .psr-wa .wa-card-head{padding-bottom:16px;border-bottom:1px solid #e8eef5}
      .psr-wa .wa-icon{background:linear-gradient(145deg,#edf5ff,#dbe9fb);color:#205ca7}
      .psr-wa .wa-card h2{font-size:21px}
      .psr-wa .wa-card p{font-size:14px;color:#526b83}
      .psr-wa .wa-card-head p{margin:3px 0 0}
      .psr-wa .wa-open{background:linear-gradient(110deg,#246bd5,#174caf)!important;border-color:#1c55b5!important}
      .psr-wa .wa-connection{display:flex;align-items:flex-start;gap:10px;background:#f4f8fc;border:1px solid #e0e9f2;border-radius:12px;padding:14px;margin:16px 0}
      .psr-wa .wa-connection .dashicons{flex:0 0 20px;color:#4779b1}
      .psr-wa .wa-connection strong{display:block;color:#173b60;font-size:14px}
      .psr-wa .wa-connection small{display:block;color:#526b83;margin-top:3px;overflow-wrap:anywhere;line-height:1.55}
      .psr-wa .wa-configure,.psr-wa .wa-dialog-actions .button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:8px 18px!important;font-weight:700!important;font-size:14px!important;line-height:1.4!important;border-radius:10px!important;white-space:normal;text-align:center}
      .psr-wa .wa-configure{background:#fff!important;border:1px solid #b5cbe6!important;color:#205599!important}
      .psr-wa .wa-configure:hover{background:#edf5ff!important}
      /* Allinea i pittogrammi al centro ottico del testo, anche con lo stile admin globale. */
      .psr-wa .button.wa-open,.psr-wa .button.wa-configure,.psr-wa .wa-dialog-actions .button{display:inline-flex!important;align-items:center!important;justify-content:center;gap:8px;line-height:1.4!important}
      .psr-wa .button.wa-open > .dashicons,.psr-wa .button.wa-configure > .dashicons,.psr-wa .wa-dialog-actions .button > .dashicons{display:inline-flex!important;align-items:center;justify-content:center;align-self:center;flex:0 0 18px;width:18px!important;height:18px!important;font-size:18px!important;line-height:1!important;vertical-align:middle!important;margin:0!important;padding:0!important;position:static!important;float:none!important;transform:none!important}
      .psr-wa .button.wa-open > .dashicons:before,.psr-wa .button.wa-configure > .dashicons:before,.psr-wa .wa-dialog-actions .button > .dashicons:before{display:block;position:static!important;font-size:inherit!important;line-height:1!important;margin:0!important;padding:0!important;transform:none!important}
      .psr-wa .wa-dialog-actions .button-primary{background:#1859bd!important;border-color:#1859bd!important;color:#fff!important}
      .psr-wa .wa-dialog-actions .button-primary:hover{background:#15458f!important}
      .psr-wa button:focus-visible,.psr-wa input:focus-visible{outline:2px solid #2362be;outline-offset:3px}
      .psr-wa .wa-dialog{color:var(--wa-ink);background:#fff;border:1px solid #dce6f0;border-radius:18px;padding:20px;width:100%;max-width:100%;margin:16px 0 0;position:static}
      .psr-wa .wa-dialog:not([open]){display:none}
      .psr-wa .wa-dialog:modal{position:fixed;inset:0;margin:auto;width:590px;max-width:calc(100vw - 32px);max-height:calc(100vh - 32px);overflow:auto;padding:28px;box-shadow:0 24px 80px #102f5e40}
      .psr-wa .wa-dialog::backdrop{background:rgba(12,30,51,.55)}
      .psr-wa .wa-dialog-head{display:flex;align-items:center;gap:12px;margin-bottom:14px}
      .psr-wa .wa-dialog-head h2{font-size:21px}
      .psr-wa .wa-dialog .wa-setting{margin-top:16px}
      .psr-wa .wa-dialog-actions{display:flex;justify-content:flex-end;flex-wrap:wrap;gap:9px;margin-top:20px}
      .psr-wa .wa-dialog-actions .button{margin:0}
      .psr-wa .wa-note{display:flex;align-items:flex-start;gap:12px;background:#eaf3ff}
      .psr-wa .wa-note .dashicons{flex:0 0 20px;color:#2464b1}
      .psr-wa .notice,.psr-wa .updated,.psr-wa .error,.psr-wa .update-nag{margin:0 0 16px!important;border-radius:9px}
      @media(max-width:1050px){.psr-wa .wa-grid{grid-template-columns:1fr}}
      @media(max-width:700px){.psr-wa .wa-hero{padding:24px 20px}.psr-wa .wa-hero-copy{max-width:none}.psr-wa .wa-phone{display:none}.psr-wa .wa-dialog:modal{padding:21px}.psr-wa .wa-dialog-actions>*{flex:1}}
      </style>
      <h1 class="screen-reader-text">Gestione WebApp mobile</h1>
      <hr class="wp-header-end">
      <?php if ($can_edit) { settings_errors(DCI_WEBAPP_OPT); } ?>
      <section class="wa-hero" aria-label="Gestione WebApp comunale">
        <div class="wa-phone" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
        <div class="wa-hero-copy">
        <div class="wa-eyebrow"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span> Servizi digitali comunali</div>
        <h2 class="wa-title" aria-hidden="true">Gestione WebApp mobile</h2>
        <p>Accedi al pannello dedicato alla WebApp del Comune, in modo protetto e senza credenziali aggiuntive.</p>
        <div class="wa-stamps"><span class="wa-stamp"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>Accesso WordPress verificato</span><span class="wa-stamp"><span class="dashicons dashicons-clock" aria-hidden="true"></span>Ticket temporaneo monouso</span><span class="wa-stamp"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?php echo $can_edit ? 'Amministratore' : 'Consultazione'; ?></span></div>
        </div>
      </section>
      <div class="wa-grid">
        <section class="wa-card" aria-labelledby="wa-access-title">
          <div class="wa-card-head"><div class="wa-icon"><span class="dashicons dashicons-external" aria-hidden="true"></span></div><div><h2 id="wa-access-title">Accesso al pannello</h2><p><?php echo esc_html($site_name); ?></p></div></div>
          <p><?php echo $can_edit ? 'Puoi consultare e amministrare le impostazioni della WebApp.' : 'Puoi consultare tutte le sezioni. Le modifiche sono riservate all’amministratore principale.'; ?></p>
          <div class="wa-access-status"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span>Abilitazione WordPress presente. Nessun PIN aggiuntivo richiesto.</span></div>
          <?php if ($valid): ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" target="_blank" rel="noopener noreferrer">
              <?php wp_nonce_field('dci_webapp_open_v3','dci_webapp_nonce'); ?>
              <input type="hidden" name="action" value="dci_webapp_open">
              <button type="submit" class="button button-primary wa-open"><span class="dashicons dashicons-external" aria-hidden="true"></span>Apri pannello WebApp</button>
            </form>
            <p class="wa-hint">Il pannello si apre in una nuova scheda. Il collegamento è valido una sola volta.</p>
          <?php else: ?>
            <div class="wa-warning">Indirizzo WebApp non configurato o non valido. L’amministratore ID 1 deve impostare un indirizzo HTTPS corretto.</div>
          <?php endif; ?>
          <div class="wa-meta"><span class="dashicons dashicons-lock" aria-hidden="true"></span>Sessione WebApp separata e con durata limitata.</div>
        </section>
        <section class="wa-card" aria-labelledby="wa-right-title">
          <div class="wa-card-head"><div class="wa-icon"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span></div>
            <div><h2 id="wa-right-title"><?php echo $can_edit ? 'Configurazione collegamento' : 'Permessi di accesso'; ?></h2><p><?php echo $can_edit ? 'Riservata all’amministratore WordPress ID 1' : 'Il tuo profilo è autorizzato alla consultazione'; ?></p></div>
          </div>
          <?php if ($can_edit): ?>
            <div class="wa-connection"><span class="dashicons <?php echo $valid ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span><div><strong><?php echo $valid ? 'Collegamento configurato' : 'Collegamento da configurare'; ?></strong><small><?php echo $valid ? esc_html(wp_parse_url($valid['url'], PHP_URL_HOST)) : 'Imposta l’indirizzo HTTPS del pannello.'; ?></small></div></div>
            <button type="button" class="button wa-configure" id="psr-wa-configure" aria-haspopup="dialog" aria-controls="psr-wa-dialog" hidden><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php echo $valid ? 'Modifica collegamento' : 'Configura collegamento'; ?></button>
            <dialog class="wa-dialog" id="psr-wa-dialog" aria-labelledby="psr-wa-dialog-title" open>
              <div class="wa-dialog-head"><div class="wa-icon"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span></div><div><h2 id="psr-wa-dialog-title">Configura collegamento</h2><p>Impostazioni riservate all’amministratore principale.</p></div></div>
            <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>" class="wa-setting">
              <?php settings_fields('dci_webapp_mobile_group'); ?>
              <label for="psr_webapp_url">URL sicuro del pannello (HTTPS)</label>
              <input type="url" id="psr_webapp_url" name="<?php echo esc_attr(DCI_WEBAPP_OPT); ?>" value="<?php echo esc_attr($url); ?>" required placeholder="https://www.webapp.servizipa.cloud/appcomuni/pannello_admin.asp?Ente=codice">
              <p class="wa-footnote">Usa l’indirizzo HTTPS completo, incluso il codice Ente.</p>
              <div class="wa-dialog-actions">
                <button type="button" id="psr-wa-cancel" class="button" hidden>Annulla</button>
                <?php submit_button('Salva collegamento', 'primary', 'submit', false); ?>
              </div>
            </form>
            </dialog>
            <script>
            (function () {
                'use strict';
                var dialog = document.getElementById('psr-wa-dialog');
                var trigger = document.getElementById('psr-wa-configure');
                var cancel = document.getElementById('psr-wa-cancel');
                if (!dialog || !trigger || !cancel || typeof dialog.showModal !== 'function' || typeof dialog.close !== 'function') { return; }
                var form = dialog.querySelector('form');
                var field = document.getElementById('psr_webapp_url');
                dialog.close();
                trigger.hidden = false;
                cancel.hidden = false;
                trigger.addEventListener('click', function () {
                    if (dialog.open) { return; }
                    form.reset();
                    dialog.showModal();
                    if (field) { field.focus(); }
                });
                cancel.addEventListener('click', function () { dialog.close(); });
                dialog.addEventListener('close', function () { if (!dialog.open) { trigger.focus(); } });
            }());
            </script>
            <p class="wa-footnote">L’indirizzo è modificabile soltanto dall’utente ID 1. Non cambiare URL se l’integrazione è già funzionante.</p>
          <?php else: ?>
            <div class="wa-row"><span class="dashicons dashicons-yes" aria-hidden="true"></span>Permesso di accesso attivo</div>
            <div class="wa-row"><span class="dashicons dashicons-visibility" aria-hidden="true"></span>Consultazione delle informazioni</div>
            <div class="wa-row"><span class="dashicons dashicons-lock" aria-hidden="true"></span>Salvataggi e modifiche non consentiti</div>
            <?php if ($valid): ?><div class="wa-url-read"><?php echo esc_html($url); ?></div><?php endif; ?>
          <?php endif; ?>
        </section>
      </div>
      <p class="wa-note"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span>La verifica dell’identità avviene su WordPress. AppComuni accetta soltanto ticket temporanei, associati all’ente e utilizzabili una sola volta. Non è necessario configurare un PIN.</span></p>
    </div>
    <?php
}
