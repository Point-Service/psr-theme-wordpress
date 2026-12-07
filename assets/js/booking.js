function psrBookingEscape(v){return String(v??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));}function borderCardRadio(){var t=document.querySelectorAll(".radio-card");document.querySelectorAll(".radio-input").forEach(function(e,n){e.addEventListener("change",function(){t.forEach(function(e,t){n==t?e.classList.add("has-border-green"):e.classList.remove("has-border-green")})})})}var content=document.querySelector(".section-wrapper"),currentStep=1,navscroll=document.querySelector('[data-index="'.concat(currentStep,'"]')),progressBar=document.querySelector('[data-progress="'.concat(currentStep,'"]')),btnNext=content.querySelector(".btn-next-step"),btnBack=content.querySelector(".btn-back-step"),submitting=!1;function setBookingSubmitting(e){if(submitting=e,btnNext){btnNext.disabled=e,btnNext.setAttribute("aria-busy",e?"true":"false");var t=btnNext.querySelector("span");t&&(t.innerHTML=e?'<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Invio in corso...':currentStep==content.querySelectorAll("[data-steps]").length?"Invia":"Avanti")}btnBack&&(btnBack.disabled=e||1==currentStep)}function pageSteps(){var e;content&&(e=content.querySelectorAll(".saveBtn"),navscroll.classList.add("d-lg-block"),progressBar.classList.remove("d-none"),e.forEach(function(e){e.classList.add("invisible")}),btnNext&&btnNext.addEventListener("click",function(){openNext()}),btnBack)&&btnBack.addEventListener("click",function(){backPrevious()})}function openNext(){if(submitting||!psrBookingCheckSelectedSlot())return;if(currentStep===2)psrBookingOpenCalendar();if(currentStep===5&&window.psrCaseTracking&&!window.psrCaseTracking.canSubmit(document.getElementById('email').value)){window.psrCaseTracking.focusVerification();return;}if(currentStep===content.querySelectorAll('[data-steps]').length){confirmAppointment();return;}btnBack.disabled=!1;var e=content.querySelectorAll(".saveBtn"),t=content.querySelectorAll("[data-steps]"),n=content.querySelector('[data-steps="'.concat(currentStep+1,'"]')),r=content.querySelector("[data-steps].active");navscroll.classList.remove("d-lg-block"),progressBar.classList.remove("d-block"),progressBar.classList.add("d-none"),currentStep==t.length?confirmAppointment():(r.classList.add("d-none"),r.classList.remove("active"),n.classList.add("active"),n.classList.remove("d-none"),currentStep+=1,checkMandatoryFields(),(progressBar=document.querySelector('[data-progress="'.concat(currentStep,'"]'))).classList.add("d-block"),progressBar.classList.remove("d-none"),currentStep<=t.length&&(navscroll=document.querySelector('[data-index="'.concat(currentStep,'"]'))).classList.add("d-lg-block"),currentStep==t.length&&(btnNext.disabled=!1,content.querySelector(".steppers-btn-confirm span").innerHTML="Invia",e.forEach(function(e){e.classList.remove("invisible"),e.classList.add("visible"),setReviews()})))}function backPrevious(){btnNext.disabled=!1;var e=content.querySelectorAll(".saveBtn"),t=content.querySelectorAll("[data-steps]"),n=content.querySelector("[data-steps].active"),r=content.querySelector('[data-steps="'.concat(currentStep-1,'"]'));1!=currentStep&&(r.classList.remove("d-none"),r.classList.add("active"),n.classList.add("d-none"),n.classList.remove("active"),navscroll.classList.remove("d-lg-block"),progressBar.classList.add("d-none"),currentStep-=1,(progressBar=document.querySelector('[data-progress="'.concat(currentStep,'"]'))).classList.toggle("d-none"),content.querySelector(".steppers-btn-confirm span").innerHTML="Avanti",currentStep<t.length&&((navscroll=document.querySelector('[data-index="'.concat(currentStep,'"]'))).classList.add("d-lg-block"),content.classList.add("offset-lg-1")),currentStep<t.length&&e.forEach(function(e){e.classList.remove("visible"),e.classList.add("invisible")}),1==currentStep)&&(btnBack.disabled=!0);checkMandatoryFields()}function goToStep(e){var t,n,r,a=content.querySelectorAll("[data-steps]");e<1||e>a.length||(r=content.querySelector("[data-steps].active"),t=content.querySelector('[data-steps="'.concat(e,'"]')),n=content.querySelectorAll(".saveBtn"),r&&(r.classList.add("d-none"),r.classList.remove("active")),navscroll&&navscroll.classList.remove("d-lg-block"),progressBar&&progressBar.classList.add("d-none"),t.classList.remove("d-none"),t.classList.add("active"),currentStep=e,progressBar=document.querySelector('[data-progress="'.concat(currentStep,'"]')),navscroll=document.querySelector('[data-index="'.concat(currentStep,'"]')),progressBar.classList.remove("d-none"),progressBar.classList.add("d-block"),navscroll.classList.add("d-lg-block"),content.classList.add("offset-lg-1"),btnBack.disabled=1===currentStep,content.querySelector(".steppers-btn-confirm span").innerHTML=currentStep===a.length?"Invia":"Avanti",n.forEach(function(e){e.classList.toggle("invisible",currentStep!==a.length),e.classList.toggle("visible",currentStep===a.length)}),currentStep===a.length&&setReviews(),checkMandatoryFields(),(r=document.querySelector(".cmp-hero"))&&r.scrollIntoView({behavior:"smooth",block:"start"}))}pageSteps();const answers={},encodeObject=e=>encodeURIComponent(JSON.stringify(e)),decodeObj=e=>JSON.parse(decodeURIComponent(e)),saveAnswerByValue=(e,t,n=!1)=>{if("office"==e)for(const r in answers)"privacy"!==r&&delete answers[r];n?(n=decodeObj(t),answers[e]=n):answers[e]=t,checkMandatoryFields()},saveAnswerById=(e,t,n)=>{t=document.getElementById(t)?.value;answers[e]=JSON.parse(t),"function"==typeof n&&n(),checkMandatoryFields()},privacyConsent=document.getElementById("booking-privacy-consent"),officeSelect=(privacyConsent.addEventListener("change",()=>{saveAnswerByValue("privacy",privacyConsent.checked?"1":"")}),document.getElementById("office-choice")),appointment=document.getElementById("appointment"),setSelectedPlace=()=>{var e=answers?.place;document.querySelector("#selected-place-card").innerHTML=`
  <div class="cmp-info-summary bg-white mb-4 mb-lg-30 p-4">
  <div class="card">
      <div
      class="card-header border-bottom border-light p-0 mb-0 d-flex justify-content-between d-flex justify-content-end"
      >
      <h3 class="title-large-semi-bold mb-3">
        ${psrBookingEscape(e?.nome)}
      </h3>
      </div>

      <div class="card-body p-0">
      <div class="single-line-info border-light">
          <div class="text-paragraph-small">Indirizzo</div>
          <div class="border-light">
          <p class="data-text">
            ${psrBookingEscape(e?.indirizzo)}
          </p>
          </div>
      </div>
      <div class="single-line-info border-light">
          <div class="text-paragraph-small">Apertura</div>
          <div class="border-light">
          <p class="data-text">
            ${psrBookingEscape(e?.apertura)}
          </p>
          </div>
      </div>
      </div>
      <div class="card-footer p-0"></div>
  </div>
  </div>
</div>
  `},serviceSelect=document.getElementById("motivo-appuntamento"),moreDetailsText=(serviceSelect.addEventListener("change",()=>{var e=serviceSelect?.value,t=serviceSelect?.querySelector(`[value="${e}"]`)?.innerText;saveAnswerByValue("service",encodeObject({id:e,name:t}),!0)}),document.getElementById("form-details")),nameInput=(moreDetailsText.addEventListener("input",()=>{saveAnswerByValue("moreDetails",moreDetailsText?.value)}),document.getElementById("name")),surnameInput=(nameInput.addEventListener("input",()=>{saveAnswerByValue("name",nameInput?.value)}),document.getElementById("surname")),emailInput=(surnameInput.addEventListener("input",()=>{saveAnswerByValue("surname",surnameInput?.value)}),document.getElementById("email")),phoneInput=(emailInput.addEventListener("input",()=>{saveAnswerByValue("email",emailInput?.value)}),document.getElementById("phone")),editButtons=(phoneInput.addEventListener("input",()=>{saveAnswerByValue("phone",phoneInput?.value)}),content.querySelectorAll(".booking-edit-step")),getDay=(editButtons.forEach(function(e){e.addEventListener("click",function(){goToStep(Number(e.dataset.editStep))})}),()=>{var e=answers?.appointment?.startDate?.split("T")[0];return e?psrBookingDayLabel(e):""}),getHour=()=>{var e=answers?.appointment;return[e?.startDate?.split("T")[1],e?.endDate?.split("T")[1]]},setReviews=()=>{document.getElementById("review-office").textContent=answers?.office?.name,document.getElementById("review-place").textContent=answers?.place?.nome,document.getElementById("review-date").textContent=getDay(),document.getElementById("review-hour").textContent=getHour()[0]+" - "+getHour()[1],document.getElementById("review-service").textContent=answers?.service?.name,document.getElementById("review-details").textContent=answers?.moreDetails,document.getElementById("review-name").textContent=answers?.name,document.getElementById("review-surname").textContent=answers?.surname,document.getElementById("review-email").textContent=answers?.email,document.getElementById("review-phone").textContent=answers?.phone||"Non indicato"},validatePhone=e=>!e||/^[0-9+().\s/-]{6,30}$/.test(e)&&/[0-9]/.test(e),checkMandatoryFields=()=>{if(submitting)return void(btnNext.disabled=!0);if(currentStep===5){for(const [key,id] of [['name','name'],['surname','surname'],['email','email'],['phone','phone']]){answers[key]=document.getElementById(id)?.value||'';}}switch(currentStep){case 1:answers?.privacy?btnNext.disabled=!1:btnNext.disabled=!0;break;case 2:answers?.office&&answers?.place?btnNext.disabled=!1:btnNext.disabled=!0;break;case 3:answers?.appointment?btnNext.disabled=!1:btnNext.disabled=!0;break;case 4:answers?.service?.id&&answers?.moreDetails?btnNext.disabled=!1:btnNext.disabled=!0;break;case 5:answers?.name&&answers?.surname&&answers?.email&&validatePhone(answers?.phone)?btnNext.disabled=!1:btnNext.disabled=!0}};async function successFeedback(result){if(result.booking_pending){document.getElementById('booking-result-title').textContent='Richiesta di appuntamento ricevuta';document.getElementById('booking-result-intro').textContent='Data e orario richiesti:';document.getElementById('booking-result-mail').textContent=result.receipt_sent?'Abbiamo inviato la ricevuta a:':'Ricevuta e-mail non inviata. Conserva il codice e consulta l’esito online.';document.getElementById('booking-pending-info').hidden=false;document.getElementById('booking-result-ticket').textContent=result.ticket;document.querySelector('.booking-confirmation-card').classList.add('booking-awaiting');}document.getElementById("email-recap").innerText=answers?.email,document.getElementById("date-recap").innerText=` ${getDay()} dalle ore ${getHour()[0]} alle ore `+getHour()[1];var e=await getServiceDetail(answers?.service?.id);if(0<e?._dci_servizio_cosa_serve_list?.length||e?._dci_servizio_cosa_serve_introduzione){const t=document.getElementById("needed-recap");t.innerHTML=`
      <p class="font-serif">${psrBookingEscape(e?._dci_servizio_cosa_serve_introduzione)}</p>
    `,0<e?._dci_servizio_cosa_serve_list?.length&&(t.innerHTML+="<ul>",e._dci_servizio_cosa_serve_list.forEach(e=>{t.innerHTML+=`<li>${psrBookingEscape(e)}</li>`}),t.innerHTML+="</ul>")}document.getElementById("office-recap").innerHTML=`
    <a
      href="#"
      class="text-decoration-none"
      >${psrBookingEscape(answers?.office?.name)}</a
    >  
  `,document.getElementById("address-recap").textContent=answers?.place?.nome||'',document.getElementById("form-steps").classList.add("d-none"),document.getElementById("final-step").classList.remove("d-none")}const confirmAppointment=()=>{if(submitting||!psrBookingCheckSelectedSlot())return;if(window.psrCaseTracking&&!window.psrCaseTracking.canSubmit(document.getElementById("email").value)){goToStep(5);window.psrCaseTracking.focusVerification();return;}var alert=document.getElementById("booking-submit-error");if(alert){alert.hidden=true;}setBookingSubmitting(!0);var e,t=new URLSearchParams;for(e in answers)"object"==typeof answers[e]?t.append(e,JSON.stringify(answers[e])):t.append(e,answers[e]);t.append("action","save_appuntamento"),window.psrCaseConfig&&t.append("nonce",window.psrCaseConfig.nonce),fetch(urlConfirm,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded","Cache-Control":"no-cache"},body:t}) .then(async r=>{var data=await r.json();if(!r.ok||!data.success){var error=new Error(data?.data?.message||data?.error?.message||"Invio non riuscito. Riprova.");error.status=r.status;error.code=data?.data?.code;throw error;}return data;}).then(e=>{psrBookingResetSlots();successFeedback(e);var t=document.querySelector("#main-container");t&&t.scrollIntoView({behavior:"smooth"})}).catch(e=>{setBookingSubmitting(!1);if(e.status===422&&e.code==="booking_slot_unavailable"){psrBookingRejectSelectedSlot(e.message);return;}if(!psrBookingCheckSelectedSlot())return;psrBookingRefreshSlots();checkMandatoryFields();var box=document.getElementById("booking-submit-error");if(box){box.textContent=e.message;box.hidden=false;}if(e.status===403&&window.psrCaseTracking){window.psrCaseTracking.checkSession().then(function(){if(!window.psrCaseTracking.canSubmit(document.getElementById("email").value)){goToStep(5);window.psrCaseTracking.focusVerification();}});}})};async function getServiceDetail(e){try{return await fetch(psrBookingRestUrl('wp/v2/servizi/'+encodeURIComponent(e))).then(e=>{if(e.ok)return e.json();throw new Error("HTTP error "+e.status)}).then(e=>e?.cmb2?._dci_servizio_box_cosa_serve).catch(e=>{console.log("err",e)})}catch(e){console.error(e)}}

// Cached pages and child templates can still have the previous service dropdown markup.
const psrBookingServicesStatus=document.getElementById('booking-services-status')||document.createElement('div');
if(!psrBookingServicesStatus.isConnected){
  psrBookingServicesStatus.id='booking-services-status';
  (serviceSelect.closest('.select-wrapper')||serviceSelect).after(psrBookingServicesStatus);
}
let psrBookingOfficeSeq=0,psrBookingSlotSeq=0;
function psrBookingRestUrl(path){
  const root=document.querySelector('link[rel="https://api.w.org/"]')?.href||window.wpRestApi;
  if(!root)throw new Error('Indirizzo API non disponibile');
  const url=new URL(root,document.baseURI);
  if(url.searchParams.has('rest_route')){
    url.searchParams.set('rest_route','/'+path);
  }else{
    url.pathname=url.pathname.replace(/\/?$/,'/')+path;
  }
  return url;
}
async function psrBookingFetch(route,params){
  const paths={sedi:'sedi/ufficio/',servizi:'servizi/ufficio/',appuntamenti:'appuntamenti/ufficio/'};
  const localized=window.psrBookingRoutes?.[route];
  const u=localized?new URL(localized,document.baseURI):psrBookingRestUrl('wp/v2/'+paths[route]);
  for(const [k,v] of Object.entries(params))u.searchParams.set(k,String(v));
  return fetch(u.href,{credentials:'same-origin',cache:'no-store'}).then(r=>{if(!r.ok)throw new Error('HTTP '+r.status);return r.json();});
}
function psrBookingMessage(host,message,retry){
  host.replaceChildren();
  const p=document.createElement('p');p.className='mt-2 mb-0';p.setAttribute('role','status');p.textContent=message;host.appendChild(p);
  if(retry){const b=document.createElement('button');b.type='button';b.className='btn btn-outline-primary btn-sm mt-2';b.textContent='Riprova';b.addEventListener('click',retry);host.appendChild(b);}
}
function psrBookingOfficeChanged(){
  const seq=++psrBookingOfficeSeq;++psrBookingSlotSeq;
  psrBookingResetSlots();
  const id=officeSelect.value, name=officeSelect.options[officeSelect.selectedIndex]?.textContent?.trim()||'';
  saveAnswerByValue('office',id?{id,name}:null);
  const host=document.getElementById('place-cards-wrapper'),services=document.getElementById('motivo-appuntamento'),month=document.getElementById('appointment'),slots=document.getElementById('radio-appointment');
  host.replaceChildren();psrBookingServicesStatus.replaceChildren();services.replaceChildren(new Option('Seleziona opzione',''));services.disabled=true;month.value='';
  document.getElementById('selected-place-card').replaceChildren();psrBookingMessage(slots,'Seleziona un mese per visualizzare gli appuntamenti disponibili.');
  if(!id)return;
  psrBookingMessage(host,'Caricamento delle sedi…');
  psrBookingFetch('sedi',{id}).then(data=>{
    if(seq!==psrBookingOfficeSeq)return;
    if(!Array.isArray(data))throw new Error('Risposta sedi non valida');
    const places=data.filter(p=>Number.isSafeInteger(Number(p.ID))&&Number(p.ID)>0);
    if(!places.length){psrBookingMessage(host,'Nessuna sede disponibile per questo ufficio. Contatta il Comune.',psrBookingOfficeChanged);return;}
    host.replaceChildren();const legend=document.createElement('legend');legend.className='visually-hidden';legend.textContent='Seleziona una sede';host.appendChild(legend);
    for(const p of places){
      const place={nome:String(p.post_title??''),indirizzo:String(p.indirizzo??''),apertura:String(p.apertura??''),id:p.identificativo,wp_id:Number(p.ID)};
      // Treat the HTML returned by the historic API as text, preserving line breaks without executing markup.
      const doc=new DOMParser().parseFromString(place.apertura,'text/html');
      doc.querySelectorAll('script,style,template').forEach(n=>n.remove());
      place.apertura=doc.body.textContent||'';
      const card=document.createElement('div');card.className='cmp-info-radio radio-card';
      card.innerHTML='<div class="card p-3 p-lg-4"><div class="card-header mb-0 p-0"><div class="form-check m-0"><input class="radio-input" name="beneficiaries" type="radio"><label><h3 class="big-title mb-0 pb-0"></h3></label></div></div><div class="card-body p-0"><div class="info-wrapper"><span class="info-wrapper__label">Indirizzo</span><p class="info-wrapper__value"></p></div><div class="info-wrapper"><span class="info-wrapper__label">Apertura</span><p class="info-wrapper__value"></p></div></div></div>';
      const input=card.querySelector('input');input.id='booking-place-'+place.wp_id;input.value=JSON.stringify(place);card.querySelector('label').htmlFor=input.id;
      card.querySelector('h3').textContent=place.nome;
      const fields=card.querySelectorAll('.info-wrapper__value');fields[0].textContent=place.indirizzo;fields[1].textContent=place.apertura;
      input.addEventListener('change',()=>{if(seq!==psrBookingOfficeSeq)return;answers.place=place;setSelectedPlace();checkMandatoryFields();});host.appendChild(card);
    }
    borderCardRadio();
  }).catch(()=>{if(seq===psrBookingOfficeSeq)psrBookingMessage(host,'Impossibile caricare le sedi dell’ufficio. Riprova.',psrBookingOfficeChanged);});
  psrBookingLoadServices(id,seq);
}
function psrBookingLoadServices(id,seq){
  if(seq!==psrBookingOfficeSeq)return;
  const services=document.getElementById('motivo-appuntamento');
  const status=psrBookingServicesStatus;
  services.disabled=true;
  services.replaceChildren(new Option('Caricamento servizi…',''));
  status.replaceChildren();
  psrBookingFetch('servizi',{id}).then(data=>{
    if(seq!==psrBookingOfficeSeq)return;
    if(!Array.isArray(data))throw new Error('Risposta servizi non valida');
    services.replaceChildren(new Option('Seleziona opzione',''));
    for(const s of data){if(Number.isSafeInteger(Number(s.ID))&&Number(s.ID)>0)services.add(new Option(String(s.post_title??''),String(s.ID)));}
    if(services.options.length>1){services.disabled=false;return;}
    services.options[0].textContent='Nessun servizio disponibile';
    psrBookingMessage(status,'Nessun servizio disponibile per questo ufficio. Scegli un altro ufficio o contatta il Comune.');
  }).catch(()=>{
    if(seq!==psrBookingOfficeSeq)return;
    services.options[0].textContent='Servizi non disponibili';
    psrBookingMessage(status,'Impossibile caricare i servizi dell’ufficio.',()=>psrBookingLoadServices(id,seq));
  });
}

const psrBookingRomeClock = new Intl.DateTimeFormat('en-GB', {
  timeZone: 'Europe/Rome', year: 'numeric', month: '2-digit', day: '2-digit',
  hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
});
const psrBookingDayFormatter = new Intl.DateTimeFormat('it-IT', {
  timeZone: 'UTC', weekday: 'long', day: '2-digit', month: 'long', year: 'numeric'
});
const psrBookingSlotHost = document.getElementById('radio-appointment');
const psrBookingCalendar = document.getElementById('booking-calendar-panel');
const psrBookingDays = document.getElementById('booking-calendar-days');
const psrBookingPreviousMonth = document.getElementById('booking-prev-month');
const psrBookingNextMonth = document.getElementById('booking-next-month');
const psrBookingTimesHeading = document.getElementById('booking-times-heading');
const psrBookingSlotNotice = document.getElementById('booking-calendar-status') || document.createElement('p');
if (!psrBookingSlotNotice.isConnected) {
  psrBookingSlotNotice.setAttribute('role','status');
  psrBookingSlotHost.before(psrBookingSlotNotice);
}
const psrBookingEnhanced = !!(psrBookingCalendar && psrBookingDays && psrBookingPreviousMonth && psrBookingNextMonth && psrBookingTimesHeading);
const psrBookingExpiredMessage = 'L’orario selezionato è trascorso. Scegli un altro appuntamento.';
let psrBookingSlotTimer;
let psrBookingSlots = [];
let psrBookingDisplayedMonth = '';
let psrBookingSelectedDay = '';

function psrBookingRomeMinute(now) {
  const parts = Object.fromEntries(psrBookingRomeClock.formatToParts(now).map(part => [part.type, part.value]));
  return parts.year+'-'+parts.month+'-'+parts.day+'T'+parts.hour+':'+parts.minute;
}
function psrBookingDayLabel(date) {
  // Format the civil date without shifting it to the device's timezone.
  return psrBookingDayFormatter.format(new Date(date+'T12:00:00Z'));
}
function psrBookingSlotIsFuture(slot, now, romeMinute) {
  return Number.isSafeInteger(slot.startTimestamp)
    ? slot.startTimestamp * 1000 > now
    : slot.startDate > romeMinute;
}
function psrBookingOpenCalendar() {
  if (!psrBookingEnhanced || appointment.value || !answers.place) return;
  appointment.value = String(Number(psrBookingRomeMinute(Date.now()).slice(5,7)));
  psrBookingMonthChanged();
}
function psrBookingResetSlots() {
  window.clearTimeout(psrBookingSlotTimer);
  psrBookingSlots = [];
  psrBookingSelectedDay = '';
  psrBookingDisplayedMonth = '';
  psrBookingSlotNotice.textContent = '';
  if (psrBookingEnhanced) {
    psrBookingDays.replaceChildren();
    psrBookingTimesHeading.textContent = 'Orari disponibili';
    psrBookingPreviousMonth.disabled = appointment.selectedIndex <= 1;
    psrBookingNextMonth.disabled = appointment.selectedIndex >= appointment.options.length-1;
  }
}
function psrBookingClearChoice(message) {
  answers.appointment = null;
  if (currentStep > 3) {
    goToStep(3);
    appointment.focus({preventScroll:true});
  }
  checkMandatoryFields();
  psrBookingSlotNotice.textContent = message;
}
function psrBookingRejectSelectedSlot(message) {
  const rejected = answers.appointment?.startDate;
  psrBookingClearChoice(message || 'Orario non più disponibile. Scegli un altro appuntamento.');
  psrBookingSlots = psrBookingSlots.filter(slot => slot.startDate !== rejected);
  psrBookingRenderSlots();
  psrBookingRefreshSlots();
}
function psrBookingCheckSelectedSlot() {
  if (!answers.appointment) return true;
  const now = Date.now();
  if (psrBookingSlotIsFuture(answers.appointment,now,psrBookingRomeMinute(now))) return true;
  psrBookingClearChoice(psrBookingExpiredMessage);
  psrBookingRefreshSlots();
  return false;
}
function psrBookingRefreshSlots() {
  window.clearTimeout(psrBookingSlotTimer);
  if (submitting || !psrBookingDisplayedMonth) return;
  const now = Date.now(), civilNow = psrBookingRomeMinute(now);
  if (answers.appointment && !psrBookingSlotIsFuture(answers.appointment,now,civilNow)) {
    psrBookingClearChoice(psrBookingExpiredMessage);
  }
  const oldLength = psrBookingSlots.length;
  psrBookingSlots = psrBookingSlots.filter(slot => psrBookingSlotIsFuture(slot,now,civilNow));
  if (oldLength !== psrBookingSlots.length) psrBookingRenderSlots();
  if (psrBookingSlots.length) {
    psrBookingSlotTimer = window.setTimeout(psrBookingRefreshSlots, 60000 - now % 60000);
  }
}
function psrBookingRenderDays(available) {
  const [year,month] = psrBookingDisplayedMonth.split('-').map(Number);
  const firstWeekday = (new Date(Date.UTC(year,month-1,1)).getUTCDay()+6)%7;
  const daysInMonth = new Date(Date.UTC(year,month,0)).getUTCDate();
  const calendar = document.createDocumentFragment();
  for (let n=0; n<firstWeekday; n++) {
    const blank = document.createElement('span');
    blank.className='booking-calendar-empty';blank.setAttribute('aria-hidden','true');
    calendar.append(blank);
  }
  for (let day=1; day<=daysInMonth; day++) {
    const date = psrBookingDisplayedMonth+'-'+String(day).padStart(2,'0');
    const button = document.createElement('button');
    button.type='button';button.className='booking-calendar-day';
    button.dataset.date=date;button.textContent=String(day);
    button.setAttribute('aria-label',psrBookingDayLabel(date));
    button.setAttribute('aria-pressed',String(date===psrBookingSelectedDay));
    button.disabled=!available.has(date);
    button.addEventListener('click',()=>{
      if (psrBookingSelectedDay===date) return;
      psrBookingSelectedDay=date;answers.appointment=null;
      psrBookingSlotNotice.textContent='';
      psrBookingRenderSlots();checkMandatoryFields();
    });
    calendar.append(button);
  }
  psrBookingDays.replaceChildren(calendar);
}
function psrBookingRenderSlots() {
  const available = new Set(psrBookingSlots.map(slot => slot.startDate.slice(0,10)));
  const focusedDay = document.activeElement?.dataset.date;
  const focusedTime = document.activeElement?.dataset.start;
  if (!available.has(psrBookingSelectedDay)) psrBookingSelectedDay='';
  if (psrBookingEnhanced) {
    psrBookingRenderDays(available);
    psrBookingTimesHeading.textContent = psrBookingSelectedDay ? 'Orari per '+psrBookingDayLabel(psrBookingSelectedDay) : 'Orari disponibili';
  }
  if (!psrBookingSlots.length) {
    psrBookingMessage(psrBookingSlotHost,'Nessun appuntamento disponibile per il mese selezionato.',psrBookingMonthChanged);
  } else if (psrBookingEnhanced && !psrBookingSelectedDay) {
    psrBookingMessage(psrBookingSlotHost,'Seleziona un giorno disponibile per visualizzare gli orari.');
  } else {
    const times = document.createDocumentFragment();
    const legend = document.createElement('legend');
    legend.className='visually-hidden';legend.textContent='Seleziona un orario';times.append(legend);
    for (const slot of psrBookingSlots) {
      const date=slot.startDate.slice(0,10), time=slot.startDate.slice(11);
      if (psrBookingEnhanced && date!==psrBookingSelectedDay) continue;
      const div=document.createElement('div'),input=document.createElement('input'),label=document.createElement('label');
      div.className=psrBookingEnhanced?'radio-body booking-calendar-time':'radio-body border-bottom border-light';
      input.type='radio';input.name='radio';input.id='booking-slot-'+slot.startDate.replace(':','-');input.dataset.start=slot.startDate;
      input.checked=answers.appointment?.startDate===slot.startDate;
      label.htmlFor=input.id;label.textContent=psrBookingEnhanced?time:psrBookingDayLabel(date)+' ore '+time;
      input.addEventListener('change',()=>{
        saveAnswerByValue('appointment',slot);psrBookingSlotNotice.textContent='';
        psrBookingCheckSelectedSlot();
      });
      div.append(input,label);times.append(div);
    }
    psrBookingSlotHost.replaceChildren(times);
  }
  const oldFocus=focusedDay?psrBookingDays?.querySelector('[data-date="'+focusedDay+'"]'):
    focusedTime?psrBookingSlotHost.querySelector('[data-start="'+focusedTime+'"]'):null;
  if(oldFocus&&!oldFocus.disabled)oldFocus.focus({preventScroll:true});
}
function psrBookingMonthChanged(){
  psrBookingResetSlots();
  const seq=++psrBookingSlotSeq,officeSeq=psrBookingOfficeSeq;
  answers.appointment=null;checkMandatoryFields();
  const month=Number(appointment.value),id=answers.office?.id;
  if(!id||month<1||month>12){psrBookingMessage(psrBookingSlotHost,'Seleziona un mese per visualizzare gli appuntamenti disponibili.');return;}
  const today=psrBookingRomeMinute(Date.now());
  const year=Number(appointment.selectedOptions[0]?.dataset.year) || Number(today.slice(0,4))+(month<Number(today.slice(5,7))?1:0);
  const prefix=year+'-'+String(month).padStart(2,'0');
  psrBookingMessage(psrBookingSlotHost,'Caricamento degli orari…');
  psrBookingFetch('appuntamenti',{id,month,year}).then(data=>{
    if(seq!==psrBookingSlotSeq||officeSeq!==psrBookingOfficeSeq)return;
    const rows=Array.isArray(data)?data:data?.[month];
    if(!Array.isArray(rows))throw new Error('Risposta orari non valida');
    const now=Date.now(),romeMinute=psrBookingRomeMinute(now);
    const stamp=/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/;
    psrBookingDisplayedMonth=prefix;
    psrBookingSlots=rows.filter(s=>typeof s?.startDate==='string'&&stamp.test(s.startDate)&&stamp.test(s.endDate)&&s.startDate.startsWith(prefix+'-')&&psrBookingSlotIsFuture(s,now,romeMinute))
      .map(s=>Number.isSafeInteger(s.startTimestamp)?{startDate:s.startDate,endDate:s.endDate,startTimestamp:s.startTimestamp}:{startDate:s.startDate,endDate:s.endDate})
      .sort((a,b)=>a.startDate.localeCompare(b.startDate));
    psrBookingRenderSlots();
    psrBookingRefreshSlots();
  }).catch(()=>{if(seq===psrBookingSlotSeq&&officeSeq===psrBookingOfficeSeq)psrBookingMessage(psrBookingSlotHost,'Impossibile caricare gli orari. Riprova.',psrBookingMonthChanged);});
}
if(psrBookingEnhanced){
  for(const [button,delta] of [[psrBookingPreviousMonth,-1],[psrBookingNextMonth,1]]){
    button.addEventListener('click',()=>{
      const index=appointment.selectedIndex+delta;
      if(index<1 || index>=appointment.options.length)return;
      appointment.selectedIndex=index;psrBookingMonthChanged();
    });
  }
  psrBookingCalendar.classList.add('is-enhanced');
}
document.addEventListener('visibilitychange',()=>{if(!document.hidden)psrBookingRefreshSlots();});
window.addEventListener('pageshow',psrBookingRefreshSlots);
officeSelect.addEventListener('change',psrBookingOfficeChanged);
appointment.addEventListener('change',psrBookingMonthChanged);
