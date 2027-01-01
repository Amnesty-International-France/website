import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  applyOriginCodeToDonationLinks,
  DONATION_CODE_STORAGE_KEY,
  getOriginCode,
  keepOriginCodeFromUrl,
  ORIGIN_CODE_STORAGE_KEY,
  readOriginCodeFromUrl,
} from '../../../src/scripts/modules/origin-code';

const visit = (url) => window.history.replaceState(null, '', url);

describe('origin code kept along the CLH path', () => {
  beforeEach(() => {
    window.sessionStorage.clear();
    document.body.className = 'is-clh-page';
  });

  afterEach(() => {
    visit('/');
    document.body.className = '';
    vi.restoreAllMocks();
  });

  it('reads reserved_originecode first, then its alias code_origine', () => {
    visit('/?code_origine=ALIAS&reserved_originecode=MAIN');
    expect(readOriginCodeFromUrl()).toBe('MAIN');

    visit('/?code_origine=ALIAS');
    expect(readOriginCodeFromUrl()).toBe('ALIAS');

    visit('/?reserved_originecode=&code_origine=ALIAS');
    expect(readOriginCodeFromUrl()).toBe('ALIAS');

    visit('/?utm_source=email');
    expect(readOriginCodeFromUrl()).toBeNull();
  });

  it('keeps the code of the CLH landing page for the next CLH pages', () => {
    visit('/changez-leur-histoire/?utm_source=email_action&reserved_originecode=26BJPE1ALL');
    keepOriginCodeFromUrl();

    visit('/petitions/une-petition/');
    keepOriginCodeFromUrl();

    expect(getOriginCode()).toBe('26BJPE1ALL');
  });

  it('replaces the kept code with a new code from the URL', () => {
    visit('/?reserved_originecode=FIRST');
    keepOriginCodeFromUrl();
    visit('/petitions/une-petition-clh/?code_origine=SECOND');
    keepOriginCodeFromUrl();
    visit('/petitions/une-petition/');

    expect(getOriginCode()).toBe('SECOND');
  });

  it('prefers the code of the current page URL to the kept one', () => {
    window.sessionStorage.setItem(ORIGIN_CODE_STORAGE_KEY, 'KEPT');
    visit('/petitions/une-petition/?reserved_originecode=HERE');

    expect(getOriginCode()).toBe('HERE');
  });

  it('does not keep a malformed code, but still sends it from its own page', () => {
    visit('/?reserved_originecode=%3Cscript%3E');
    keepOriginCodeFromUrl();

    expect(window.sessionStorage.getItem(ORIGIN_CODE_STORAGE_KEY)).toBeNull();
    expect(getOriginCode()).toBe('<script>');

    visit('/petitions/une-petition/');
    expect(getOriginCode()).toBeNull();
  });

  it('keeps a code trimmed of its spaces, up to 50 characters', () => {
    const longest = 'A'.repeat(50);
    visit(`/?reserved_originecode=%20${longest}%20`);
    keepOriginCodeFromUrl();
    visit('/petitions/une-petition/');

    expect(getOriginCode()).toBe(longest);
  });

  it('does not keep a code longer than 50 characters', () => {
    visit(`/?reserved_originecode=${'A'.repeat(51)}`);
    keepOriginCodeFromUrl();

    expect(window.sessionStorage.getItem(ORIGIN_CODE_STORAGE_KEY)).toBeNull();
  });

  it('ignores a malformed kept code', () => {
    window.sessionStorage.setItem(ORIGIN_CODE_STORAGE_KEY, 'not valid');
    visit('/petitions/une-petition/');

    expect(getOriginCode()).toBeNull();
  });

  it('returns null without any code', () => {
    visit('/petitions/une-petition/');

    expect(getOriginCode()).toBeNull();
  });

  it('still applies the code to its own page when the storage is unavailable', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    visit('/petitions/une-petition/?reserved_originecode=HERE');

    expect(() => keepOriginCodeFromUrl()).not.toThrow();
    expect(getOriginCode()).toBe('HERE');

    visit('/petitions/une-petition/');
    expect(getOriginCode()).toBeNull();
  });

  it('does not keep the code of a page outside the CLH path', () => {
    document.body.className = '';
    visit('/?reserved_originecode=HOME');
    keepOriginCodeFromUrl();

    expect(window.sessionStorage.getItem(ORIGIN_CODE_STORAGE_KEY)).toBeNull();
  });

  it('does not apply the kept code outside the CLH path', () => {
    window.sessionStorage.setItem(ORIGIN_CODE_STORAGE_KEY, 'KEPT');
    document.body.className = '';
    visit('/petitions/une-autre-petition/');

    expect(getOriginCode()).toBeNull();

    visit('/petitions/une-autre-petition/?reserved_originecode=HERE');
    expect(getOriginCode()).toBe('HERE');
  });

  it('does not replace the kept code with one received outside the CLH path', () => {
    window.sessionStorage.setItem(ORIGIN_CODE_STORAGE_KEY, 'KEPT');
    document.body.className = '';
    visit('/?reserved_originecode=HOME');
    keepOriginCodeFromUrl();

    document.body.className = 'is-clh-page';
    visit('/changez-leur-histoire/campagne/');
    expect(getOriginCode()).toBe('KEPT');
  });
});

