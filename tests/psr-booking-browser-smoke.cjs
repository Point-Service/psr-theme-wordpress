const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch();
 try{
  const fixture=JSON.parse(fs.readFileSync('/tmp/psr-e2e-fixture.json','utf8'));
  const office=JSON.parse(fixture.office);
  const place=JSON.parse(fixture.place);
  const service=JSON.parse(fixture.service);
  const page=await browser.newPage({viewport:{width:1200,height:850}});
  const failures=[];page.on('pageerror',e=>failures.push(e.message));
  // Return a single transient service error, then let WordPress handle the retry.
  let failServicesOnce=true;
  await page.route('**/*',route=>{
    const url=new URL(route.request().url());
    if(url.hostname!=='127.0.0.1')return route.abort();
    const path=url.searchParams.get('rest_route')||url.pathname;
    if(failServicesOnce && path.replace(/\/$/,'').endsWith('/servizi/ufficio')){
      failServicesOnce=false;
      return route.fulfill({status:503,contentType:'application/json',body:'{}'});
    }
    return route.continue();
  });
  await page.goto('http://127.0.0.1:8765/?pagename=psr-ci-prenotazione');
  // Older cached HTML published only the WordPress discovery link.
  await page.evaluate(()=>{
    window.psrBookingRoutes=undefined;
    window.wpRestApi=undefined;
  });
  assert.ok(await page.locator('link[rel="https://api.w.org/"]').count());
  await page.locator('label[for="booking-privacy-consent"]').click();
  await page.locator('.btn-next-step').click();
  await page.locator('#office-choice').selectOption(String(office.id));
  await page.locator('#place-cards-wrapper label').first().waitFor();
  const seat=page.locator('#place-cards-wrapper input[type=radio]');
  assert.equal(await seat.count(),1);
  assert.equal(JSON.parse(await seat.inputValue()).wp_id,place.wp_id);
  await page.locator('#place-cards-wrapper label').click();
  await page.locator('.btn-next-step').click();
  const appointment=JSON.parse(fixture.appointment);
  await page.locator('#appointment').selectOption(String(Number(appointment.startDate.split('-')[1])));
  await page.locator('#radio-appointment label').first().click();
  await page.locator('.btn-next-step').click();
  await page.locator('#booking-services-status button').click();
  await page.locator('#motivo-appuntamento').selectOption(String(service.id));
  await page.locator('#form-details').fill('Test browser');
  assert.equal(await page.locator('.btn-next-step').isDisabled(),false);
  assert.equal(await seat.isChecked(),true);
  assert.equal(await page.locator('#radio-appointment input:checked').count(),1);
  // Do not submit a real appointment. Go back, reset office, verify no stale choices.
  await page.locator('.btn-back-step').click();
  await page.locator('.btn-back-step').click();
  await page.locator('#office-choice').selectOption('');
  assert.equal(await page.locator('#place-cards-wrapper input').count(),0);
  assert.equal(await page.locator('.btn-next-step').isDisabled(),true);
  assert.deepEqual(failures,[]);
  console.log('PASS: real browser booking selection, live REST seats/services/slots, and reset');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
