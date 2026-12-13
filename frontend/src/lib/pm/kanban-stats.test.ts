import { describe, expect, it } from 'vitest';
import { computeKanbanStats } from './kanban-stats';

describe('kanban counters (real data only, no hardcoded totals)', () => {
  it('derives the total from the cards returned by the API', () => {
    const columns = [{ id: 1 }, { id: 2 }, { id: 3 }];
    const cards = [
      { column_id: 1 },
      { column_id: 1 },
      { column_id: 2 },
      { column_id: 3 },
      { column_id: 3 },
      { column_id: 3 },
    ];
    const stats = computeKanbanStats(columns, cards);
    expect(stats.total).toBe(6);
    expect(stats.byCol.get(1)).toBe(2);
    expect(stats.byCol.get(2)).toBe(1);
    expect(stats.byCol.get(3)).toBe(3);
  });

  it('starts every column at zero and counts column-less cards in the first column', () => {
    const columns = [{ id: 7 }, { id: 8 }];
    const stats = computeKanbanStats(columns, [{ column_id: null }, {}]);
    expect(stats.byCol.get(7)).toBe(2);
    expect(stats.byCol.get(8)).toBe(0);
    expect(stats.total).toBe(2);
  });

  it('returns zero totals for an empty board', () => {
    const stats = computeKanbanStats([], []);
    expect(stats.total).toBe(0);
    expect(stats.byCol.size).toBe(0);
  });
});
