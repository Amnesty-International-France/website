import { describe, expect, it } from 'vitest';
import {
  FORCED_ITEM_END,
  getVisibleItemIndex,
} from '../../../../src/scripts/editor/blocks/hero-homepage/visible-item';

const items = [{ mediaId: 1 }, { mediaId: 2 }, { mediaId: 3 }];

describe('getVisibleItemIndex', () => {
  it('ends on 2027-01-01 00:00 Europe/Paris', () => {
    expect(FORCED_ITEM_END.toISOString()).toBe('2026-12-31T23:00:00.000Z');
  });

  it.each([
    ['during december', items, '2026-12-03T12:00:00+01:00', 1],
    ['last second before the end date', items, '2026-12-31T23:59:59+01:00', 1],
    ['single item', [{ mediaId: 1 }], '2026-12-03T12:00:00+01:00', 0],
    ['no item', [], '2026-12-03T12:00:00+01:00', 0],
    ['end date', items, '2027-01-01T00:00:00+01:00', 0],
    ['after the end date', items, '2027-03-15T09:00:00+01:00', 0],
  ])('%s', (_label, heroItems, now, expected) => {
    expect(getVisibleItemIndex(heroItems, new Date(now))).toBe(expected);
  });
});
