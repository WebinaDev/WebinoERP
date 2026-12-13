'use client';

import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import Link from 'next/link';
import { useTranslations } from 'next-intl';
import {
  Building2,
  CalendarClock,
  Eye,
  FileText,
  Globe,
  LayoutPanelLeft,
  Pencil,
  Receipt,
  Ticket,
  Trash2,
} from 'lucide-react';
import apiClient from '@/lib/api-client';
import { unwrapData } from '@/lib/api-helpers';
import { normalizeListPayload } from '@/lib/list-utils';
import { useLocale } from '@/hooks/use-locale';
import { dashboardHref } from '@/lib/route-resolver';
import { usePermissions } from '@/features/shared/hooks/usePermissions';
import { CrmPageLayout } from '@/features/shared/layout/CrmPageLayout';
import { useCrmFeedback } from '@/features/shared/hooks/useCrmFeedback';
import { WizardStepper } from '@/features/shared/pm';
import { AccountSelect } from '@/features/shared/crm/AccountSelect';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Pagination } from '@/components/ui/pagination';
import { projectIdentity } from '@/lib/pm/identity';
import { cn } from '@/lib/utils';

type ProjectRow = Record<string, unknown>;
type Meta = { current_page?: number; last_page?: number; total?: number };
type TemplateOpt = { id: number; name: string; description?: string | null; status?: string };
type UserOpt = { id: number; name: string; email?: string };

const EMPTY_FORM = {
  name: '',
  description: '',
  status: 'active',
  customer_account_id: '',
  manager_user_id: '',
  template_id: '',
};

