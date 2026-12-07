const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    const failures = [];
    page.on('pageerror', error => failures.push(error.message));
    let interrupt = true;
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.hostname !== '127.0.0.1') return route.abort();
      if (interrupt && url.searchParams.has('categorie_servizio')) {
        interrupt = false;
        return route.fulfill({ status: 503, contentType: 'application/json', body: '{}' });
      }
      return route.continue();
    });

    await page.goto('http://127.0.0.1:8765/?pagename=psr-ci-assistenza');
    const next = page.locator('.container-assistenza .btn-next-step');
    assert.ok(await next.isDisabled());
    await page.locator('label[for="privacy"]').click();
    await next.click();
    const category = page.locator('#category');
    const service = page.locator('#service');
    await category.selectOption({ label: 'PSR CI anagrafe' });
    await page.locator('#assistance-service-retry').waitFor({ state: 'visible' });
    assert.ok(await service.isDisabled());
    assert.ok(await page.locator('#assistance-service-contact').isVisible());
    await page.locator('#assistance-service-retry').click();
    await page.waitForFunction(() => document.querySelector('#service').options.length === 102);
    await service.selectOption({ label: 'PSR CI anagrafe 101' });
    await page.locator('#description').fill('Richiesta di collaudo');
    assert.ok(await next.isEnabled());
    await category.selectOption({ label: 'PSR CI autorizzazioni' });
    assert.ok(await next.isDisabled());
    await page.waitForFunction(() => document.querySelector('#service').options.length === 2);
    assert.equal(await service.locator('option').last().innerText(), 'PSR CI autorizzazioni 001');
    await service.selectOption({ label: 'PSR CI autorizzazioni 001' });
    await next.click();
    await page.locator('#name').fill('Maria');
    await page.locator('#surname').fill('Rossi');
    await page.locator('#email').fill('collaudo@example.test');
    await next.click();
    assert.equal(await page.locator('#review-category').innerText(), 'PSR CI autorizzazioni');
    assert.equal(await page.locator('#review-service').innerText(), 'PSR CI autorizzazioni 001');
    await next.click();
    await page.locator('#assistance-success').waitFor({ state: 'visible' });
    assert.match(await page.locator('#assistance-ticket').innerText(), /^(ticket_|ASS-)/);
    assert.equal(await page.locator('#assistance-email-recap').innerText(), 'collaudo@example.test');
    assert.deepEqual(failures, []);
    console.log('PASS: assistance form, failed lookup and retry, pagination, category switch, receipt');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
