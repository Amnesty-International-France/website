const GoPetitionsForm = () => {
  const mobileButton = document.getElementById('go-petitions');

  if (!mobileButton) {
    return;
  }

  const form = document.getElementById('petition');

  if (!form) {
    return;
  }

  mobileButton.addEventListener('click', (event) => {
    event.preventDefault();

    form.scrollIntoView({
      behavior: 'smooth',
      block: 'start',
    });
  });
};

// Donne le focus à la cible pour que la touche Tab reprenne là où la page a défilé.
// Pas au premier champ : sur mobile, cela ouvrirait le clavier virtuel à chaque appui.
const focusTarget = (target) => {
  if (!target.hasAttribute('tabindex')) {
    target.setAttribute('tabindex', '-1');
  }

  target.focus({ preventScroll: true });
};

// Tout élément [data-scroll-target] fait défiler la page jusqu'à l'élément dont l'id est donné.
export const GoScrollTarget = () => {
  document.querySelectorAll('[data-scroll-target]').forEach((button) => {
    const target = document.getElementById(button.dataset.scrollTarget);

    if (!target) {
      return;
    }

    button.addEventListener('click', (event) => {
      event.preventDefault();

      target.scrollIntoView({
        behavior: 'smooth',
        block: 'start',
      });

      focusTarget(target);
    });
  });
};

export default GoPetitionsForm;
