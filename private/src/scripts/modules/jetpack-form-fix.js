const enhanceJetpackFormPlaceholders = () => {
  document.addEventListener('DOMContentLoaded', () => {
    // Search fields (e.g. the Mon espace search, AIF-440) are required only so
    // that an empty search is not sent: no "required" mark for them.
    const requiredInputs = document.querySelectorAll(
      'input[required]:not([type="search"]), textarea[required]',
    );

    requiredInputs.forEach((input) => {
      let newPlaceholder = input.placeholder;

      if (newPlaceholder) {
        if (!newPlaceholder.endsWith('*')) {
          newPlaceholder += ' *';
        }
      }

      // eslint-disable-next-line no-param-reassign
      input.placeholder = newPlaceholder;
    });
  });
};

export default enhanceJetpackFormPlaceholders;
