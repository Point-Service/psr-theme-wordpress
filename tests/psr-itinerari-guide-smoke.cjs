const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch();
 try{
  const context=await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true,geolocation:{latitude:37.9,longitude:15.2,accuracy:8},permissions:['geolocation']});
  const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const html=fs.readFileSync(process.argv[2],'utf8');
  await page.route('http://localhost/itinerari-test',r=>r.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">'+html}));
  async function load(){await page.goto('http://localhost/itinerari-test#guida');await page.addStyleTag({path:'assets/css/psr-itinerari.css'});await page.addScriptTag({path:'assets/js/psr-itinerari/guide.js'});}
  await load();
  await page.getByRole('button',{name:'Inizia itinerario',exact:true}).click();
  assert.equal(await page.locator('[data-guide-title]').innerText(),'Piazza test');
  assert.match(await page.locator('[data-guide-nav]').getAttribute('href'),/destination=37.9%2C15.2.*travelmode=walking/);
  await page.locator('[data-guide-gps]').click();
  await page.waitForFunction(()=>document.querySelector('[data-guide-distance]').textContent.includes('Sei vicino'));
  await page.locator('[data-guide-next]').click();
  assert.equal(await page.locator('[data-guide-title]').innerText(),'Chiesa test');
  assert.equal(await page.locator('[data-guide-progress]').getAttribute('value'),'1');
  await page.locator('[data-guide-pause]').click();
  await load();
  await page.getByRole('button',{name:'Riprendi itinerario',exact:true}).click();
  assert.equal(await page.locator('[data-guide-title]').innerText(),'Chiesa test');
  assert.equal(await page.locator('[data-guide-gps]').getAttribute('aria-pressed'),'false');
  await page.locator('[data-guide-next]').click();
  assert.equal(await page.locator('[data-guide-finish]').isVisible(),true);
  assert.equal(await page.locator('[data-guide-progress]').getAttribute('value'),'2');
  await page.locator('[data-guide-review]').click();
  page.once('dialog',d=>d.accept());await page.locator('[data-guide-reset]').click();
  assert.equal(await page.locator('[data-guide-title]').innerText(),'Piazza test');
  assert.equal(await page.locator('[data-guide-progress]').getAttribute('value'),'0');
  assert.deepEqual(errors,[]);
  console.log('Mobile guided visit, GPS proximity, resume and completion passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
