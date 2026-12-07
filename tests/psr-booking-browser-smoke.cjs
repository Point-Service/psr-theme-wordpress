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
  await page.locator('#booking-calendar-days button:enabled').first().click();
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
  await page.close();
  await checkCalendar(browser, office.id, service.id, '2026-07-07', '+02:00', false);
  await checkCalendar(browser, office.id, service.id, '2026-12-14', '+01:00', true);
  await checkCalendar(browser, office.id, service.id, '2027-01-01', '+01:00', false, true);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});

async function checkCalendar(browser, officeId, serviceId, date, offset, timestamps, legacy=false) {
  const page=await browser.newPage({timezoneId:'America/Los_Angeles',viewport:{width:390,height:844}});
  const month=Number(date.slice(5,7)),year=Number(date.slice(0,4)),requests=[];
  const now=legacy?'00:01':'12:01',next=legacy?'00:02':'12:02';
  const hours=legacy?['00:00','00:01','00:02','01:00']:['11:45','12:01','12:02','12:30','13:00'];
  const expiry=new Date(date+'T'+next+':00'+offset);
  const initial=new Date(date+'T'+now+':01'+offset);
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  try {
    await page.clock.install({time:initial});
    await page.route('**/*', async route=>{
      const request=route.request(),url=new URL(request.url());
      if(url.hostname!=='127.0.0.1')return route.abort();
      const path=(url.searchParams.get('rest_route')||url.pathname).replace(/\/$/,'');
      if(path.endsWith('/appuntamenti/ufficio')){
        const y=Number(url.searchParams.get('year')),m=Number(url.searchParams.get('month'));
        requests.push([y,m]);
        const rows=y===year&&m===month ? hours.map(time=>{
          const startDate=date+'T'+time;
          const end=new Date(Date.parse(startDate+':00Z')+15*60000).toISOString().slice(0,16);
          const slot={startDate,endDate:end};
          if(timestamps)slot.startTimestamp=Date.parse(startDate+':00'+offset)/1000;
          return slot;
        }):[];
        return route.fulfill({json:rows});
      }
      if(url.pathname.endsWith('/admin-ajax.php')&&new URLSearchParams(request.postData()||'').get('action')==='save_appuntamento'){
        return route.fulfill({status:422,json:{success:false,data:{code:'booking_slot_unavailable',message:'Orario non disponibile. Scegli un altro orario.'}}});
      }
      // Exercise the old template by removing only the new calendar markup before its JS starts.
      if(legacy&&request.isNavigationRequest()){
        const response=await route.fetch();
        const html=(await response.text()).replace('id="booking-calendar-panel"','id="old-booking-panel"');
        return route.fulfill({response,body:html});
      }
      return route.continue();
    });
    await page.goto('http://127.0.0.1:8765/?pagename=psr-ci-prenotazione');
    // Match the options that WordPress would serve on the simulated date.
    await page.locator('#appointment').evaluate((select,{year,month,legacy})=>{
      select.replaceChildren(new Option('Seleziona un mese',''));
      for(let n=0;n<12;n++){
        const date=new Date(Date.UTC(year,month+n-1,1));
        const option=new Option(String(date.getUTCMonth()+1),String(date.getUTCMonth()+1));
        if(!legacy)option.dataset.year=String(date.getUTCFullYear());
        select.append(option);
      }
    },{year,month,legacy});
    const nextButton=page.locator('.btn-next-step');
    await page.locator('label[for="booking-privacy-consent"]').click();await nextButton.click();
    await page.locator('#office-choice').selectOption(String(officeId));
    await page.locator('#place-cards-wrapper label').first().click();await nextButton.click();
    const host=page.locator('#radio-appointment');
    if(legacy){
      await page.locator('#appointment').selectOption(String(month));
      await host.getByText('ore '+next,{exact:false}).waitFor();
      assert.deepEqual(requests.at(-1),[year,month]);
      assert.equal(await host.locator('label').count(),2);
      assert.ok(!(await host.innerText()).includes('ore '+now));
      console.log('PASS: legacy slot list and Rome year at midnight while the device is still in December');
      return;
    }
    const day=page.locator('#booking-calendar-days [data-date="'+date+'"]');
    await day.waitFor();assert.deepEqual(requests.at(-1),[year,month]);
    assert.equal(await day.getAttribute('aria-pressed'),'false');
    assert.equal(await host.locator('input:checked').count(),0);
    assert.equal(await page.locator('#booking-calendar-days button:enabled').count(),1);
    await day.focus();await day.press('Enter');
    assert.equal(await day.getAttribute('aria-pressed'),'true');
    assert.deepEqual(await host.locator('label').allTextContents(),hours.slice(2));
    await host.getByText(next,{exact:true}).click();await nextButton.click();
    await page.locator('#motivo-appuntamento').selectOption(String(serviceId));
    await page.locator('#form-details').fill('Dettaglio da conservare');
    await nextButton.click();await page.locator('#name').fill('Giulia');await page.locator('#surname').fill('Rossi');
    await page.locator('#email').fill('giulia@example.test');await nextButton.click();
    assert.match(await page.locator('#review-date').innerText(),new RegExp(Number(date.slice(-2))+' '));
    // Expiry at the exact start, once by timer, once upon resuming a suspended page.
    if(timestamps) {
      await page.clock.setSystemTime(expiry);
      await page.evaluate(()=>window.dispatchEvent(new Event('pageshow')));
    } else {
      await page.clock.fastForward(expiry.getTime()-initial.getTime());
    }
    await page.locator('[data-steps="3"].active').waitFor();
    assert.match(await page.locator('#booking-calendar-status').innerText(),/trascorso/);
    assert.equal(await host.locator('input:checked').count(),0);assert.ok(await nextButton.isDisabled());
    assert.ok(!(await host.locator('label').allTextContents()).includes(next));
    await host.getByText('12:30',{exact:true}).click();await nextButton.click();
    assert.equal(await page.locator('#form-details').inputValue(),'Dettaglio da conservare');
    await nextButton.click();assert.equal(await page.locator('#email').inputValue(),'giulia@example.test');
    await nextButton.click();await nextButton.click();
    await page.locator('[data-steps="3"].active').waitFor();
    assert.match(await page.locator('#booking-calendar-status').innerText(),/non disponibile/);
    assert.deepEqual(await host.locator('label').allTextContents(),['13:00']);
    await host.getByText('13:00',{exact:true}).click();
    await page.locator('#booking-next-month').click();
    await host.getByText('Nessun appuntamento disponibile per il mese selezionato.').waitFor();
    assert.equal(await page.locator('#booking-calendar-days button:enabled').count(),0);
    assert.ok(await nextButton.isDisabled());
    await page.locator('#booking-prev-month').click();await day.waitFor();
    assert.equal(await day.getAttribute('aria-pressed'),'false');
    assert.deepEqual(errors,[]);
    console.log('PASS: Rome calendar '+date+', expired/equal times hidden, expiry at summary, 422 recovery, month navigation');
  } finally {
    await page.close();
  }
}
