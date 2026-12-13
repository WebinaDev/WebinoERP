/**
 * Kanban counters for /dashboard/pm/tasks.
 *
 * Totals and per-column counts are always derived from the real cards returned
 * by GET /v1/projects/kanban/data — nothing is hardcoded on the client.
 */

export type KanbanCountColumn = { id: number };

export type KanbanCountCard = {
  column_id?: number | null;
};

export type KanbanStats = {
  /** Total number of cards actually returned by the API. */
  total: number;
  /** Cards per column id (columns the API did not return are ignored by the UI). */
  byCol: Map<number, number>;
};

export function computeKanbanStats(
  columns: readonly KanbanCountColumn[],
  cards: readonly KanbanCountCard[],
): KanbanStats {
  const byCol = new Map<number, number>();
  for (const column of columns) byCol.set(column.id, 0);
  for (const card of cards) {
    const columnId = card.column_id ?? columns[0]?.id;
    if (columnId == null) continue;
    byCol.set(columnId, (byCol.get(columnId) ?? 0) + 1);
  }
  return { total: cards.length, byCol };
}
