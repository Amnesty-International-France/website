/**
 * Origin code of the incoming link (emailing, social networks...): `reserved_originecode`,
 * or its alias `code_origine`, in the URL of a page.
 *
 * Along the CLH path only (campaign page, campaign petitions, tunnel: pages with the
 * `is-clh-page` body class), the code is kept in the tab (sessionStorage) from the page the
 * visitor lands on, so that a CLH petition signed later is attributed to the incoming link.
 * A new code in the URL of a CLH page replaces the kept one. Elsewhere on the site, a petition
 * only sends the code of its own page URL (keeping it site-wide waits for AIF-425, in 2027).
 */
export const ORIGIN_CODE_STORAGE_KEY = 'aif_clh_origin_code';

// Added by aif_clh_body_class() on the server.
const CLH_PAGE_CLASS = 'is-clh-page';

const URL_PARAMS = ['reserved_originecode', 'code_origine'];

// Same rule as amnesty_sanitize_origin_code() on the server.
const CODE_PATTERN = /^[A-Za-z0-9_-]{1,50}$/;

const isValidCode = (value) => typeof value === 'string' && CODE_PATTERN.test(value);

const isClhPage = () => document.body.classList.contains(CLH_PAGE_CLASS);

/**
 * First non-empty origin code of the current page URL, `reserved_originecode` first.
 * Not checked against CODE_PATTERN: on its own page, the code is sent as the URL gives it,
 * as before.
 */
export const readOriginCodeFromUrl = () => {
  const params = new URLSearchParams(window.location.search);

  return URL_PARAMS.map((name) => params.get(name)?.trim()).find(Boolean) ?? null;
};

const readKeptOriginCode = () => {
  try {
    const value = window.sessionStorage.getItem(ORIGIN_CODE_STORAGE_KEY);
    return isValidCode(value) ? value : null;
  } catch {
    return null;
  }
};

/**
 * On a CLH page, keeps the origin code of the current page URL for the rest of the CLH path.
 * Malformed codes are not kept.
 */
export const keepOriginCodeFromUrl = () => {
  if (!isClhPage()) {
    return;
  }

  const code = readOriginCodeFromUrl();
  if (!isValidCode(code)) {
    return;
  }

  try {
    window.sessionStorage.setItem(ORIGIN_CODE_STORAGE_KEY, code);
  } catch {
    // Storage unavailable (blocked, quota): the code still applies to its own page.
  }
};

/**
 * Origin code to send with a petition signature: the one of the current page URL, otherwise,
 * on a CLH page, the one kept since the landing page, otherwise null (the petition's default
 * code applies).
 */
export const getOriginCode = () =>
  readOriginCodeFromUrl() ?? (isClhPage() ? readKeptOriginCode() : null);
