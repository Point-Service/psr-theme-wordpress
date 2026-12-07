/* Browser regression: rendered wizard, real local QR and GPX. No external tile/API requests. */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {chromium}=require('playwright');
const jsqr=require.resolve('jsqr');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try {
  const page=await browser.newPage({viewport:{width:1100,height:800}});
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const places=[{luogo_id:11,titolo:'Piazza test',lat:37.9,lng:15.2,indirizzo:'Via Roma',immagine:null},{luogo_id:12,titolo:'Chiesa test',lat:37.91,lng:15.21,indirizzo:'Via Chiesa',immagine:null}];
  await page.route('**/admin-ajax.php',async route=>{
   const args=new URLSearchParams(route.request().postData()||'');
   if(args.get('action')==='psr_itin_places'){await route.fulfill({json:{success:true,data:places}});return;}
   await route.abort();
  });
  const dir=process.cwd();
  const html=fs.readFileSync(process.argv[2],'utf8');
  await page.route('http://localhost/wizard-fixture',route=>route.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><html><head></head><body>'+html+'</body></html>'}));
  await page.goto('http://localhost/wizard-fixture');
  await page.addStyleTag({path:path.join(dir,'assets/css/psr-itinerari.css')});
  const alertColors=await page.evaluate(()=>{
    const hero=document.querySelector('.pit-hero');
    const warning=document.createElement('div');warning.className='pit-admin-alert pit-admin-alert-warning';warning.innerHTML='<p><strong>Avviso</strong></p>';hero.append(warning);
    const success=document.createElement('div');success.className='pit-admin-alert pit-admin-alert-success';success.innerHTML='<p>Salvato</p>';hero.append(success);
    const native=document.createElement('div');native.className='notice notice-warning';native.innerHTML='<p>Avviso nativo</p>';hero.append(native);
    const result=[getComputedStyle(warning.querySelector('strong')).color,getComputedStyle(success.querySelector('p')).color,getComputedStyle(native.querySelector('p')).color];
    warning.remove();success.remove();native.remove();return result;
  });
  assert.deepEqual(alertColors,['rgb(97, 67, 11)','rgb(33, 83, 57)','rgb(38, 55, 71)'],'Wizard alert contrast must not inherit the white hero text');
  await page.evaluate(()=>{window.psrItin={ajax:'http://localhost/admin-ajax.php',nonce:'test'};});
  await page.addScriptTag({path:path.join(dir,'assets/js/psr-itinerari/qrcode.js')});
  await page.addScriptTag({path:path.join(dir,'assets/js/psr-itinerari/view.js')});
  await page.addScriptTag({path:path.join(dir,'assets/js/psr-itinerari/wizard.js')});
  await page.getByRole('button',{name:'Aggiungi',exact:true}).first().click();
  await page.getByRole('button',{name:'Aggiungi',exact:true}).click();
  await page.locator('#pit-next').click();
  assert.equal(await page.locator('#pit-next').isDisabled(),false,'Wizard must not require external routing');
  assert.match(await page.locator('#pit-metrics').innerText(),/linea d.aria/);
  assert.equal(await page.locator('[name=durata_minuti]').inputValue(),'');
  assert.equal(JSON.parse(await page.locator('#pit-path-json').inputValue()).length,0);
  await page.locator('#pit-next').click();
  assert.match(await page.locator('[name=titolo]').inputValue(),/Piazza test/);
  await page.locator('#pit-next').click();
  assert.match(await page.locator('#pit-preview-stops').innerText(),/Chiesa test/);
  const raw=JSON.parse(await page.locator('#pit-stops-json').inputValue());
  assert.equal(raw.length,2);assert.equal(raw[0].lat,37.9);
  await page.locator('#pit-prev').click();await page.locator('#pit-prev').click();
  await page.getByText('Tracciato preciso (facoltativo)',{exact:true}).click();
  await page.locator('#pit-gpx').setInputFiles({name:'route.gpx',mimeType:'application/gpx+xml',buffer:Buffer.from('<gpx xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg><trkpt lat="37.9" lon="15.2"/><trkpt lat="37.91" lon="15.21"/></trkseg></trk></gpx>')});
  await page.waitForFunction(()=>document.querySelector('#pit-route-status').textContent.includes('GPX importato'));
  assert.equal(await page.locator('#pit-origin').inputValue(),'manuale');
  assert.equal(JSON.parse(await page.locator('#pit-path-json').inputValue()).length,2);
  const qrUrl='https://www.google.com/maps/search/?api=1&query=37.900000%2C15.200000';
  await page.route('http://localhost/qr-fixture',route=>route.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><div data-pit-qr="'+qrUrl.replace('&','&amp;')+'" data-pit-filename="luogo-11-google-maps.png"></div>'}));
  await page.goto('http://localhost/qr-fixture');
  // Separate document avoids retaining wizard listeners.
  await page.setContent('<div data-pit-qr="'+qrUrl.replace('&','&amp;')+'" data-pit-filename="luogo-11-google-maps.png"></div>');
  await page.addScriptTag({path:path.join(dir,'assets/js/psr-itinerari/qrcode.js')});
  await page.addScriptTag({path:path.join(dir,'assets/js/psr-itinerari/view.js')});
  await page.addScriptTag({path:jsqr});
  await page.waitForSelector('.pit-qr-image canvas',{state:'attached'});
  const decoded=await page.evaluate(()=>{
   const c=document.querySelector('.pit-qr-image canvas'),out=document.createElement('canvas');
   out.width=320;out.height=320;const ctx=out.getContext('2d');ctx.fillStyle='white';ctx.fillRect(0,0,320,320);ctx.drawImage(c,32,32,256,256);
   const img=ctx.getImageData(0,0,320,320);return window.jsQR(img.data,320,320)?.data;
  });
  assert.equal(decoded,qrUrl,'Generated QR must decode to exact Google Maps URL');
  const download=page.waitForEvent('download');await page.getByRole('button',{name:'Scarica QR code PNG'}).click();
  assert.equal((await download).suggestedFilename(),'luogo-11-google-maps.png');
  assert.deepEqual(errors,[]);
  console.log('Wizard browser and real QR decode passed');
 }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exit(1);});
