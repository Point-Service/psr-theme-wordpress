/* PSR: fotocamera esplicita, errori visibili e gestione del ciclo dei permessi. */
(function(){
  'use strict';
  function stop(s){if(s)s.getTracks().forEach(function(t){t.stop();});}
  function element(tag,text,cls){var e=document.createElement(tag);if(text)e.textContent=text;if(cls)e.className=cls;return e;}
  function errorMessage(e){
    switch(e&&e.name){
      case 'NotAllowedError': case 'PermissionDeniedError': case 'SecurityError':
        return 'Accesso alla fotocamera negato. Consenti il permesso nelle impostazioni del browser o dell’app e premi Riprova. In alternativa, chiudi questa finestra e premi Scegli immagini per allegare foto già presenti nella galleria del dispositivo.';
      case 'NotFoundError': case 'DevicesNotFoundError': return 'Nessuna fotocamera disponibile.';
      case 'NotReadableError': case 'TrackStartError': return 'Fotocamera occupata o non accessibile. Chiudi altre app che la utilizzano e riprova.';
      default:return 'Impossibile avviare la fotocamera. Riprova oppure apri il servizio nel browser di sistema.';
    }
  }
  window.psrCapturePhoto=function(openNative){
    return new Promise(function(resolve,reject){
      var dialog=element('dialog',null,'psr-camera-dialog');
      if(typeof dialog.showModal!=='function'){reject(new Error('Apri il servizio in un browser aggiornato per usare la fotocamera.'));return;}
      var title=element('h2','Scatta una foto','psr-camera-title');title.id='psr-camera-title';dialog.setAttribute('aria-labelledby',title.id);
      var status=element('p','Autorizza l’uso della fotocamera.','psr-camera-status');status.setAttribute('role','status');status.setAttribute('aria-live','polite');
      var video=element('video',null,'psr-camera-video');video.autoplay=true;video.muted=true;video.playsInline=true;video.setAttribute('playsinline','');video.setAttribute('muted','');video.hidden=true;
      var controls=element('div',null,'psr-camera-controls');
      var shot=element('button','Scatta foto','btn btn-primary');shot.type='button';shot.disabled=true;
      var retry=element('button','Riprova','btn btn-primary');retry.type='button';retry.hidden=true;
      var cancel=element('button','Annulla','btn btn-outline-primary');cancel.type='button';
      controls.appendChild(shot);controls.appendChild(retry);controls.appendChild(cancel);
      var nativeButton=null;
      if(typeof openNative==='function'){
        nativeButton=element('button','Fotocamera di sistema','btn btn-outline-primary');nativeButton.type='button';nativeButton.hidden=true;
        controls.appendChild(nativeButton);
        nativeButton.addEventListener('click',function(){if(done)return;finish(null);openNative();});
      }
      dialog.appendChild(title);dialog.appendChild(status);dialog.appendChild(video);dialog.appendChild(controls);
      var stream=null,done=false,timer=null,hideTimer=null,attempt=0,phase='idle',previous=document.activeElement;
      function release(){
        clearTimeout(timer);clearTimeout(hideTimer);timer=hideTimer=null;
        var old=stream;stream=null;stop(old);video.srcObject=null;shot.disabled=true;
      }
      function finish(blob,error){
        if(done)return;done=true;attempt++;phase='closed';release();
        window.removeEventListener('pagehide',leave);document.removeEventListener('visibilitychange',visibility);
        if(dialog.open)dialog.close();dialog.remove();
        if(previous&&previous.isConnected)previous.focus();
        if(error)reject(error);else resolve(blob||null);
      }
      function leave(){finish(null);}
      function fail(message){
        if(done)return;attempt++;phase='error';release();video.hidden=true;
        status.textContent=message;shot.hidden=true;retry.hidden=false;retry.disabled=false;if(nativeButton)nativeButton.hidden=false;
      }
      function visibility(){
        clearTimeout(hideTimer);
        if(document.visibilityState==='hidden'&&phase==='ready'){
          // I prompt di sistema possono rendere la pagina invisibile per un istante.
          // Durante l'autorizzazione non annullare la richiesta; se la pagina resta
          // in background con la camera attiva, interrompere lo stream, non il dialog.
          hideTimer=setTimeout(function(){if(!done&&document.visibilityState==='hidden'&&phase==='ready')fail('Fotocamera sospesa. Premi Riprova per riattivarla.');},1500);
        }
      }
      function ready(){
        if(done||phase!=='starting'||!video.videoWidth||!video.videoHeight||video.readyState<2)return;
        phase='ready';clearTimeout(timer);shot.disabled=false;status.textContent='Inquadra il problema e premi Scatta foto.';visibility();
      }
      function start(){
        if(done)return;attempt++;var current=attempt;phase='starting';release();retry.hidden=true;shot.hidden=false;video.hidden=false;if(nativeButton)nativeButton.hidden=true;
        status.textContent='Autorizza l’uso della fotocamera.';
        if(!window.isSecureContext||!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){
          fail('Fotocamera diretta non disponibile in questo browser o app. Prova Fotocamera di sistema o apri il servizio in Chrome o Safari.');return;
        }
        timer=setTimeout(function(){if(current===attempt)fail('Fotocamera non disponibile o autorizzazione non ricevuta. Premi Riprova.');},60000);
        try{
          navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'},width:{ideal:1920},height:{ideal:1080}},audio:false}).then(function(s){
            if(done||current!==attempt){stop(s);return;}stream=s;
            stream.getVideoTracks().forEach(function(t){t.addEventListener('ended',function(){if(!done&&current===attempt&&phase!=='capturing')fail('Fotocamera disconnessa. Premi Riprova.');});});
            video.srcObject=s;
            var play=video.play();if(play&&play.then)play.then(ready,function(){if(current===attempt)fail('Impossibile mostrare la fotocamera. Premi Riprova.');});
          }).catch(function(e){if(current===attempt)fail(errorMessage(e));});
        }catch(e){if(current===attempt)fail(errorMessage(e));}
      }
      retry.addEventListener('click',start);cancel.addEventListener('click',leave);dialog.addEventListener('cancel',function(e){e.preventDefault();leave();});
      dialog.addEventListener('close',leave);window.addEventListener('pagehide',leave);document.addEventListener('visibilitychange',visibility);
      video.addEventListener('loadeddata',ready);video.addEventListener('playing',ready);
      shot.addEventListener('click',function(){
        if(done||phase!=='ready'||!video.videoWidth||!video.videoHeight)return;phase='capturing';shot.disabled=true;
        try{
          var canvas=document.createElement('canvas'),scale=Math.min(1,1600/Math.max(video.videoWidth,video.videoHeight));
          canvas.width=Math.max(1,Math.round(video.videoWidth*scale));canvas.height=Math.max(1,Math.round(video.videoHeight*scale));
          canvas.getContext('2d').drawImage(video,0,0,canvas.width,canvas.height);
          release();status.textContent='Preparazione foto…';
          var current=attempt;timer=setTimeout(function(){if(current===attempt)fail('Impossibile acquisire la foto. Premi Riprova.');},10000);
          canvas.toBlob(function(blob){if(done||current!==attempt)return;if(!blob||blob.type!=='image/jpeg'||!blob.size)fail('Impossibile acquisire la foto. Premi Riprova.');else finish(blob);},'image/jpeg',0.82);
        }catch(e){fail('Impossibile acquisire la foto. Premi Riprova.');}
      });
      document.body.appendChild(dialog);
      try{dialog.showModal();}catch(e){finish(null,new Error('Impossibile aprire la fotocamera.'));return;}
      start();
    });
  };
})();
