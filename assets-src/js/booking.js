//show green border on selected card
function borderCardRadio() {
  var cardsRadio = document.querySelectorAll(".radio-card");
  var inputsRadio = document.querySelectorAll(".radio-input");

  inputsRadio.forEach(function (inputRadio, indexInput) {
    inputRadio.addEventListener("change", function () {
      cardsRadio.forEach(function (cardRadio, indexCard) {
        if (indexInput == indexCard)
          cardRadio.classList.add("has-border-green");
        else cardRadio.classList.remove("has-border-green");
      });
    });
  });
}

/* Steps Page - Next and Back button */
var content = document.querySelector(".section-wrapper");
var currentStep = 1;
var navscroll = document.querySelector(
  '[data-index="'.concat(currentStep, '"]')
);
var progressBar = document.querySelector(
  '[data-progress="'.concat(currentStep, '"]')
);
// need to define btns globally
var btnNext = content.querySelector(".btn-next-step");
var btnBack = content.querySelector(".btn-back-step");
var submitting = false;

function setBookingSubmitting(isSubmitting) {
  submitting = isSubmitting;

  if (btnNext) {
    btnNext.disabled = isSubmitting;
    btnNext.setAttribute("aria-busy", isSubmitting ? "true" : "false");

    const label = btnNext.querySelector("span");
    if (label) {
      label.innerHTML = isSubmitting
        ? '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Invio in corso...'
        : currentStep == content.querySelectorAll("[data-steps]").length
          ? "Invia"
          : "Avanti";
    }
  }

  if (btnBack) {
    btnBack.disabled = isSubmitting || currentStep == 1;
  }
}

function pageSteps() {
  if (!content) return;
  var btnSave = content.querySelectorAll(".saveBtn");
  navscroll.classList.add("d-lg-block");
  progressBar.classList.remove("d-none");
  btnSave.forEach(function (element) {
    element.classList.add("invisible");
  });

  if (btnNext) {
    btnNext.addEventListener("click", function () {
      openNext();
    });
  }

  if (btnBack) {
    btnBack.addEventListener("click", function () {
      backPrevious();
    });
  }
}

function openNext() {
  if (submitting) return;

  btnBack.disabled = false;
  var btnSave = content.querySelectorAll(".saveBtn");
  var steps = content.querySelectorAll("[data-steps]");
  var nextStep = content.querySelector(
    '[data-steps="'.concat(currentStep + 1, '"]')
  );
  var stepWrapper = content.querySelector("[data-steps].active");
  navscroll.classList.remove("d-lg-block");
  progressBar.classList.remove("d-block");
  progressBar.classList.add("d-none");

  if (currentStep == steps.length) {
    confirmAppointment();
    return;
  } else {
    stepWrapper.classList.add("d-none");
    stepWrapper.classList.remove("active");
    nextStep.classList.add("active");
    nextStep.classList.remove("d-none");
    currentStep = currentStep + 1;
    checkMandatoryFields();
    progressBar = document.querySelector(
      '[data-progress="'.concat(currentStep, '"]')
    );
    progressBar.classList.add("d-block");
    progressBar.classList.remove("d-none");

    if (currentStep <= steps.length) {
      navscroll = document.querySelector(
        '[data-index="'.concat(currentStep, '"]')
      );
      navscroll.classList.add("d-lg-block");
    }

    if (currentStep == steps.length) {
      btnNext.disabled = false;
      content.querySelector(".steppers-btn-confirm span").innerHTML = "Invia";
      btnSave.forEach(function (element) {
        element.classList.remove("invisible");
        element.classList.add("visible");
        setReviews();
      });
    }
  }
}

