export const CONTAINER_ID = 'onetrust-consent-sdk';
export const CHECK_INTERVAL = 500;
export const READY_CHECKS = 3;
export const MAX_CHECKS = 60;
export const MAX_LOAD_CALLS = 5;

const isReady = () =>
  document.readyState === 'complete' && typeof window.OneTrust?.LoadBanner === 'function';

const cookieBanner = () => {
  let checks = 0;
  let readyChecks = 0;
  let loadCalls = 0;

  const timer = setInterval(() => {
    checks += 1;

    if (document.getElementById(CONTAINER_ID) || checks > MAX_CHECKS) {
      clearInterval(timer);
      return;
    }

    if (!isReady()) {
      return;
    }

    readyChecks += 1;
    if (readyChecks % READY_CHECKS !== 0) return;

    loadCalls += 1;
    window.OneTrust.LoadBanner();
    if (loadCalls >= MAX_LOAD_CALLS) clearInterval(timer);
  }, CHECK_INTERVAL);
};

export default cookieBanner;
