/**
 * Display labels for stored workflow/status values (todo, in_progress, review,
 * done, …) on PM screens.
 *
 * The API contract and the stored values are never changed — only the visible
 * label is translated for the active locale. Custom, user-defined column names
 * that have no translation key are shown as-is.
 */

export type MessageLookup = (key: string) => string | undefined;

export function statusDisplayLabel(raw: string, lookup: MessageLookup): string {
  if (!raw) return raw;
  return lookup(raw) ?? raw;
}

/** Priority labels share the same "translate when known" rule. */
export function priorityDisplayLabel(
  priority: string,
  lookup: MessageLookup,
  fallback: string,
): string {
  if (!priority) return fallback;
  return lookup(priority) ?? priority;
}

/** Stored project status → `pm.projects` translation key. */
const PROJECT_STATUS_KEYS: Record<string, string> = {
  active: 'statusActive',
  on_hold: 'statusOnHold',
  completed: 'statusCompleted',
  draft: 'statusDraft',
  cancelled: 'statusCancelled',
  open: 'statusOpen',
};

/**
 * Localize a project status value (active/on_hold/…) through the pm.projects
 * message keys; unknown/custom values pass through untouched.
 */
export function projectStatusDisplayLabel(raw: string, lookup: MessageLookup): string {
  if (!raw) return raw;
  const key = PROJECT_STATUS_KEYS[raw];
  if (!key) return raw;
  return lookup(key) ?? raw;
}
