(function () {
  'use strict';

  var content = document.querySelector('.container-assistenza');
  if (!content || typeof data_assistenza === 'undefined') return;

  var steps = Array.prototype.slice.call(content.querySelectorAll('[data-steps]'));
  var btnNext = content.querySelector('.btn-next-step');
  var btnBack = content.querySelector('.btn-back-step');
  var errorBox = document.getElementById('assistance-error');
  var successBox = document.getElementById('assistance-success');
  var currentStep = 1;
  var submitting = false;
  var photos = [];
  var photoBusy = false;
  var previewUrls = [];

  function renderPhotos(message) {
    var status = getEl('report-photo-status');
    var previews = getEl('report-photo-previews');
    var camera = getEl('report-camera');
    var cameraButton = getEl('report-camera-button');
    var gallery = getEl('report-gallery-button');
    var pdfButton = getEl('report-pdf-button');
    if (!previews || !status) return;
    previewUrls.forEach(function (url) { URL.revokeObjectURL(url); });
    previewUrls = [];
    previews.textContent = '';
    photos.forEach(function (blob, index) {
      var col = document.createElement('div');
      col.className = 'col-6 col-md-4';
      var img;
      if (blob.type === 'application/pdf') {
        img = document.createElement('div');
        img.className = 'border rounded bg-white p-3 text-break';
        img.textContent = 'PDF · ' + Math.ceil(blob.size / 1024) + ' KB';
      } else {
        img = document.createElement('img');
        img.className = 'img-fluid rounded w-100';
        img.style.height = '130px';
        img.style.objectFit = 'contain';
        img.alt = 'Immagine allegata ' + (index + 1);
        var url = URL.createObjectURL(blob);
        previewUrls.push(url);
        img.src = url;
      }
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-link p-0 mt-1';
      btn.textContent = 'Rimuovi';
      btn.setAttribute('aria-label', 'Rimuovi allegato ' + (index + 1));
      btn.disabled = photoBusy || submitting;
      btn.addEventListener('click', function () {
        if (photoBusy || submitting) return;
        photos.splice(index, 1);
        renderPhotos();
      });
      col.appendChild(img); col.appendChild(btn); previews.appendChild(col);
    });
    var ready = gallery ? photos.length + '/3 allegati pronti per l’invio.' : 'PDF pronto per l’invio.';
    status.textContent = message || (photos.length ? ready : 'Nessun allegato selezionato.');
    if (camera) camera.disabled = photoBusy || submitting || photos.length >= 3;
    if (cameraButton) cameraButton.disabled = photoBusy || submitting || photos.length >= 3;
    if (gallery) gallery.disabled = photoBusy || submitting || photos.length >= 3;
    if (pdfButton) pdfButton.disabled = photoBusy || submitting || photos.length >= 3 || photos.some(function (b) { return b.type === 'application/pdf'; });
    updateNextState();
    if (currentStep === steps.length) updateSummary();
  }

  function preparePhoto(file) {
    return new Promise(function (resolve, reject) {
      if (!file || !file.size || file.size > 25 * 1024 * 1024) {
        reject(new Error('Scegli un’immagine di massimo 25 MB.')); return;
      }
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        URL.revokeObjectURL(url);
        try {
          if (!img.naturalWidth || !img.naturalHeight) throw new Error('Immagine non valida.');
          var scale = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
          var canvas = document.createElement('canvas');
          canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
          canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
          var ctx = canvas.getContext('2d');
          if (!ctx || !canvas.toBlob) throw new Error('Conversione immagine non disponibile.');
          ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
          ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
          canvas.toBlob(function (blob) {
            if (!blob || blob.type !== 'image/jpeg' || blob.size > 2 * 1024 * 1024) {
              reject(new Error('Immagine troppo grande. Scegline un’altra.')); return;
            }
            resolve(blob);
          }, 'image/jpeg', 0.82);
        } catch (error) { reject(error); }
      };
      img.onerror = function () {
        URL.revokeObjectURL(url);
        reject(new Error('Formato non leggibile dal browser. Prova JPEG, PNG o WebP.'));
      };
      img.src = url;
    });
  }

  function pickPhotos(event) {
    var files = Array.prototype.slice.call(event.target.files || []);
    event.target.value = '';
    if (!files.length || photoBusy || submitting) return;
    if (files.length + photos.length > 3) {
      renderPhotos('Puoi allegare al massimo 3 file.'); return;
    }
    photoBusy = true;
    renderPhotos('Preparazione immagini…');
    var prepared = [];
    var chain = Promise.resolve();
    files.forEach(function (file) {
      chain = chain.then(function () { return preparePhoto(file); }).then(function (blob) { prepared.push(blob); });
    });
    chain.then(function () {
      photos = photos.concat(prepared);
      photoBusy = false; renderPhotos();
    }).catch(function (error) {
      photoBusy = false;
      renderPhotos(error.message || 'Impossibile leggere le immagini. Riprova.');
    });
  }

  function pickPdf(event) {
    var file = (event.target.files || [])[0];
    event.target.value = '';
    if (!file || photoBusy || submitting) return;
    if (photos.length >= 3 || photos.some(function (b) { return b.type === 'application/pdf'; })) {
      renderPhotos('Massimo 3 allegati, di cui un solo PDF.'); return;
    }
    if (!file.size || file.size > 2 * 1024 * 1024 || !/\.pdf$/i.test(file.name)) {
      renderPhotos('Scegli un documento PDF di massimo 2 MB.'); return;
    }
    // Non mostrare anteprime PDF né aprire il file nel browser.
    var reader = new FileReader();
    photoBusy = true; renderPhotos('Verifica documento…');
    reader.onload = function () {
      photoBusy = false;
      if (reader.result !== '%PDF-') { renderPhotos('Il file non è un PDF valido.'); return; }
      photos.push(new Blob([file], {type: 'application/pdf'}));
      renderPhotos();
    };
    reader.onerror = function () { photoBusy = false; renderPhotos('Impossibile leggere il PDF.'); };
    reader.onabort = reader.onerror;
    reader.readAsText(file.slice(0, 5));
  }



  function getEl(id) {
    return document.getElementById(id);
  }

  function getValue(id) {
    var el = getEl(id);
    return el ? (el.value || '').trim() : '';
  }

  function getSelectedText(id) {
    var select = getEl(id);
    if (!select || select.selectedIndex < 0 || !select.value) return '';
    return (select.options[select.selectedIndex].text || '').trim();
  }

  function decodeHtmlEntities(value) {
    var textarea = document.createElement('textarea');
    textarea.innerHTML = value || '';
    return textarea.value;
  }

  function validateEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
  }

  function validatePhone(phone) {
    return !phone || (/^[0-9+().\s/-]{6,30}$/.test(phone) && /[0-9]/.test(phone));
  }

  function setText(id, value, fallback) {
    var el = getEl(id);
    if (el) el.textContent = value || fallback || 'Non indicato';
  }

  function setProgress() {
    var progresses = document.querySelectorAll('[data-progress]');
    for (var i = 0; i < progresses.length; i++) {
      progresses[i].classList.toggle('d-none', Number(progresses[i].getAttribute('data-progress')) !== currentStep);
    }

    var indexes = document.querySelectorAll('[data-index-step]');
    for (var j = 0; j < indexes.length; j++) {
      indexes[j].classList.toggle('d-none', Number(indexes[j].getAttribute('data-index-step')) !== currentStep);
    }
  }

  function updateSummary() {
    setText('review-category', getSelectedText('category'));
    setText('review-service', getSelectedText('service'));
    setText('review-description', getValue('description'));
    setText('review-photos',photos.length?photos.length+' allegati':'Nessun allegato');
    setText('review-name', getValue('name'));
    setText('review-surname', getValue('surname'));
    setText('review-email', getValue('email'));
    setText('review-phone', getValue('phone'));
  }

  function isStepValid(step) {
    if (step === 1) {
      return Boolean(getEl('privacy') && getEl('privacy').checked);
    }

    if (step === 2) {
      return Boolean(getValue('category') && getValue('service') && getValue('description'));
    }

    if (step === 3) {
      return Boolean(
        getValue('name') &&
        getValue('surname') &&
        validateEmail(getValue('email')) &&
        validatePhone(getValue('phone'))
      );
    }

    return true;
  }

  function updateNextState() {
    if (!btnNext) return;
    btnNext.disabled = submitting || photoBusy || !isStepValid(currentStep);
  }

  function updateButtons() {
    if (!btnNext || !btnBack) return;
    btnBack.disabled = submitting || currentStep === 1;

    var label = btnNext.querySelector('span');
    if (label) {
      if (submitting) {
        label.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Invio in corso...';
      } else {
        label.textContent = currentStep === steps.length ? 'Invia richiesta' : 'Avanti';
      }
    }
    btnNext.setAttribute('aria-busy', submitting ? 'true' : 'false');
    updateNextState();
  }

  function showError(message) {
    if (!errorBox) return;
    errorBox.textContent = message;
    errorBox.classList.remove('d-none');
    errorBox.focus();
  }

  function clearError() {
    if (!errorBox) return;
    errorBox.textContent = '';
    errorBox.classList.add('d-none');
  }

  function goToStep(stepNumber, shouldScroll) {
    if (stepNumber < 1 || stepNumber > steps.length) return;

    for (var i = 0; i < steps.length; i++) {
      var isActive = Number(steps[i].getAttribute('data-steps')) === stepNumber;
      steps[i].classList.toggle('d-none', !isActive);
      steps[i].classList.toggle('active', isActive);
    }

    currentStep = stepNumber;
    if (currentStep === steps.length) updateSummary();
    clearError();
    setProgress();
    updateButtons();

    if (shouldScroll !== false) {
      var heading = document.querySelector('.cmp-hero');
      if (heading) heading.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  function submitRequest() {
    if (submitting || photoBusy) return;
    if(window.psrCaseTracking && !window.psrCaseTracking.canSubmit(getValue('email'))){goToStep(3);showError('Verifica prima la tua e-mail.');window.psrCaseTracking.focusVerification();return;}

    submitting = true;
    clearError();
    updateButtons();

    var body = photos.length?new FormData():new URLSearchParams();
    body.append('action', 'save_richiesta_assistenza');
    body.append('title', 'ticket_' + new Date().toISOString());
    body.append('nome', getValue('name'));
    body.append('cognome', getValue('surname'));
    body.append('email', getValue('email'));
    body.append('telefono', getValue('phone'));
    body.append('categoria_servizio', getValue('category'));
    body.append('servizio', getSelectedText('service'));
    body.append('dettagli', getValue('description'));
    body.append('privacyChecked', getEl('privacy') && getEl('privacy').checked ? '1' : '0');

    if(window.psrCaseConfig)body.append('nonce',window.psrCaseConfig.nonce);
    if(window.psrCaseTracking)window.psrCaseTracking.appendGPS(body);
    if(photos.length){body.append('report_photo_count',String(photos.length));photos.forEach(function(blob,i){var pdf=blob.type==='application/pdf';body.append('report_photo_'+i,blob,(pdf?'documento-':'foto-')+(i+1)+(pdf?'.pdf':'.jpg'));});}
    var headers={'Cache-Control':'no-cache'};
    if(!photos.length)headers['Content-Type']='application/x-www-form-urlencoded; charset=UTF-8';
    fetch(data_assistenza.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: headers,
      body: photos.length?body:body.toString()
    })
      .then(function (response) {
        return response.json().catch(function () {
          throw new Error('Il server ha restituito una risposta non valida.');
        }).then(function (result) {
          if (!response.ok || !result || !result.success) {
            var err=new Error(result&&result.data&&result.data.message?result.data.message:'Non è stato possibile inviare la richiesta.');err.status=response.status;throw err;
          }
          return result;
        });
      })
      .then(function (result) {
        setText('assistance-ticket',result.title||'');
        if(window.psrCaseTracking)window.psrCaseTracking.receipt(result);
        var formSteps = getEl('assistance-form-steps');
        if (formSteps) formSteps.classList.add('d-none');
        setText('assistance-email-recap', getValue('email'), '');
        if (successBox) {
          successBox.classList.remove('d-none');
          successBox.focus();
          successBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      })
      .catch(function (error) {
        submitting = false;
        updateButtons();
        showError(error.message || 'Si è verificato un errore. Riprova tra qualche istante.');
        if(window.psrCaseTracking && error.status===403){window.psrCaseTracking.checkSession().then(function(){if(!window.psrCaseTracking.canSubmit(getValue('email'))){goToStep(3);showError('Verifica e-mail scaduta. Richiedi un nuovo codice.');window.psrCaseTracking.focusVerification();}});}
      });
  }

  var selectCategoria = getEl('category');
  var selectServizio = getEl('service');

  var serviceStatus = getEl('assistance-service-status');
  var serviceRetry = getEl('assistance-service-retry');
  var serviceContact = getEl('assistance-service-contact');
  var serviceRequest = null;

  // Older cached copies of the form lack the status, retry and contacts controls.
  if (selectCategoria && selectServizio) {
    var serviceWrapper = selectServizio.parentElement;
    if (!serviceStatus) {
      serviceStatus = document.createElement('p');
      serviceStatus.id = 'assistance-service-status';
      serviceStatus.className = 'small mb-1';
      serviceStatus.setAttribute('role', 'status');
      serviceWrapper.appendChild(serviceStatus);
      selectServizio.setAttribute('aria-describedby', serviceStatus.id);
      if (selectCategoria.options.length < 2) {
        serviceStatus.textContent = 'Il Comune non ha ancora pubblicato categorie di servizio per questo modulo.';
      }
    }
    if (!serviceContact) {
      serviceContact = document.createElement('a');
      serviceContact.id = 'assistance-service-contact';
      serviceContact.href = '#footer';
      serviceContact.textContent = 'Consulta i contatti del Comune';
      serviceContact.hidden = selectCategoria.options.length > 1;
      serviceWrapper.appendChild(serviceContact);
    }
    if (!serviceRetry) {
      serviceRetry = document.createElement('button');
      serviceRetry.type = 'button';
      serviceRetry.id = 'assistance-service-retry';
      serviceRetry.className = 'btn btn-outline-primary btn-sm';
      serviceRetry.textContent = 'Riprova a caricare i servizi';
      serviceRetry.hidden = true;
      serviceWrapper.appendChild(serviceRetry);
    }
  }

  function catalogUrl() {
    if (data_assistenza.servicesUrl) return new URL(data_assistenza.servicesUrl, document.baseURI);
    var discovery = document.querySelector('link[rel="https://api.w.org/"]');
    var root = discovery ? discovery.href : window.wpRestApi;
    if (typeof root !== 'string' || !root) throw new Error('service-list');
    var url = new URL(root, document.baseURI);
    if (url.searchParams.has('rest_route')) {
      url.searchParams.set('rest_route', '/wp/v2/servizi');
    } else {
      url.pathname = url.pathname.replace(/\/$/, '') + '/wp/v2/servizi';
    }
    return url;
  }

  async function loadCategoryServices() {
    if (serviceRequest) serviceRequest.abort();
    serviceRequest = null;

    var category = selectCategoria.value;
    selectServizio.options.length = 1;
    selectServizio.value = '';
    selectServizio.disabled = true;
    serviceRetry.hidden = true;
    serviceContact.hidden = true;
    serviceStatus.textContent = '';
    updateNextState();
    if (!category) return;

    var controller = new AbortController();
    serviceRequest = controller;
    var timer = window.setTimeout(function () { controller.abort(); }, 20000);
    serviceStatus.textContent = 'Caricamento dei servizi…';
    try {
      var url = catalogUrl();
      url.searchParams.set('categorie_servizio', category);
      url.searchParams.set('per_page', '100');
      url.searchParams.set('_fields', 'title');
      url.searchParams.set('orderby', 'id');
      url.searchParams.set('order', 'asc');
      var names = [];
      var page = 1;
      var pages;
      do {
        url.searchParams.set('page', String(page));
        var response = await fetch(url.toString(), {signal: controller.signal});
        if (!response.ok) throw new Error('service-list');
        var services = await response.json();
        if (!Array.isArray(services)) throw new Error('service-list');
        services.forEach(function (service) {
          var title = service && service.title && service.title.rendered;
          if (title) names.push(decodeHtmlEntities(title));
        });
        pages = Number(response.headers.get('X-WP-TotalPages')) || 1;
        page++;
      } while (page <= pages && serviceRequest === controller);
      if (serviceRequest !== controller) return;
      if (!names.length) {
        serviceStatus.textContent = 'Nessun servizio disponibile per questa categoria. Scegli un’altra categoria o contatta il Comune.';
        serviceContact.hidden = false;
      } else {
        names.sort(function (a, b) { return a.localeCompare(b, 'it'); });
        names.forEach(function (name) { selectServizio.add(new Option(name, name)); });
        serviceStatus.textContent = '';
        selectServizio.disabled = false;
      }
    } catch (error) {
      if (serviceRequest !== controller) return;
      serviceStatus.textContent = 'Caricamento dei servizi non riuscito. Riprova o scegli un’altra categoria.';
      serviceRetry.hidden = false;
      serviceContact.hidden = false;
    } finally {
      window.clearTimeout(timer);
      if (serviceRequest === controller) {
        serviceRequest = null;
        updateNextState();
      }
    }
  }

  if (selectCategoria && selectServizio) {
    selectCategoria.addEventListener('change', loadCategoryServices);
    serviceRetry.addEventListener('click', loadCategoryServices);
    if (selectCategoria.value) loadCategoryServices();
  }

  if (btnNext) {
    btnNext.addEventListener('click', function () {
      if (!isStepValid(currentStep)) {
        showError('Controlla i campi obbligatori prima di proseguire.');
        return;
      }

      if(currentStep===3 && window.psrCaseTracking && !window.psrCaseTracking.canSubmit(getValue('email'))){showError('Verifica prima la tua e-mail.');window.psrCaseTracking.focusVerification();return;}
      if (currentStep === steps.length) {
        submitRequest();
        return;
      }

      goToStep(currentStep + 1);
    });
  }

  if (btnBack) {
    btnBack.addEventListener('click', function () {
      if (!submitting && currentStep > 1) goToStep(currentStep - 1);
    });
  }

  var editButtons = content.querySelectorAll('.report-edit-step');
  for (var i = 0; i < editButtons.length; i++) {
    editButtons[i].addEventListener('click', function () {
      goToStep(Number(this.getAttribute('data-edit-step')));
    });
  }

  var fields = [
    'privacy',
    'category',
    'service',
    'description',
    'name',
    'surname',
    'email',
    'phone'
  ];

  for (var j = 0; j < fields.length; j++) {
    var field = getEl(fields[j]);
    if (!field) continue;
    field.addEventListener(field.tagName === 'SELECT' || field.type === 'checkbox' ? 'change' : 'input', function () {
      clearError();
      updateNextState();
      if (currentStep === steps.length) updateSummary();
    });
  }

  var description = getEl('description');
  var counter = getEl('assistance-description-counter');
  if (description && counter) {
    description.addEventListener('input', function () {
      counter.textContent = description.value.length + '/600';
    });
  }

  var gallery = getEl('report-gallery');
  var camera = getEl('report-camera');
  var cameraBox = getEl('report-camera-box');
  var cameraButton = getEl('report-camera-button');
  var galleryButton = getEl('report-gallery-button');
  if (camera && cameraBox) {
    cameraBox.hidden = !(('ontouchstart' in window) || navigator.maxTouchPoints > 0 || (window.matchMedia && window.matchMedia('(pointer:coarse)').matches));
    camera.addEventListener('change', pickPhotos);
    if (cameraButton) cameraButton.addEventListener('click', function () {
      if (camera.disabled || photoBusy || submitting || photos.length >= 3) return;
      if (typeof window.psrCapturePhoto !== 'function') {
        renderPhotos('Fotocamera non caricata. Aggiorna la pagina oppure usa Scegli immagini.');
        return;
      }
      var nativeSelected = false;
      photoBusy = true;
      renderPhotos('Apertura fotocamera…');
      window.psrCapturePhoto(function () {
        nativeSelected = true;
        photoBusy = false;
        renderPhotos();
        camera.value = '';
        camera.click();
      }).then(function (blob) {
        if (nativeSelected) return;
        photoBusy = false;
        if (blob) pickPhotos({target: {files: [blob], value: ''}});
        else renderPhotos();
      }).catch(function (error) {
        photoBusy = false;
        renderPhotos(error.message || 'Fotocamera non disponibile.');
      });
    });
  }
  if (gallery && galleryButton) {
    galleryButton.addEventListener('click', function () { if (!photoBusy && !submitting) gallery.click(); });
    gallery.addEventListener('change', pickPhotos);
  }
  var pdfInput = getEl('report-pdf');
  var pdfButton = getEl('report-pdf-button');
  if (pdfInput && pdfButton) {
    pdfButton.addEventListener('click', function () { if (!photoBusy && !submitting) pdfInput.click(); });
    pdfInput.addEventListener('change', pickPdf);
  }
  goToStep(1, false);
})();
