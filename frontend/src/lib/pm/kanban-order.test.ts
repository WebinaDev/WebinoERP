import { describe, expect, it } from 'vitest';
import { cardDate, priorityRank, sortKanbanCards } from './kanban-order';

const card = (
  id: number,
  extra: Partial<{ priority: string | null; due_at: string | null; starts_at: string | null; created_at: string | null }> = {},
) => ({ id, ...extra });

describe('kanban card ordering (importance → date, oldest first)', () => {
  it('sorts by priority rank: urgent → high → normal → low → unknown', () => {
    const input = [
      card(1, { priority: 'low' }),
      card(2, { priority: null }),
      card(3, { priority: 'urgent' }),
      card(4, { priority: 'weird' }),
      card(5, { priority: 'normal' }),
      card(6, { priority: 'high' }),
    ];
    // unknown ('weird') and missing priorities share the last rank → id ascending
    expect(sortKanbanCards(input).map((c) => c.id)).toEqual([3, 6, 5, 1, 2, 4]);
    expect(priorityRank('urgent')).toBeLessThan(priorityRank('high'));
    expect(priorityRank('low')).toBeLessThan(priorityRank(null));
    expect(priorityRank('weird')).toBe(priorityRank(null));
  });

  it('within the same priority puts the oldest date on top', () => {
    const input = [
      card(1, { priority: 'high', due_at: '2027-02-10T10:00:00Z' }),
      card(2, { priority: 'high', due_at: '2026-12-20T10:00:00Z' }),
      card(3, { priority: 'high', due_at: '2027-01-05T10:00:00Z' }),
    ];
    expect(sortKanbanCards(input).map((c) => c.id)).toEqual([2, 3, 1]);
  });

  it('uses due date, else start date, else creation date', () => {
    expect(cardDate(card(1, { due_at: '2027-01-01T00:00:00Z', starts_at: '2026-01-01T00:00:00Z' }))).toBe(
      Date.parse('2027-01-01T00:00:00Z'),
    );
    expect(cardDate(card(1, { starts_at: '2026-06-01T00:00:00Z', created_at: '2020-01-01T00:00:00Z' }))).toBe(
      Date.parse('2026-06-01T00:00:00Z'),
    );
    expect(cardDate(card(1, { created_at: '2020-01-01T00:00:00Z' }))).toBe(Date.parse('2020-01-01T00:00:00Z'));
    expect(cardDate(card(1, {}))).toBeNull();
  });

  it('places cards without any date after dated cards of the same priority, by id', () => {
    const input = [
      card(9, { priority: 'normal' }),
      card(4, { priority: 'normal' }),
      card(7, { priority: 'normal', due_at: '2027-03-01T00:00:00Z' }),
      card(2, { priority: 'normal', due_at: '2027-02-01T00:00:00Z' }),
    ];
    expect(sortKanbanCards(input).map((c) => c.id)).toEqual([2, 7, 4, 9]);
  });

  it('is deterministic: equal priority + equal/absent date falls back to id ascending', () => {
    const same = () => [
      card(30, { priority: 'normal', due_at: '2027-01-01T00:00:00Z' }),
      card(10, { priority: 'normal', due_at: '2027-01-01T00:00:00Z' }),
      card(20, { priority: 'normal', due_at: '2027-01-01T00:00:00Z' }),
    ];
    expect(sortKanbanCards(same()).map((c) => c.id)).toEqual([10, 20, 30]);
    // input order never matters
    expect(sortKanbanCards([...same()].reverse()).map((c) => c.id)).toEqual([10, 20, 30]);
    // undated cards keep a stable id order too
    const undated = () => [card(50, { priority: 'low' }), card(15, { priority: 'low' }), card(25, { priority: 'low' })];
    expect(sortKanbanCards(undated()).map((c) => c.id)).toEqual([15, 25, 50]);
    expect(sortKanbanCards([...undated()].reverse()).map((c) => c.id)).toEqual([15, 25, 50]);
  });

  it('does not mutate the input array', () => {
    const input = [card(2), card(1)];
    const copy = [...input];
    sortKanbanCards(input);
    expect(input).toEqual(copy);
  });
});
