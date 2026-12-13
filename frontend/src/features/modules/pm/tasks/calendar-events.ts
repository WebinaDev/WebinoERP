import type { TaskCalendarEvent, TaskRow } from './types';

/**
 * Day-view helpers for /dashboard/pm/tasks → calendar.
 *
 * A task with a start..due span must appear on *every* related day, not only on
 * its final day, and its real end day has to be identifiable. Events are stored
 * as an inclusive [start, end] day range (YYYY-MM-DD) and expanded per day by
 * the calendar grid — dates always come from the API rows, never hardcoded.
 */

export type CalendarDayEvent = TaskCalendarEvent & {
  /** The day this instance is rendered on (YYYY-MM-DD). */
  day: string;
  /** True when this day is the first day of the task's range. */
  isStart: boolean;
  /** True when this day is the task's real end day. */
  isEnd: boolean;
};

const DAY_MS = 86_400_000;

function dayTime(isoDay: string): number | null {
  if (!isoDay) return null;
  const time = Date.parse(`${isoDay.slice(0, 10)}T00:00:00Z`);
  return Number.isNaN(time) ? null : time;
}

function toDay(time: number): string {
  return new Date(time).toISOString().slice(0, 10);
}

/**
 * Build one calendar event from an API task row.
 * Range = starts_at .. due_at; a single-sided task collapses to that one day.
 * Returns null when the row carries no usable date.
 */
export function taskToCalendarEvent(row: TaskRow): TaskCalendarEvent | null {
  const startDay = String(row.starts_at ?? '').slice(0, 10);
  const endDay = String(row.due_at ?? '').slice(0, 10);
  const startTime = dayTime(startDay);
  const endTime = dayTime(endDay);
  if (startTime === null && endTime === null) return null;

  let start = startTime ?? (endTime as number);
  let end = endTime ?? (startTime as number);
  if (start > end) [start, end] = [end, start]; // tolerate inverted data

  return {
    id: Number(row.id),
    title: String(row.title ?? `#${row.id}`),
    start: toDay(start),
    end: toDay(end),
  };
}

/**
 * Expand events onto every day they cover, clamped to the visible window
 * [from, to] (inclusive, YYYY-MM-DD). Days outside any event are absent from
 * the map; each listed day knows whether it starts and/or ends the range.
 */
export function expandEventsByDay(
  events: readonly TaskCalendarEvent[],
  from: string,
  to: string,
): Map<string, CalendarDayEvent[]> {
  const byDay = new Map<string, CalendarDayEvent[]>();
  const fromTime = dayTime(from);
  const toTime = dayTime(to);
  if (fromTime === null || toTime === null || fromTime > toTime) return byDay;

  for (const event of events) {
    const startTime = dayTime(event.start);
    const endTime = dayTime(event.end);
    if (startTime === null || endTime === null) continue;

    const rangeStart = Math.max(startTime, fromTime);
    const rangeEnd = Math.min(endTime, toTime);
    for (let time = rangeStart; time <= rangeEnd; time += DAY_MS) {
      const day = toDay(time);
      const list = byDay.get(day) ?? [];
      list.push({
        ...event,
        day,
        isStart: time === startTime,
        isEnd: time === endTime,
      });
      byDay.set(day, list);
    }
  }

  // Deterministic rendering order inside a day: tasks ending that day last is
  // not meaningful, so keep API order (stable) by sorting on id as a tie-break.
  for (const list of byDay.values()) {
    list.sort((a, b) => a.id - b.id);
  }

  return byDay;
}