function backPrevious() {
  btnNext.disabled = false;
  var btnSave = content.querySelectorAll(".saveBtn");
  var steps = content.querySelectorAll("[data-steps]");
  var stepWrapper = content.querySelector("[data-steps].active");
  var previousStep = content.querySelector(
    '[data-steps="'.concat(currentStep - 1, '"]')
  );

  if (currentStep == 1) {
    return;
  } else {
    previousStep.classList.remove("d-none");
    previousStep.classList.add("active");
    stepWrapper.classList.add("d-none");
    stepWrapper.classList.remove("active");
    navscroll.classList.remove("d-lg-block");
    progressBar.classList.add("d-none");
    currentStep = currentStep - 1;
    progressBar = document.querySelector(
      '[data-progress="'.concat(currentStep, '"]')
    );
    progressBar.classList.toggle("d-none");
    content.querySelector(".steppers-btn-confirm span").innerHTML = "Avanti";

    if (currentStep < steps.length) {
      navscroll = document.querySelector(
        '[data-index="'.concat(currentStep, '"]')
      );
      navscroll.classList.add("d-lg-block");
      content.classList.add("offset-lg-1");
    }

    if (currentStep < steps.length) {
      btnSave.forEach(function (element) {
        element.classList.remove("visible");
        element.classList.add("invisible");
      });
    }

    if (currentStep == 1) {
      btnBack.disabled = true;
    }
  }
}

function goToStep(stepNumber) {
  var steps = content.querySelectorAll("[data-steps]");
  if (stepNumber < 1 || stepNumber > steps.length) return;

  var activeStep = content.querySelector("[data-steps].active");
  var targetStep = content.querySelector(
    '[data-steps="'.concat(stepNumber, '"]')
  );
  var btnSave = content.querySelectorAll(".saveBtn");

  if (activeStep) {
    activeStep.classList.add("d-none");
    activeStep.classList.remove("active");
  }
  if (navscroll) navscroll.classList.remove("d-lg-block");
  if (progressBar) progressBar.classList.add("d-none");

  targetStep.classList.remove("d-none");
  targetStep.classList.add("active");
  currentStep = stepNumber;
  progressBar = document.querySelector(
    '[data-progress="'.concat(currentStep, '"]')
  );
  navscroll = document.querySelector(
    '[data-index="'.concat(currentStep, '"]')
  );
  progressBar.classList.remove("d-none");
  progressBar.classList.add("d-block");
  navscroll.classList.add("d-lg-block");
  content.classList.add("offset-lg-1");

  btnBack.disabled = currentStep === 1;
  content.querySelector(".steppers-btn-confirm span").innerHTML =
    currentStep === steps.length ? "Invia" : "Avanti";

  btnSave.forEach(function (element) {
    element.classList.toggle("invisible", currentStep !== steps.length);
    element.classList.toggle("visible", currentStep === steps.length);
  });

  if (currentStep === steps.length) setReviews();
  checkMandatoryFields();

  var heading = document.querySelector(".cmp-hero");
  if (heading) heading.scrollIntoView({ behavior: "smooth", block: "start" });
}

pageSteps();

/* Define an empty object to collect answers */
const answers = {};

const encodeObject = (obj) => encodeURIComponent(JSON.stringify(obj));
const decodeObj = (str) => JSON.parse(decodeURIComponent(str));

const saveAnswerByValue = (key, value, toBeDecoded = false) => {
  if (key == "office") {
    for (const answerKey in answers) {
      if (answerKey !== "privacy") delete answers[answerKey];
    }
  }
  if (toBeDecoded) {
    const newValue = decodeObj(value);
    answers[key] = newValue;
  } else answers[key] = value;
  checkMandatoryFields();
};
const saveAnswerById = (key, id, callback) => {
  const value = document.getElementById(id)?.value;
  answers[key] = JSON.parse(value);
  if (typeof callback == "function") callback();
  checkMandatoryFields();
};

/* Privacy - Step 1 */
const privacyConsent = document.getElementById("booking-privacy-consent");
privacyConsent.addEventListener("change", () => {
  saveAnswerByValue("privacy", privacyConsent.checked ? "1" : "");
});

