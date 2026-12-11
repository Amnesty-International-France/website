/**
 * AIF-440: on mobile, the magnifier of the Mon espace black bar unfolds the
 * search field below the bar.
 */
const mySpaceSearch = () => {
  const toggle = document.querySelector('#aif-my-space-search-toggle');
  const panel = document.querySelector('#aif-my-space-search-panel');

  if (!toggle || !panel) {
    return;
  }

  const label = toggle.querySelector('.screen-reader-text');

  const setOpen = (open) => {
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
    if (label) {
      label.textContent = open ? 'Fermer la recherche' : 'Ouvrir la recherche';
    }
    if (open) {
      panel.querySelector('input')?.focus();
    }
  };

  toggle.addEventListener('click', () => setOpen(panel.hidden));

  panel.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      setOpen(false);
      toggle.focus();
    }
  });
};

export default mySpaceSearch;
