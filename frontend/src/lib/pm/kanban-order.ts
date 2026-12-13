/**
 * Kanban card ordering for /dashboard/pm/tasks.
 *
 * Order inside every column: importance (priority) first, then date —
 * oldest at the top, newest at the bottom.
 *
 * Stability rules (deliberate, tested):
 * - Priority ranks: urgent → high → normal → low; unknown/missing priorities last.
 * - Effective date of a card: due date, else start date, else creation date.
 * - Cards with the same priority and the same date (or no date at all) keep a
 *   deterministic order by id ascending, so the board never reshuffles between
 *   reloads and never depends on API insertion order.
 * - Cards without any usable date sort after dated cards of the same priority.
 */

export type KanbanSortableCard = {
  id: number;
  priority?: string | null;
  due_at?: string | null;
  starts_at?: string | null;
  created_at?: string | null;
};

const PRIORITY_RANK: Record<string, number> = { urgent: 0, high: 1, normal: 2, low: 3 };
const UNKNOWN_PRIORITY_RANK = 4;

export function priorityRank(priority?: string | null): number {
  if (!priority) return UNKNOWN_PRIORITY_RANK;
  return PRIORITY_RANK[priority] ?? UNKNOWN_PRIORITY_RANK;
}

function parseTime(value?: string | null): number | null {
  if (!value) return null;
  const time = new Date(value).getTime();
  return Number.isNaN(time) ? null : time;
}

/** Effective scheduling date: due → start → created. null only if nothing usable. */
export function cardDate(card: KanbanSortableCard): number | null {
  return parseTime(card.due_at) ?? parseTime(card.starts_at) ?? parseTime(card.created_at);
}

/** Returns a new array sorted by importance, then oldest → newest. */
export function sortKanbanCards<T extends KanbanSortableCard>(cards: readonly T[]): T[] {
  return [...cards].sort((a, b) => {
    const rankA = priorityRank(a.priority);
    const rankB = priorityRank(b.priority);
    if (rankA !== rankB) return rankA - rankB;

    const dateA = cardDate(a);
    const dateB = cardDate(b);
    if (dateA !== null && dateB !== null && dateA !== dateB) return dateA - dateB;
    if (dateA !== null && dateB === null) return -1; // dated before undated
    if (dateA === null && dateB !== null) return 1;
    return a.id - b.id; // stable tie-break (equal priority, equal/absent date)
  });
}
