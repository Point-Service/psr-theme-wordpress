(function ($) {
  'use strict';
  var maps = [], serial = 0;
  var osmUrl = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
  var osmCredit = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

  function point(lat, lng) {
    var a = String(lat == null ? '' : lat).trim().replace(',', '.');
    var b = String(lng == null ? '' : lng).trim().replace(',', '.');
    if (!a || !b || !/^[+-]?(?:\d+(?:\.\d+)?|\.\d+)$/.test(a) || !/^[+-]?(?:\d+(?:\.\d+)?|\.\d+)$/.test(b)) return null;
    var x = Number(a), y = Number(b);
    return isFinite(x) && isFinite(y) && Math.abs(x) <= 90 && Math.abs(y) <= 180 ? {lat:x,lng:y} : null;
  }

  function initMap(context) {
    var host = context.find('.cmb2-leaflet__container').first();
    if (!host.length || host[0]._leaflet_id || host.attr('data-psr-gps-ready') === '1') return;
    host.attr('id', 'cmb2-leaflet-map_' + serial++).attr('data-psr-gps-ready','1');
    var latField=context.find('.leaflet-map__lat').first(), lngField=context.find('.leaflet-map__lng').first();
    if (!latField.length || !lngField.length) return;
    var fields=$('<div class="psr-gps-manual"></div>').insertAfter(host);
    var lat=$('<input type="text" inputmode="decimal" autocomplete="off" aria-label="Latitudine" placeholder="Latitudine">').val(latField.val());
    var lng=$('<input type="text" inputmode="decimal" autocomplete="off" aria-label="Longitudine" placeholder="Longitudine">').val(lngField.val());
    var apply=$('<button type="button" class="button">Applica coordinate</button>');
    var external=$('<a class="button" target="_blank" rel="noopener noreferrer">Apri in Google Maps</a>').hide();
    var status=$('<p class="psr-gps-status" role="status"></p>');
    fields.append(lat,lng,apply,external,status);
    var map=null,marker=null,coder=null;
    function store(p) {
      latField.val(p.lat);lngField.val(p.lng);
      lat.val(p.lat);lng.val(p.lng);
      external.attr('href','https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(p.lat+','+p.lng)).show();
    }
    function selected(p, center) {
      store(p);
      if(!map) return;
      if(coder&&coder._geocodeMarker){map.removeLayer(coder._geocodeMarker);coder._geocodeMarker=null;}
      if(!marker){
        marker=L.marker([p.lat,p.lng],{draggable:true});
        marker.on('dragend',function(){var q=marker.getLatLng();store(q);marker.setPopupContent(q.lat+', '+q.lng);});
      }
      marker.setLatLng([p.lat,p.lng]).bindPopup(p.lat+', '+p.lng);
      if(!map.hasLayer(marker))marker.addTo(map);
      if(center)map.setView([p.lat,p.lng],CMB2LM.default_zoom);
      marker.openPopup();
    }
    var saved=point(latField.val(),lngField.val());
    if(saved)external.attr('href','https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(saved.lat+','+saved.lng)).show();
    apply.on('click',function(){
      var p=point(lat.val(),lng.val());
      if(!p){status.text('Coordinate non valide. Usa latitudine da -90 a 90 e longitudine da -180 a 180.');return;}
      selected(p,true);status.text('Coordinate applicate. Salva il luogo per confermarle.');
    });
    fields.on('keydown','input',function(e){if(e.key==='Enter'){e.preventDefault();apply.trigger('click');}});
    if(!window.L){host.hide();status.text('Cartografia non disponibile. Puoi inserire le coordinate manualmente.');return;}
    try {
      map=L.map(host[0],{center:[CMB2LM.initial_coordinates.lat,CMB2LM.initial_coordinates.lng],zoom:CMB2LM.initial_zoom,scrollWheelZoom:false});
      var url=CMB2LM.tilelayer||osmUrl, tiles;
      if(url===osmUrl){
        // Send only the real site origin, never the administrative URL/query string.
        var OsmLayer=L.TileLayer.extend({createTile:function(coords,done){
          var tile=document.createElement('img');
          tile.alt='';tile.setAttribute('role','presentation');tile.referrerPolicy='origin';
          tile.onload=function(){done(null,tile);};
          tile.onerror=function(){done(new Error('Cartografia non disponibile'),tile);};
          tile.src=this.getTileUrl(coords);
          return tile;
        }});
        tiles=new OsmLayer(url,{attribution:osmCredit,maxZoom:19});
      }else{
        tiles=L.tileLayer(url,{attribution:CMB2LM.attribution||'',maxZoom:19});
      }
      var failures=0,stopped=false;
      tiles.on('tileerror',function(){
        failures++;
        status.text('Cartografia non disponibile. Le coordinate restano utilizzabili; puoi aprire Google Maps o inserirle manualmente.');
        // Stop repeated failed requests. Never rotate endpoints or retry a blocked service.
        if(failures>=3&&!stopped){stopped=true;setTimeout(function(){if(map&&map.hasLayer(tiles))map.removeLayer(tiles);},0);}
      });
      tiles.addTo(map);
      if(L.Control.Geocoder){
        coder=new L.Control.Geocoder({geocoder:null,showResultIcons:false,collapsed:true,expand:'click',position:CMB2LM.searchbox_position,placeholder:CMB2LM.search,errorMessage:CMB2LM.not_found});
        map.on('geocoderMarkerAdd',function(){if(marker&&map.hasLayer(marker))map.removeLayer(marker);});
        // Only actual marker events may update the stored coordinates.
        map.on('layeradd',function(e){if(e.layer!==marker&&e.layer instanceof L.Marker){var p=e.layer.getLatLng();store(p);}});
        coder.addTo(map);
      }
      map.on('click',function(e){selected(e.latlng,false);});
      if(saved)selected(saved,true);
      maps.push(map);
    } catch(e) {status.text('Cartografia non disponibile. Puoi inserire le coordinate manualmente.');}
  }
  function scan(root){$(root).find('.cmb-type-leaflet-map').each(function(){initMap($(this));});}
  scan(document);
  $(document).on('cmb2_add_row','.cmb-repeatable-group',function(e,newRow){scan(newRow||this);});
  $(document).on('postbox-toggled',function(){maps.forEach(function(map){if(map&&map.getContainer().isConnected)map.invalidateSize();});});
})(jQuery);
