/**
 * Origin code of the incoming link (emailing, social networks...): `reserved_originecode`,
 * or its alias `code_origine`, in the URL of a page.
 *
 * The code is kept in the tab (sessionStorage) from the page the visitor lands on, so that a
 * petition signed later in the visit, on another page, is attributed to the incoming link.
 * A new code in the URL replaces the kept one.
 */
export const ORIGIN_CODE_STORAGE_KEY = 'aif_origin_code';

const URL_PARAMS = ['reserved_originecode', 'code_origine'];

// Same rule as amnesty_sanitize_origin_code() on the server.
const CODE_PATTERN = /^[A-Za-z0-9_-]{1,50}$/;

const isValidCode = (value) => typeof value === 'string' && CODE_PATTERN.test(value);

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
 * Keeps the origin code of the current page URL for the rest of the visit.
 * Malformed codes are not kept.
 */
export const keepOriginCodeFromUrl = () => {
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
 * Origin code to send with a petition signature: the one of the current page URL, otherwise
 * the one kept since the landing page, otherwise null (the petition's default code applies).
 */
export const getOriginCode = () => readOriginCodeFromUrl() ?? readKeptOriginCode();
