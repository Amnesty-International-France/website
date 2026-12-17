import { expect, test } from './support/fixtures';
import { mockSuccessfulTurnstile, setServerSideTurnstileResult } from './support/turnstile';

// AIF-440: search of Mon espace. Contents seeded by support/seed-wordpress.php
// ("zorglub", "quetzalzorg", "fichezorg"); the member lookup of the donors
// is faked by aif-e2e-support.php.
const LOGIN_FORM = '.login-form form.aif-form-container';

// gotoWithoutCookieOverlay hides the cookie banner on one page only: these
// tests go through several pages (login, Mon espace, results), hide it on all.
const hideCookieOverlay = (page) =>
  page.addInitScript(() => {
    document.addEventListener('DOMContentLoaded', () => {
      const style = document.createElement('style');
      style.textContent =
        '#onetrust-consent-sdk, .onetrust-pc-dark-filter { display: none !important; pointer-events: none !important; }';
      document.head.append(style);
    });
  });

// One verified donor per project: desktop and mobile run in parallel and must
// not share a session. Any e2e-…@example.test address is a member, unless the
// X-AIF-E2E-APEX-RESULT header says otherwise (aif-e2e-support.php).
const login = async (page, goto) => {
  await hideCookieOverlay(page);
  const response = await page.request.post('/wp-json/aif-e2e/v1/verified-donor', {
    data: { suffix: `search-${test.info().project.name}` },
  });
  expect(response.ok()).toBe(true);
  const donor = await response.json();

  await mockSuccessfulTurnstile(page, { token: 'mock-my-space-search-login' });
  await goto('/connectez-vous/');
  await setServerSideTurnstileResult(page, LOGIN_FORM, { success: true });
  await page.locator(`${LOGIN_FORM} #email`).fill(donor.email);
  await page.locator(`${LOGIN_FORM} #password`).fill(donor.password);
  await page.locator(`${LOGIN_FORM} button[type="submit"]`).click();
};

// The header field on desktop; on mobile, the field the black bar's magnifier unfolds.
const searchField = (page) =>
  page.getByRole('searchbox', { name: 'Rechercher dans Mon espace' }).filter({ visible: true });

const openSearch = async (page, isMobile) => {
  if (isMobile) {
    await page.getByRole('button', { name: 'Ouvrir la recherche' }).click();
  }
  await expect(searchField(page)).toBeVisible();
};

const search = async (page, isMobile, term) => {
  await openSearch(page, isMobile);
  await searchField(page).fill(term);
  await searchField(page).press('Enter');
  await expect(page).toHaveURL(/\/mon-espace\/recherche\/\?q=/);
};

const pagesSection = (page) => page.getByRole('region', { name: /^Pages/ });
const documentsSection = (page) => page.getByRole('region', { name: /^Documents/ });

