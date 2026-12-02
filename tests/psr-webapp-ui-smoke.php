<?php
if (PHP_SAPI !== 'cli') { exit(1); }
define('ABSPATH', __DIR__);
function add_action($name,$callback,$priority=10){ $GLOBALS['hooks'][$name][]=$callback; }
function current_user_can($cap){ return in_array($cap,$GLOBALS['caps'],true); }
function get_current_user_id(){ return $GLOBALS['uid']; }
function get_option($key,$default=''){ return $GLOBALS['url']??$default; }
function get_bloginfo($key){ return 'Comune & Test'; }
function wp_parse_url($url,$part=-1){ return parse_url($url,$part); }
function esc_html($s){ return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8'); }
function esc_attr($s){ return esc_html($s); }
function esc_url($s){ return esc_html($s); }
function esc_url_raw($s,$protocols=[]){ return $s; }
function admin_url($s){ return 'https://example.test/wp-admin/'.$s; }
function settings_fields($group){ echo '<input name="option_page" value="'.esc_attr($group).'"><input name="_wpnonce" value="settings">'; }
function settings_errors($key){}
function wp_nonce_field($action,$name){ echo '<input name="'.esc_attr($name).'" value="nonce">'; }
function submit_button($label,$type,$name,$wrap){ echo '<button type="submit">'.esc_html($label).'</button>'; }
function register_setting($group,$option,$args){ $GLOBALS['sanitize']=$args['sanitize_callback']; }
function add_settings_error(...$args){ $GLOBALS['error']=true; }
function wp_die(...$args){ throw new RuntimeException('denied'); }
function check($ok,$msg){ if(!$ok){ throw new RuntimeException($msg); } echo "OK: $msg\n"; }
require dirname(__DIR__).'/inc/admin/tipologie/webapp_accesso.php';
$GLOBALS['url']='https://webapp.example.test/appcomuni/pannello_admin.asp?Ente=demo';
$GLOBALS['uid']=1;$GLOBALS['caps']=[DCI_WEBAPP_CAP,'manage_options'];
$GLOBALS['hooks']['admin_init'][0]();
function render(){ ob_start();try{ dci_webapp_mobile_page(); return ob_get_contents(); }finally{ob_end_clean();} }
$owner=render();
check(strpos($owner,'<dialog')!==false && strpos($owner,'id="psr-wa-configure"')!==false && strpos($owner,'name="'.DCI_WEBAPP_OPT.'"')!==false,'Owner receives modal and original settings input');
check(strpos($owner,'name="_wpnonce"')!==false && strpos($owner,'name="dci_webapp_nonce"')!==false && strpos($owner,'name="action" value="dci_webapp_open"')!==false,'Both settings and open forms retain nonce and action');
check(strpos($owner,'<dialog class="wa-dialog" id="psr-wa-dialog" aria-labelledby="psr-wa-dialog-title" open>')!==false,'No-JavaScript fallback stays available');
$new='https://webapp.example.test/appcomuni/pannello_admin.asp?Ente=other';
check(($GLOBALS['sanitize'])($new)===$new,'Owner can save valid HTTPS destination');
check(($GLOBALS['sanitize'])('http://webapp.example.test/appcomuni/pannello_admin.asp?Ente=other')===$GLOBALS['url'],'Invalid URL retains old destination');
$GLOBALS['uid']=2;
$other=render();
check(strpos($other,'<dialog')===false && strpos($other,'name="'.DCI_WEBAPP_OPT.'"')===false && strpos($other,'name="dci_webapp_nonce"')!==false,'Other administrator may open but cannot edit');
check(($GLOBALS['sanitize'])($new)===$GLOBALS['url'],'Other administrator cannot save forged setting');
$GLOBALS['uid']=1;$GLOBALS['caps']=[DCI_WEBAPP_CAP];
check(strpos(render(),'<dialog')===false && ($GLOBALS['sanitize'])($new)===$GLOBALS['url'],'Owner without manage_options cannot edit');
$GLOBALS['caps']=[];
try { render(); check(false,'Unauthorized denied'); } catch(RuntimeException $e){ check($e->getMessage()==='denied','Unauthorized denied'); }
$GLOBALS['caps']=[DCI_WEBAPP_CAP,'manage_options'];$GLOBALS['url']='';
$missing=render();
check(strpos($missing,'<dialog')!==false && strpos($missing,'name="dci_webapp_nonce"')===false,'Missing URL allows configuration but not access');
if (isset($argv[1])) { file_put_contents($argv[1],$owner); }
