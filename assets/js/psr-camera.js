/* PSR: accesso esplicito alla fotocamera, senza aprire il selettore della galleria. */
(function(){
  'use strict';
  function stop(s){if(s)s.getTracks().forEach(function(t){t.stop();});}
  function element(tag,text,cls){var e=document.createElement(tag);if(text)e.textContent=text;if(cls)e.className=cls;return e;}
  window.psrCapturePhoto=function(){
    return new Promise(function(resolve,reject){
      if(!window.isSecureContext||!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){
        reject(new Error('Fotocamera diretta non disponibile in questo browser o app. Apri il servizio nel browser di sistema.'));return;
      }
      var dialog=element('dialog',null,'psr-camera-dialog');
      if(typeof dialog.showModal!=='function'){reject(new Error('Apri il servizio in un browser aggiornato per usare la fotocamera.'));return;}
      var title=element('h2','Scatta una foto','psr-camera-title');title.id='psr-camera-title';dialog.setAttribute('aria-labelledby',title.id);
      var status=element('p','Autorizza l’uso della fotocamera.','psr-camera-status');status.setAttribute('role','status');
      var video=element('video',null,'psr-camera-video');video.autoplay=true;video.muted=true;video.playsInline=true;video.setAttribute('playsinline','');
      var controls=element('div',null,'psr-camera-controls');
      var shot=element('button','Scatta foto','btn btn-primary');shot.type='button';shot.disabled=true;
      var cancel=element('button','Annulla','btn btn-outline-primary');cancel.type='button';
      controls.appendChild(shot);controls.appendChild(cancel);dialog.appendChild(title);dialog.appendChild(status);dialog.appendChild(video);dialog.appendChild(controls);
      var stream=null,done=false,timer=null,previous=document.activeElement;
      function finish(blob,error){
        if(done)return;done=true;clearTimeout(timer);stop(stream);video.srcObject=null;
        window.removeEventListener('pagehide',leave);document.removeEventListener('visibilitychange',hidden);
        if(dialog.open)dialog.close();dialog.remove();
        if(previous&&previous.isConnected)previous.focus();
        if(error)reject(error);else resolve(blob||null);
      }
      function leave(){finish(null);}
      function hidden(){if(document.visibilityState==='hidden'&&stream)finish(null);}
      cancel.addEventListener('click',leave);dialog.addEventListener('cancel',function(e){e.preventDefault();leave();});
      dialog.addEventListener('close',leave);window.addEventListener('pagehide',leave);document.addEventListener('visibilitychange',hidden);
      video.addEventListener('loadedmetadata',function(){if(!done&&video.videoWidth&&video.videoHeight){shot.disabled=false;status.textContent='Inquadra il problema e premi Scatta foto.';clearTimeout(timer);}});
      shot.addEventListener('click',function(){
        if(done||!video.videoWidth||!video.videoHeight)return;shot.disabled=true;
        try{
          var canvas=document.createElement('canvas'),scale=Math.min(1,1600/Math.max(video.videoWidth,video.videoHeight));
          canvas.width=Math.max(1,Math.round(video.videoWidth*scale));canvas.height=Math.max(1,Math.round(video.videoHeight*scale));
          canvas.getContext('2d').drawImage(video,0,0,canvas.width,canvas.height);
          stop(stream);video.srcObject=null;
          canvas.toBlob(function(blob){if(!blob)finish(null,new Error('Impossibile acquisire la foto.'));else finish(blob);},'image/jpeg',0.82);
        }catch(e){finish(null,new Error('Impossibile acquisire la foto.'));}
      });
      document.body.appendChild(dialog);
      try{dialog.showModal();}catch(e){finish(null,new Error('Impossibile aprire la fotocamera.'));return;}
      timer=setTimeout(function(){finish(null,new Error('Fotocamera non disponibile o autorizzazione non ricevuta. Riprova.'));},30000);
      try{
        navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false}).then(function(s){
          if(done){stop(s);return;}stream=s;
          if(document.visibilityState==='hidden'){finish(null);return;}
          stream.getVideoTracks().forEach(function(t){t.addEventListener('ended',function(){if(!done&&!shot.disabled)finish(null,new Error('Fotocamera disconnessa. Riprova.'));});});
          video.srcObject=s;
          var play=video.play();if(play&&play.catch)play.catch(function(){finish(null,new Error('Impossibile mostrare la fotocamera.'));});
        }).catch(function(){finish(null,new Error('Fotocamera non autorizzata o non disponibile. Controlla i permessi o apri il servizio nel browser di sistema.'));});
      }catch(e){finish(null,new Error('Fotocamera non disponibile.'));}
    });
  };
})();
