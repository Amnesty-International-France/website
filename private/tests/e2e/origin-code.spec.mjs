import { expect, test, uniqueEmail } from './support/fixtures';
import { setupBusinessFormFixtures } from './support/business-forms';
import { mockSuccessfulTurnstile, setServerSideTurnstileResult } from './support/turnstile';

// Origin code of an emailing link that leads to the CLH campaign page.
const ORIGIN_CODE = 'E2E450CLH';
const CAMPAIGN_PATH = '/nous-connaitre/nos-combats/changez-leur-histoire/';
const withOriginCode = (path) =>
  `${path}?utm_source=email_action&reserved_originecode=${ORIGIN_CODE}`;

const CLH_PETITION_PATH = '/petitions/aif-e2e-clh-petition/';
const OTHER_PETITION_PATH = '/petitions/aif-e2e-petition/';
const PETITION_FORM = 'form.signature-petition-form';
const TUNNEL_FORM = 'form.tunnel-clh-sign-form-anonymous';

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

// Signs the petition page open in `page` and returns the origin code it posted.
const signPetitionPage = async (page) => {
  await setServerSideTurnstileResult(page, PETITION_FORM, { success: true });
  await fillIdentity(page.locator(PETITION_FORM), uniqueEmail());

  const signature = waitForSignaturePost(page);
  await page.locator(PETITION_FORM).getByRole('button', { name: 'Signer' }).click();

  return postedOriginCode(await signature);
};

test.describe('origin code kept along the CLH path', () => {
  test.beforeEach(async ({ request, salesforceTestId }) => {
    const fixtures = await setupBusinessFormFixtures(request, salesforceTestId);
    expect(fixtures.ready).toBe(true);
  });

  test('is sent with a CLH petition signed after the campaign page', async ({
    page,
    gotoWithoutCookieOverlay,
  }) => {
    await mockSuccessfulTurnstile(page, {
      token: 'mock-origin-code-clh-petition-token',
    });

    await gotoWithoutCookieOverlay(withOriginCode(CAMPAIGN_PATH));
    await gotoWithoutCookieOverlay(CLH_PETITION_PATH);

    expect(await signPetitionPage(page)).toBe(ORIGIN_CODE);
  });

  test('is sent with a petition signed in the tunnel after the campaign page', async ({
    page,
    gotoWithoutCookieOverlay,
  }) => {
    await mockSuccessfulTurnstile(page, {
      token: 'mock-origin-code-tunnel-token',
    });

    await gotoWithoutCookieOverlay(withOriginCode(CAMPAIGN_PATH));
    await gotoWithoutCookieOverlay(`${CAMPAIGN_PATH}campagne/`);
    const form = page.locator(TUNNEL_FORM);
    await setServerSideTurnstileResult(page, TUNNEL_FORM, { success: true });

    await fillIdentity(form, uniqueEmail());
    const formId = await form.getAttribute('id');
    const signature = waitForSignaturePost(page);
    await page.locator(`[form="${formId}"][name="sign_petition"]:visible`).first().click();

    expect(postedOriginCode(await signature)).toBe(ORIGIN_CODE);
  });

  test('is not sent with a petition outside the campaign', async ({
    page,
    gotoWithoutCookieOverlay,
  }) => {
    await mockSuccessfulTurnstile(page, {
      token: 'mock-origin-code-other-petition-token',
    });

    await gotoWithoutCookieOverlay(withOriginCode(CAMPAIGN_PATH));
    await gotoWithoutCookieOverlay(OTHER_PETITION_PATH);

    expect(await signPetitionPage(page)).toBeNull();
  });

  test('is not kept from a page outside the CLH path', async ({
    page,
    gotoWithoutCookieOverlay,
  }) => {
    await mockSuccessfulTurnstile(page, {
      token: 'mock-origin-code-home-token',
    });

    await gotoWithoutCookieOverlay(withOriginCode('/'));
    await gotoWithoutCookieOverlay(CLH_PETITION_PATH);

    expect(await signPetitionPage(page)).toBeNull();
  });
});
