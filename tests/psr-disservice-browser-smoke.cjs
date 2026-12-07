// Runs against the isolated WordPress test installation with tracking disabled.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

async function exerciseReport(browser, mobile) {
  const viewport = mobile ? { width: 390, height: 844 } : { width: 1440, height: 900 };
  const page = await browser.newPage({ viewport, isMobile: mobile, hasTouch: mobile });
  const errors = [];
  const origin = 'http://127.0.0.1:8765';
  const email = mobile ? 'report-mobile@example.test' : 'report-desktop@example.test';
  let simulateInterruption = true;
  let submissions = 0;
  page.on('pageerror', error => errors.push(error.message));
  try {
    await page.route('**/*', route => {
      const request = route.request();
      const url = new URL(request.url());
      if (url.origin !== origin) return route.abort();
      if (url.pathname.endsWith('/admin-ajax.php') &&
          new URLSearchParams(request.postData() || '').get('action') === 'save_segnalazione_disservizio') {
        submissions++;
        if (simulateInterruption) {
          simulateInterruption = false;
          return route.fulfill({
            status: 503, contentType: 'application/json',
            body: JSON.stringify({ success: false, data: { message: 'Servizio temporaneamente non disponibile.' } }),
          });
        }
      }
      return route.continue();
    });
    await page.goto(origin + '/?pagename=psr-ci-disservizio');
    const next = page.locator('.btn-next-step');
    assert.ok(await next.isDisabled());
    await page.locator('label[for="privacy"]').click();
    await next.click();
    await page.locator('#luogo-disservizio').selectOption('altro');
    await page.locator('#report-type').selectOption('Buche o dissesto stradale');
    assert.ok(await next.isDisabled());
    await page.locator('#report-reason').fill('Pavimentazione davanti al civico 12');
    await next.click();
    await page.locator('#name').fill('Giulia');
    await page.locator('#surname').fill('Rossi');
    await page.locator('#email').fill(email);
    await next.click();
    assert.equal(await page.locator('#review-email').innerText(), email);
    await page.locator('[data-edit-step="2"]').click();
    assert.equal(await page.locator('#report-type').inputValue(), 'Buche o dissesto stradale');
    await page.locator('#report-reason').fill('Pavimentazione da ripristinare');
    await next.click();
    await next.click();
    assert.equal(await page.locator('#review-reason').innerText(), 'Pavimentazione da ripristinare');
    await next.click();
    await page.locator('#report-error').waitFor();
    assert.match(await page.locator('#report-error').innerText(), /temporaneamente/);
    assert.ok(await next.isEnabled());
    await next.click();
    await page.locator('#report-success').waitFor();
    assert.match(await page.locator('#report-ticket-code').innerText(), /^SEG-\d{8}-\d+$/);
    assert.equal(submissions, 2);
    assert.deepEqual(errors, []);
    console.log('PASS: disservice form, editable summary, recovery and real ticket (' + (mobile ? 'mobile' : 'desktop') + ')');
  } finally {
    await page.close();
  }
}

(async () => {
  const browser = await chromium.launch();
  try {
    await exerciseReport(browser, false);
    await exerciseReport(browser, true);
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
