'use client';

import { useMemo, useState } from 'react';
import { useTranslations } from 'next-intl';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { TaskCalendarEvent } from './types';
import { expandEventsByDay, type CalendarDayEvent } from './calendar-events';
import { useLocale } from '@/hooks/use-locale-next';
import { buildMonthGrid, shiftMonth } from '@/lib/locale/month-grid';
import { toLocaleDigits } from '@/lib/locale';

type Props = {
  events: TaskCalendarEvent[];
  month: Date;
  onMonthChange: (d: Date) => void;
  onSelectTask: (id: number) => void;
};

export function TaskCalendarPanel({ events, month, onMonthChange, onSelectTask }: Props) {
  const t = useTranslations('pm.tasks');
  const { formatDate, formatDigits, locale, isRtl } = useLocale();
  const [selectedIso, setSelectedIso] = useState<string | null>(null);

  const weeks = useMemo(() => buildMonthGrid(month, locale), [month, locale]);

  const gridDays = useMemo(() => weeks.flat().filter((c) => c.iso), [weeks]);
  const windowFrom = gridDays[0]?.iso ?? '';
  const windowTo = gridDays[gridDays.length - 1]?.iso ?? '';

  // Multi-day tasks appear on every related day of the visible month; the real
  // end day is flagged (isEnd) so «پایان» is always identifiable.
  const eventsByDay = useMemo(
    () => expandEventsByDay(events, windowFrom, windowTo),
    [events, windowFrom, windowTo],
  );

  const selectedEvents: CalendarDayEvent[] = selectedIso
    ? eventsByDay.get(selectedIso) ?? []
    : [];
  const monthTitle = formatDate(
    weeks.flat().find((c) => c.day === 15)?.iso || weeks.flat().find((c) => c.day > 0)?.iso || '',
  );

  const weekdays =
    locale === 'fa'
      ? [t('weekdaySat'), t('weekdaySun'), t('weekdayMon'), t('weekdayTue'), t('weekdayWed'), t('weekdayThu'), t('weekdayFri')]
      : [t('weekdayMon'), t('weekdayTue'), t('weekdayWed'), t('weekdayThu'), t('weekdayFri'), t('weekdaySat'), t('weekdaySun')];

  const formatRange = (ev: TaskCalendarEvent) =>
    t('rangeStartEnd', { start: formatDate(ev.start), end: formatDate(ev.end) });

  return (
    <div
      className="grid min-w-0 max-w-full gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,17.5rem)]"
      dir={isRtl ? 'rtl' : 'ltr'}
    >
      <Card>
        <CardContent className="space-y-3 pt-6">
          <div className="flex min-w-0 flex-wrap items-center justify-between gap-2">
            <Button type="button" variant="outline" size="sm" onClick={() => onMonthChange(shiftMonth(month, -1, locale))}>
              {t('prevMonth')}
            </Button>
            <p className="text-sm font-medium">{monthTitle}</p>
            <Button type="button" variant="outline" size="sm" onClick={() => onMonthChange(shiftMonth(month, 1, locale))}>
              {t('nextMonth')}
            </Button>
          </div>
          <div className="text-muted-foreground grid grid-cols-7 gap-1 text-center text-xs">
            {weekdays.map((d) => (
              <div key={d} className="py-1 font-medium">
                {d}
              </div>
            ))}
          </div>
          <div className="space-y-1">
            {weeks.map((week, wi) => (
              <div key={wi} className="grid grid-cols-7 gap-1">
                {week.map((cell, di) => {
                  const dayEvents = cell.iso ? eventsByDay.get(cell.iso) ?? [] : [];
                  const isSelected = cell.iso !== '' && selectedIso === cell.iso;
                  return (
                    <button
                      key={`${wi}-${di}`}
                      type="button"
                      disabled={!cell.day}
                      aria-pressed={isSelected}
                      className={cn(
                        'border-border/60 bg-muted/20 min-h-[88px] rounded-md border p-1 text-start align-top',
                        isSelected && 'ring-primary/40 ring-2',
                        !cell.day && 'opacity-40',
                      )}
                      onClick={() => cell.iso && setSelectedIso(cell.iso)}
                    >
                      {cell.day ? (
                        <>
                          <div className="text-muted-foreground mb-1 text-xs font-medium">
                            {toLocaleDigits(String(cell.day), locale)}
                          </div>
                          <div className="flex max-h-[56px] flex-col gap-0.5 overflow-y-auto">
                            {dayEvents.slice(0, 3).map((ev) => {
                              const multiDay = ev.start !== ev.end;
                              // The end marker is only meaningful for spanning tasks;
                              // single-day tasks are their own start and end.
                              const isRangeEnd = multiDay && ev.isEnd;
                              return (
                                <span
                                  key={ev.id}
                                  className={cn(
                                    'truncate rounded px-1 py-0.5 text-[10px] leading-tight',
                                    isRangeEnd ? 'bg-primary/40 font-medium' : 'bg-primary/15',
                                  )}
                                  title={
                                    isRangeEnd
                                      ? `${ev.title} · ${t('rangeEnd')}: ${formatDate(ev.end)}`
                                      : multiDay
                                        ? `${ev.title} · ${formatRange(ev)}`
                                        : ev.title
                                  }
                                >
                                  {ev.title.slice(0, 18)}
                                  {isRangeEnd ? (
                                    <span aria-hidden="true" className="ms-0.5 font-bold">
                                      ✓
                                    </span>
                                  ) : null}
                                </span>
                              );
                            })}
                            {dayEvents.length > 3 ? (
                              <span className="text-muted-foreground text-[10px]">
                                +{formatDigits(dayEvents.length - 3)}
                              </span>
                            ) : null}
                          </div>
                        </>
                      ) : null}
                    </button>
                  );
                })}
              </div>
            ))}
          </div>
        </CardContent>
      </Card>
      <Card>
        <CardContent className="space-y-2 pt-6">
          <h3 className="text-muted-foreground mb-2 text-sm font-medium">
            {selectedIso ? formatDate(selectedIso) : t('selectDay')}
          </h3>
          {selectedIso == null ? (
            <p className="text-muted-foreground text-sm">{t('selectDayHint')}</p>
          ) : selectedEvents.length === 0 ? (
            <p className="text-muted-foreground text-sm">{t('noTasks')}</p>
          ) : (
            selectedEvents.map((ev) => {
              const multiDay = ev.start !== ev.end;
              return (
                <button
                  key={ev.id}
                  type="button"
                  className="hover:bg-muted/50 w-full rounded-md border p-3 text-start transition-colors"
                  onClick={() => onSelectTask(ev.id)}
                >
                  <span className="font-medium">{ev.title}</span>
                  {multiDay ? (
                    <span className="text-muted-foreground mt-1 block text-xs">
                      {formatRange(ev)}
                    </span>
                  ) : null}
                  {ev.isEnd && multiDay ? (
                    <Badge variant="secondary" className="mt-1.5 text-[10px]">
                      {t('rangeEnd')}: {formatDate(ev.end)}
                    </Badge>
                  ) : null}
                </button>
              );
            })
          )}
        </CardContent>
      </Card>
    </div>
  );
}
