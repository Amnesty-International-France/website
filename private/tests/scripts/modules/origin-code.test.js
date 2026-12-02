import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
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
