/**
 * Business identity (name + logo) for PM screens.
 *
 * Source of truth: the linked CRM account. The backend hydrates
 * `project.customer` from `crm_accounts` (GET /v1/projects/projects,
 * GET /v1/projects/projects/{id}) — projects, sites, contracts and licenses
 * never store their own copy of the customer name/logo.
 *
 * Rules:
 * - Read name/logo from `project.customer` only; fall back to the project name
 *   when no customer is linked (never invent or hardcode a logo).
 * - One customer rename/re-logo in CRM must be reflected everywhere without
 *   duplicating the values in this file or in any other module.
 */

export type CustomerIdentity = {
  id?: number;
  name?: string | null;
  logo_url?: string | null;
} | null;

export type ProjectIdentityRow = {
  name?: string | null;
  customer?: CustomerIdentity;
};

export type ProjectIdentity = {
  /** Business (customer) name; falls back to the project name when unlinked. */
  businessName: string;
  /** Project's own name — shown as the secondary line when it differs. */
  projectName: string;
  /** Real logo URL from the CRM account, or null (callers render an empty state). */
  logoUrl: string | null;
};

export function projectIdentity(project: ProjectIdentityRow | null | undefined): ProjectIdentity {
  const projectName = String(project?.name ?? '').trim();
  const customerName = String(project?.customer?.name ?? '').trim();
  const logoUrl = String(project?.customer?.logo_url ?? '').trim();
  return {
    businessName: customerName || projectName,
    projectName,
    logoUrl: logoUrl || null,
  };
}
