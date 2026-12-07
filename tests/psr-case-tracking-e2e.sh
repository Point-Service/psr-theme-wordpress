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
grep -q 'id="report-camera-box"' /tmp/case-active-page.html
grep -Fq 'id="report-camera-label">Scatta foto</span>' /tmp/case-active-page.html
grep -Fq 'accept="image/jpeg" id="report-camera" name="files" capture="environment" aria-labelledby="report-camera-label" hidden />' /tmp/case-active-page.html
grep -q 'psr-camera.js' /tmp/case-active-page.html
python3 - <<'PY'
from pathlib import Path
s=Path('/tmp/case-active-page.html').read_text()
assert s.index('id="luogo-disservizio"') < s.index('id="psr-report-gps"') < s.index('id="report-type"')
PY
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
    if (strpos($atts['subject'],'Segnalazione acquisita - ')!==false || strpos($atts['subject'],'Richiesta assistenza acquisita - ')!==false) {
        $copies=array();
        foreach ((array)$atts['attachments'] as $path) {
            $copies[]=array('name'=>basename($path),'sha256'=>hash_file('sha256',$path),'path'=>$path);
        }
        file_put_contents('/tmp/psr-ci-receipt.json',json_encode(array('to'=>$atts['to'],'message'=>$atts['message'],'headers'=>$atts['headers'],'copies'=>$copies)),LOCK_EX);
    }
    if (strpos($atts['subject'],' - APP-')!==false) {
        file_put_contents('/tmp/psr-ci-booking-mails.jsonl',wp_json_encode(array('to'=>$atts['to'],'subject'=>$atts['subject'],'message'=>$atts['message'])).PHP_EOL,FILE_APPEND|LOCK_EX);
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
# Richiesta assistenza: same verified session, separate case type, full receipt and attachments.
curl -fsS --max-time 15 'http://127.0.0.1:8765/?pagename=psr-ci-assistenza' -o /tmp/case-assistance-page.html
grep -q 'Le mie richieste di assistenza' /tmp/case-assistance-page.html
grep -q 'psr-case-tracking.js' /tmp/case-assistance-page.html
grep -q 'id="report-photo-section"' /tmp/case-assistance-page.html
grep -q 'id="psr-assistance-gps"' /tmp/case-assistance-page.html
grep -q 'id="report-camera-box"' /tmp/case-assistance-page.html
grep -Fq 'id="report-camera-label">Scatta foto</span>' /tmp/case-assistance-page.html
grep -Fq 'accept="image/jpeg" id="report-camera" name="files" capture="environment" aria-labelledby="report-camera-label" hidden />' /tmp/case-assistance-page.html
grep -q 'psr-camera.js' /tmp/case-assistance-page.html
category=$("${wp[@]}" eval '$t=wp_insert_term("Categoria CI assistenza","categorie_servizio"); if(is_wp_error($t)){throw new Exception($t->get_error_message());} echo $t["term_id"];')
assist=(--data-urlencode 'action=save_richiesta_assistenza' --data-urlencode 'nome=Giulia' --data-urlencode 'cognome=Rossi' --data-urlencode "email=$email" --data-urlencode "categoria_servizio=$category" --data-urlencode 'servizio=Assistenza CI' --data-urlencode 'dettagli=Richiesta assistenza CI' --data-urlencode 'privacyChecked=1')
status=$(curl -sS -o /tmp/assist-denied.json -w '%{http_code}' "${common[@]}" "${assist[@]}")
test "$status" = 403
status=$(curl -sS -o /tmp/assist-submitted.json -w '%{http_code}' -X POST "$url" --cookie "$session" -F "nonce=$nonce" -F 'action=save_richiesta_assistenza' -F 'nome=Giulia' -F 'cognome=Rossi' -F "email=$email" -F "categoria_servizio=$category" -F 'servizio=Assistenza CI' -F 'dettagli=Richiesta assistenza CI' -F 'privacyChecked=1' -F 'psr_gps_consent=1' -F 'psr_gps_lat=37.2' -F 'psr_gps_lng=15.3' -F 'psr_gps_source=manual' -F 'report_photo_count=2' -F 'report_photo_0=@/tmp/psr-ci-case.jpg;type=image/jpeg' -F 'report_photo_1=@/tmp/psr-ci-citizen.pdf;type=application/pdf')
test "$status" = 200
python3 - <<'PY'
import json, os
d=json.load(open('/tmp/assist-submitted.json'))
assert d['success'] and d['receipt_sent'] and d['title'].startswith('ASS-')
open('/tmp/assist-id','w').write(str(d['richiesta_assistenza']['id']))
r=json.load(open('/tmp/psr-ci-receipt.json'))
assert 'Richiesta assistenza CI' in r['message'] and 'Consulta le mie richieste' in r['message']
assert '37.2' in r['message'] and '15.3' in r['message'] and 'coordinate inserite manualmente' in r['message']
assert len(r['copies'])==2 and all(not os.path.exists(f['path']) for f in r['copies'])
PY
assist_id=$(cat /tmp/assist-id)
"${wp[@]}" eval "wp_set_current_user(1); \$gps=psr_case_admin_gps($assist_id); if(!is_array(\$gps)||\$gps['lat']!=37.2||\$gps['lng']!=15.3||strpos(\$gps['url'],'37.200000%2C15.300000')===false){throw new Exception('Assistance GPS and Maps link');} wp_set_current_user(0); if(psr_case_admin_gps($assist_id)!==null){throw new Exception('Anonymous GPS access');}"
echo 'PASS: assistance GPS saved, receipt includes coordinates, authorized Maps link'
status=$(curl -sS -o /tmp/assist-list.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint' --data-urlencode 'case_type=richiesta_assistenza')
test "$status" = 200
python3 - <<'PY'
import json
d=json.load(open('/tmp/assist-list.json'))
assert d['success'] and len(d['data']['items'])==1 and d['data']['items'][0]['reason']=='Assistenza CI'
PY
"${wp[@]}" eval "wp_set_current_user(1); if(!psr_case_admin_allowed($assist_id)||!psr_report_photo_authorized($assist_id)||strpos(psr_case_admin_url($assist_id),'post_type=richiesta_assistenza')===false){throw new Exception('Assistance admin permission');} \$_SERVER['REQUEST_METHOD']='POST'; \$_POST=array('report_id'=>'$assist_id','state'=>'working','priority'=>'normal','office'=>'0','event_id'=>bin2hex(random_bytes(16)),'public_message'=>'Assistenza in lavorazione','internal_note'=>'ASSIST_INTERNAL_CI','notify'=>'1','_wpnonce'=>wp_create_nonce('psr_case_save_$assist_id')); \$_REQUEST=\$_POST; psr_case_save_admin();"
status=$(curl -sS -o /tmp/assist-progress.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint' --data-urlencode 'case_type=richiesta_assistenza')
test "$status" = 200
grep -q 'Assistenza in lavorazione' /tmp/assist-progress.json
if grep -q 'ASSIST_INTERNAL_CI' /tmp/assist-progress.json; then exit 1; fi
echo 'PASS: assistance OTP, separate archive, receipt with JPEG/PDF and admin progression'
rm -f /tmp/psr-wordpress/psr-ci-case-upload.php /tmp/psr-ci-case.jpg
# Verified booking flow with simulated email transport.
"${wp[@]}" eval-file "${GITHUB_WORKSPACE}/tests/psr-case-booking-history-smoke.php"
grep -q 'I miei appuntamenti' /tmp/case-booking-page.html
grep -q 'psr-case-tracking.js' /tmp/case-booking-page.html
office=$(python3 -c 'import json;print(json.load(open("/tmp/psr-e2e-fixture.json"))["office"])')
slot=$(python3 -c 'import json;print(json.load(open("/tmp/psr-e2e-fixture.json"))["appointment"])')
service=$(python3 -c 'import json;print(json.load(open("/tmp/psr-e2e-fixture.json"))["service"])')
place=$(python3 -c 'import json;print(json.load(open("/tmp/psr-e2e-fixture.json"))["place"])')
booking=(--data-urlencode "place=$place" --data-urlencode 'action=save_appuntamento' --data-urlencode 'name=Giulia' --data-urlencode 'surname=Rossi' --data-urlencode "email=$email" --data-urlencode 'privacy=1' --data-urlencode 'moreDetails=Test prenotazione OTP' --data-urlencode "office=$office" --data-urlencode "appointment=$slot" --data-urlencode "service=$service")
status=$(curl -sS -o /tmp/booking-nootp.json -w '%{http_code}' "${common[@]}" "${booking[@]}")
test "$status" = 403
status=$(curl -sS -o /tmp/booking-invalid-place.json -w '%{http_code}' "${common[@]}" --cookie "$session" "${booking[@]}" --data-urlencode 'place={"wp_id":0}')
test "$status" = 422
status=$(curl -sS -o /tmp/booking-invalid-service.json -w '%{http_code}' "${common[@]}" --cookie "$session" "${booking[@]}" --data-urlencode 'service={"id":0}')
test "$status" = 422
echo 'PASS: office-service-place associations enforced'
status=$(curl -sS -o /tmp/booking-verified.json -w '%{http_code}' "${common[@]}" --cookie "$session" "${booking[@]}")
test "$status" = 200
python3 - <<'PY'
import json
d=json.load(open('/tmp/booking-verified.json'))
assert d['success'] and d['booking_pending'] and d['receipt_sent'] and d['ticket'].startswith('APP-')
open('/tmp/booking-id','w').write(str(d['appuntamento']['id']))
PY
booking_id=$(cat /tmp/booking-id)
status=$(curl -sS -o /tmp/booking-list.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint' --data-urlencode 'case_type=appuntamento')
test "$status" = 200
grep -q 'In attesa di conferma' /tmp/booking-list.json
"${wp[@]}" eval "wp_set_current_user(0); if(psr_booking_apply_decision($booking_id,'pending','accepted','')!=='invalid'){throw new Exception('Anonymous booking decision');} wp_set_current_user(1); if(psr_booking_apply_decision($booking_id,'pending','accepted','Conferma CI')!=='ok'){throw new Exception('Booking acceptance');} if(psr_booking_apply_decision($booking_id,'pending','rejected','Test')!=='stale'){throw new Exception('Concurrent decision');}"
status=$(curl -sS -o /tmp/booking-accepted.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint' --data-urlencode 'case_type=appuntamento')
test "$status" = 200
grep -q 'Accettata' /tmp/booking-accepted.json
grep -q 'Conferma CI' /tmp/booking-accepted.json
python3 - <<'PY'
import json
m=[json.loads(line) for line in open('/tmp/psr-ci-booking-mails.jsonl')]
assert any('Richiesta appuntamento ricevuta' in x['subject'] and x['to']=='case-citizen@example.test' for x in m)
assert any('Appuntamento confermato' in x['subject'] and x['to']=='case-citizen@example.test' and 'Conferma CI' in x['message'] for x in m)
assert any('Nuova richiesta prenotazione appuntamento' in x['subject'] and 'psr-booking-decision' in x['message'] for x in m)
PY
# Rifiuto e annullamento: nuova pratica, motivazione obbligatoria e comunicazione.
status=$(curl -sS -o /tmp/booking-reject-submitted.json -w '%{http_code}' "${common[@]}" --cookie "$session" "${booking[@]}")
test "$status" = 200
reject_id=$(python3 -c 'import json;d=json.load(open("/tmp/booking-reject-submitted.json"));assert d["success"];print(d["appuntamento"]["id"])')
"${wp[@]}" eval "wp_set_current_user(1); if(psr_booking_apply_decision($reject_id,'pending','rejected','')!=='invalid'||psr_booking_apply_decision($reject_id,'pending','rejected','Ufficio non disponibile')!=='ok'){throw new Exception('Booking refusal');} if(psr_booking_apply_decision($booking_id,'accepted','cancelled','Chiusura straordinaria')!=='ok'){throw new Exception('Booking cancellation');}"
status=$(curl -sS -o /tmp/booking-refused.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint' --data-urlencode 'case_type=appuntamento')
test "$status" = 200
grep -q 'Rifiutata' /tmp/booking-refused.json
grep -q 'Annullata' /tmp/booking-refused.json
python3 - <<'PY'
import json
items={int(item['id']):item for item in json.load(open('/tmp/booking-refused.json'))['data']['items']}
cancelled=items[int(open('/tmp/booking-id').read())]
rejected_id=json.load(open('/tmp/booking-reject-submitted.json'))['appuntamento']['id']
rejected=items[int(rejected_id)]
assert [e['state'] for e in cancelled['events']] == ['In attesa di conferma','Accettata','Annullata']
assert [e['message'] for e in cancelled['events'][1:]] == ['Conferma CI','Chiusura straordinaria']
assert [e['state'] for e in rejected['events']] == ['In attesa di conferma','Rifiutata']
assert rejected['events'][-1]['message'] == 'Ufficio non disponibile'
m=[json.loads(line) for line in open('/tmp/psr-ci-booking-mails.jsonl')]
assert any('Richiesta appuntamento rifiutata' in x['subject'] and x['to']=='case-citizen@example.test' and 'Ufficio non disponibile' in x['message'] for x in m)
assert any('Appuntamento annullato' in x['subject'] and x['to']=='case-citizen@example.test' for x in m)
PY
echo 'PASS: booking OTP, verified list, admin acceptance, refusal, cancellation, email and stale decision protection'
status=$(curl -sS -o /tmp/case-logout.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_logout')
test "$status" = 200
status=$(curl -sS -o /tmp/case-expired.json -w '%{http_code}' "${common[@]}" --cookie "$session" --data-urlencode 'action=psr_case_list_endpoint')
test "$status" = 403
echo 'PASS: revoked session denied'
rm -f /tmp/psr-wordpress/wp-content/mu-plugins/psr-ci-case-mail.php /tmp/psr-ci-case-otp