/* Get Luoghi by Unità organizzativa - Step 2 */
const officeSelect = document.getElementById("office-choice");
const appointment = document.getElementById('appointment');
let psrBookingOfficeSeq=0,psrBookingSlotSeq=0;
function psrBookingFetch(route,params){
  const paths={sedi:'sedi/ufficio/',servizi:'servizi/ufficio/',appuntamenti:'appuntamenti/ufficio/'};
  const base=window.psrBookingRoutes?.[route]||(window.wpRestApi?window.wpRestApi+'wp/v2/'+paths[route]:'');
  if(!base)return Promise.reject(new Error('Indirizzo API non disponibile'));
  const u=new URL(base,window.location.href);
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
  const id=officeSelect.value, name=officeSelect.options[officeSelect.selectedIndex]?.textContent?.trim()||'';
  saveAnswerByValue('office',id?{id,name}:null);
  const host=document.getElementById('place-cards-wrapper'),services=document.getElementById('motivo-appuntamento'),month=document.getElementById('appointment'),slots=document.getElementById('radio-appointment');
  host.replaceChildren();services.replaceChildren(new Option('Seleziona opzione',''));services.disabled=true;month.value='';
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
  psrBookingFetch('servizi',{id}).then(data=>{
    if(seq!==psrBookingOfficeSeq)return;
    if(!Array.isArray(data))throw new Error('Risposta servizi non valida');
    for(const s of data){if(Number.isSafeInteger(Number(s.ID))&&Number(s.ID)>0)services.add(new Option(String(s.post_title??''),String(s.ID)));}
    services.disabled=false;
    if(services.options.length===1)services.options[0].textContent='Nessun servizio disponibile';
  }).catch(()=>{if(seq===psrBookingOfficeSeq){services.options[0].textContent='Caricamento servizi non riuscito';services.disabled=false;}});
}
function psrBookingMonthChanged(){
  const seq=++psrBookingSlotSeq,officeSeq=psrBookingOfficeSeq,host=document.getElementById('radio-appointment');
  answers.appointment=null;checkMandatoryFields();
  const selectedMonth=Number(appointment.value),id=answers.office?.id;
  if(!id||selectedMonth<1||selectedMonth>12){psrBookingMessage(host,'Seleziona un mese per visualizzare gli appuntamenti disponibili.');return;}
  const now=new Date(),year=selectedMonth<now.getMonth()+1?now.getFullYear()+1:now.getFullYear();
  psrBookingMessage(host,'Caricamento degli orari…');
  psrBookingFetch('appuntamenti',{id,month:selectedMonth,year}).then(data=>{
    if(seq!==psrBookingSlotSeq||officeSeq!==psrBookingOfficeSeq)return;
    const rows=Array.isArray(data)?data:data?.[selectedMonth];
    if(!Array.isArray(rows))throw new Error('Risposta orari non valida');
    const valid=rows.filter(s=>typeof s?.startDate==='string'&&typeof s?.endDate==='string'&&/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(s.startDate)&&/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(s.endDate));
    // The municipal server already filters past slots in its configured timezone.
    if(!valid.length){psrBookingMessage(host,'Nessun appuntamento disponibile per il mese selezionato.');return;}
    host.replaceChildren();const legend=document.createElement('legend');legend.className='visually-hidden';legend.textContent='Seleziona un giorno e orario';host.appendChild(legend);
    valid.forEach((s,i)=>{const div=document.createElement('div');div.className='radio-body border-bottom border-light';
      const input=document.createElement('input');input.type='radio';input.name='radio';input.id='booking-slot-'+i;
      const label=document.createElement('label');label.htmlFor=input.id;label.className='text-capitalize';label.textContent=new Date(s.startDate.split('T')[0]+'T12:00:00').toLocaleDateString('it-IT',{weekday:'long',day:'2-digit',month:'long',year:'numeric'})+' ore '+s.startDate.split('T')[1];
      input.addEventListener('change',()=>{if(seq!==psrBookingSlotSeq)return;saveAnswerByValue('appointment',{startDate:s.startDate,endDate:s.endDate});});div.append(input,label);host.appendChild(div);
    });
  }).catch(()=>{if(seq===psrBookingSlotSeq&&officeSeq===psrBookingOfficeSeq)psrBookingMessage(host,'Impossibile caricare gli orari. Riprova.',psrBookingMonthChanged);});
}