describe('origin code kept until the donation', () => {
  const DONATION_URL =
    'https://soutenir.amnesty.fr/b?cid=66&reserved_originecode=LINK_B&amount=1500&frequency=regular';

  let stop = () => {};

  const donationLink = () => document.getElementById('donation');

  const codeOf = (link) => new URL(link.href).searchParams.get('reserved_originecode');

  // Loads a page of the site in the same tab, as App() does.
  const openPage = (url, bodyClass = '') => {
    stop();
    visit(url);
    document.body.className = bodyClass;
    document.body.innerHTML = `
      <a id="donation" href="${DONATION_URL}"><span>Faire un don</span></a>
      <a id="without-code" href="https://soutenir.amnesty.fr/b?cid=246&lang=fr_FR">Don</a>
      <a id="petition" href="https://www.amnesty.fr/petitions?reserved_originecode=PET01">Pétitions</a>
      <a id="relative" href="/agir">Agir</a>
    `;
    keepOriginCodeFromUrl();
    stop = applyOriginCodeToDonationLinks();
  };

  const activate = (link, type = 'click') => {
    link.addEventListener(type, (event) => event.preventDefault(), { once: true });
    link.dispatchEvent(new MouseEvent(type, { bubbles: true, cancelable: true }));
  };

  beforeEach(() => {
    window.sessionStorage.clear();
  });

  afterEach(() => {
    stop();
    stop = () => {};
    visit('/');
    document.body.className = '';
    document.body.innerHTML = '';
    vi.restoreAllMocks();
  });

  it('puts the code of the page URL on the donation links, and keeps their other parameters', () => {
    openPage('/?reserved_originecode=CODE_A');

    const url = new URL(donationLink().href);
    expect(url.searchParams.get('reserved_originecode')).toBe('CODE_A');
    expect(url.searchParams.get('cid')).toBe('66');
    expect(url.searchParams.get('amount')).toBe('1500');
    expect(url.searchParams.get('frequency')).toBe('regular');
    expect(codeOf(document.getElementById('without-code'))).toBe('CODE_A');
  });

  it('accepts the alias code_origine', () => {
    openPage('/?code_origine=CODE_A');

    expect(codeOf(donationLink())).toBe('CODE_A');
  });

  it('keeps the code on the next pages, CLH or not', () => {
    openPage('/?reserved_originecode=CODE_A');
    openPage('/actualites/');
    openPage('/nous-connaitre/');
    expect(codeOf(donationLink())).toBe('CODE_A');

    openPage('/changez-leur-histoire/', 'is-clh-page');
    expect(codeOf(donationLink())).toBe('CODE_A');
  });

  it('keeps the code after a petition', () => {
    openPage('/petitions/une-petition/?reserved_originecode=CODE_A');
    openPage('/petitions/une-petition/merci/');

    expect(codeOf(donationLink())).toBe('CODE_A');
  });

  it('replaces the kept code with a new code from the URL', () => {
    openPage('/?reserved_originecode=CODE_A');
    openPage('/actualites/?reserved_originecode=CODE_C');
    openPage('/nous-connaitre/');

    expect(codeOf(donationLink())).toBe('CODE_C');
  });

  it('leaves each link its own code without any code, and in a new session', () => {
    openPage('/');
    activate(donationLink());
    expect(donationLink().href).toBe(DONATION_URL);

    openPage('/?reserved_originecode=CODE_A');
    window.sessionStorage.clear();
    openPage('/');
    activate(donationLink());
    expect(donationLink().href).toBe(DONATION_URL);
  });

  it.each(['%3Cscript%3E', 'A'.repeat(51), 'CODE%20A'])('ignores the malformed code %s', (code) => {
    openPage(`/?reserved_originecode=${code}`);
    activate(donationLink());

    expect(window.sessionStorage.getItem(DONATION_CODE_STORAGE_KEY)).toBeNull();
    expect(donationLink().href).toBe(DONATION_URL);
  });

  it('does not replace the kept code with a malformed one', () => {
    openPage('/?reserved_originecode=CODE_A');
    openPage('/actualites/?reserved_originecode=%3Cscript%3E');

    expect(codeOf(donationLink())).toBe('CODE_A');
  });

  it('does not touch the other links', () => {
    openPage('/?reserved_originecode=CODE_A');
    activate(document.getElementById('petition'));

    expect(codeOf(document.getElementById('petition'))).toBe('PET01');
    expect(document.getElementById('relative').getAttribute('href')).toBe('/agir');
  });

  it.each(['click', 'auxclick', 'contextmenu'])(
    'puts the code on a link added after the page load, on %s',
    (type) => {
      openPage('/?reserved_originecode=CODE_A');
      const link = donationLink().cloneNode(true);
      link.href = DONATION_URL;
      document.body.append(link);

      link.firstElementChild.addEventListener(type, (event) => event.preventDefault());
      link.firstElementChild.dispatchEvent(
        new MouseEvent(type, { bubbles: true, cancelable: true }),
      );

      expect(codeOf(link)).toBe('CODE_A');
    },
  );

  it('applies on click the code received since by another page of the tab', () => {
    // Page restored from the back-forward cache: its scripts do not run again.
    openPage('/?reserved_originecode=CODE_A');
    window.sessionStorage.setItem(DONATION_CODE_STORAGE_KEY, 'CODE_C');
    activate(donationLink());

    expect(codeOf(donationLink())).toBe('CODE_C');
  });

  it('still applies the code to its own page when the storage is unavailable', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    openPage('/?reserved_originecode=CODE_A');

    expect(codeOf(donationLink())).toBe('CODE_A');
  });

  it('never sends the code kept for donations with a petition', () => {
    openPage('/?reserved_originecode=CODE_A');

    openPage('/petitions/une-petition/');
    expect(codeOf(donationLink())).toBe('CODE_A');
    expect(getOriginCode()).toBeNull();

    openPage('/petitions/une-petition-clh/', 'is-clh-page');
    expect(getOriginCode()).toBeNull();
  });
});
