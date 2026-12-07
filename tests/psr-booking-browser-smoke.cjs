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
  // Prevent external services in the regression; booking REST remains real.
  await page.route('**/*',r=>new URL(r.request().url()).hostname==='127.0.0.1'?r.continue():r.abort());
  await page.goto('http://127.0.0.1:8765/?pagename=psr-ci-prenotazione');
  await page.locator('#booking-privacy-consent').check();
  await page.locator('.btn-next-step').click();
  await page.locator('#office-choice').selectOption(String(office.id));
  await page.waitForSelector('#place-cards-wrapper input[type=radio]');
  const seat=page.locator('#place-cards-wrapper input[type=radio]');
  assert.equal(await seat.count(),1);
  assert.equal(JSON.parse(await seat.inputValue()).wp_id,place.wp_id);
  await seat.check();
  await page.locator('.btn-next-step').click();
  const appointment=JSON.parse(fixture.appointment);
  await page.locator('#appointment').selectOption(String(Number(appointment.startDate.split('-')[1])));
  await page.waitForSelector('#radio-appointment input[type=radio]');
  await page.locator('#radio-appointment input[type=radio]').first().check();
  await page.locator('.btn-next-step').click();
  assert.ok(await page.locator('#motivo-appuntamento option[value="'+service.id+'"]').count());
  await page.locator('#motivo-appuntamento').selectOption(String(service.id));
  await page.locator('#form-details').fill('Test browser');
  assert.equal(await page.locator('.btn-next-step').isDisabled(),false);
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
