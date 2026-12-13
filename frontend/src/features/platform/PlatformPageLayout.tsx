'use client';

import type { ReactNode } from 'react';
import { useTranslations } from 'next-intl';
import { Button } from '@/components/ui/button';

type Props = {
  title: string;
  /** Paragraph shown under the title (Monitoring pages pass long-form copy). */
  description?: string;
  subtitle?: string;
  actions?: ReactNode;
  error?: string | null;
  children: ReactNode;
};

export function PlatformPageLayout({ title, description, subtitle, actions, error, children }: Props) {
  return (
    <div className="space-y-6 text-start">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold">{title}</h1>
          {description ? <p className="text-muted-foreground text-sm">{description}</p> : null}
          {subtitle ? <p className="text-muted-foreground text-sm">{subtitle}</p> : null}
        </div>
        {actions ? <div className="flex flex-wrap gap-2">{actions}</div> : null}
      </div>
      {error ? <p className="text-destructive text-sm">{error}</p> : null}
      {children}
    </div>
  );
}

export function RefreshButton({
  onClick,
  label,
  loading = false,
}: {
  onClick: () => void;
  /** Defaults to the localized «بروزرسانی / Refresh» when omitted. */
  label?: string;
  /** Disables the button while a refresh is in flight. */
  loading?: boolean;
}) {
  const t = useTranslations('common');
  return (
    <Button type="button" size="sm" variant="outline" onClick={onClick} disabled={loading}>
      {label ?? t('refresh')}
    </Button>
  );
}
