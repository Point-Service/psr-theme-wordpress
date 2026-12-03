<?php
/** Solo WP-CLI su WordPress isolato. Nessun invio reale. */
if (!defined('WP_CLI') || !WP_CLI || !defined('ABSPATH')) { exit(1); }
function psr_case_mail_check($ok,$label) {
    if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
    echo 'PASS: '.$label.PHP_EOL;
}
psr_case_mail_check(function_exists('psr_case_mail_template'),'mail module available');
$params=array('servizio'=>'Viabilità','luogo'=>'<script>alert(1)</script>','motivo'=>'Buca di prova','nome'=>'Mario','cognome'=>'Rossi','email'=>'case-ci@example.test','dettagli'=>"Prima riga\nSeconda riga",'attachment_count'=>2);
$office=psr_case_mail_template('office','SEG-CI-MAIL',$params,123);
psr_case_mail_check(strpos($office['html'],'<script>')===false && strpos($office['html'],'&lt;script&gt;')!==false,'untrusted report data escaped');
psr_case_mail_check(strpos($office['url'],'psr-case-manage')!==false && strpos($office['url'],'report_id=123')!==false,'office direct management URL');
$receipt=psr_case_mail_template('receipt','SEG-CI-MAIL',$params);
psr_case_mail_check(strpos($receipt['html'],'Buca di prova')!==false && strpos($receipt['html'],'Mario Rossi')!==false && strpos($receipt['html'],'Seconda riga')!==false,'receipt complete report copy');
psr_case_mail_check(substr($receipt['url'],-20)==='#psr-case-area-title','citizen direct tracking link');
$otp=psr_case_mail_template('otp','',array(),0,'','123456');
psr_case_mail_check(strpos($otp['html'],'123456')!==false && strpos($otp['plain'],'123456')!==false,'HTML and plaintext OTP');
$im=imagecreatetruecolor(20,20);
ob_start(); imagejpeg($im); $jpg=ob_get_clean(); imagedestroy($im);
$pdf="%PDF-1.4\n% CI fixture for receipt transport only\n";
$photos=array(base64_encode($jpg),'pdf:'.base64_encode($pdf));
$seen=array(); $calls=0;
add_filter('pre_wp_mail',static function($pre,$atts) use (&$seen,&$calls,$jpg,$pdf) {
    $calls++;
    psr_case_mail_check($atts['to']==='case-ci@example.test','receipt sent to verified recipient');
    $seen=$atts['attachments'];
    psr_case_mail_check(count($seen)===2,'two original accepted attachments passed to mail');
    psr_case_mail_check(file_get_contents($seen[0])===$jpg && file_get_contents($seen[1])===$pdf,'attachment bytes unchanged');
    psr_case_mail_check((fileperms($seen[0]) & 0777)===0600,'temporary attachment permissions');
    return true;
},10,2);
psr_case_mail_check(psr_case_mail_send_receipt('case-ci@example.test',$receipt,$photos),'receipt transport accepted');
psr_case_mail_check(!file_exists($seen[0]) && !file_exists($seen[1]) && !is_dir(dirname($seen[0])),'temporary files removed');
psr_case_mail_check(!psr_case_mail_send_receipt('case-ci@example.test',$receipt,array('invalid')) && $calls===1,'invalid attachment blocks email only');
