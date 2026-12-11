export const CONTAINER_ID = 'onetrust-consent-sdk';
export const CHECK_INTERVAL = 500;
export const STUCK_CHECKS = 3;
export const MAX_CHECKS = 60;
export const MAX_LOAD_CALLS = 5;

const isReady = () =>
  document.readyState === 'complete' && typeof window.OneTrust?.LoadBanner === 'function';

const cookieBanner = () => {
  let checks = 0;
  let stuckChecks = 0;
  let loadCalls = 0;

  const timer = setInterval(() => {
    checks += 1;

    if (document.getElementById(CONTAINER_ID) || checks > MAX_CHECKS) {
      clearInterval(timer);
      return;
    }

    if (!isReady()) {
      wreturn;
    }

    stuckChecks += 1;
    if (stuckChecks % STUCK_CHECKS !== 0 || loadCalls >= MAX_LOAD_CALLS) return;

    loadCalls += 1;
    window.OneTrust.LoadBanner();
  }, CHECK_INTERVAL);
};

export default cookieBanner;
