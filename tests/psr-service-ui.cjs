/* CI-only browser test against the isolated WordPress instance. */
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
  const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
  try {
    for(const width of [360,390,1280]){
      const context=await browser.newContext({viewport:{width,height:900},hasTouch:width<600,isMobile:width<600});
      const page=await context.newPage();
      // Keep requests within the isolated installation, no real external services.
      await page.route('**/*',route=>{
        const url=new URL(route.request().url());
        return ['127.0.0.1','localhost'].includes(url.hostname)?route.continue():route.abort();
      });
      for(const spec of [{slug:'disservizio',privacy:'#privacy',kind:'report'},{slug:'prenotazione',privacy:'#booking-privacy-consent',kind:'booking'}]){
        const url='http://127.0.0.1:8765/?pagename=psr-ci-'+spec.slug;
        await page.goto(url,{waitUntil:'domcontentloaded',timeout:45000});
        const styled=await page.locator('main.psr-service-'+spec.kind).count()>0;
        assert.ok(styled,'style scope missing '+spec.kind);
        await page.waitForFunction(()=>getComputedStyle(document.querySelector('main.psr-service-form')).getPropertyValue('--psr-form-radius').trim()==='14px');
        const next=page.locator('.section-wrapper .btn-next-step');
        await next.waitFor({state:'visible'});
        assert.equal(await next.isDisabled(),true);
        await page.locator('label[for="'+spec.privacy.slice(1)+'"]').click();
        assert.equal(await page.locator(spec.privacy).isChecked(),true);
        await page.waitForFunction(()=>!document.querySelector('.section-wrapper .btn-next-step').disabled);
        await next.click();
        await page.locator('.section-wrapper [data-steps="2"].active').waitFor({state:'visible'});
        const overflow=await page.evaluate(()=>{
          const main=document.querySelector('main.psr-service-form');
          const active=main.querySelector('.section-wrapper .page-step.active');
          const nav=main.querySelector('.section-wrapper .steppers-nav');
          const bounds=[active,nav].map(n=>n.getBoundingClientRect());
          return bounds.some(b=>b.left < -2 || b.right > window.innerWidth+2);
        });
        assert.equal(overflow,false,'step content or navigation overflows '+spec.kind+' '+width);
        const box=await next.boundingBox();
        assert.ok(box && box.height>=44,'touch target below 44px');
        await page.locator('.section-wrapper .btn-back-step').click();
        await page.locator('.section-wrapper [data-steps="1"].active').waitFor({state:'visible'});
        if(spec.kind==='report'){
          const toggle=page.locator('#psr-case-area-toggle');
          await toggle.click();
          await page.locator('#psr-case-area-body').waitFor({state:'visible'});
          await page.locator('#psr-case-area-email').fill('browser-ci@example.test');
          assert.ok(await page.locator('#psr-case-area-auth button').first().isVisible());
          const over=await page.locator('#psr-case-area-body').evaluate(n=>n.scrollWidth>n.clientWidth+2);
          assert.equal(over,false,'citizen area overflow '+width);
          await toggle.click();
          await page.locator('#psr-case-area-body').waitFor({state:'hidden'});
        }
        console.log('PASS: '+spec.kind+' at '+width+'px - responsive, mandatory consent and forward/back');
      }
      await context.close();
    }
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