officeSelect.addEventListener('change',psrBookingOfficeChanged);appointment.addEventListener('change',psrBookingMonthChanged);

/* Get selected office */
const setSelectedPlace = () => {
  const place = answers?.place;
  document.querySelector("#selected-place-card").innerHTML = `  
  <div class="cmp-info-summary bg-white mb-4 mb-lg-30 p-4">
  <div class="card">
      <div
      class="card-header border-bottom border-light p-0 mb-0 d-flex justify-content-between d-flex justify-content-end"
      >
      <h3 class="title-large-semi-bold mb-3">
        ${place?.nome}
      </h3>
      </div>

      <div class="card-body p-0">
      <div class="single-line-info border-light">
          <div class="text-paragraph-small">Indirizzo</div>
          <div class="border-light">
          <p class="data-text">
            ${place?.indirizzo}
          </p>
          </div>
      </div>
      <div class="single-line-info border-light">
          <div class="text-paragraph-small">Apertura</div>
          <div class="border-light">
          <p class="data-text">
            ${place?.apertura}
          </p>
          </div>
      </div>
      </div>
      <div class="card-footer p-0"></div>
  </div>
  </div>
</div>
  `;
};

/* Step 3 */
const serviceSelect = document.getElementById("motivo-appuntamento");
serviceSelect.addEventListener("change", () => {
  const id = serviceSelect?.value;
  const name = serviceSelect?.querySelector(`[value="${id}"]`)?.innerText;
  saveAnswerByValue("service", encodeObject({ id, name }), true);
});

const moreDetailsText = document.getElementById("form-details");
moreDetailsText.addEventListener("input", () => {
  saveAnswerByValue("moreDetails", moreDetailsText?.value);
});

/* Step 4 */
const nameInput = document.getElementById("name");
nameInput.addEventListener("input", () => {
  saveAnswerByValue("name", nameInput?.value);
});

const surnameInput = document.getElementById("surname");
surnameInput.addEventListener("input", () => {
  saveAnswerByValue("surname", surnameInput?.value);
});

const emailInput = document.getElementById("email");
emailInput.addEventListener("input", () => {
  saveAnswerByValue("email", emailInput?.value);
});

const phoneInput = document.getElementById("phone");
phoneInput.addEventListener("input", () => {
  saveAnswerByValue("phone", phoneInput?.value);
});

const editButtons = content.querySelectorAll(".booking-edit-step");
editButtons.forEach(function (button) {
  button.addEventListener("click", function () {
    goToStep(Number(button.dataset.editStep));
  });
});

/* Step 6 */
const getDay = () => {
  const day = answers?.appointment?.startDate?.split("T")[0];
  return new Date(day).toLocaleString([], {
    weekday: "long",
    day: "2-digit",
    month: "long",
    year: "numeric",
  });
};

const getHour = () => {
  const dates = answers?.appointment;
  return [dates?.startDate?.split("T")[1], dates?.endDate?.split("T")[1]];
};

const setReviews = () => {
  //set all values
  document.getElementById("review-office").innerHTML = answers?.office?.name;
  document.getElementById("review-place").innerHTML = answers?.place?.nome;
  document.getElementById("review-date").innerHTML = getDay();
  document.getElementById("review-hour").innerHTML = `${getHour()[0]} - ${
    getHour()[1]
  }`;
  document.getElementById("review-service").innerHTML = answers?.service?.name;
  document.getElementById("review-details").innerHTML = answers?.moreDetails;
  document.getElementById("review-name").innerHTML = answers?.name;
  document.getElementById("review-surname").innerHTML = answers?.surname;
  document.getElementById("review-email").innerHTML = answers?.email;
  document.getElementById("review-phone").innerHTML =
    answers?.phone || "Non indicato";
};

