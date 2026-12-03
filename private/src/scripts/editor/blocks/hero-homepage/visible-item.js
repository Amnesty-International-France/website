// 2027-01-01 00:00 in the site timezone (Europe/Paris, UTC+1 in winter).
// Must match the end date of get_hero_homepage_item_index() in render.php (AIF-473).
export const FORCED_ITEM_END = new Date('2027-01-01T00:00:00+01:00');

/**
 * Index of the hero item shown in the editor preview.
 *
 * Until the end date, the site always shows the 2nd item: the preview shows it too.
 * Afterwards, the site draws an item at random and the preview goes back to the 1st one.
 *
 * @param {Array<object>} items
 * @param {Date} now
 * @returns {number}
 */
export const getVisibleItemIndex = (items, now = new Date()) =>
  items.length > 1 && now < FORCED_ITEM_END ? 1 : 0;
