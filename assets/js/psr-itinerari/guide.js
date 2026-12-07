(function(){
'use strict';
const q=(root,name)=>root.querySelector('[data-guide-'+name+']');
function valid(s){return s&&typeof s.lat==='number'&&typeof s.lng==='number'&&Number.isFinite(s.lat)&&Number.isFinite(s.lng)&&Math.abs(s.lat)<=90&&Math.abs(s.lng)<=180;}
function metres(a,b){const r=Math.PI/180,x=(b.lat-a.lat)*r,y=(b.lng-a.lng)*r,h=Math.sin(x/2)**2+Math.cos(a.lat*r)*Math.cos(b.lat*r)*Math.sin(y/2)**2;return 6371000*2*Math.asin(Math.sqrt(Math.min(1,Math.max(0,h))));}
function link(value){try{const u=new URL(value,location.href);return ['http:','https:'].includes(u.protocol)?u.href:'';}catch(e){return '';}}
function text(node,value){node.textContent=value||'';}
function optional(node,value,prefix){node.hidden=!value;text(node,value?(prefix||'')+value:'');}
function init(root){
 let data;try{data=JSON.parse(root.dataset.pitGuide);}catch(e){return;}
 if(!data||!Array.isArray(data.tappe))return;
 const stops=data.tappe.filter(valid).map(s=>({...s}));
 if(!stops.length)return;
 if(data.anello&&stops.length>1){stops.push({...stops[0],ritorno:true,nota:'Ritorno al punto di partenza.',visita_minuti:0});}
 const total=stops.length, key='psr-itin-guide-v1:'+location.pathname+':'+String(data.id);
 // Coordinates are already public itinerary data. Persist only step numbers and the route identity, never visitor GPS.
 const signature=JSON.stringify(stops.map(s=>[s.luogo_id,s.lat,s.lng,!!s.ritorno]));
 let index=0,visited=[],running=false,watch=null,gpsGeneration=0,position=null,map=null,mapLayer=null,focusLayer=null,utterance=null;
 const get=n=>q(root,n);
 const firstPending=()=>stops.findIndex((s,i)=>!visited.includes(i));
 const afterConfirm=()=>stops.findIndex((s,i)=>i!==index&&!visited.includes(i));
 const stopName=i=>(stops[i].ritorno?'Ritorno: ':'')+stops[i].titolo;
 const wide=window.matchMedia('(min-width: 992px)');
 function layout(){get('list-panel').open=wide.matches;}
 layout();
 if(wide.addEventListener)wide.addEventListener('change',layout);else if(wide.addListener)wide.addListener(layout);
 function feedback(message){text(get('feedback'),message);}
 function focusCurrent(node){
   if(!wide.matches){node.focus();return;}
   node.focus({preventScroll:true});
   const r=root.getBoundingClientRect();
   if(r.top<100||r.top>window.innerHeight-180)root.scrollIntoView({block:'start',behavior:'auto'});
 }
 try{const saved=JSON.parse(localStorage.getItem(key)||'null');if(saved&&saved.signature===signature){index=Number.isInteger(saved.index)?Math.max(0,Math.min(total,saved.index)):0;visited=Array.isArray(saved.visited)?[...new Set(saved.visited.filter(n=>Number.isInteger(n)&&n>=0&&n<total))]:[];if(index===total&&visited.length!==total)index=0;}}catch(e){}
 function save(){try{localStorage.setItem(key,JSON.stringify({signature,index,visited}));}catch(e){}}
 function stopAudio(){if(utterance){utterance=null;try{window.speechSynthesis.cancel();}catch(e){}}get('audio-stop').hidden=true;}
 function updateDistance(){
   if(!position||index>=total)return;
   const d=metres(position,stops[index]),accuracy=position.accuracy;
   const amount=d>=1000?(d/1000).toLocaleString('it-IT',{maximumFractionDigits:1})+' km':Math.round(d)+' m';
   const near=d<=50&&accuracy<=50;
   text(get('distance'),(near?'Sei vicino alla tappa. ':'Distanza in linea d’aria: '+amount+'. ')+'Precisione GPS circa '+Math.round(accuracy)+' m.');
   if(map&&focusLayer){focusLayer.clearLayers();const p=stops[index];L.circleMarker([p.lat,p.lng],{radius:17,color:typeof window.psrItinAccent==='function'?window.psrItinAccent():'#245c9f',weight:3,fillOpacity:0.1}).addTo(focusLayer);L.circleMarker([position.lat,position.lng],{radius:7,color:'#fff',weight:2,fillColor:'#146bd1',fillOpacity:1}).bindTooltip('La tua posizione').addTo(focusLayer);}
 }
 function stopGps(message){
   gpsGeneration++;if(watch!==null&&navigator.geolocation){navigator.geolocation.clearWatch(watch);}watch=null;position=null;
   get('gps').setAttribute('aria-pressed','false');text(get('gps'),'Attiva posizione GPS');
   text(get('distance'),message||'Attiva il GPS per conoscere la distanza dalla tappa.');
   if(map&&focusLayer){focusLayer.clearLayers();if(index<total)L.circleMarker([stops[index].lat,stops[index].lng],{radius:17,color:typeof window.psrItinAccent==='function'?window.psrItinAccent():'#245c9f',weight:3,fillOpacity:0.1}).addTo(focusLayer);}
 }
 function toggleGps(){
   if(watch!==null){stopGps();return;}
   if(!navigator.geolocation||!window.isSecureContext){text(get('distance'),'GPS non disponibile in questo browser. Puoi continuare manualmente.');return;}
   const generation=++gpsGeneration;
   text(get('distance'),'Ricerca della posizione…');get('gps').setAttribute('aria-pressed','true');text(get('gps'),'Disattiva posizione GPS');
   try{watch=navigator.geolocation.watchPosition(p=>{
      if(generation!==gpsGeneration||!running)return;
      const c=p.coords;if(!Number.isFinite(c.latitude)||!Number.isFinite(c.longitude)||!Number.isFinite(c.accuracy)||c.accuracy<0)return;
      position={lat:c.latitude,lng:c.longitude,accuracy:c.accuracy};updateDistance();
   },e=>{if(generation===gpsGeneration)stopGps(e.code===1?'Posizione non autorizzata. Continua con le indicazioni o manualmente.':'Posizione non disponibile. Riprova quando vuoi.');},{enableHighAccuracy:true,maximumAge:10000,timeout:15000});}
   catch(e){stopGps('GPS non disponibile. Continua manualmente.');}
 }
 function paint(){
   const host=get('map');if(!window.L||!window.psrItinMap||!window.psrItinPaint)return;
   try{
    if(!map){host.hidden=false;map=window.psrItinMap(host);if(!map)return;mapLayer=L.layerGroup().addTo(map);focusLayer=L.layerGroup().addTo(map);}
    const trace=data.tracciato&&Array.isArray(data.tracciato.coordinates)?data.tracciato.coordinates.map(p=>[p[1],p[0]]):[];
    window.psrItinPaint(map,mapLayer,stops.filter(s=>!s.ritorno),trace,false,!!data.anello);
    focusLayer.clearLayers();
    if(index<total){const s=stops[index];L.circleMarker([s.lat,s.lng],{radius:17,color:typeof window.psrItinAccent==='function'?window.psrItinAccent():'#245c9f',weight:3,fillOpacity:0.1}).addTo(focusLayer);map.invalidateSize();map.setView([s.lat,s.lng],16);}
    get('map-note').hidden=false;updateDistance();
   }catch(e){host.hidden=true;get('map-note').hidden=true;}
 }
 function speak(){
   const speech=window.speechSynthesis;if(!speech||!window.SpeechSynthesisUtterance||index>=total)return;
   stopAudio();const s=stops[index],lang=String(data.lingua||'it-IT').replace('_','-');
   // Prefer an explicitly local voice; do not send itinerary text to remote speech services.
   const voices=speech.getVoices().filter(v=>v.localService&&v.lang.toLowerCase().split('-')[0]===lang.toLowerCase().split('-')[0]);
   if(!voices.length){text(get('audio-status'),'Nessuna voce locale disponibile in questa lingua. Puoi leggere la descrizione.');return;}
   const content=[s.titolo,s.descrizione_estesa||s.descrizione,s.nota].filter(Boolean).join('. ').slice(0,12000);
   const u=new SpeechSynthesisUtterance(content);utterance=u;u.voice=voices[0];u.lang=voices[0].lang;u.rate=0.95;
   const done=()=>{if(utterance===u){utterance=null;get('audio-stop').hidden=true;}};
   u.onend=done;u.onerror=()=>{if(utterance===u){done();text(get('audio-status'),'Audio non disponibile. La descrizione resta leggibile.');}};
   text(get('audio-status'),'');get('audio-stop').hidden=false;
   try{speech.speak(u);}catch(e){done();text(get('audio-status'),'Audio non disponibile.');}
 }
 function render(focus){
   stopAudio();text(get('audio-status'),'');
   get('progress').max=total;get('progress').value=visited.length;text(get('count'),visited.length+' di '+total+' visitate');
   text(get('percent'),Math.round(100*visited.length/total)+'%');
   const done=index===total,pending=firstPending();
   get('active').hidden=done;get('finish').hidden=!done;
   text(get('counter'),done?'Visita completata':'Tappa '+(index+1)+' di '+total);
   const resume=get('resume');resume.hidden=done||index===pending;
   text(resume,pending<0?'Torna al riepilogo':'Vai alla prossima tappa da visitare');
   const list=get('list');list.replaceChildren();
   stops.forEach((s,i)=>{
     const li=document.createElement('li'),b=document.createElement('button'),num=document.createElement('span'),body=document.createElement('span'),title=document.createElement('span'),state=document.createElement('small');
     const complete=visited.includes(i),selected=i===index,recommended=i===pending;
     b.type='button';b.className='pit-guide-step';b.dataset.state=complete?'visited':recommended?'next':'pending';
     num.className='pit-step-number';num.textContent=complete?'✓':String(i+1);num.setAttribute('aria-hidden','true');
     body.className='pit-step-body';title.className='pit-step-name';title.textContent=stopName(i);
     state.className='pit-step-state';state.textContent=selected?(complete?'In consultazione · Visitata':recommended?'Tappa corrente':'In consultazione'):(complete?'Visitata':recommended?'Prossima da visitare':'Da visitare');
     b.setAttribute('aria-label','Tappa '+(i+1)+': '+stopName(i)+' — '+state.textContent);
     if(selected)b.setAttribute('aria-current','step');
     body.append(title,state);b.append(num,body);
     b.addEventListener('click',()=>{index=i;save();feedback('Tappa selezionata: '+stopName(i)+'. I progressi non sono cambiati.');if(!wide.matches)get('list-panel').open=false;render(true);});
     li.append(b);list.append(li);
   });
   if(done){stopGps();if(focus)focusCurrent(get('done'));return;}
   const s=stops[index];
   text(get('step-label'),s.ritorno?'Ritorno al punto di partenza':'Tappa '+(index+1));
   text(get('title'),s.titolo);text(get('address'),s.indirizzo||'');text(get('time'),s.visita_minuti>0?'Tempo di visita consigliato: '+s.visita_minuti+' min':'');
   const img=link(s.immagine||'');get('photo').hidden=!s.immagine||!img;if(s.immagine&&img)get('image').src=img;else get('image').removeAttribute('src');
   text(get('description'),s.descrizione||s.descrizione_estesa||'Consulta la scheda del luogo per maggiori informazioni.');
   const more=s.descrizione_estesa&&s.descrizione_estesa!==s.descrizione&&s.descrizione?s.descrizione_estesa:'';
   get('details').hidden=!more;get('details').open=false;text(get('long'),more);
   optional(get('note'),s.nota,'Consiglio per la tappa: ');optional(get('hours'),s.orari,'Orari: ');optional(get('access'),s.accesso,'Accesso: ');
   const place=link(s.url);get('place').hidden=!place;if(place)get('place').href=place;
   const mode={walking:'walking',cycling:'bicycling',driving:'driving'}[data.modalita]||'walking';
   get('nav').href='https://www.google.com/maps/dir/?'+new URLSearchParams({api:'1',destination:s.lat+','+s.lng,travelmode:mode}).toString();
   const next=afterConfirm(),already=visited.includes(index);
   get('prev').disabled=index===0;
   text(get('next-label'),next<0?'Ultimo passaggio':'Prossima tappa');
   text(get('next-title'),next<0?'Riepilogo della visita':stopName(next));
   text(get('next'),already?(next<0?'Torna al riepilogo':'Continua alla prossima tappa →'):(next<0?'Conferma e concludi visita ✓':'Conferma tappa e continua →'));
   get('audio').hidden=!(window.speechSynthesis&&window.SpeechSynthesisUtterance);
   if(!position)text(get('distance'),watch!==null?'Ricerca della posizione…':'Attiva il GPS per conoscere la distanza dalla tappa.');
   paint();updateDistance();if(focus)focusCurrent(get('title'));
 }
 function start(){running=true;get('body').hidden=false;get('start').hidden=true;render(true);}
 function pause(){running=false;stopGps();stopAudio();save();get('body').hidden=true;get('start').hidden=false;text(get('start'),visited.length||index?'Riprendi itinerario':'Inizia itinerario');get('start').focus();}
 get('start').hidden=false;text(get('start'),visited.length||index?'Riprendi itinerario':'Inizia itinerario');
 get('start').addEventListener('click',start);get('pause').addEventListener('click',pause);get('gps').addEventListener('click',toggleGps);get('audio').addEventListener('click',speak);get('audio-stop').addEventListener('click',stopAudio);
 get('prev').addEventListener('click',()=>{if(index>0){index--;save();feedback('Consultazione della tappa precedente.');render(true);}});
 get('resume').addEventListener('click',()=>{const pending=firstPending();index=pending<0?total:pending;save();feedback(pending<0?'Visita completata.':'Ripresa dalla prossima tappa da visitare.');render(true);});
 get('next').addEventListener('click',()=>{
   const name=stopName(index),already=visited.includes(index);
   if(!already)visited.push(index);
   const pending=firstPending();index=pending<0?total:pending;
   save();feedback(pending<0?'Tutte le tappe sono state visitate.':(already?'Tappa già visitata. ':name+' confermata. ')+'Prossima tappa: '+stopName(pending)+'.');render(true);
 });
 get('review').addEventListener('click',()=>{index=total-1;save();feedback('Rivedi una tappa già visitata.');render(true);});
 get('reset').addEventListener('click',()=>{if((visited.length||index)&&!window.confirm('Vuoi ricominciare la visita? Verranno cancellate le tappe visitate su questo dispositivo.'))return;index=0;visited=[];stopGps();save();feedback('Visita ricominciata.');render(true);});
 window.addEventListener('pagehide',()=>{stopGps();stopAudio();});
 document.addEventListener('visibilitychange',()=>{if(document.hidden){stopGps();stopAudio();}});
}
function boot(){document.querySelectorAll('[data-pit-guide]').forEach(init);}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot);else boot();
})();