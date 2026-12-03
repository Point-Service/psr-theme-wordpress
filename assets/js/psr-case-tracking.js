/* PSR - Tracciamento cittadino. Nessun dato personale in localStorage. */
(function () {
  'use strict';
  var cfg=window.psrCaseConfig;
  if (!cfg || !cfg.enabled) return;
  var assistance=cfg.caseType==='richiesta_assistenza', booking=cfg.caseType==='appuntamento';
  var verified='', widgets=[], coords=null, gpsGeneration=0, areaPage=1, listGeneration=0, sessionGeneration=0;
  var el=function(id){return document.getElementById(id);};
  var formEmail=el('email'), areaEmail=el('psr-case-area-email'), area=el('psr-case-area-body');
  var areaButton=el('psr-case-area-toggle'), areaList=el('psr-case-list'), areaAuth=el('psr-case-area-auth');
  var areaStatus=el('psr-case-area-status'), areaLogout=el('psr-case-logout');
  function node(tag,cls,text) {
    var n=document.createElement(tag); if(cls)n.className=cls; if(text!==undefined)n.textContent=text; return n;
  }
  function button(text,cls) {
    var n=node('button','btn '+(cls||'btn-primary')+' psr-case-button',text); n.type='button'; return n;
  }
  function normalize(value) {
    var s=String(value||'').trim(), i=s.lastIndexOf('@');
    return i>0?s.slice(0,i)+'@'+s.slice(i+1).toLowerCase():'';
  }
  function request(action,fields,asFile) {
    var body=new URLSearchParams();
    body.set('action','psr_case_'+action); body.set('nonce',cfg.nonce);
    Object.keys(fields||{}).forEach(function(k){body.set(k,String(fields[k]));});
    var url=new URL(cfg.ajaxUrl,location.href);
    if(url.origin!==location.origin) return Promise.reject(new Error('Servizio temporaneamente non disponibile.'));
    return fetch(url.href,{method:'POST',credentials:'same-origin',cache:'no-store',
      headers:{'X-PSR-Case':'1','Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString()})
      .then(function(r){
        if(asFile && r.ok && /application\/octet-stream/i.test(r.headers.get('Content-Type')||''))return r.blob();
        return r.json().catch(function(){throw new Error('Servizio temporaneamente non disponibile. Riprova.');})
          .then(function(v){
            if(!r.ok||!v||!v.success){
              var e=new Error(v&&v.data&&v.data.message?v.data.message:'Operazione non riuscita.');
              e.status=r.status; throw e;
            }
            return v.data||{};
          });
      });
  }
  function refreshWidgets() {
    widgets.forEach(function(w){w.refresh();});
    if(formEmail)formEmail.dispatchEvent(new Event('input',{bubbles:true}));
  }
  var privacyTimer=null;
  function setVerified(email,expiresIn) {
    clearTimeout(privacyTimer);
    if(email){privacyTimer=setTimeout(function(){setVerified('');showAreaStatus('Sessione scaduta. Verifica nuovamente la tua e-mail.');},Math.max(1,Math.min(900,Number(expiresIn)||900))*1000);}
    var next=normalize(email),changed=next!==verified;
    sessionGeneration++;
    verified=next;
    if(verified&&formEmail&&!formEmail.value)formEmail.value=verified;
    if(areaEmail&&verified)areaEmail.value=verified;
    if(changed){
      clearList();
      if(areaAuth&&areaLogout&&areaEmail){
        areaAuth.hidden=!!verified;areaLogout.hidden=!verified;areaEmail.readOnly=!!verified;
        if(verified&&area&&!area.hidden)areaSignedIn();
      }
    }
    refreshWidgets();
  }
  function makeAuth(container,emailInput,onSuccess) {
    if(!container||!emailInput)return;
    var heading=node('h3','psr-case-small-title','Verifica dell’indirizzo e-mail');
    var desc=node('p','small mb-2','Ti invieremo un codice di 6 cifre. La verifica consente di consultare le tue '+(booking?'prenotazioni':assistance?'richieste':'segnalazioni')+' senza SPID.');
    var status=node('p','psr-case-status mb-2','');status.setAttribute('role','status');status.setAttribute('aria-live','polite');
    var send=button('Invia codice OTP','btn-outline-primary');
    var codeWrap=node('div','psr-case-code-row');codeWrap.hidden=true;
    var label=node('label','form-label','Codice di verifica'), code=node('input','form-control psr-case-otp');
    code.type='text';code.inputMode='numeric';code.autocomplete='one-time-code';code.maxLength=6;code.pattern='[0-9]{6}';
    code.id='psr-case-code-'+widgets.length;label.htmlFor=code.id;
    var verify=button('Verifica codice');
    var codeFields=node('div','psr-case-code-controls');
    codeFields.appendChild(code);codeFields.appendChild(verify);codeWrap.appendChild(label);codeWrap.appendChild(codeFields);
    container.appendChild(heading);container.appendChild(desc);container.appendChild(status);container.appendChild(send);container.appendChild(codeWrap);
    var busy=false,requested='',message='',error=false;
    function refresh() {
      var email=normalize(emailInput.value),done=!!verified&&email===verified;
      if(requested&&requested!==email){requested='';code.value='';message='';}
      send.hidden=done;codeWrap.hidden=done||!requested;
      send.disabled=busy||!emailInput.checkValidity()||!email;
      verify.disabled=busy||!/^[0-9]{6}$/.test(code.value);
      send.textContent=requested?'Invia un nuovo codice':'Invia codice OTP';
      status.textContent=done?'✓ E-mail verificata':message;
      status.classList.toggle('text-success',done);
      status.classList.toggle('text-danger',!done&&error);
      if(done){requested='';code.value='';}
    }
    function run(action,fields,success) {
      if(busy)return;
      busy=true;error=false;message='Operazione in corso…';refresh();
      request(action,fields).then(function(data){error=false;success(data);})
        .catch(function(e){error=true;message=e.message;})
        .finally(function(){busy=false;refresh();});
    }
    send.addEventListener('click',function(){
      var email=normalize(emailInput.value);
      if(!email||!emailInput.checkValidity())return;
      run('request_otp',{email:email},function(data){
        if(normalize(emailInput.value)!==email){message='L’indirizzo è stato modificato. Richiedi un nuovo codice.';return;}
        requested=email;code.value='';message=data.message||'Codice inviato.';refresh();code.focus();
      });
    });
    verify.addEventListener('click',function(){
      var email=normalize(emailInput.value);
      if(email!==requested||!/^[0-9]{6}$/.test(code.value))return;
      run('verify_otp',{email:email,code:code.value},function(data){
        var changed=normalize(emailInput.value)!==email;
        setVerified(data.email,data.expires_in);
        if(changed){message='Indirizzo modificato: verifica quello nuovo.';return;}
        message='';
        if(onSuccess)onSuccess();
      });
    });
    code.addEventListener('input',function(){code.value=code.value.replace(/[^0-9]/g,'').slice(0,6);refresh();});
    code.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();if(!verify.disabled)verify.click();}});
    emailInput.addEventListener('input',refresh);
    widgets.push({refresh:refresh});refresh();
  }
  var formAuth=null;
  if(formEmail && cfg.requireOtp) {
    formAuth=node('div','psr-case-auth mt-3');formAuth.id='psr-case-form-auth';
    var parent=formEmail.parentNode;
    parent.parentNode.insertBefore(formAuth,parent.nextSibling);
    makeAuth(formAuth,formEmail);
  }
  function showAreaStatus(text,error){
    if(!areaStatus)return;areaStatus.textContent=text||'';areaStatus.classList.toggle('text-danger',!!error);
  }
  function clearList(){listGeneration++;if(areaList)areaList.textContent='';}
  function download(report,event,btn){
    btn.disabled=true;showAreaStatus('Preparazione allegato…');
    var owner=verified;
    request('download',{report_id:report.id,file:event.file},true).then(function(blob){
      if(!owner||owner!==verified)return;
      var url=URL.createObjectURL(blob),a=node('a');
      a.href=url;a.download=event.file_label||'allegato';document.body.appendChild(a);a.click();a.remove();
      window.setTimeout(function(){URL.revokeObjectURL(url);},30000);showAreaStatus('');
    }).catch(function(e){showAreaStatus(e.message,true);}).finally(function(){btn.disabled=false;});
  }
  function renderList(data){
    areaList.textContent='';
    if(!data.items||!data.items.length){areaList.appendChild(node('p','text-paragraph mb-0',booking?'Nessuna prenotazione associata a questa e-mail verificata.':assistance?'Nessuna richiesta associata a questa e-mail verificata.':'Nessuna segnalazione associata a questa e-mail verificata.'));return;}
    data.items.forEach(function(r){
      var details=node('details','psr-case-card'),summary=node('summary','psr-case-card-summary');
      var info=node('div','psr-case-card-info');
      info.appendChild(node('span','psr-case-kicker',r.ticket+' · '+r.date));
      info.appendChild(node('strong','psr-case-report-title',r.reason||r.category));
      info.appendChild(node('span','small',[r.category,r.place].filter(Boolean).join(' · ')));summary.appendChild(info);
      var state=node('span','psr-case-state',r.state);state.dataset.state=r.state;summary.appendChild(state);
      details.appendChild(summary);
      var body=node('div','psr-case-card-body');body.appendChild(node('h4','psr-case-small-title',booking?'Data e orario richiesti':assistance?'Richiesta inviata':'Segnalazione inviata'));
      body.appendChild(node('p','psr-case-multiline mb-3',r.details||r.reason));
      body.appendChild(node('h4','psr-case-small-title','Aggiornamenti del Comune'));
      var events=(r.events||[]).filter(function(e){return e.visible!==false;});
      if(!events.length)body.appendChild(node('p','small mb-0',booking?'Richiesta ricevuta, in attesa della conferma del Comune.':assistance?'Richiesta ricevuta, in attesa di aggiornamenti.':'Segnalazione ricevuta, in attesa di aggiornamenti.'));
      events.forEach(function(e){
        var item=node('div','psr-case-event');
        item.appendChild(node('strong','d-block',e.state));item.appendChild(node('span','small text-muted d-block',e.date));
        if(e.message)item.appendChild(node('p','psr-case-multiline mb-2',e.message));
        if(e.file){var b=button('Scarica '+(e.file_label||'allegato'),'btn-outline-primary');b.addEventListener('click',function(){download(r,e,b);});item.appendChild(b);}
        body.appendChild(item);
      });
      details.appendChild(body);areaList.appendChild(details);
    });
    if(data.pages>1){
      var paging=node('div','psr-case-paging'),prev=button('Precedente','btn-outline-primary'),next=button('Successiva','btn-outline-primary');
      prev.disabled=data.page<=1;next.disabled=data.page>=data.pages;
      prev.addEventListener('click',function(){loadList(data.page-1);});next.addEventListener('click',function(){loadList(data.page+1);});
      paging.appendChild(prev);paging.appendChild(node('span','small','Pagina '+data.page+' di '+data.pages));paging.appendChild(next);areaList.appendChild(paging);
    }
  }
  function loadList(page){
    if(!areaList||!verified)return;
    areaPage=page||1;var generation=++listGeneration;areaList.textContent='';showAreaStatus(assistance?'Caricamento richieste…':'Caricamento segnalazioni…');
    request('list_endpoint',{page:areaPage,case_type:booking?'appuntamento':assistance?'richiesta_assistenza':'segnala_disservizio'}).then(function(data){
      if(generation!==listGeneration)return;showAreaStatus('');renderList(data);
    }).catch(function(e){
      if(generation!==listGeneration)return;
      showAreaStatus(e.message,true);
      if(e.status===403){setVerified('');areaAuth.hidden=false;areaLogout.hidden=true;areaEmail.readOnly=false;}
    });
  }
  function areaSignedIn(){
    if(!area||!verified)return;
    areaAuth.hidden=true;areaEmail.readOnly=true;areaLogout.hidden=false;loadList(1);
  }
  if(areaButton&&area&&areaEmail&&areaAuth){
    makeAuth(areaAuth,areaEmail);
    areaButton.addEventListener('click',function(){
      var open=area.hidden;area.hidden=!open;areaButton.setAttribute('aria-expanded',String(open));
      if(open){
        if(verified){areaEmail.value=verified;areaSignedIn();}
        else{areaAuth.hidden=false;areaLogout.hidden=true;areaEmail.readOnly=false;areaEmail.focus();}
      }else{clearList();showAreaStatus('');}
    });
    areaLogout.addEventListener('click',function(){
      areaLogout.disabled=true;
      request('logout',{}).then(function(){
        clearList();setVerified('');areaEmail.value='';areaEmail.readOnly=false;areaAuth.hidden=false;areaLogout.hidden=true;showAreaStatus('Disconnessione effettuata.');
        areaEmail.focus();
      }).catch(function(e){showAreaStatus(e.message,true);}).finally(function(){areaLogout.disabled=false;});
    });
  }
  function checkSession(){
    var generation=++sessionGeneration;
    return request('session_endpoint',{}).then(function(data){
      if(generation===sessionGeneration)setVerified(data.email||'',data.expires_in);return verified;
    }).catch(function(){
      if(generation===sessionGeneration)setVerified('');return verified;
    });
  }
  var type=el('report-type'), place=el('luogo-disservizio'), reportGpsAnchor=el('psr-report-gps'), assistanceGpsAnchor=assistance?el('psr-assistance-gps'):null;
  var manualLat=null,manualLng=null,manualBox=null;
  var gpsBox=null,gpsStatus=null,gpsGet=null,gpsRemove=null,gpsSummary=null;
  var mobile=('ontouchstart' in window)||navigator.maxTouchPoints>0||(window.matchMedia&&window.matchMedia('(pointer:coarse)').matches);
  function gpsAllowed(){return !!(cfg.gps&&!booking&&(assistance?assistanceGpsAnchor:((place&&place.value==='altro')||(type&&Array.isArray(cfg.gpsTypes)&&cfg.gpsTypes.indexOf(type.value)!==-1))));}
  function coordLabel(){return coords.source==='manual'?'Coordinate inserite manualmente: '+coords.lat.toFixed(6)+', '+coords.lng.toFixed(6):'Posizione GPS inclusa: '+coords.lat.toFixed(6)+', '+coords.lng.toFixed(6)+' · precisione circa '+Math.round(coords.accuracy)+' m';}
  function updateGps(){
    if(!gpsBox)return;gpsBox.hidden=!gpsAllowed();gpsRemove.hidden=!coords;
    if(gpsSummary){
      gpsSummary.hidden=!coords;
      gpsSummary.textContent=coords?coordLabel():'';
    }
  }
  function removeGps(){
    gpsGeneration++;coords=null;if(gpsStatus)gpsStatus.textContent='';if(gpsGet)gpsGet.disabled=false;if(manualLat)manualLat.value='';if(manualLng)manualLng.value='';updateGps();
  }
  if(!booking&&(type||assistanceGpsAnchor)&&cfg.gps){
    gpsBox=node('div','psr-case-auth mb-4');gpsBox.appendChild(node('h3','psr-case-small-title',assistance?'Posizione utile alla richiesta (facoltativa)':'Posizione del disservizio (facoltativa)'));
    gpsBox.appendChild(node('p','small mb-2','Se è utile e ti trovi nel luogo del problema, puoi autorizzare il rilevamento della posizione. Le coordinate vengono acquisite una sola volta, inviate con la pratica e consultate dagli operatori autorizzati, anche tramite un servizio di mappe esterno. Puoi proseguire senza GPS.'));
    gpsStatus=node('p','small mb-2');gpsStatus.setAttribute('role','status');
    gpsGet=button('Usa la mia posizione','btn-outline-primary');gpsRemove=button('Rimuovi posizione','btn-link');
    gpsBox.appendChild(gpsStatus);
    if(mobile&&window.isSecureContext&&navigator.geolocation)gpsBox.appendChild(gpsGet);
    manualBox=node('div','psr-coordinate-fields mt-3');
    manualBox.appendChild(node('p','small mb-2','In alternativa, inserisci latitudine e longitudine (ad esempio da una mappa).'));
    function coordinateField(id,label,placeholder){
      var wrap=node('div','mb-2'),lab=node('label','small d-block',label),input=node('input','form-control');
      lab.htmlFor=id;input.id=id;input.type='text';input.inputMode='decimal';input.maxLength=24;input.placeholder=placeholder;input.autocomplete='off';
      wrap.appendChild(lab);wrap.appendChild(input);manualBox.appendChild(wrap);return input;
    }
    manualLat=coordinateField('psr-manual-lat','Latitudine','37.123456');
    manualLng=coordinateField('psr-manual-lng','Longitudine','15.123456');
    var apply=button('Aggiungi coordinate','btn-outline-primary');
    manualBox.appendChild(apply);gpsBox.appendChild(manualBox);gpsBox.appendChild(gpsRemove);
    function parseCoordinate(raw,limit){var v=raw.trim().replace(',','.');if(!/^[+-]?\d+(?:\.\d+)?$/.test(v))return null;var n=Number(v);return Number.isFinite(n)&&Math.abs(n)<=limit?n:null;}
    [manualLat,manualLng].forEach(function(input){input.addEventListener('input',function(){gpsGeneration++;coords=null;gpsGet.disabled=false;gpsStatus.textContent='Premi Aggiungi coordinate per includerle nella pratica.';updateGps();});});
    apply.addEventListener('click',function(){
      if(!gpsAllowed())return;
      var lat=parseCoordinate(manualLat.value,90),lng=parseCoordinate(manualLng.value,180);
      if(lat===null||lng===null){gpsStatus.textContent='Inserisci coordinate valide: latitudine da -90 a 90, longitudine da -180 a 180.';return;}
      gpsGeneration++;gpsGet.disabled=false;coords={lat:lat,lng:lng,source:'manual'};gpsStatus.textContent=coordLabel();updateGps();
    });
    if(assistanceGpsAnchor){assistanceGpsAnchor.appendChild(gpsBox);}else if(reportGpsAnchor){reportGpsAnchor.appendChild(gpsBox);}else if(place){place.parentNode.parentNode.appendChild(gpsBox);}
    gpsSummary=node('p','psr-case-gps-summary small mb-2');
    var review=el(assistance?'review-description':'review-location-details');if(review)review.parentNode.appendChild(gpsSummary);
    gpsGet.addEventListener('click',function(){
      if(!gpsAllowed()||!navigator.geolocation)return;var g=++gpsGeneration;coords=null;manualLat.value='';manualLng.value='';gpsGet.disabled=true;gpsStatus.textContent='Rilevamento della posizione…';updateGps();
      navigator.geolocation.getCurrentPosition(function(pos){
        if(g!==gpsGeneration||!gpsAllowed())return;gpsGet.disabled=false;
        var c=pos.coords;
        if(!Number.isFinite(c.latitude)||!Number.isFinite(c.longitude)||!Number.isFinite(c.accuracy)||Math.abs(c.latitude)>90||Math.abs(c.longitude)>180||c.accuracy<0||c.accuracy>100000){
          gpsStatus.textContent='Posizione non valida. Puoi proseguire senza GPS.';return;
        }
        coords={lat:c.latitude,lng:c.longitude,accuracy:c.accuracy};gpsStatus.textContent='✓ Posizione acquisita. Precisione circa '+Math.round(c.accuracy)+' m.';updateGps();
      },function(){
        if(g!==gpsGeneration)return;gpsGet.disabled=false;gpsStatus.textContent='Posizione non disponibile o autorizzazione negata. Puoi proseguire senza GPS.';
      },{enableHighAccuracy:true,maximumAge:0,timeout:12000});
    });
    gpsRemove.addEventListener('click',removeGps);
    // Il luogo resta lo stesso quando si sceglie la tipologia dopo aver indicato le coordinate.
    if(type)type.addEventListener('change',function(){if(!gpsAllowed())removeGps();else updateGps();});
    if(place)place.addEventListener('change',removeGps);
    if(assistance){['category','service'].forEach(function(id){var field=el(id);if(field)field.addEventListener('change',removeGps);});}
    updateGps();
  }
  window.psrCaseTracking={
    canSubmit:function(email){return !cfg.requireOtp || (!!verified && normalize(email)===verified);},
    focusVerification:function(){if(formAuth){formAuth.scrollIntoView({block:'center',behavior:'smooth'});var b=formAuth.querySelector('button:not([hidden])');if(b)b.focus();}},
    appendGPS:function(body){
      if(coords&&gpsAllowed()){
        body.append('psr_gps_consent','1');
        body.append('psr_gps_lat',coords.lat.toFixed(6));body.append('psr_gps_lng',coords.lng.toFixed(6));
        if(coords.source==='manual')body.append('psr_gps_source','manual');
        else body.append('psr_gps_accuracy',String(Math.round(coords.accuracy)));
      }
    },
    checkSession:checkSession,
    receipt:function(data){
      removeGps();
      var message=el('psr-case-receipt-status');
      if(message&&typeof data.receipt_sent==='boolean'){
        message.textContent=data.receipt_sent?'Abbiamo inviato anche una ricevuta all’indirizzo e-mail verificato.':'Pratica acquisita. L’invio della ricevuta e-mail non è riuscito: conserva il codice della pratica.';
        message.hidden=false;
      }
    }
  };
  document.addEventListener('visibilitychange',function(){
    if(document.visibilityState==='hidden'){clearList();}
    else if(verified){checkSession().then(function(){if(verified&&area&&!area.hidden)areaSignedIn();});}
  });
  window.addEventListener('pagehide',clearList);
  window.addEventListener('pageshow',function(event){
    if(event.persisted){clearList();checkSession().then(function(){if(verified&&area&&!area.hidden)areaSignedIn();});}
  });
  checkSession();
  if (areaButton && area && area.hidden && location.hash === '#psr-case-area-title') {
    areaButton.click();
    var heading=el('psr-case-area-title');
    if(heading)heading.scrollIntoView({block:'start'});
  }
})();
