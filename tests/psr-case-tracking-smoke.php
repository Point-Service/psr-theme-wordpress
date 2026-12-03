<?php
/** WP-CLI, solo DB di CI isolato. Non lanciare in produzione. */
if (!defined('WP_CLI') || !WP_CLI || !defined('ABSPATH')) { exit(1); }
function psr_case_test($condition,$message) {
    if (!$condition) { throw new RuntimeException('FAIL: '.$message); }
    echo 'PASS: '.$message.PHP_EOL;
}
psr_case_test(function_exists('psr_case_options') && function_exists('psr_case_admin_allowed'),'module loaded');
delete_option('_psr_case_tracking_v1');
$o=psr_case_options();
psr_case_test($o===array('enabled'=>true,'require_otp'=>true,'receipt'=>true,'updates'=>true,'gps'=>true),'all defaults active');
update_option('_psr_case_tracking_v1',array('enabled'=>false),false);
psr_case_test(!psr_case_options()['enabled'],'legacy emergency switch');
delete_option('_psr_case_tracking_v1');
psr_case_test(psr_case_email('Giulia@EXAMPLE.test')==='Giulia@example.test','canonical email');
psr_case_test(psr_case_email('bad email@example.test')==='' && psr_case_email(array())==='','reject malformed email');
$params=array('psr_gps_consent'=>'1','psr_gps_lat'=>'37.123456','psr_gps_lng'=>'15.123456','psr_gps_accuracy'=>'15');
psr_case_test(psr_case_coordinates($params,'Buche o dissesto stradale')['accuracy']===15.0,'valid GPS physical category');
psr_case_test(psr_case_coordinates($params,'Problema su sito, app o servizio digitale del Comune')===null,'no GPS for digital issue');
$params['psr_gps_lat']='91';
psr_case_test(psr_case_coordinates($params,'Buche o dissesto stradale')===null,'reject invalid latitude');
unset($params['psr_gps_consent']);
psr_case_test(psr_case_coordinates($params,'Buche o dissesto stradale')===null,'explicit GPS consent');
$email='case-smoke@example.test';
$id=wp_insert_post(array('post_type'=>'segnala_disservizio','post_status'=>'private','post_title'=>'SEG-CI-SMOKE'),true);
psr_case_test(!is_wp_error($id) && $id>0,'private test report');
add_post_meta($id,'_dci_segnala_disservizio_email',$email,true);
psr_case_test(!psr_case_owned($id,$email),'legacy record not exposed');
psr_case_test(!psr_case_record_submission($id,array('email'=>'other@example.test','verified'=>true,'gps'=>null)),'refuse mismatched stored email');
psr_case_test(psr_case_record_submission($id,array('email'=>$email,'verified'=>true,'gps'=>null)),'associate verified email');
psr_case_test(psr_case_owned($id,$email) && !psr_case_owned($id,'other@example.test'),'ownership isolation');
wp_set_current_user(0);
psr_case_test(!psr_case_admin_allowed($id),'anonymous cannot manage case');
wp_set_current_user(1);
psr_case_test(psr_case_admin_allowed($id),'existing admin permission');
wp_set_current_user(0);
$_SERVER['HTTPS']='on';
$token=bin2hex(random_bytes(32));
$_COOKIE[psr_case_cookie_name('session')]=$token;
$key=psr_case_key('session',$token);
$now=time();
set_transient($key,array('email'=>$email,'expires'=>$now+3600,'idle'=>$now+900),900);
psr_case_test(psr_case_session()['email']===$email,'bound session accepted');
$_COOKIE[psr_case_cookie_name('session')]=bin2hex(random_bytes(32));
psr_case_test(psr_case_session()===null,'different browser denied');
$_COOKIE[psr_case_cookie_name('session')]=$token;
psr_case_test(psr_case_revoke_session() && psr_case_session()===null,'logout invalidates server session');
unset($_COOKIE[psr_case_cookie_name('session')]);
wp_delete_post($id,true);
echo "All case helper checks passed.\n";