/* Check mandatory fields */
const validatePhone = (phone) =>
  !phone || (/^[0-9+().\s/-]{6,30}$/.test(phone) && /[0-9]/.test(phone));

const checkMandatoryFields = () => {
  if (submitting) {
    btnNext.disabled = true;
    return;
  }

  switch (currentStep) {
    case 1:
      if (answers?.privacy) btnNext.disabled = false;
      else btnNext.disabled = true;
      break;

    case 2:
      if (answers?.office && answers?.place) btnNext.disabled = false;
      else btnNext.disabled = true;
      break;

    case 3:
      if (answers?.appointment) btnNext.disabled = false;
      else btnNext.disabled = true;
      break;

    case 4:
      if (answers?.service && answers?.moreDetails) btnNext.disabled = false;
      else btnNext.disabled = true;
      break;

    case 5:
      if (
        answers?.name &&
        answers?.surname &&
        answers?.email &&
        validatePhone(answers?.phone)
      )
        btnNext.disabled = false;
      else btnNext.disabled = true;
      break;

    default:
      break;
  }
};

/* confirm appointment - Submit */

async function successFeedback() {
  document.getElementById("email-recap").innerText = answers?.email;
  document.getElementById("date-recap").innerText = ` ${getDay()} dalle ore ${
    getHour()[0]
  } alle ore ${getHour()[1]}`;
  //service
  const service = await getServiceDetail(answers?.service?.id);
  if (service?._dci_servizio_cosa_serve_list?.length > 0 || service?._dci_servizio_cosa_serve_introduzione) {
    const neededBox = document.getElementById("needed-recap");
    neededBox.innerHTML = `
      <p class="font-serif">${service?._dci_servizio_cosa_serve_introduzione}</p>
    `;
    if (service?._dci_servizio_cosa_serve_list?.length > 0) {
      neededBox.innerHTML += "<ul>";
      service._dci_servizio_cosa_serve_list.forEach((item) => {
        neededBox.innerHTML += `<li>${item}</li>`;
      });
      neededBox.innerHTML += "</ul>";
    }
  }
  //office
  document.getElementById("office-recap").innerHTML = `
    <a
      href="#"
      class="text-decoration-none"
      >${answers?.office?.name}</a
    >  
  `;
  document.getElementById("address-recap").innerHTML = answers?.place?.nome;

  // show final step
  document.getElementById("form-steps").classList.add("d-none");
  document.getElementById("final-step").classList.remove("d-none");
}

const confirmAppointment = () => {
  if (submitting) return;

  setBookingSubmitting(true);
  const body = new URLSearchParams();

  for (var key in answers) {
    if (typeof answers[key] == "object") {
      body.append(key, JSON.stringify(answers[key]));
    } else body.append(key, answers[key]);
  }
  body.append("action", "save_appuntamento");

  // modificare l'url se si vuole integrare con un servizio esterno
  fetch(urlConfirm, {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded",
      "Cache-Control": "no-cache",
    },
    body,
  })
    .then((response) => {
      if (!response.ok) {
        throw new Error("HTTP error " + response.status);
      }
      return response.json();
    })
    .then((data) => {
      /* show success message */
      successFeedback();
      /* scroll to top of page */
      const mainContainer = document.querySelector("#main-container");
      if (mainContainer) mainContainer.scrollIntoView({ behavior: "smooth" });
    })
    .catch((err) => {
      setBookingSubmitting(false);
      checkMandatoryFields();
      console.log("err", err);
    });
};

async function getServiceDetail(id) {
  try {
    const res = await fetch(`${window.wpRestApi}wp/v2/servizi/${id}`)
      .then((response) => {
        if (!response.ok) {
          throw new Error("HTTP error " + response.status);
        }
        return response.json();
      })
      .then((data) => {
        return data?.cmb2?._dci_servizio_box_cosa_serve;
      })
      .catch((err) => {
        console.log("err", err);
      });

    return res;
  } catch (e) {
    console.error(e);
  }
}