test.describe('Mon espace search (AIF-440)', () => {
  test.describe('member', () => {
    test.beforeEach(async ({ page, gotoWithoutCookieOverlay }) => {
      await login(page, gotoWithoutCookieOverlay);
      await expect(page).toHaveURL(/\/mon-espace\/$/);
    });

    test('finds pages, news, running petitions and private documents, never public content', async ({
      page,
      isMobile,
    }) => {
      await search(page, isMobile, 'zorglub');

      await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        'Résultats pour « zorglub »',
      );
      // CA-440-01 and CA-440-05.
      for (const title of [
        'Page éditoriale (e2e recherche)',
        'Actualité zorglub (e2e recherche)',
        'Pétition zorglub en cours (e2e recherche)',
      ]) {
        await expect(pagesSection(page).getByRole('link', { name: title })).toBeVisible();
      }
      await expect(page.getByText('Pétition zorglub terminée (e2e recherche)')).toHaveCount(0);
      // Every result has a date: a page shows its last update.
      await expect(
        pagesSection(page)
          .getByRole('listitem')
          .filter({ hasText: 'Page éditoriale (e2e recherche)' })
          .locator('.aif-my-space-search-result__date'),
      ).toHaveText(/Mis à jour le\s+\d{1,2} \S+ \d{4}/);
      await expect(pagesSection(page).getByRole('listitem').locator('time')).toHaveCount(3);
      // CA-440-02.
      await expect(
        documentsSection(page).getByRole('link', {
          name: /Procès-verbal zorglub \(e2e recherche\)/,
        }),
      ).toBeVisible();
      // CA-440-03: the public site keeps its own search.
      await expect(
        page.getByText('Article public zorglub quetzalzorg (e2e recherche)'),
      ).toHaveCount(0);
      await expect(page.getByText('Document public zorglub (e2e recherche)')).toHaveCount(0);
    });

    test('finds a private document by its Extrait and shows it under the title', async ({
      page,
      isMobile,
    }) => {
      // CA-440-10.
      await search(page, isMobile, 'quetzalzorg');

      const result = documentsSection(page)
        .getByRole('listitem')
        .filter({ hasText: 'Procès-verbal zorglub (e2e recherche)' });
      await expect(result).toBeVisible();
      await expect(result.getByText('Compte rendu de la motion quetzalzorg.')).toBeVisible();
      await expect(documentsSection(page).getByRole('listitem')).toHaveCount(1);
      await expect(
        pagesSection(page).getByText('Aucune page ne correspond à votre recherche.'),
      ).toBeVisible();
    });

    test('says when nothing matches', async ({ page, isMobile }) => {
      // CA-440-04.
      await search(page, isMobile, 'zzqxwvkorg');

      await expect(page.getByRole('status')).toHaveText(
        'Aucun résultat ne correspond à votre recherche.',
      );
    });

    test('does not send an empty search', async ({ page, isMobile }) => {
      // CA-440-09.
      await openSearch(page, isMobile);
      await searchField(page).press('Enter');

      await expect(page).toHaveURL(/\/mon-espace\/$/);
    });

    test('shows 10 documents, then 10 more on « En afficher plus »', async ({ page }) => {
      // CA-440-12.
      await page.goto('/mon-espace/recherche/?q=fichezorg');
      await expect(documentsSection(page).getByRole('listitem')).toHaveCount(10);

      await documentsSection(page).getByRole('link', { name: 'En afficher plus' }).click();

      await expect(page).toHaveURL(/[?&]documents=20/);
      await expect(documentsSection(page).getByRole('listitem')).toHaveCount(12);
      await expect(
        documentsSection(page).getByRole('link', { name: 'En afficher plus' }),
      ).toHaveCount(0);
    });

    test('orders the results by relevance, then by date on « Plus ancien » and « Plus récent »', async ({
      page,
    }) => {
      const documentTitles = documentsSection(page).getByRole('heading', {
        level: 3,
      });
      const sort = page.getByRole('navigation', {
        name: 'Trier les résultats',
      });

      await page.goto('/mon-espace/recherche/?q=fichezorg');
      await expect(sort.getByRole('link', { name: 'Pertinence' })).toHaveAttribute(
        'aria-current',
        'true',
      );
      await expect(documentTitles.first()).toHaveText(/^\s*Fiche fichezorg 12/);
      // The publication date of a document, as on the public search.
      await expect(
        documentsSection(page).getByRole('listitem').first().locator('time'),
      ).toHaveAttribute('datetime', '2026-01-12');

      await sort.getByRole('link', { name: 'Plus ancien' }).click();
      await expect(page).toHaveURL(/[?&]tri=ancien/);
      await expect(sort.getByRole('link', { name: 'Plus ancien' })).toHaveAttribute(
        'aria-current',
        'true',
      );
      await expect(documentTitles.first()).toHaveText(/^\s*Fiche fichezorg 01/);

      // « En afficher plus » keeps the order.
      await documentsSection(page).getByRole('link', { name: 'En afficher plus' }).click();
      await expect(page).toHaveURL(/[?&]tri=ancien/);
      await expect(documentTitles.last()).toHaveText(/^\s*Fiche fichezorg 12/);

      await sort.getByRole('link', { name: 'Plus récent' }).click();
      await expect(page).toHaveURL(/[?&]tri=recent/);
      await expect(documentTitles.first()).toHaveText(/^\s*Fiche fichezorg 12/);
    });

    test('puts first the title holding the word, singular or plural, and shows where a page holds it', async ({
      page,
    }) => {
      const pageTitles = pagesSection(page).getByRole('heading', { level: 3 });

      await page.goto('/mon-espace/recherche/?q=pertinzorgs');
      await expect(pageTitles).toHaveText([
        /Actualité contre la non-pertinzorg \(e2e pertinence\)/,
        /Page récente \(e2e pertinence\)/,
      ]);

      const excerpt = pagesSection(page)
        .getByRole('listitem')
        .nth(1)
        .locator('.aif-my-space-search-result__excerpt');
      await expect(excerpt).toHaveText(/^… .*Nous luttons contre les pertinzorgs au quotidien\.$/);
      await expect(excerpt.locator('mark')).toHaveText('pertinzorgs');
    });

    test('the black bar magnifier opens and closes the search on mobile', async ({
      page,
      isMobile,
    }) => {
      test.skip(!isMobile, 'The magnifier only shows on mobile.');

      const toggle = page.locator('#aif-my-space-search-toggle');
      await expect(toggle).toHaveAttribute('aria-expanded', 'false');

      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-expanded', 'true');
      await expect(searchField(page)).toBeFocused();

      await page.keyboard.press('Escape');
      await expect(toggle).toHaveAttribute('aria-expanded', 'false');
      await expect(toggle).toBeFocused();
      await expect(searchField(page)).toHaveCount(0);
    });
  });

  test('a donor who is not a member has no search', async ({
    page,
    context,
    gotoWithoutCookieOverlay,
    salesforceTestId,
  }) => {
    // CA-440-07. salesforceTestId sets the context's headers first: add this one after it.
    await context.setExtraHTTPHeaders({
      'X-AIF-E2E-Test-Id': salesforceTestId,
      'X-AIF-E2E-APEX-RESULT': 'non-member',
    });
    await login(page, gotoWithoutCookieOverlay);
    await expect(page).toHaveURL(/\/mon-espace\/mes-dons\/$/);

    await expect(page.getByRole('searchbox', { name: 'Rechercher dans Mon espace' })).toHaveCount(
      0,
    );
    await expect(page.locator('#aif-my-space-search-toggle')).toHaveCount(0);

    await page.goto('/mon-espace/recherche/?q=zorglub');
    await expect(page).toHaveURL(/\/mon-espace\/mes-dons\/$/);
  });
  // The results flag is a public query var: it must not show results outside
  // the page auth_my_space() guards.
  test('the results flag shows nothing on another URL to a visitor who is not logged in', async ({
    page,
  }) => {
    await hideCookieOverlay(page);
    await page.goto('/?aif_my_space_search_page=1&q=zorglub');

    await expect(page.getByRole('heading', { name: /Résultats pour/ })).toHaveCount(0);
    await expect(page.getByText('Procès-verbal zorglub (e2e recherche)')).toHaveCount(0);
  });

  test('the results flag shows nothing to a donor who is not a member', async ({
    page,
    context,
    gotoWithoutCookieOverlay,
    salesforceTestId,
  }) => {
    await context.setExtraHTTPHeaders({
      'X-AIF-E2E-Test-Id': salesforceTestId,
      'X-AIF-E2E-APEX-RESULT': 'non-member',
    });
    await login(page, gotoWithoutCookieOverlay);
    await expect(page).toHaveURL(/\/mon-espace\/mes-dons\/$/);

    await page.goto('/mon-espace/mes-dons/?aif_my_space_search_page=1&q=zorglub');

    await expect(page.getByRole('heading', { name: /Résultats pour/ })).toHaveCount(0);
    await expect(page.getByText('Procès-verbal zorglub (e2e recherche)')).toHaveCount(0);
  });
});
