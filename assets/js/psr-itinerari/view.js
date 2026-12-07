(function(){
'use strict';
window.psrItinMap=function(element){
  if(!element||!window.L)return null;
  var map=L.map(element,{scrollWheelZoom:false}).setView([41.9,12.5],5);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'}).addTo(map);
  return map;
};
function markerIcon(n){return L.divIcon({className:'pit-marker',html:String(n),iconSize:[30,30],iconAnchor:[15,15]});}
window.psrItinPaint=function(map,layer,stops,path,fit,ring){
  if(!map)return;layer.clearLayers();
  var coords=[];stops.forEach(function(s,i){
    if(s.lat===null||s.lng===null||!Number.isFinite(Number(s.lat))||!Number.isFinite(Number(s.lng)))return;
    var p=[Number(s.lat),Number(s.lng)];coords.push(p);var title=document.createElement('span');title.textContent=s.titolo||'Tappa';
    L.marker(p,{icon:markerIcon(i+1),title:s.titolo||'Tappa'}).bindPopup(title).addTo(layer);
  });
  var accent=typeof window.psrItinAccent==='function'?window.psrItinAccent():'#245c9f';
  if(path.length>1)L.polyline(path,{color:accent,weight:5}).addTo(layer);
  else if(coords.length>1)L.polyline(ring?coords.concat([coords[0]]):coords,{color:accent,opacity:.75,dashArray:'5 8',weight:3}).addTo(layer);
  if(fit&&coords.length){map.invalidateSize();map.fitBounds(L.latLngBounds(coords.concat(path)),{padding:[24,24],maxZoom:16});}
};
function qr(node){
  if(!window.QRCode)return;
  var host=document.createElement('div');host.className='pit-qr-image';host.setAttribute('role','img');host.setAttribute('aria-label',node.dataset.pitFilename?'QR code Google Maps':'QR code dell’itinerario');
  node.appendChild(host);try{new QRCode(host,{text:node.dataset.pitQr,width:256,height:256,correctLevel:QRCode.CorrectLevel.M});}catch(e){host.textContent='QR code non disponibile.';return;}
  var button=document.createElement('button');button.type='button';button.className='pit-button';button.textContent='Scarica QR code PNG';
  button.addEventListener('click',function(){
    var source=host.querySelector('canvas');if(!source){var img=host.querySelector('img');if(img&&img.complete&&img.naturalWidth)source=img;}
    if(!source){button.textContent='QR non disponibile per il download';return;}
    var canvas=document.createElement('canvas');canvas.width=320;canvas.height=320;var ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,320,320);ctx.drawImage(source,32,32,256,256);
    var link=document.createElement('a');link.download=node.dataset.pitFilename||'itinerario-qrcode.png';link.href=canvas.toDataURL('image/png');link.click();
  });node.appendChild(button);
}
function init(){
  document.querySelectorAll('[data-pit-qr]').forEach(qr);
  document.querySelectorAll('[data-pit-map]').forEach(function(el){
    try{var data=JSON.parse(el.dataset.pitMap),map=window.psrItinMap(el);if(!map)return;var layer=L.layerGroup().addTo(map);
      var path=data.tracciato?data.tracciato.coordinates.map(function(p){return [p[1],p[0]];}):[];
      window.psrItinPaint(map,layer,data.tappe,path,true,!!data.anello);
    }catch(e){el.textContent='Mappa non disponibile. Consulta l’elenco delle tappe.';}
  });
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();