'use client';

import { useTranslations } from 'next-intl';
import { Building2 } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { projectIdentity, type ProjectIdentityRow } from '@/lib/pm/identity';
import { cn } from '@/lib/utils';

export type CarouselProject = ProjectIdentityRow & {
  id: number;
  status?: string | null;
};

type Props = {
  projects: CarouselProject[];
  /** Selected project id as string ('' = all projects), mirrors the filter select. */
  value: string;
  onChange: (id: string) => void;
  /** Optional label formatter for the project status badge. */
  statusLabel?: (status: string) => string;
};

/**
 * Project card carousel on /dashboard/pm/tasks.
 *
 * Cards are plain <button>s: keyboard accessible, RTL-aware (scroll container
 * inherits direction), and work on mobile via horizontal snap scrolling.
 * Clicking a card selects exactly that project and reloads its kanban —
 * cards carry no extra actions. Missing logos render an empty state; no
 * placeholder/fake logo is ever generated.
 */
export function ProjectCarousel({ projects, value, onChange, statusLabel }: Props) {
  const t = useTranslations('pm.tasks');
  const tp = useTranslations('pm.projects');

  if (projects.length === 0) {
    return (
      <p className="text-muted-foreground rounded-lg border border-dashed px-4 py-3 text-sm">
        {t('projectCarouselHint')}
      </p>
    );
  }

  return (
    <div className="space-y-2">
      <div className="flex min-w-0 flex-wrap items-center justify-between gap-2">
        <p className="text-muted-foreground text-sm font-medium">{t('projectCarousel')}</p>
        <p className="text-muted-foreground text-xs">{t('projectCarouselHint')}</p>
      </div>
      <ul
        role="list"
        aria-label={t('projectCarousel')}
        className="flex min-w-0 snap-x snap-mandatory gap-3 overflow-x-auto pb-1 [scrollbar-width:thin]"
      >
        {projects.map((project) => {
          const identity = projectIdentity(project);
          const selected = value === String(project.id);
          const businessName = identity.businessName || `#${project.id}`;
          return (
            <li key={project.id} className="snap-start">
              <button
                type="button"
                aria-pressed={selected}
                onClick={() => onChange(selected ? '' : String(project.id))}
                className={cn(
                  'flex w-40 shrink-0 flex-col items-center gap-1.5 rounded-xl border bg-card p-3 text-center shadow-sm transition-colors',
                  'hover:border-primary/50 focus-visible:ring-primary/50 focus-visible:ring-2 focus-visible:outline-none',
                  selected && 'border-primary ring-2 ring-primary/40',
                )}
              >
                {identity.logoUrl ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img
                    src={identity.logoUrl}
                    alt={tp('logoAlt', { name: businessName })}
                    className="h-10 w-10 rounded-lg object-contain"
                  />
                ) : (
                  <span
                    aria-hidden="true"
                    className="bg-muted flex h-10 w-10 items-center justify-center rounded-lg"
                  >
                    <Building2 className="text-muted-foreground h-5 w-5" />
                  </span>
                )}
                <span className="line-clamp-2 w-full text-sm font-medium leading-snug">
                  {businessName}
                </span>
                {identity.projectName && identity.projectName !== businessName ? (
                  <span className="text-muted-foreground line-clamp-1 w-full text-[10px]">
                    {identity.projectName}
                  </span>
                ) : null}
                {project.status ? (
                  <Badge variant={selected ? 'default' : 'secondary'} className="text-[10px]">
                    {statusLabel ? statusLabel(String(project.status)) : String(project.status)}
                  </Badge>
                ) : null}
              </button>
            </li>
          );
        })}
      </ul>
    </div>
  );
}
