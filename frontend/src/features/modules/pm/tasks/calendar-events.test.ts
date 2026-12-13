import { describe, expect, it } from 'vitest';
import { expandEventsByDay, taskToCalendarEvent } from './calendar-events';
import type { TaskRow } from './types';

const task = (extra: Partial<TaskRow>): TaskRow => ({ id: 1, title: 'T', ...extra }) as TaskRow;

describe('multi-day calendar events', () => {
  it('turns a start..due task into an inclusive range', () => {
    const event = taskToCalendarEvent(
      task({ starts_at: '2027-02-18T00:00:00+00:00', due_at: '2027-02-20T15:30:00+00:00' }),
    );
    expect(event).toEqual({ id: 1, title: 'T', start: '2027-02-18', end: '2027-02-20' });
  });

  it('single-sided tasks collapse to that one day', () => {
    expect(taskToCalendarEvent(task({ due_at: '2027-02-19T10:00:00Z' }))).toEqual({
      id: 1,
      title: 'T',
      start: '2027-02-19',
      end: '2027-02-19',
    });
    expect(taskToCalendarEvent(task({ starts_at: '2027-02-21T10:00:00Z' }))).toEqual({
      id: 1,
      title: 'T',
      start: '2027-02-21',
      end: '2027-02-21',
    });
  });

  it('rejects rows without any date', () => {
    expect(taskToCalendarEvent(task({}))).toBeNull();
    expect(taskToCalendarEvent(task({ starts_at: null, due_at: null }))).toBeNull();
  });

  it('normalizes inverted ranges instead of dropping the task', () => {
    const event = taskToCalendarEvent(
      task({ starts_at: '2027-02-25T00:00:00Z', due_at: '2027-02-22T00:00:00Z' }),
    );
    expect(event).toEqual({ id: 1, title: 'T', start: '2027-02-22', end: '2027-02-25' });
  });

  it('shows a spanning task on every related day and flags the real end day', () => {
    const event = taskToCalendarEvent(
      task({ starts_at: '2027-02-18T00:00:00Z', due_at: '2027-02-20T00:00:00Z' }),
    )!;
    const byDay = expandEventsByDay([event], '2027-02-01', '2027-02-28');

    expect([...byDay.keys()].sort()).toEqual(['2027-02-18', '2027-02-19', '2027-02-20']);
    expect(byDay.get('2027-02-18')![0]).toMatchObject({ isStart: true, isEnd: false });
    expect(byDay.get('2027-02-19')![0]).toMatchObject({ isStart: false, isEnd: false });
    expect(byDay.get('2027-02-20')![0]).toMatchObject({ isStart: false, isEnd: true });
  });

  it('a task is never visible only on its last day', () => {
    const event = taskToCalendarEvent(
      task({ starts_at: '2027-02-10T00:00:00Z', due_at: '2027-02-14T00:00:00Z' }),
    )!;
    const byDay = expandEventsByDay([event], '2027-02-01', '2027-02-28');
    expect(byDay.size).toBe(5);
    expect(byDay.get('2027-02-10')).toHaveLength(1);
    expect(byDay.get('2027-02-14')![0].isEnd).toBe(true);
  });

  it('clamps to the visible window but keeps the true end marker inside it', () => {
    const event = taskToCalendarEvent(
      task({ starts_at: '2027-01-30T00:00:00Z', due_at: '2027-02-03T00:00:00Z' }),
    )!;
    const byDay = expandEventsByDay([event], '2027-02-01', '2027-02-28');
    expect([...byDay.keys()].sort()).toEqual(['2027-02-01', '2027-02-02', '2027-02-03']);
    // window starts mid-range: not a start day
    expect(byDay.get('2027-02-01')![0].isStart).toBe(false);
    expect(byDay.get('2027-02-03')![0].isEnd).toBe(true);

    // task entirely before the window is invisible
    const past = taskToCalendarEvent(task({ due_at: '2027-01-10T00:00:00Z' }))!;
    expect(expandEventsByDay([past], '2027-02-01', '2027-02-28').size).toBe(0);
  });

  it('handles several tasks on the same day with a stable order', () => {
    const a = taskToCalendarEvent(task({ id: 5, due_at: '2027-02-19T00:00:00Z' }))!;
    const b = taskToCalendarEvent(task({ id: 2, due_at: '2027-02-19T00:00:00Z' }))!;
    const byDay = expandEventsByDay([a, b], '2027-02-01', '2027-02-28');
    expect(byDay.get('2027-02-19')!.map((e) => e.id)).toEqual([2, 5]);
  });

  it('returns an empty map for an invalid window', () => {
    expect(expandEventsByDay([], '2027-03-01', '2027-02-01').size).toBe(0);
    expect(expandEventsByDay([], '', '').size).toBe(0);
  });
});
