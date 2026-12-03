#!/usr/bin/env bash
# CI only: isolated DB and fake email transport. No municipality/real messages.
set -euo pipefail
wp=(php /tmp/wp-cli.phar --path=/tmp/psr-wordpress)
"${wp[@]}" eval-file "${GITHUB_WORKSPACE}/tests/psr-case-tracking-smoke.php"
"${wp[@]}" option delete _psr_case_tracking_v1 || true
# Active front end (not only the legacy-disabled page).
curl -fsS --max-time 15 'http://127.0.0.1:8765/?pagename=psr-ci-disservizio' -o /tmp/case-active-page.html
grep -q 'id="psr-case-area-toggle"' /tmp/case-active-page.html
grep -q 'psr-case-tracking.js' /tmp/case-active-page.html
grep -q 'psr-case-tracking.css' /tmp/case-active-page.html
echo 'PASS: active report page renders tracking UI and responsive assets'
grep -q 'psr-civic-forms.css' /tmp/case-active-page.html
curl -fsS --max-time 15 'http://127.0.0.1:8765/?pagename=psr-ci-prenotazione' -o /tmp/case-booking-page.html
grep -q 'psr-civic-forms.css' /tmp/case-booking-page.html
grep -q 'psr-civic-booking' /tmp/case-booking-page.html
mkdir -p /tmp/psr-wordpress/wp-content/mu-plugins
cat >/tmp/psr-wordpress/wp-content/mu-plugins/psr-ci-case-mail.php <<'PHP'
<?php
// Only generated in the ephemeral test installation, never in the theme.
$_SERVER['HTTPS']='on';
add_filter('pre_wp_mail',static function($pre,$atts) {
    if (strpos($atts['subject'],'Codice verifica segnalazioni')!==false
        && preg_match('/Codice di verifica: ([0-9]{6})/',$atts['message'],$m)) {
        file_put_contents('/tmp/psr-ci-case-otp',$m[1],LOCK_EX);
    }
    if (strpos($atts['subject'],'Segnalazione acquisita - ')!==false) {
        $copies=array();
        foreach ((array)$atts['attachments'] as $path) {
            $copies[]=array('name'=>basename($path),'sha256'=>hash_file('sha256',$path),'path'=>$path);
        }
        file_put_contents('/tmp/psr-ci-receipt.json',json_encode(array('to'=>$atts['to'],'message'=>$atts['message'],'headers'=>$atts['headers'],'copies'=>$copies)),LOCK_EX);
    }
    return true;
},10,2);
PHP
url='http://127.0.0.1:8765/wp-admin/admin-ajax.php'
nonce=$("${wp[@]}" eval 'wp_set_current_user(0); echo wp_create_nonce("dci_segnalazione_disservizio");')
email='case-citizen@example.test'
common=(-X POST "$url" -H 'X-PSR-Case: 1' --data-urlencode "nonce=$nonce")
report=(--data-urlencode 'action=save_segnalazione_disservizio' --data-urlencode 'nome=Giulia' --data-urlencode 'cognome=Rossi' --data-urlencode "email=$email" --data-urlencode 'luogo_id=altro' --data-urlencode 'luogo=Strada CI' --data-urlencode 'tipologia=Buche o dissesto stradale' --data-urlencode 'motivo=Test buca' --data-urlencode 'dettagli=CI test' --data-urlencode 'privacy=1')
status=$(curl -sS -o /tmp/case-nootp.json -w '%{http_code}' "${common[@]}" "${report[@]}")
test "$status" = 403
echo 'PASS: public form requires verified email'
status=$(curl -sS -D /tmp/case-challenge.headers -o /tmp/case-send.json -w '%{http_code}' "${common[@]}" --data-urlencode 'action=psr_case_request_otp' --data-urlencode "email=$email")
test "$status" = 200
grep -q '"success":true' /tmp/case-send.json
test -s /tmp/psr-ci-case-otp
challenge=$(grep -i '^Set-Cookie: __Host-psrcase_challenge_' /tmp/case-challenge.headers | head -1 | cut -d' ' -f2 | cut -d';' -f1 | tr -d '\r')
test -n "$challenge"
code=$(cat /tmp/psr-ci-case-otp)
# Same OTP without the browser cookie must never create a session.
status=$(curl -sS -o /tmp/case-no-browser.json -w '%{http_code}' "${common[@]}" --data-urlencode 'action=psr_case_verify_otp' --data-urlencode "email=$email" --data-urlencode "code=$code")
test "$status" = 403
status=$(curl -sS -D /tmp/case-session.headers -o /tmp/case-verified.json -w '%{http_code}' "${common[@]}" --cookie "$challenge" --data-urlencode 'action=psr_case_verify_otp' --data-urlencode "email=$email" --data-urlencode "code=$code")
test "$status" = 200
grep -q '"success":true' /tmp/case-verified.json
session=$(grep -i '^Set-Cookie: __Host-psrcase_session_' /tmp/case-session.headers | head -1 | cut -d' ' -f2 | cut -d';' -f1 | tr -d '\r')
test -n "$session"
status=$(curl -sS -o /tmp/case-replay.json -w '%{http_code}' "${common[@]}" --cookie "$challenge" --data-urlencode 'action=psr_case_verify_otp' --data-urlencode "email=$email" --data-urlencode "code=$code")
test "$status" = 403
echo 'PASS: OTP bound to browser and single use'
status=$(curl -sS -o /tmp/case-other-mail.json -w '%{http_code}' "${common[@]}" --cookie "$session" "${report[@]}" --data-urlencode 'email=other-case@example.test')
test "$status" = 403
echo 'PASS: changing verified email cannot submit a report'
status=$(curl -sS -o /tmp/case-submit.json -w '%{http_code}' "${common[@]}" --cookie "$session" "${report[@]}" --data-urlencode 'psr_gps_consent=1' --data-urlencode 'psr_gps_lat=37.1' --data-urlencode 'psr_gps_lng=15.1' --data-urlencode 'psr_gps_accuracy=20')
test "$status" = 200
grep -q '"success":true' /tmp/case-submit.json
grep -q '"receipt_sent":true' /tmp/case-submit.json
echo 'PASS: verified submission and receipt'
python3 - <<'PY'
import json
d=json.load(open('/tmp/psr-ci-receipt.json'))
assert 'case-citizen@example.test' in d['to']
assert 'Giulia' in d['message'] and 'Rossi' in d['message'] and 'Test buca' in d['message']
assert 'psr-case-area-title' in d['message'] and 'text/html' in str(d['headers'])
PY
status=$(curl -sS -o /tmp/case-list-denied.json -w '%{http_code}' "${common[@]}" --data-urlencode 'action=psr_case_list_endpoint')
test "$status" = 403
status=$(curl -sS -o /tmp/case-list.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint')
test "$status" = 200
python3 - <<'PY'
import json
d=json.load(open('/tmp/case-list.json'))
assert d['success'] and len(d['data']['items'])==1
assert d['data']['items'][0]['reason']=='Test buca'
assert d['data']['items'][0]['state']=='Ricevuta'
open('/tmp/case-id','w').write(str(d['data']['items'][0]['id']))
PY
id=$(cat /tmp/case-id)
"${wp[@]}" eval "\$gps=json_decode(psr_case_meta($id,'_psr_case_gps'),true); if(!is_array(\$gps)||\$gps['lat']!=37.1||\$gps['lng']!=15.1) {throw new Exception('GPS not saved');}"
# Actual admin workflow handler, through WP-CLI with an authorized admin and valid nonce.
"${wp[@]}" eval "wp_set_current_user(1); \$_SERVER['REQUEST_METHOD']='POST'; \$_POST=array('report_id'=>'$id','state'=>'working','priority'=>'normal','office'=>'0','event_id'=>bin2hex(random_bytes(16)),'public_message'=>'Aggiornamento CI per cittadino','internal_note'=>'NOTA_INTERNA_CI_NON_PUBBLICA','notify'=>'1','_wpnonce'=>wp_create_nonce('psr_case_save_$id')); \$_REQUEST=\$_POST; psr_case_save_admin();"
status=$(curl -sS -o /tmp/case-list-updated.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint')
test "$status" = 200
python3 - <<'PY'
import json
s=open('/tmp/case-list-updated.json').read()
d=json.loads(s)
assert d['success'] and d['data']['items'][0]['state']=='In lavorazione'
assert 'Aggiornamento CI per cittadino' in s
assert 'NOTA_INTERNA_CI_NON_PUBBLICA' not in s
PY
echo 'PASS: admin progression visible, internal note private'
# Test actual multipart uploads in the isolated WordPress instance. This temporary
# entry point is created on the CI runner only; it is never part of a theme/deploy.
cat >/tmp/psr-wordpress/psr-ci-case-upload.php <<'PHP'
<?php
require __DIR__.'/wp-load.php';
wp_set_current_user(1);
$id=absint($_POST['report_id']??0);
$_POST['_wpnonce']=wp_create_nonce('psr_case_save_'.$id);
$_REQUEST=$_POST;
psr_case_save_admin();
PHP
php -r '$im=imagecreatetruecolor(40,40); imagefill($im,0,0,imagecolorallocate($im,25,100,150)); imagejpeg($im,"/tmp/psr-ci-case.jpg"); imagedestroy($im);'
upload_url='http://127.0.0.1:8765/psr-ci-case-upload.php'
upload=(-X POST "$upload_url" -F "report_id=$id" -F 'state=working' -F 'priority=normal' -F 'office=0' -F 'case_file=@/tmp/psr-ci-case.jpg;type=image/jpeg')
event1=$(php -r 'echo bin2hex(random_bytes(16));')
status=$(curl -sS -D /tmp/case-private-upload.headers -o /tmp/case-private-upload.out -w '%{http_code}' "${upload[@]}" -F "event_id=$event1" -F 'internal_note=Allegato riservato CI')
test "$status" = 302
grep -qi 'result=saved' /tmp/case-private-upload.headers
private_file=$("${wp[@]}" eval "echo psr_case_current($id)['file'];")
test "${#private_file}" = 32
status=$(curl -sS -o /tmp/case-private-denied.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_download' --data-urlencode "report_id=$id" --data-urlencode "file=$private_file")
test "$status" = 403
event2=$(php -r 'echo bin2hex(random_bytes(16));')
status=$(curl -sS -D /tmp/case-shared-upload.headers -o /tmp/case-shared-upload.out -w '%{http_code}' "${upload[@]}" -F "event_id=$event2" -F 'share_file=1' -F 'public_message=Allegato condiviso CI')
test "$status" = 302
grep -qi 'result=saved' /tmp/case-shared-upload.headers
shared_file=$("${wp[@]}" eval "echo psr_case_current($id)['file'];")
test "${#shared_file}" = 32
status=$(curl -sS -o /tmp/case-shared-download.jpg -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_download' --data-urlencode "report_id=$id" --data-urlencode "file=$shared_file")
test "$status" = 200
python3 -c 'assert open("/tmp/case-shared-download.jpg","rb").read(3)==bytes([255,216,255])'
status=$(curl -sS -o /tmp/case-shared-denied.json -w '%{http_code}' "${common[@]}" --data-urlencode 'action=psr_case_download' --data-urlencode "report_id=$id" --data-urlencode "file=$shared_file")
test "$status" = 403
status=$(curl -sS -o /tmp/case-list-attachments.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint')
test "$status" = 200
grep -q "$shared_file" /tmp/case-list-attachments.json
if grep -q "$private_file" /tmp/case-list-attachments.json; then echo 'FAIL: private attachment identifier disclosed'; exit 1; fi
echo 'PASS: actual multipart upload and private/shared attachment access'
# Submit a second real report with JPEG and PDF; compare the exact attachment
# bytes against the validated stored files and verify temporary file cleanup.
python3 - <<'PY'
from pathlib import Path
pdf = b'%PDF-1.4\n'
objects = [b'<< /Type /Catalog /Pages 2 0 R >>', b'<< /Type /Pages /Kids [3 0 R] /Count 1 >>', b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 4 0 R >>', b'<< /Length 0 >>\nstream\nendstream']
offsets = [0]
for i, obj in enumerate(objects, 1):
    offsets.append(len(pdf))
    pdf += f'{i} 0 obj\n'.encode() + obj + b'\nendobj\n'
xref = len(pdf)
pdf += f'xref\n0 {len(offsets)}\n0000000000 65535 f \n'.encode()
for offset in offsets[1:]:
    pdf += f'{offset:010d} 00000 n \n'.encode()
pdf += f'trailer\n<< /Size {len(offsets)} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n'.encode()
Path('/tmp/psr-ci-citizen.pdf').write_bytes(pdf)
PY
photo_fields=(-F 'action=save_segnalazione_disservizio' -F "nonce=$nonce" -F 'nome=Giulia' -F 'cognome=Rossi' -F "email=$email" -F 'luogo_id=altro' -F 'luogo=Strada CI' -F 'tipologia=Buche o dissesto stradale' -F 'motivo=Test copia foto' -F 'privacy=1' -F 'report_photo_count=2' -F 'report_photo_0=@/tmp/psr-ci-case.jpg;type=image/jpeg' -F 'report_photo_1=@/tmp/psr-ci-citizen.pdf;type=application/pdf')
status=$(curl -sS -o /tmp/case-photo-submit.json -w '%{http_code}' -X POST "$url" --cookie "$session" "${photo_fields[@]}")
test "$status" = 200
grep -q '"receipt_sent":true' /tmp/case-photo-submit.json
python3 - <<'PY'
import json,os
d=json.load(open('/tmp/psr-ci-receipt.json'))
assert 'case-citizen@example.test' in d['to'] and 'Test copia foto' in d['message']
import hashlib
assert len(d['copies'])==2 and d['copies'][0]['name']=='foto-1.jpg'
assert d['copies'][1]['name']=='documento-2.pdf'
assert d['copies'][1]['sha256']==hashlib.sha256(open('/tmp/psr-ci-citizen.pdf','rb').read()).hexdigest()
assert all(not os.path.exists(x['path']) for x in d['copies'])
assert not os.path.exists(os.path.dirname(d['copies'][0]['path']))
open('/tmp/case-copy-hash','w').write(d['copies'][0]['sha256'])
PY
ticket=$(python3 -c 'import json;print(json.load(open("/tmp/case-photo-submit.json"))["data"]["ticket"])')
expected=$(cat /tmp/case-copy-hash)
"${wp[@]}" eval "\$p=get_page_by_title('$ticket',OBJECT,'segnala_disservizio'); if(!\$p || hash('sha256',base64_decode(psr_case_meta(\$p->ID,'_psr_report_photo_0'),true))!=='$expected') {throw new Exception('Attachment copy mismatch');}"
echo 'PASS: receipt includes original validated photo and PDF; temporary files removed'
rm -f /tmp/psr-wordpress/psr-ci-case-upload.php /tmp/psr-ci-case.jpg
status=$(curl -sS -o /tmp/case-logout.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_logout')
test "$status" = 200
status=$(curl -sS -o /tmp/case-expired.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint')
test "$status" = 403
echo 'PASS: revoked session denied'
rm -f /tmp/psr-wordpress/wp-content/mu-plugins/psr-ci-case-mail.php /tmp/psr-ci-case-otp
