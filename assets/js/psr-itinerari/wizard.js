(function(){
'use strict';
function init(){
const f=document.getElementById('pit-wizard');if(!f)return;
const by=id=>document.getElementById(id), stopsField=by('pit-stops-json'), pathField=by('pit-path-json');
let stops=JSON.parse(stopsField.value),path=JSON.parse(pathField.value),step=0,map=null,layer=null,drawing=false,serial=0,timer,routeSeq=0,routeAttempted=false,routePending=false;
const panels=Array.from(f.querySelectorAll('[data-step]')),steps=Array.from(f.querySelectorAll('.pit-steps li'));
const el=(tag,text,cls)=>{let n=document.createElement(tag);if(text)n.textContent=text;if(cls)n.className=cls;return n;};
const btn=(text,action)=>{let b=el('button',text,'button');b.type='button';b.addEventListener('click',action);return b;};
const valid=s=>s.lat!==null&&s.lng!==null&&Number.isFinite(Number(s.lat))&&Number.isFinite(Number(s.lng));
function distance(a,b){const rad=Math.PI/180,x=(b[0]-a[0])*rad,y=(b[1]-a[1])*rad,h=Math.sin(x/2)**2+Math.cos(a[0]*rad)*Math.cos(b[0]*rad)*Math.sin(y/2)**2;return 6371000*2*Math.asin(Math.sqrt(Math.max(0,Math.min(1,h))));}
const coords=s=>[Number(s.lat),Number(s.lng)];
const length=p=>p.reduce((sum,c,i)=>sum+(i?distance(p[i-1],c):0),0);
function resetMetrics(){f.elements.distanza_metri.value='';f.elements.durata_minuti.value='';f.elements.accessibilita.value='unknown';f.elements.difficolta.value='unknown';}
function changed(){routeSeq++;routePending=false;setBusy(false);routeAttempted=false;path=[];by('pit-origin').value='';resetMetrics();render();}
function sync(){stopsField.value=JSON.stringify(stops.map(s=>({luogo_id:s.luogo_id,lat:s.lat,lng:s.lng,nota:s.nota||'',visita_minuti:s.visita_minuti??10})));pathField.value=JSON.stringify(path.length>=2?path:[]);}
function stats(){
 const all=stops.length>0&&stops.every(valid),straight=all?length(f.elements.anello.checked&&stops.length>1?[...stops.map(coords),coords(stops[0])]:stops.map(coords)):0,real=path.length>1?length(path):0,manual=Number(f.elements.distanza_metri.value)||0,visit=stops.reduce((s,t)=>s+Number(t.visita_minuti??10),0),speed={walking:4000,cycling:12000,driving:30000}[f.elements.modalita.value]||4000;
 const duration=Number(f.elements.durata_minuti.value)||Math.ceil((manual||real||straight)/speed*60)+visit;
 by('pit-metrics').textContent=stops.length+' tappe · '+(manual?Math.round(manual)+(by('pit-origin').value==='ors'?' m (calcolati)':' m (indicati)'):real?Math.round(real)+' m (tracciato)':all?Math.round(straight)+' m (linea d’aria)':'distanza non disponibile')+' · '+duration+' min '+(Number(f.elements.durata_minuti.value)?(by('pit-origin').value==='ors'?'(stima del percorso e visita)':'(indicati)'):'(stima inclusa visita)');
 by('pit-review').textContent=(f.elements.titolo.value||'Itinerario senza titolo')+' — '+by('pit-metrics').textContent+' · '+(path.length>1?(by('pit-origin').value==='ors'?'Tracciato automatico':'Tracciato personalizzato'):'Solo tappe')+(f.elements.anello.checked?' · Percorso ad anello':'');
 sync();
}
function render(){
 let list=by('pit-stops');list.replaceChildren();
 stops.forEach((s,i)=>{
  let row=el('div','','pit-stop');row.appendChild(el('span',String(i+1),'pit-number'));
  let info=el('div','','pit-stop-info');info.appendChild(el('strong',s.titolo));if(!valid(s))info.appendChild(el('p','Coordinate mancanti o luogo non disponibile: correggi la scheda prima di pubblicare.','pit-warning'));
  let lab=el('label','Visita (minuti) '),minutes=el('input');minutes.type='number';minutes.min='0';minutes.max='1440';minutes.value=s.visita_minuti??10;minutes.addEventListener('change',()=>{s.visita_minuti=Math.max(0,Math.min(1440,Math.floor(Number(minutes.value)||0)));minutes.value=s.visita_minuti;f.elements.durata_minuti.value='';stats();});lab.appendChild(minutes);info.appendChild(lab);
  let note=el('input');note.type='text';note.maxLength=1500;note.placeholder='Nota facoltativa per la tappa';note.setAttribute('aria-label','Nota tappa '+(i+1));note.value=s.nota||'';note.addEventListener('input',()=>{s.nota=note.value;sync();});info.appendChild(note);row.appendChild(info);
  let actions=el('div','','pit-actions'),up=btn('↑',()=>{[stops[i-1],stops[i]]=[stops[i],stops[i-1]];changed();}),down=btn('↓',()=>{[stops[i+1],stops[i]]=[stops[i],stops[i+1]];changed();});up.disabled=i===0;down.disabled=i===stops.length-1;up.setAttribute('aria-label','Sposta tappa '+(i+1)+' in alto');down.setAttribute('aria-label','Sposta tappa '+(i+1)+' in basso');
  actions.append(up,down,btn('Rimuovi',()=>{stops.splice(i,1);changed();search();}));row.appendChild(actions);list.appendChild(row);
 });
 if(!stops.length)list.appendChild(el('p','Nessuna tappa selezionata.'));
 if(map)window.psrItinPaint(map,layer,stops,path,true);stats();
}
async function search(){
 const seq=++serial,host=by('pit-results');host.textContent='Ricerca…';
 try{
  const result=await fetch(psrItin.ajax,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'psr_itin_places',nonce:psrItin.nonce,q:by('pit-search').value})});
  const json=await result.json();if(seq!==serial)return;if(!json.success||!Array.isArray(json.data))throw Error();
  host.replaceChildren();if(!json.data.length)host.textContent='Nessun luogo trovato.';
  json.data.forEach(s=>{let item=el('div','','pit-place'),info=el('div');info.append(el('strong',s.titolo),el('small',s.indirizzo||'Indirizzo non indicato'));item.append(info);
    let add=btn(stops.some(t=>t.luogo_id===s.luogo_id)?'Aggiunto':valid(s)?'Aggiungi':'GPS mancante',()=>{if(stops.length>=40||stops.some(t=>t.luogo_id===s.luogo_id))return;stops.push({...s,visita_minuti:10,nota:''});changed();search();});
    add.disabled=!valid(s)||stops.length>=40||stops.some(t=>t.luogo_id===s.luogo_id);item.append(add);host.append(item);
  });
 }catch(e){if(seq===serial)host.textContent='Ricerca non disponibile. Riprova.';}
}
function suggest(){
 if(!stops.length)return;
 if(!f.elements.titolo.value.trim())f.elements.titolo.value=(stops.length>1?'Alla scoperta di '+stops[0].titolo+' e dintorni':stops[0].titolo).slice(0,160);
 if(!f.elements.descrizione_breve.value.trim())f.elements.descrizione_breve.value=('Itinerario alla scoperta di: '+stops.map(s=>s.titolo).join(', ')+'.').slice(0,600);
 if(f.elements.categoria.value==='0'){let op=Array.from(f.elements.categoria.options).find(o=>o.textContent==='Passeggiate');if(op)f.elements.categoria.value=op.value;}
 stats();
}
function refreshCover(){
 const selected=Number(by('pit-cover').value),img=by('pit-cover-img'),first=stops.find(s=>s.immagine);
 if(!selected){if(first){img.src=first.immagine;img.hidden=false;}else{img.removeAttribute('src');img.hidden=true;}}
}
function preview(){
 const img=by('pit-preview-img'),src=by('pit-cover-img').hidden?'':by('pit-cover-img').getAttribute('src');
 img.hidden=!src;by('pit-preview-placeholder').hidden=!!src;if(src)img.src=src;else img.removeAttribute('src');
 by('pit-preview-title').textContent=f.elements.titolo.value||'Itinerario senza titolo';
 by('pit-preview-description').textContent=f.elements.descrizione_breve.value;
 by('pit-preview-category').textContent=f.elements.categoria.value==='0'?'Itinerario':f.elements.categoria.options[f.elements.categoria.selectedIndex].textContent;
 by('pit-preview-stops').replaceChildren(...stops.map(s=>el('li',s.titolo)));
}
function show(next){
 step=Math.max(0,Math.min(3,next));panels.forEach((p,i)=>p.hidden=i!==step);steps.forEach((p,i)=>{if(i===step)p.setAttribute('aria-current','step');else p.removeAttribute('aria-current');});
 by('pit-prev').disabled=step===0;by('pit-next').hidden=step===3;by('pit-quick-draft').hidden=step===3;
 if(step===1){if(!map&&window.L){map=window.psrItinMap(by('pit-map'));layer=L.layerGroup().addTo(map);map.on('click',e=>{if(!drawing||path.length>=3000)return;routeSeq++;by('pit-origin').value='manuale';path.push([e.latlng.lat,e.latlng.lng]);resetMetrics();window.psrItinPaint(map,layer,stops,path,false);stats();});}if(map){map.invalidateSize();window.psrItinPaint(map,layer,stops,path,true);}if(!path.length&&!routeAttempted&&psrItin.routing&&stops.length>1&&stops.every(valid)){calculate();}}
 if(step===2||step===3){suggest();refreshCover();}
 if(step===3){stats();preview();}
}
by('pit-search').addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(search,220);});by('pit-search').addEventListener('focus',search);
by('pit-optimize').addEventListener('click',()=>{if(stops.length<3||!stops.every(valid))return;let ordered=[stops[0]],rest=stops.slice(1);while(rest.length){let last=coords(ordered[ordered.length-1]),best=0;rest.forEach((s,i)=>{if(distance(last,coords(s))<distance(last,coords(rest[best])))best=i;});ordered.push(rest.splice(best,1)[0]);}stops=ordered;changed();});
by('pit-draw').addEventListener('click',()=>{routeSeq++;routePending=false;setBusy(false);routeAttempted=true;drawing=!drawing;by('pit-draw').setAttribute('aria-pressed',String(drawing));by('pit-draw').textContent=drawing?'Termina disegno':'Disegna tracciato';});
by('pit-undo').addEventListener('click',()=>{routeSeq++;routePending=false;setBusy(false);routeAttempted=true;by('pit-origin').value='manuale';path.pop();resetMetrics();if(map)window.psrItinPaint(map,layer,stops,path,false);stats();});
by('pit-clear').addEventListener('click',()=>{routeSeq++;routePending=false;setBusy(false);routeAttempted=true;by('pit-origin').value='';path=[];resetMetrics();if(map)window.psrItinPaint(map,layer,stops,path,true);stats();});
by('pit-suggest').addEventListener('click',suggest);
by('pit-next').addEventListener('click',()=>{if(!routePending)show(step+1);});by('pit-prev').addEventListener('click',()=>show(step-1));
['distanza_metri','durata_minuti','titolo'].forEach(n=>f.elements[n].addEventListener('input',stats));
f.elements.modalita.addEventListener('change',()=>{changed();if(psrItin.routing&&stops.length>1&&stops.every(valid))calculate();});
by('pit-route').disabled=!psrItin.routing;
by('pit-route').addEventListener('click',calculate);
function setBusy(on){
 by('pit-route').disabled=on||!psrItin.routing;
 by('pit-next').disabled=on;
 f.querySelectorAll('button[type=submit]').forEach(b=>b.disabled=on);
}
f.elements.anello.addEventListener('change',()=>{changed();if(psrItin.routing&&stops.length>1&&stops.every(valid))calculate();});
by('pit-gpx').addEventListener('change',async e=>{
 const file=e.target.files[0];if(!file)return;
 const status=by('pit-route-status'),seq=++routeSeq;routePending=true;setBusy(true);
 try{
  if(file.size>2*1024*1024)throw Error('Il GPX supera 2 MB.');
  const raw=await file.text();if(seq!==routeSeq)return;if(/<!DOCTYPE|<!ENTITY/i.test(raw))throw Error('GPX non valido.');
  const doc=new DOMParser().parseFromString(raw,'application/xml');
  if(doc.querySelector('parsererror')||doc.documentElement.localName!=='gpx')throw Error('File GPX non valido.');
  const tracks=Array.from(doc.getElementsByTagNameNS('*','trkseg'));
  const routes=Array.from(doc.getElementsByTagNameNS('*','rte'));
  if(tracks.length>1||(!tracks.length&&routes.length>1))throw Error('Il GPX contiene più segmenti: esporta un unico percorso continuo.');
  const nodes=tracks.length?Array.from(tracks[0].getElementsByTagNameNS('*','trkpt')):routes.length?Array.from(routes[0].getElementsByTagNameNS('*','rtept')):[];
  if(nodes.length<2||nodes.length>3000)throw Error('Il GPX deve contenere da 2 a 3000 punti. Semplifica il tracciato se necessario.');
  const imported=nodes.map(n=>{const a=n.getAttribute('lat'),b=n.getAttribute('lon');if(a===null||b===null||a.trim()===''||b.trim()==='')throw Error('Coordinate mancanti.');const lat=Number(a),lng=Number(b);if(!Number.isFinite(lat)||!Number.isFinite(lng)||Math.abs(lat)>90||Math.abs(lng)>180)throw Error('Coordinate non valide.');return [lat,lng];});
  routeAttempted=true;drawing=false;path=imported;by('pit-origin').value='manuale';resetMetrics();
  if(map)window.psrItinPaint(map,layer,stops,path,true);stats();status.textContent='GPX importato. Verifica che il percorso segua tutte le tappe.';
 }catch(err){if(seq===routeSeq)status.textContent=err.message||'Importazione GPX non riuscita.';}
 finally{if(seq===routeSeq){routePending=false;setBusy(false);}e.target.value='';}
});
async function calculate(){
 if(!psrItin.routing||stops.length<2||!stops.every(valid)){by('pit-route-status').textContent='Seleziona almeno due tappe con GPS valido.';return;}
 const seq=++routeSeq;routeAttempted=true;routePending=true;const button=by('pit-route'),status=by('pit-route-status');setBusy(true);status.textContent='Calcolo del percorso in corso…';
 try{
  const result=await fetch(psrItin.ajax,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'psr_itin_route',nonce:psrItin.routeNonce,mode:f.elements.modalita.value,ids:JSON.stringify(f.elements.anello.checked?[...stops.map(s=>s.luogo_id),stops[0].luogo_id]:stops.map(s=>s.luogo_id))})});
  const json=await result.json();if(seq!==routeSeq)return;
  if(!json.success||!Array.isArray(json.data.path))throw Error(typeof json.data==='string'?json.data:'Percorso non disponibile.');
  path=json.data.path;by('pit-origin').value='ors';resetMetrics();f.elements.distanza_metri.value=json.data.distance;
  f.elements.durata_minuti.value=Math.min(10080,json.data.travel_minutes+stops.reduce((s,t)=>s+Number(t.visita_minuti??10),0));
  status.textContent='Percorso proposto automaticamente: controlla il tragitto prima della pubblicazione. Durata comprensiva delle visite, indicativa.';
  if(map)window.psrItinPaint(map,layer,stops,path,true);stats();
 }catch(e){if(seq===routeSeq)status.textContent=e.message||'Calcolo non disponibile. Usa il disegno manuale.';}
 finally{if(seq===routeSeq){routePending=false;setBusy(false);}}
}
by('pit-media').addEventListener('click',()=>{if(!window.wp||!wp.media)return;const frame=wp.media({title:'Scegli copertina',library:{type:'image'},multiple:false});frame.on('select',()=>{let img=frame.state().get('selection').first().toJSON();by('pit-cover').value=img.id;by('pit-cover-img').src=img.url;by('pit-cover-img').hidden=false;});frame.open();});
by('pit-auto-cover').addEventListener('click',()=>{by('pit-cover').value='0';refreshCover();});
f.addEventListener('submit',e=>{if(routePending){e.preventDefault();return;}sync();if(e.submitter&&e.submitter.value==='publish'&&(!stops.length||!stops.every(valid)||!f.elements.titolo.value.trim()||!f.elements.descrizione_breve.value.trim()||f.elements.categoria.value==='0')){e.preventDefault();alert('Completa titolo, descrizione, categoria e tappe con GPS valido.');show(!stops.length||!stops.every(valid)?0:2);}});
render();show(0);search();
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();