import { expect, test, uniqueEmail } from './support/fixtures';
import { setupBusinessFormFixtures } from './support/business-forms';
import { mockSuccessfulTurnstile, setServerSideTurnstileResult } from './support/turnstile';

// Origin code of an emailing link, received on a page other than the one where the visitor signs.
const ORIGIN_CODE = 'E2E450SITE';
const LANDING_PATH = `/?utm_source=email_action&reserved_originecode=${ORIGIN_CODE}`;

const fillIdentity = async (form, email) => {
  await form.locator('input[name="user_email"]').fill(email);
  // The rest of the form appears once /check-email reports an unknown address.
  await expect(form.locator('input[name="user_firstname"]')).toBeVisible();
  // The civility radio inputs are visually hidden; their labels are the visible controls.
  await form.getByText('Mme', { exact: true }).click();
  await form.locator('input[name="user_firstname"]').fill('Ada');
  await form.locator('input[name="user_lastname"]').fill('Lovelace');
  await form.locator('input[name="user_zipcode"]').fill('75001');
  await form.locator('input[name="user_phone"]').fill('0102030405');
};

const waitForSignaturePost = (page) =>
  page.waitForRequest(
    (request) =>
      request.method() === 'POST' &&
      new URLSearchParams(request.postData() ?? '').has('sign_petition'),
  );

const postedOriginCode = (request) =>
  new URLSearchParams(request.postData() ?? '').get('code_origine');

test.describe('origin code kept from the landing page', () => {
  test('is sent with a petition signed on another page', async ({
    page,
    gotoWithoutCookieOverlay,
  }) => {
    await mockSuccessfulTurnstile(page, {
      token: 'mock-origin-code-petition-token',
    });

    await gotoWithoutCookieOverlay(LANDING_PATH);
    await gotoWithoutCookieOverlay('/petitions/aif-e2e-petition/');
    await setServerSideTurnstileResult(page, 'form.signature-petition-form', {
      success: true,
    });

    await fillIdentity(page.locator('form.signature-petition-form'), uniqueEmail());
    const signature = waitForSignaturePost(page);
    await page.getByRole('button', { name: 'Signer' }).click();

    expect(postedOriginCode(await signature)).toBe(ORIGIN_CODE);
    await expect(page).toHaveURL(/\/petitions\/aif-e2e-petition\/merci\/?/);
  });

  test('is sent with a petition signed in the CLH tunnel', async ({
    page,
    request,
    salesforceTestId,
    gotoWithoutCookieOverlay,
  }) => {
    const fixtures = await setupBusinessFormFixtures(request, salesforceTestId);
    expect(fixtures.ready).toBe(true);
    await mockSuccessfulTurnstile(page, {
      token: 'mock-origin-code-tunnel-token',
    });

    await gotoWithoutCookieOverlay(LANDING_PATH);
    await gotoWithoutCookieOverlay(fixtures.tunnel_path);
    const form = page.locator('form.tunnel-clh-sign-form-anonymous');
    await setServerSideTurnstileResult(page, 'form.tunnel-clh-sign-form-anonymous', {
      success: true,
    });

    await fillIdentity(form, uniqueEmail());
    const formId = await form.getAttribute('id');
    const signature = waitForSignaturePost(page);
    await page.locator(`[form="${formId}"][name="sign_petition"]:visible`).first().click();

    expect(postedOriginCode(await signature)).toBe(ORIGIN_CODE);
  });

  test('sends no code without one in the visit', async ({ page, gotoWithoutCookieOverlay }) => {
    await mockSuccessfulTurnstile(page, {
      token: 'mock-origin-code-none-token',
    });

    await gotoWithoutCookieOverlay('/petitions/aif-e2e-petition/');
    await setServerSideTurnstileResult(page, 'form.signature-petition-form', {
      success: true,
    });

    await fillIdentity(page.locator('form.signature-petition-form'), uniqueEmail());
    const signature = waitForSignaturePost(page);
    await page.getByRole('button', { name: 'Signer' }).click();

    expect(postedOriginCode(await signature)).toBeNull();
  });
});
