import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import cookieBanner, {
  CHECK_INTERVAL,
  CONTAINER_ID,
  MAX_CHECKS,
  MAX_LOAD_CALLS,
  READY_CHECKS,
} from '../../../src/scripts/modules/cookie-banner';

const LOAD_PERIOD = CHECK_INTERVAL * READY_CHECKS;

let loadBanner;
let readyState;

const addContainer = () => {
  document.body.insertAdjacentHTML('beforeend', `<div id="${CONTAINER_ID}"></div>`);
};

beforeEach(() => {
  vi.useFakeTimers();
  document.body.innerHTML = '';
  readyState = vi.spyOn(document, 'readyState', 'get').mockReturnValue('complete');
  loadBanner = vi.fn();
  window.OneTrust = { LoadBanner: loadBanner };
});

afterEach(() => {
  delete window.OneTrust;
  vi.restoreAllMocks();
  vi.clearAllTimers();
  vi.useRealTimers();
});

describe('cookie banner', () => {
  it('does nothing when the OneTrust container is already there', () => {
    addContainer();
    cookieBanner();
    vi.advanceTimersByTime(CHECK_INTERVAL * MAX_CHECKS);
    expect(loadBanner).not.toHaveBeenCalled();
    expect(vi.getTimerCount()).toBe(0);
  });

  it('loads the banner every 1.5 s while the SDK is ready without its container, at most 5 times', () => {
    cookieBanner();
    vi.advanceTimersByTime(LOAD_PERIOD - 1);
    expect(loadBanner).not.toHaveBeenCalled();
    vi.advanceTimersByTime(1);
    expect(loadBanner).toHaveBeenCalledTimes(1);
    vi.advanceTimersByTime(LOAD_PERIOD);
    expect(loadBanner).toHaveBeenCalledTimes(2);

    vi.advanceTimersByTime(LOAD_PERIOD * (MAX_LOAD_CALLS - 2));
    expect(loadBanner).toHaveBeenCalledTimes(MAX_LOAD_CALLS);
    expect(vi.getTimerCount()).toBe(0);
  });

  it('stops once the banner container appears', () => {
    cookieBanner();
    vi.advanceTimersByTime(LOAD_PERIOD);
    expect(loadBanner).toHaveBeenCalledTimes(1);

    addContainer();
    vi.advanceTimersByTime(CHECK_INTERVAL);
    expect(vi.getTimerCount()).toBe(0);
    expect(loadBanner).toHaveBeenCalledTimes(1);
  });

  it('waits for the page to be loaded', () => {
    readyState.mockReturnValue('loading');
    cookieBanner();
    vi.advanceTimersByTime(CHECK_INTERVAL * MAX_CHECKS);
    expect(loadBanner).not.toHaveBeenCalled();
  });

  it('gives up after 60 checks when the SDK never shows up', () => {
    delete window.OneTrust;
    cookieBanner();
    vi.advanceTimersByTime(CHECK_INTERVAL * MAX_CHECKS);
    expect(vi.getTimerCount()).toBe(1);
    vi.advanceTimersByTime(CHECK_INTERVAL);
    expect(vi.getTimerCount()).toBe(0);
  });
});
