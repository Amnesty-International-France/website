/**
 * Confirmations before deleting a menu or menu items on Appearance > Menus (AIF-505).
 *
 * The listeners run in the capture phase, before the handlers of wp-admin/js/nav-menu.js,
 * so that a cancelled deletion never reaches WordPress.
 */
(function navMenusDeleteConfirm() {
  const settings = window.amnestyNavMenusDeleteConfirm;

  if (!settings) {
    return;
  }

  const { i18n } = settings;
  // A function, so that "$$" or "$&" in a menu or item name are not read as replacement patterns.
  const formatMessage = (format, value) => format.replace(/%[sd]/, () => String(value));

  const stop = (event) => {
    event.preventDefault();
    event.stopImmediatePropagation();
  };

  const menuItemTitle = (item) => {
    const title = item.querySelector('.menu-item-title');

    return title ? title.textContent.trim() : '';
  };

  const appendElement = (parent, tag, attributes = {}, text = '') => {
    const element = document.createElement(tag);

    Object.entries(attributes).forEach(([name, value]) => element.setAttribute(name, value));

    if (text) {
      element.textContent = text;
    }

    parent.appendChild(element);

    return element;
  };

  /**
   * Opens a dialog that only allows to delete the menu once its name has been typed.
   *
   * @param {HTMLAnchorElement} link the "Delete Menu" link
   */
  const confirmMenuDeletion = (link) => {
    const nameInput = document.getElementById('menu-name');
    const menuInput = document.getElementById('menu');
    // The saved name, not a name being edited and not yet saved.
    const menuName = nameInput ? nameInput.defaultValue.trim() : '';
    const locations = (menuInput && settings.locations[menuInput.value]) || [];

    const dialog = appendElement(document.body, 'dialog', {
      class: 'amnesty-menu-delete-dialog',
      'aria-labelledby': 'amnesty-menu-delete-title',
    });
    const form = appendElement(dialog, 'form', { method: 'dialog' });

    appendElement(
      form,
      'h2',
      { id: 'amnesty-menu-delete-title' },
      formatMessage(i18n.menuTitle, menuName),
    );
    appendElement(form, 'p', { class: 'amnesty-menu-delete-warning' }, i18n.menuWarning);

    if (locations.length) {
      appendElement(form, 'p', {}, i18n.menuLocations);
      const list = appendElement(form, 'ul');
      locations.forEach((location) => appendElement(list, 'li', {}, location));
    }

    const label = appendElement(form, 'label', { for: 'amnesty-menu-delete-name' });
    const [before, after] = i18n.menuTypeName.split('%s');
    label.append(before);
    appendElement(label, 'strong', {}, menuName);
    label.append(after || '');

    const input = appendElement(form, 'input', {
      type: 'text',
      id: 'amnesty-menu-delete-name',
      class: 'regular-text',
      autocomplete: 'off',
    });

    const actions = appendElement(form, 'p', { class: 'amnesty-menu-delete-actions' });
    const cancel = appendElement(
      actions,
      'button',
      { type: 'button', class: 'button' },
      i18n.cancel,
    );
    const submit = appendElement(
      actions,
      'button',
      { type: 'submit', class: 'button button-primary amnesty-menu-delete-submit', disabled: '' },
      i18n.menuSubmit,
    );

    input.addEventListener('input', () => {
      submit.disabled = input.value.trim() !== menuName;
    });

    cancel.addEventListener('click', () => dialog.close());

    form.addEventListener('submit', (event) => {
      event.preventDefault();

      if (input.value.trim() !== menuName) {
        return;
      }

      // The menu is deleted on purpose: no "unsaved changes" warning.
      window.onbeforeunload = null;
      window.location.href = link.href;
    });

    dialog.addEventListener('close', () => dialog.remove());
    dialog.showModal();
    input.focus();
  };

  /**
   * @param {HTMLAnchorElement} link the "Remove" link of a menu item
   *
   * @return {boolean} whether the user confirmed the removal
   */
  const confirmItemRemoval = (link) => {
    const item = link.closest('li.menu-item');

    if (!item) {
      return true;
    }

    const message = [formatMessage(i18n.itemConfirm, menuItemTitle(item))];
    const children = window.jQuery ? window.jQuery(item).childMenuItems().length : 0;

    if (children === 1) {
      message.push(i18n.itemOneChild);
    } else if (children > 1) {
      message.push(formatMessage(i18n.itemChildren, children));
    }

    message.push(i18n.saveReminder);

    // eslint-disable-next-line no-alert
    return window.confirm(message.join('\n\n'));
  };

  /**
   * @return {boolean} whether the user confirmed the removal of the selected items
   */
  const confirmBulkRemoval = () => {
    const checked = document.querySelectorAll('#menu-to-edit .menu-item-checkbox:checked');

    if (!checked.length) {
      return true;
    }

    const first = checked[0].closest('li.menu-item');
    const question =
      checked.length === 1 && first
        ? formatMessage(i18n.itemConfirm, menuItemTitle(first))
        : formatMessage(i18n.bulkConfirm, checked.length);

    // eslint-disable-next-line no-alert
    return window.confirm(`${question}\n\n${i18n.saveReminder}`);
  };

  document.addEventListener(
    'click',
    (event) => {
      if (!(event.target instanceof Element)) {
        return;
      }

      const menuDelete = event.target.closest('#update-nav-menu a.menu-delete');

      if (menuDelete) {
        stop(event);
        confirmMenuDeletion(menuDelete);
        return;
      }

      const itemDelete = event.target.closest('#menu-to-edit a.item-delete');

      if (itemDelete && !confirmItemRemoval(itemDelete)) {
        stop(event);
        return;
      }

      const bulkDelete = event.target.closest('.menu-items-delete');

      if (bulkDelete && !bulkDelete.classList.contains('disabled') && !confirmBulkRemoval()) {
        stop(event);
      }
    },
    true,
  );
})();
