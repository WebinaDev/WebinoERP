import { describe, expect, it } from 'vitest';
import fa from '../../../messages/fa.json';
import en from '../../../messages/en.json';
import { projectStatusDisplayLabel, statusDisplayLabel } from './status-label';

const faTasks: Record<string, string> = fa.pm.tasks;
const enTasks: Record<string, string> = en.pm.tasks;
const faProjects = fa.pm.projects;
const enProjects = en.pm.projects;

const lookup =
  (messages: Record<string, unknown>) =>
  (key: string): string | undefined => {
    const value = messages[key];
    return typeof value === 'string' ? value : undefined;
  };

describe('kanban status translation', () => {
  it('fa shows the required wording for todo / in_progress / review / done', () => {
    expect(faTasks.todo).toBe('انجام‌نشده');
    expect(faTasks.in_progress).toBe('در حال انجام');
    expect(faTasks.review).toBe('در حال بررسی');
    expect(faTasks.done).toBe('انجام‌شده');
  });

  it('en has a translation for every kanban status', () => {
    for (const key of ['todo', 'in_progress', 'review', 'done']) {
      expect(enTasks[key], key).toBeTruthy();
      expect(faTasks[key], key).toBeTruthy();
    }
  });

  it('translates stored API values without changing them', () => {
    const faLookup = lookup(faTasks);
    expect(statusDisplayLabel('todo', faLookup)).toBe('انجام‌نشده');
    expect(statusDisplayLabel('in_progress', faLookup)).toBe('در حال انجام');
    expect(statusDisplayLabel('review', faLookup)).toBe('در حال بررسی');
    expect(statusDisplayLabel('done', faLookup)).toBe('انجام‌شده');
    // stored value itself is never rewritten
    const stored = 'review';
    statusDisplayLabel(stored, faLookup);
    expect(stored).toBe('review');
  });

  it('keeps custom workflow column names untouched', () => {
    expect(statusDisplayLabel('Backlog', lookup(faTasks))).toBe('Backlog');
    expect(statusDisplayLabel('در انتظار مشتری', lookup(faTasks))).toBe('در انتظار مشتری');
    expect(statusDisplayLabel('', lookup(faTasks))).toBe('');
  });

  it('switches wording with the locale (same stored value, different label)', () => {
    expect(statusDisplayLabel('review', lookup(enTasks))).toBe(enTasks.review);
    expect(statusDisplayLabel('review', lookup(faTasks))).toBe('در حال بررسی');
    expect(statusDisplayLabel('review', lookup(enTasks))).not.toBe(
      statusDisplayLabel('review', lookup(faTasks)),
    );
  });
});

describe('project status translation (carousel / cards)', () => {
  it('localizes stored project statuses through pm.projects keys', () => {
    const faLookup = lookup(faProjects);
    expect(projectStatusDisplayLabel('active', faLookup)).toBe('فعال');
    expect(projectStatusDisplayLabel('on_hold', faLookup)).toBe('معلق');
    expect(projectStatusDisplayLabel('draft', faLookup)).toBe('پیش‌نویس');
    expect(projectStatusDisplayLabel('completed', faLookup)).toBe('تکمیل‌شده');
    expect(projectStatusDisplayLabel('cancelled', faLookup)).toBe('لغوشده');
    // locale switch
    expect(projectStatusDisplayLabel('active', lookup(enProjects))).toBe(enProjects.statusActive);
    // unknown/custom values pass through
    expect(projectStatusDisplayLabel('custom_state', faLookup)).toBe('custom_state');
    expect(projectStatusDisplayLabel('', faLookup)).toBe('');
  });
});
