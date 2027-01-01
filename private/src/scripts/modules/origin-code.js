/**
 * Origin code of the incoming link (emailing, social networks...): `reserved_originecode`,
 * or its alias `code_origine`, in the URL of a page. A well-formed code is kept in the tab
 * (sessionStorage), and a new one replaces it. Donations and petitions follow different rules,
 * hence two separate keys:
 *
 * - Donations (AIF-425): the code received on any page of the site replaces the code of every
 *   link to the donation site, until the tab is closed.
 * - Petitions (AIF-450): along the CLH path only (campaign page, campaign petitions, tunnel:
 *   pages with the `is-clh-page` body class), the code received on a CLH page is sent with a
 *   CLH petition signed later. Elsewhere, a petition only sends the code of its own page URL.
 */
export const ORIGIN_CODE_STORAGE_KEY = 'aif_clh_origin_code';
export const DONATION_CODE_STORAGE_KEY = 'aif_reserved_originecode';

const DONATION_HOST = 'soutenir.amnesty.fr';
const DONATION_PARAM = 'reserved_originecode';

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

const readKeptCode = (storageKey) => {
  try {
    const value = window.sessionStorage.getItem(storageKey);
    return isValidCode(value) ? value : null;
  } catch {
    return null;
  }
};

const keepCode = (storageKey, code) => {
  try {
    window.sessionStorage.setItem(storageKey, code);
  } catch {
    // Storage unavailable (blocked, quota): the code still applies to its own page.
  }
};

/**
 * Keeps the origin code of the current page URL for the donation links and, on a CLH page, for
 * the petitions of the CLH path. Malformed codes are not kept.
 */
export const keepOriginCodeFromUrl = () => {
  const code = readOriginCodeFromUrl();
  if (!isValidCode(code)) {
    return;
  }

  keepCode(DONATION_CODE_STORAGE_KEY, code);
  if (isClhPage()) {
    keepCode(ORIGIN_CODE_STORAGE_KEY, code);
  }
};

/**
 * Origin code to send with a petition signature: the one of the current page URL, otherwise,
 * on a CLH page, the one kept since the landing page, otherwise null (the petition's default
 * code applies).
 */
export const getOriginCode = () =>
  readOriginCodeFromUrl() ?? (isClhPage() ? readKeptCode(ORIGIN_CODE_STORAGE_KEY) : null);

// The kept code is the latest one received; the page URL only serves without storage.
const getDonationCode = () => {
  const keptCode = readKeptCode(DONATION_CODE_STORAGE_KEY);
  if (keptCode) {
    return keptCode;
  }

  const code = readOriginCodeFromUrl();
  return isValidCode(code) ? code : null;
};

const applyCodeToLink = (link, code) => {
  let url;
  try {
    url = new URL(link.href);
  } catch {
    return;
  }

  if (url.hostname !== DONATION_HOST || url.searchParams.get(DONATION_PARAM) === code) {
    return;
  }

  url.searchParams.set(DONATION_PARAM, code);
  link.setAttribute('href', url.toString());
};

/**
 * Puts the kept origin code on every link to the donation site. Without any code, each link
 * keeps its own.
 *
 * @returns {() => void} removes the listeners
 */
export const applyOriginCodeToDonationLinks = () => {
  const code = getDonationCode();
  if (code) {
    document.querySelectorAll('a[href]').forEach((link) => applyCodeToLink(link, code));
  }

  // Applied again just before a link is followed, for the links added after the page load (exit
  // popin) and the pages restored from the back-forward cache after a new code was received.
  const onLinkActivation = (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    const currentCode = link && getDonationCode();
    if (currentCode) {
      applyCodeToLink(link, currentCode);
    }
  };

  const events = ['click', 'auxclick', 'contextmenu'];
  events.forEach((type) => document.addEventListener(type, onLinkActivation, true));

  return () => {
    events.forEach((type) => document.removeEventListener(type, onLinkActivation, true));
  };
};