export function ProjectsListPage() {
  const t = useTranslations('pm.projects');
  const tCommon = useTranslations('common');
  const tNav = useTranslations();
  const { isRtl, locale, formatDate, formatNumber, formatDigits } = useLocale();
  const { can } = usePermissions();
  const canManage = can('projects.projects.manage');
  const { layoutProps, setError, setSuccess, applyAxiosError } = useCrmFeedback();
  const [rows, setRows] = useState<ProjectRow[]>([]);
  const [meta, setMeta] = useState<Meta>({});
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);

  const [wizardOpen, setWizardOpen] = useState(false);
  const [step, setStep] = useState(1);
  const [form, setForm] = useState(EMPTY_FORM);
  const [submitting, setSubmitting] = useState(false);

  const [templates, setTemplates] = useState<TemplateOpt[]>([]);
  const [managers, setManagers] = useState<UserOpt[]>([]);

  const [editOpen, setEditOpen] = useState(false);
  const [editRow, setEditRow] = useState<ProjectRow | null>(null);
  const [deleteId, setDeleteId] = useState<number | null>(null);

  const wizardSteps = useMemo(
    () => [
      { id: 1, label: t('wizard.stepBasic') },
      { id: 2, label: t('wizard.stepTemplate') },
      { id: 3, label: t('wizard.stepAssign') },
      { id: 4, label: t('wizard.stepConfirm') },
    ],
    [t],
  );

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await apiClient.get('/v1/projects/projects', {
        params: { page, per_page: 12, search: search || undefined },
      });
      const body = res.data as { data?: unknown; meta?: Meta };
      setRows(normalizeListPayload(body));
      setMeta(body.meta ?? {});
    } catch (e) {
      applyAxiosError(e);
    } finally {
      setLoading(false);
    }
  }, [page, search, applyAxiosError]);

  useEffect(() => {
    void load();
  }, [load]);

  const loadWizardLookups = useCallback(async () => {
    try {
      const [tplRes, userRes] = await Promise.all([
        apiClient.get('/v1/projects/project-templates'),
        apiClient.get('/v1/projects/assignable-users'),
      ]);
      const tplRows = normalizeListPayload(unwrapData(tplRes));
      setTemplates(
        tplRows.map((r) => ({
          id: Number(r.id),
          name: String(r.name ?? r.id),
          description: r.description != null ? String(r.description) : null,
          status: r.status != null ? String(r.status) : undefined,
        })),
      );
      const userRows = normalizeListPayload(unwrapData(userRes));
      setManagers(
        userRows.map((r) => ({
          id: Number(r.id),
          name: String(r.name ?? r.email ?? r.id),
          email: r.email != null ? String(r.email) : undefined,
        })),
      );
    } catch {
      setTemplates([]);
      setManagers([]);
    }
  }, []);

  useEffect(() => {
    if (wizardOpen || editOpen) void loadWizardLookups();
  }, [wizardOpen, editOpen, loadWizardLookups]);

  function openWizard() {
    setForm(EMPTY_FORM);
    setStep(1);
    setWizardOpen(true);
  }

  function applyTemplate(templateId: string) {
    setForm((f) => {
      if (!templateId || templateId === 'none') {
        return { ...f, template_id: '' };
      }
      const tpl = templates.find((x) => String(x.id) === templateId);
      if (!tpl) return { ...f, template_id: templateId };
      return {
        ...f,
        template_id: templateId,
        name: f.name.trim() ? f.name : tpl.name,
        description: f.description.trim() ? f.description : (tpl.description ?? ''),
        status: tpl.status || f.status,
      };
    });
  }

  async function submitProject() {
    if (!form.name.trim()) {
      setError(t('wizard.nameRequired'));
      return;
    }
    setSubmitting(true);
    setError(null);
    try {
      await apiClient.post('/v1/projects/projects', {
        name: form.name.trim(),
        description: form.description || undefined,
        status: form.status,
        customer_account_id: form.customer_account_id ? Number(form.customer_account_id) : undefined,
        manager_user_id: form.manager_user_id ? Number(form.manager_user_id) : undefined,
      });
      setWizardOpen(false);
      setStep(1);
      setForm(EMPTY_FORM);
      setSuccess(t('wizard.created'));
      void load();
    } catch (e) {
      applyAxiosError(e);
    } finally {
      setSubmitting(false);
    }
  }

  async function submitEdit() {
    if (!editRow?.id) return;
    setSubmitting(true);
    setError(null);
    try {
      await apiClient.patch(`/v1/projects/projects/${String(editRow.id)}`, {
        name: form.name,
        description: form.description || undefined,
        status: form.status,
        customer_account_id: form.customer_account_id ? Number(form.customer_account_id) : null,
      });
      setEditOpen(false);
      setEditRow(null);
      setSuccess(tCommon('saved'));
      void load();
    } catch (e) {
      applyAxiosError(e);
    } finally {
      setSubmitting(false);
    }
  }

  async function confirmDelete() {
    if (!deleteId) return;
    try {
      await apiClient.delete(`/v1/projects/projects/${deleteId}`);
      setDeleteId(null);
      setSuccess(tCommon('deleted'));
      void load();
    } catch (e) {
      applyAxiosError(e);
    }
  }

  function openEdit(p: ProjectRow) {
    setEditRow(p);
    setForm({
      name: String(p.name ?? ''),
      description: String(p.description ?? ''),
      status: String(p.status ?? 'active'),
      customer_account_id: p.customer_account_id != null ? String(p.customer_account_id) : '',
      manager_user_id: '',
      template_id: '',
    });
    setEditOpen(true);
  }

  const selectedTemplate = templates.find((x) => String(x.id) === form.template_id);
  const selectedManager = managers.find((x) => String(x.id) === form.manager_user_id);
  const lastPage = meta.last_page ?? 1;

  const canNextBasic = Boolean(form.name.trim());
  const none = tCommon('none');

  function statusLabel(status: unknown): string {
    const key = String(status ?? '');
    const map: Record<string, string> = {
      active: t('statusActive'),
      on_hold: t('statusOnHold'),
      completed: t('statusCompleted'),
      draft: t('statusDraft'),
      cancelled: t('statusCancelled'),
      open: t('statusOpen'),
    };
    return map[key] ?? (key || none);
  }

  function relatedRows(value: unknown): Record<string, unknown>[] {
    return Array.isArray(value) ? (value as Record<string, unknown>[]) : [];
  }

  return (
    <CrmPageLayout
      title={tNav('nav.erp.pm.projects')}
      description={t('listDescription')}
      {...layoutProps}
      actions={
        <>
          <Input
            placeholder={tCommon('search')}
            className="w-48"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
          />
          <Button type="button" variant="secondary" size="sm" onClick={() => void load()}>
            {tCommon('refresh')}
          </Button>
          {canManage ? (
            <Button type="button" size="sm" onClick={openWizard}>
              {t('create')}
            </Button>
          ) : null}
        </>
      }
    >
      <div dir={isRtl ? 'rtl' : 'ltr'}>
      {loading ? (
        <p className="text-sm text-muted-foreground">{tCommon('loading')}</p>
      ) : rows.length === 0 ? (
        <p className="text-sm text-muted-foreground">{tCommon('noData')}</p>
      ) : (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          {rows.map((p) => {
            const contracts = relatedRows(p.contracts);
            const sites = relatedRows(p.sites);
            const invoices = relatedRows(p.invoices);
            const tickets = relatedRows(p.tickets);
            const appointments = relatedRows(p.appointments);
            const progress = Number(p.progress_percent ?? 0);
            const id = Number(p.id);
            const identity = projectIdentity(p as ProjectRow);
            const liveSite = sites.find(
              (site) => site.domain && ['ready', 'active', 'launched'].includes(String(site.status)),
            );
            const firstContract = contracts[0];
            const firstSite = sites[0];
            const firstInvoice = invoices[0];
            const firstTicket = tickets[0];
            const firstAppointment = appointments[0];

            type IconAction = {
              key: string;
              label: string;
              icon: ReactNode;
              href?: string;
              external?: boolean;
              onClick?: () => void;
              disabled?: boolean;
              destructive?: boolean;
            };
            const actions: IconAction[] = [
              {
                key: 'view',
                label: tCommon('view'),
                icon: <Eye className="h-4 w-4" />,
                href: dashboardHref(locale, `projects/${String(p.id)}`),
              },
              {
                key: 'contract',
                label: t('openContract'),
                icon: <FileText className="h-4 w-4" />,
                href: firstContract
                  ? `${dashboardHref(locale, 'docs/contracts')}?contract_id=${String(firstContract.id)}`
                  : undefined,
                disabled: !firstContract,
              },
              {
                key: 'builder',
                label: t('openBuilder'),
                icon: <LayoutPanelLeft className="h-4 w-4" />,
                href: firstSite
                  ? dashboardHref(locale, String(firstSite.builder_path ?? `admin/platform/sites/${String(firstSite.id)}`))
                  : undefined,
                disabled: !firstSite,
              },
              {
                key: 'invoice',
                label: t('openInvoice'),
                icon: <Receipt className="h-4 w-4" />,
                href: firstInvoice
                  ? dashboardHref(locale, String(firstInvoice.path ?? `sales/invoices?invoice_id=${String(firstInvoice.id)}`))
                  : undefined,
                disabled: !firstInvoice,
              },
              {
                key: 'ticket',
                label: t('openTicket'),
                icon: <Ticket className="h-4 w-4" />,
                href: firstTicket
                  ? dashboardHref(locale, String(firstTicket.path ?? `crm/tickets?ticket_id=${String(firstTicket.id)}`))
                  : undefined,
                disabled: !firstTicket,
              },
              {
                key: 'appointment',
                label: t('openAppointment'),
                icon: <CalendarClock className="h-4 w-4" />,
                href: firstAppointment
                  ? dashboardHref(locale, String(firstAppointment.path ?? `pm/appointments?appointment_id=${String(firstAppointment.id)}`))
                  : undefined,
                disabled: !firstAppointment,
              },
              {
                key: 'live',
                label: t('openSite'),
                icon: <Globe className="h-4 w-4" />,
                href: liveSite ? `https://${String(liveSite.domain)}` : undefined,
                external: true,
                disabled: !liveSite,
              },
              {
                key: 'edit',
                label: t('edit'),
                icon: <Pencil className="h-4 w-4" />,
                onClick: () => openEdit(p),
                disabled: !canManage,
              },
              {
                key: 'delete',
                label: tCommon('delete'),
                icon: <Trash2 className="h-4 w-4" />,
                onClick: () => setDeleteId(id),
                disabled: !canManage,
                destructive: true,
              },
            ];

            return (
              <Card key={String(p.id)} className="flex flex-col overflow-hidden border-2">
                <CardContent className="flex flex-1 flex-col pt-6">
                  <div className="mb-4 flex flex-col items-center text-center">
                    {identity.logoUrl ? (
                      // eslint-disable-next-line @next/next/no-img-element
                      <img
                        src={identity.logoUrl}
                        alt={t('logoAlt', { name: identity.businessName || String(p.name ?? '') })}
                        className="mb-2 h-16 w-16 rounded-lg object-contain"
                      />
                    ) : (
                      <div
                        className="bg-muted mb-2 flex h-16 w-16 items-center justify-center rounded-lg"
                        title={t('emptyLogo')}
                      >
                        <Building2 className="text-muted-foreground h-8 w-8" aria-hidden="true" />
                        <span className="sr-only">{t('emptyLogo')}</span>
                      </div>
                    )}
                    <h5 className="line-clamp-2 font-medium leading-snug">
                      {identity.businessName || none}
                    </h5>
                    {identity.projectName && identity.projectName !== identity.businessName ? (
                      <p className="text-muted-foreground line-clamp-1 text-sm">
                        {identity.projectName}
                      </p>
                    ) : null}
                    {p.description ? (
                      <p className="text-muted-foreground mt-1 line-clamp-2 text-xs">
                        {String(p.description)}
                      </p>
                    ) : null}
                  </div>

                  <div className="mb-3 space-y-1.5">
                    <div className="flex justify-between text-sm">
                      <span className="text-muted-foreground">{t('progress')}</span>
                      <span className="font-medium">
                        {formatNumber(progress)}
                        {isRtl ? '٪' : '%'}
                      </span>
                    </div>
                    <Progress value={Math.min(100, Math.max(0, progress))} className="h-1.5" />
                    {p.created_at ? (
                      <p className="text-muted-foreground text-xs">
                        {formatDate(String(p.created_at))}
                      </p>
                    ) : null}
                  </div>

                  <div className="mb-3 flex flex-wrap justify-center gap-1 text-[11px] text-muted-foreground">
                    <span className="rounded-md bg-muted/60 px-1.5 py-0.5">
                      {t('metaContracts', { count: formatDigits(contracts.length) })}
                    </span>
                    <span className="rounded-md bg-muted/60 px-1.5 py-0.5">
                      {t('metaSites', { count: formatDigits(sites.length) })}
                    </span>
                    <span className="rounded-md bg-muted/60 px-1.5 py-0.5">
                      {t('metaInvoices', { count: formatDigits(invoices.length) })}
                    </span>
                    <span className="rounded-md bg-muted/60 px-1.5 py-0.5">
                      {t('metaTickets', { count: formatDigits(tickets.length) })}
                    </span>
                    <span className="rounded-md bg-muted/60 px-1.5 py-0.5">
                      {t('metaAppointments', { count: formatDigits(appointments.length) })}
                    </span>
                  </div>

                  <div className="mt-auto flex flex-wrap items-center justify-between gap-2">
                    <Badge
                      variant={
                        String(p.status ?? '') === 'active'
                          ? 'default'
                          : String(p.status ?? '') === 'cancelled'
                            ? 'destructive'
                            : 'secondary'
                      }
                    >
                      {statusLabel(p.status)}
                    </Badge>
                    <div className="flex flex-wrap items-center gap-0.5">
                      {actions.map((action) => (
                        <TooltipProvider key={action.key} delayDuration={200}>
                          <Tooltip>
                            <TooltipTrigger asChild>
                              <span
                                className={cn(
                                  'inline-flex rounded-md',
                                  action.disabled && 'cursor-not-allowed opacity-50',
                                )}
                              >
                                {action.href && !action.disabled ? (
                                  <Button
                                    asChild
                                    variant="ghost"
                                    size="icon"
                                    className="h-8 w-8"
                                    aria-label={action.label}
                                  >
                                    {action.external ? (
                                      <a
                                        href={action.href}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                      >
                                        {action.icon}
                                      </a>
                                    ) : (
                                      <Link href={action.href}>{action.icon}</Link>
                                    )}
                                  </Button>
                                ) : (
                                  <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className={cn('h-8 w-8', action.destructive && 'text-destructive')}
                                    aria-label={action.label}
                                    disabled={action.disabled}
                                    onClick={action.onClick}
                                  >
                                    {action.icon}
                                  </Button>
                                )}
                              </span>
                            </TooltipTrigger>
                            <TooltipContent>
                              {action.disabled
                                ? `${action.label} — ${t('notAvailable')}`
                                : action.label}
                            </TooltipContent>
                          </Tooltip>
                        </TooltipProvider>
                      ))}
                    </div>
                  </div>
                </CardContent>
              </Card>
            );
          })}
        </div>
      )}
      </div>

      <Pagination
        page={meta.current_page ?? page}
        pageCount={lastPage}
        total={meta.total}
        onPageChange={setPage}
      />

      <Dialog
        open={wizardOpen}
        onOpenChange={(open) => {
          setWizardOpen(open);
          if (!open) {
            setStep(1);
            setForm(EMPTY_FORM);
          }
        }}
      >
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>{t('wizard.title')}</DialogTitle>
          </DialogHeader>
          <WizardStepper steps={wizardSteps} current={step} isRtl={isRtl} />

          {step === 1 ? (
            <div className="space-y-3 py-2">
              <div className="space-y-2">
                <Label>{t('name')}</Label>
                <Input value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} />
              </div>
              <div className="space-y-2">
                <Label>{t('description')}</Label>
                <Textarea
                  value={form.description}
                  onChange={(e) => setForm((f) => ({ ...f, description: e.target.value }))}
                />
              </div>
              <div className="space-y-2">
                <Label>{t('status')}</Label>
                <Select value={form.status} onValueChange={(v) => setForm((f) => ({ ...f, status: v }))}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="active">{t('statusActive')}</SelectItem>
                    <SelectItem value="on_hold">{t('statusOnHold')}</SelectItem>
                    <SelectItem value="completed">{t('statusCompleted')}</SelectItem>
                  </SelectContent>
                </Select>
              </div>
            </div>
          ) : null}

          {step === 2 ? (
            <div className="space-y-3 py-2">
              <p className="text-sm text-muted-foreground">{t('wizard.templateHint')}</p>
              <div className="space-y-2">
                <Label>{t('wizard.template')}</Label>
                <Select
                  value={form.template_id || 'none'}
                  onValueChange={(v) => applyTemplate(v === 'none' ? '' : v)}
                >
                  <SelectTrigger>
                    <SelectValue placeholder={t('wizard.noTemplate')} />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">{t('wizard.noTemplate')}</SelectItem>
                    {templates.map((tpl) => (
                      <SelectItem key={tpl.id} value={String(tpl.id)}>
                        {tpl.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>
          ) : null}

          {step === 3 ? (
            <div className="space-y-3 py-2">
              <div className="space-y-2">
                <Label>{t('customer')}</Label>
                <AccountSelect
                  value={form.customer_account_id || 'none'}
                  onChange={(v) =>
                    setForm((f) => ({ ...f, customer_account_id: v === 'none' ? '' : v }))
                  }
                  allowEmpty
                  placeholder={t('selectCustomer')}
                />
              </div>
              <div className="space-y-2">
                <Label>{t('manager')}</Label>
                <Select
                  value={form.manager_user_id || 'none'}
                  onValueChange={(v) =>
                    setForm((f) => ({ ...f, manager_user_id: v === 'none' ? '' : v }))
                  }
                >
                  <SelectTrigger>
                    <SelectValue placeholder={t('selectManager')} />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">{tCommon('emptyValue')}</SelectItem>
                    {managers.map((m) => (
                      <SelectItem key={m.id} value={String(m.id)}>
                        {m.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>
          ) : null}

          {step === 4 ? (
            <div className="space-y-2 rounded-md border bg-muted/30 p-4 text-sm">
              <p>
                <span className="text-muted-foreground">{t('name')}: </span>
                {form.name || none}
              </p>
              <p>
                <span className="text-muted-foreground">{t('status')}: </span>
                {statusLabel(form.status)}
              </p>
              <p>
                <span className="text-muted-foreground">{t('wizard.template')}: </span>
                {selectedTemplate?.name ?? t('wizard.noTemplate')}
              </p>
              <p>
                <span className="text-muted-foreground">{t('customer')}: </span>
                {form.customer_account_id ? formatDigits(form.customer_account_id) : none}
              </p>
              <p>
                <span className="text-muted-foreground">{t('manager')}: </span>
                {selectedManager?.name ?? tCommon('emptyValue')}
              </p>
              {form.description ? (
                <p className="line-clamp-3 text-muted-foreground">{form.description}</p>
              ) : null}
            </div>
          ) : null}

          <DialogFooter className="gap-2 sm:gap-0">
            {step > 1 ? (
              <Button type="button" variant="outline" onClick={() => setStep((s) => s - 1)}>
                {tCommon('back')}
              </Button>
            ) : null}
            {step < 4 ? (
              <Button
                type="button"
                onClick={() => setStep((s) => s + 1)}
                disabled={step === 1 && !canNextBasic}
              >
                {tCommon('next')}
              </Button>
            ) : (
              <Button type="button" onClick={() => void submitProject()} disabled={submitting}>
                {t('create')}
              </Button>
            )}
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={editOpen} onOpenChange={setEditOpen}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>{t('edit')}</DialogTitle>
          </DialogHeader>
          <div className="space-y-3 py-2">
            <div className="space-y-2">
              <Label>{t('name')}</Label>
              <Input value={form.name} onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))} />
            </div>
            <div className="space-y-2">
              <Label>{t('description')}</Label>
              <Textarea
                value={form.description}
                onChange={(e) => setForm((f) => ({ ...f, description: e.target.value }))}
              />
            </div>
            <div className="space-y-2">
              <Label>{t('status')}</Label>
              <Select value={form.status} onValueChange={(v) => setForm((f) => ({ ...f, status: v }))}>
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="active">{t('statusActive')}</SelectItem>
                  <SelectItem value="on_hold">{t('statusOnHold')}</SelectItem>
                  <SelectItem value="completed">{t('statusCompleted')}</SelectItem>
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-2">
              <Label>{t('customer')}</Label>
              <AccountSelect
                value={form.customer_account_id || 'none'}
                onChange={(v) =>
                  setForm((f) => ({ ...f, customer_account_id: v === 'none' ? '' : v }))
                }
                allowEmpty
                placeholder={t('selectCustomer')}
              />
            </div>
          </div>
          <DialogFooter>
            <Button type="button" onClick={() => void submitEdit()} disabled={submitting}>
              {tCommon('save')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <AlertDialog open={deleteId !== null} onOpenChange={(o) => !o && setDeleteId(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{t('deleteTitle')}</AlertDialogTitle>
            <AlertDialogDescription>{tCommon('confirmDelete')}</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>{tCommon('cancel')}</AlertDialogCancel>
            <AlertDialogAction onClick={() => void confirmDelete()}>{tCommon('delete')}</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </CrmPageLayout>
  );
}
