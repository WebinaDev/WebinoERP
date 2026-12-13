/**
 * ERP module registry — single source for routes, redirects, and navigation helpers.
 */

export type ErpMenuItemDef = {
  /** Stable menu / capability id (webinocrm_route_{id}). */
  id: string
  /** Path relative to dashboard basename (no leading slash). */
  path: string
  icon: string
  /** i18n key under nav.erp.* */
  titleKey: string
  /** Spatie permission required to show this menu item. */
  requiredPermission?: string
  /** Nested sidebar items (level 3). */
  children?: ErpMenuItemDef[]
}

export type ErpSubModuleDef = {
  id: string
  settingsKey: string
  parentModuleId: string
  marketplaceSlug?: string
  defaultEnabled: boolean
  menu: ErpMenuItemDef
}

export type ErpModuleDef = {
  id: string
  settingsKey: string
  /** Older settings keys still honored when checking enabled state. */
  legacySettingsKeys?: string[]
  basePath: string
  sidebarCategoryKey: string
  defaultEnabled: boolean
  menuItems: ErpMenuItemDef[]
  legacyRedirects: Array<{ from: string; to: string }>
}

/** Shared dashboard home items (not tied to a toggle except dashboard module). */
export const ERP_DASHBOARD_ITEMS: ErpMenuItemDef[] = [
  { id: 'dashboard', path: '', titleKey: 'nav.erp.dashboard', icon: 'ri-home-4-line' },
  {
    id: 'reports',
    path: 'reports',
    titleKey: 'nav.erp.reports',
    icon: 'ri-bar-chart-box-line',
    requiredPermission: 'core.dashboard.reports',
  },
]

const MODIRPAYAMAK_CHILDREN: ErpMenuItemDef[] = [
  { id: 'modirpayamak-send', path: 'admin/integrations/modirpayamak/send', titleKey: 'nav.erp.admin.mpSend', icon: 'ri-send-plane-line' },
  { id: 'modirpayamak-reports', path: 'admin/integrations/modirpayamak/reports', titleKey: 'nav.erp.admin.mpReports', icon: 'ri-file-list-line' },
  { id: 'modirpayamak-customers', path: 'admin/integrations/modirpayamak/customers', titleKey: 'nav.erp.admin.mpCustomers', icon: 'ri-group-line' },
  { id: 'modirpayamak-packages', path: 'admin/integrations/modirpayamak/packages', titleKey: 'nav.erp.admin.mpPackages', icon: 'ri-wallet-line' },
  { id: 'modirpayamak-tariffs', path: 'admin/integrations/modirpayamak/tariffs', titleKey: 'nav.erp.admin.mpTariffs', icon: 'ri-price-tag-3-line' },
  { id: 'modirpayamak-orders', path: 'admin/integrations/modirpayamak/orders', titleKey: 'nav.erp.admin.mpOrders', icon: 'ri-shopping-cart-line' },
  { id: 'modirpayamak-patterns', path: 'admin/integrations/modirpayamak/patterns', titleKey: 'nav.erp.admin.mpPatterns', icon: 'ri-code-box-line' },
  { id: 'modirpayamak-secretaries', path: 'admin/integrations/modirpayamak/secretaries', titleKey: 'nav.erp.admin.mpSecretaries', icon: 'ri-robot-line' },
  { id: 'modirpayamak-phonebooks', path: 'admin/integrations/modirpayamak/phonebooks', titleKey: 'nav.erp.admin.mpPhonebooks', icon: 'ri-contacts-book-line' },
  { id: 'modirpayamak-numbers', path: 'admin/integrations/modirpayamak/numbers', titleKey: 'nav.erp.admin.mpNumbers', icon: 'ri-phone-line' },
  { id: 'modirpayamak-users', path: 'admin/integrations/modirpayamak/users', titleKey: 'nav.erp.admin.mpUsers', icon: 'ri-user-settings-line' },
  { id: 'modirpayamak-tickets', path: 'admin/integrations/modirpayamak/tickets', titleKey: 'nav.erp.admin.mpTickets', icon: 'ri-customer-service-line' },
  { id: 'modirpayamak-drafts', path: 'admin/integrations/modirpayamak/drafts', titleKey: 'nav.erp.admin.mpDrafts', icon: 'ri-draft-line' },
  { id: 'modirpayamak-settings', path: 'admin/integrations/modirpayamak/settings', titleKey: 'nav.erp.admin.mpSettings', icon: 'ri-settings-3-line' },
]

export const ERP_SUBMODULES: ErpSubModuleDef[] = [
  {
    id: 'modirpayamak',
    settingsKey: 'modirpayamak',
    parentModuleId: 'sales',
    marketplaceSlug: 'modirpayamak-module',
    defaultEnabled: true,
    menu: {
      id: 'modirpayamak',
      path: 'admin/integrations/modirpayamak',
      titleKey: 'nav.erp.sales.modirpayamak',
      icon: 'ri-message-2-line',
      children: MODIRPAYAMAK_CHILDREN,
    },
  },
  {
    id: 'bale-business',
    settingsKey: 'bale_business',
    parentModuleId: 'sales',
    marketplaceSlug: 'bale-business-module',
    defaultEnabled: true,
    menu: {
      id: 'bale-business',
      path: 'admin/integrations/bale',
      titleKey: 'nav.erp.sales.bale',
      icon: 'ri-robot-2-line',
    },
  },
]

export const ERP_MODULES: ErpModuleDef[] = [
  {
    id: 'hrm',
    settingsKey: 'hrm',
    basePath: '/hrm',
    sidebarCategoryKey: 'nav.module.hrm',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'hrm-ess',
        path: 'hrm/me',
        titleKey: 'nav.erp.hrm.myPortalGroup',
        icon: 'ri-dashboard-line',
        requiredPermission: 'hrm.ess.view',
        children: [
          { id: 'hrm-me', path: 'hrm/me', titleKey: 'nav.erp.hrm.portal', icon: 'ri-dashboard-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-time', path: 'hrm/my-time', titleKey: 'nav.erp.hrm.myTime', icon: 'ri-time-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-payroll', path: 'hrm/my-payroll', titleKey: 'nav.erp.hrm.myPayroll', icon: 'ri-wallet-3-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-docs', path: 'hrm/my-docs', titleKey: 'nav.erp.hrm.myDocs', icon: 'ri-file-text-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-insurance', path: 'hrm/my-insurance', titleKey: 'nav.erp.hrm.myInsurance', icon: 'ri-shield-user-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-org', path: 'hrm/my-org', titleKey: 'nav.erp.hrm.myOrg', icon: 'ri-building-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-profile', path: 'hrm/my-profile', titleKey: 'nav.erp.hrm.myProfile', icon: 'ri-user-settings-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-requests', path: 'hrm/my-requests', titleKey: 'nav.erp.hrm.myRequests', icon: 'ri-send-plane-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-onboarding', path: 'hrm/my-onboarding', titleKey: 'nav.erp.hrm.myOnboarding', icon: 'ri-checkbox-circle-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-learning', path: 'hrm/my-learning', titleKey: 'nav.erp.hrm.myLearning', icon: 'ri-book-read-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-timesheets', path: 'hrm/my-timesheets', titleKey: 'nav.erp.hrm.myTimesheets', icon: 'ri-calendar-todo-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-okrs', path: 'hrm/my-okrs', titleKey: 'nav.erp.hrm.myOkrs', icon: 'ri-flag-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-shifts', path: 'hrm/my-shifts', titleKey: 'nav.erp.hrm.myShifts', icon: 'ri-calendar-2-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-approvals', path: 'hrm/my-approvals', titleKey: 'nav.erp.hrm.myApprovals', icon: 'ri-inbox-archive-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-offboarding', path: 'hrm/my-offboarding', titleKey: 'nav.erp.hrm.myOffboarding', icon: 'ri-logout-box-r-line', requiredPermission: 'hrm.ess.view' },
          { id: 'hrm-my-calendar', path: 'hrm/my-calendar', titleKey: 'nav.erp.hrm.myCalendar', icon: 'ri-calendar-schedule-line', requiredPermission: 'hrm.ess.view' },
        ],
      },
      {
        id: 'hrm-admin',
        path: 'hrm/staff',
        titleKey: 'nav.erp.hrm.managerGroup',
        icon: 'ri-user-star-line',
        children: [
          { id: 'staff', path: 'hrm/staff', titleKey: 'nav.erp.hrm.staff', icon: 'ri-user-star-line', requiredPermission: 'hrm.staff.view' },
          { id: 'hrm-attendance', path: 'hrm/attendance', titleKey: 'nav.erp.hrm.attendance', icon: 'ri-calendar-check-line', requiredPermission: 'hrm.attendance.view' },
          { id: 'hrm-leave', path: 'hrm/leave', titleKey: 'nav.erp.hrm.leave', icon: 'ri-calendar-event-line', requiredPermission: 'hrm.leave.view' },
          { id: 'hrm-payroll', path: 'hrm/payroll', titleKey: 'nav.erp.hrm.payroll', icon: 'ri-money-dollar-circle-line', requiredPermission: 'hrm.payroll.view' },
          { id: 'hrm-issue-payslip', path: 'hrm/payroll/issue', titleKey: 'nav.erp.hrm.issuePayslip', icon: 'ri-bill-line', requiredPermission: 'hrm.payroll.manage' },
          { id: 'hrm-loans', path: 'hrm/payroll/loans', titleKey: 'nav.erp.hrm.loans', icon: 'ri-hand-coin-line', requiredPermission: 'hrm.payroll.view' },
          { id: 'hrm-payroll-decrees', path: 'hrm/payroll/decrees', titleKey: 'nav.erp.hrm.decrees', icon: 'ri-file-list-3-line', requiredPermission: 'hrm.payroll.view' },
          { id: 'hrm-templates', path: 'hrm/payroll/templates', titleKey: 'nav.erp.hrm.templates', icon: 'ri-file-code-line', requiredPermission: 'hrm.payroll.manage' },
          { id: 'hrm-documents', path: 'hrm/documents', titleKey: 'nav.erp.hrm.documents', icon: 'ri-folder-user-line', requiredPermission: 'hrm.staff.view' },
          { id: 'hrm-cartable', path: 'hrm/cartable', titleKey: 'nav.erp.hrm.cartable', icon: 'ri-inbox-line', requiredPermission: 'hrm.leave.manage' },
          { id: 'hrm-recruitment', path: 'hrm/recruitment', titleKey: 'nav.erp.hrm.recruitment', icon: 'ri-user-add-line', requiredPermission: 'hrm.recruitment.view' },
          { id: 'hrm-performance', path: 'hrm/performance', titleKey: 'nav.erp.hrm.performance', icon: 'ri-bar-chart-box-line', requiredPermission: 'hrm.performance.view' },
          { id: 'hrm-training', path: 'hrm/training', titleKey: 'nav.erp.hrm.training', icon: 'ri-graduation-cap-line', requiredPermission: 'hrm.training.view' },
          { id: 'hrm-shifts', path: 'hrm/shifts', titleKey: 'nav.erp.hrm.shifts', icon: 'ri-time-line', requiredPermission: 'hrm.staff.view' },
          { id: 'hrm-onboarding', path: 'hrm/onboarding', titleKey: 'nav.erp.hrm.onboarding', icon: 'ri-list-check-3', requiredPermission: 'hrm.recruitment.view' },
          { id: 'hrm-okrs', path: 'hrm/okrs', titleKey: 'nav.erp.hrm.okrs', icon: 'ri-focus-2-line', requiredPermission: 'hrm.performance.view' },
          { id: 'hrm-360', path: 'hrm/reviews-360', titleKey: 'nav.erp.hrm.review360', icon: 'ri-user-search-line', requiredPermission: 'hrm.performance.view' },
          { id: 'hrm-learning', path: 'hrm/learning', titleKey: 'nav.erp.hrm.learning', icon: 'ri-book-open-line', requiredPermission: 'hrm.training.view' },
          { id: 'hrm-org', path: 'hrm/org-chart', titleKey: 'nav.erp.hrm.orgChart', icon: 'ri-organization-chart', requiredPermission: 'hrm.staff.view' },
          { id: 'hrm-timesheets', path: 'hrm/timesheets', titleKey: 'nav.erp.hrm.timesheets', icon: 'ri-timer-line', requiredPermission: 'hrm.staff.view' },
          { id: 'hrm-analytics', path: 'hrm/analytics', titleKey: 'nav.erp.hrm.analytics', icon: 'ri-pie-chart-line', requiredPermission: 'hrm.staff.view' },
          { id: 'hrm-workforce-budget', path: 'hrm/workforce-budget', titleKey: 'nav.erp.hrm.workforceBudget', icon: 'ri-scales-3-line', requiredPermission: 'hrm.staff.view' },
          { id: 'hrm-attendance-devices', path: 'hrm/attendance-devices', titleKey: 'nav.erp.hrm.attendanceDevices', icon: 'ri-fingerprint-line', requiredPermission: 'hrm.staff.manage' },
          { id: 'hrm-sso-list', path: 'hrm/sso-list', titleKey: 'nav.erp.hrm.ssoList', icon: 'ri-shield-check-line', requiredPermission: 'hrm.payroll.view' },
          { id: 'hrm-offboarding', path: 'hrm/offboarding', titleKey: 'nav.erp.hrm.offboarding', icon: 'ri-logout-circle-r-line', requiredPermission: 'hrm.staff.manage' },
          { id: 'hrm-approval-flows', path: 'hrm/approval-flows', titleKey: 'nav.erp.hrm.approvalFlows', icon: 'ri-git-merge-line', requiredPermission: 'hrm.staff.manage' },
          { id: 'hrm-staff-import', path: 'hrm/staff-import', titleKey: 'nav.erp.hrm.staffImport', icon: 'ri-file-excel-2-line', requiredPermission: 'hrm.staff.manage' },
          { id: 'hrm-hr-settings', path: 'hrm/hr-settings', titleKey: 'nav.erp.hrm.hrSettings', icon: 'ri-notification-3-line', requiredPermission: 'hrm.staff.manage' },
        ],
      },
    ],
    legacyRedirects: [{ from: 'staff', to: 'hrm/staff' }, { from: 'staff/*', to: 'hrm/staff' }],
  },
  {
    id: 'finance',
    settingsKey: 'finance',
    legacySettingsKeys: ['accounting'],
    basePath: '/finance',
    sidebarCategoryKey: 'nav.module.finance',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'finance-menu',
        path: 'finance',
        titleKey: 'nav.module.finance',
        icon: 'ri-calculator-line',
        children: [
          { id: 'accounting', path: 'finance', titleKey: 'nav.erp.finance.dashboard', icon: 'ri-calculator-line' },
          { id: 'accounting-persons', path: 'finance/persons', titleKey: 'nav.erp.finance.persons', icon: 'ri-user-line' },
          { id: 'accounting-products', path: 'finance/products', titleKey: 'nav.erp.finance.products', icon: 'ri-box-3-line' },
          { id: 'accounting-invoices', path: 'finance/invoices', titleKey: 'nav.erp.finance.invoices', icon: 'ri-file-list-3-line' },
          { id: 'accounting-cash-accounts', path: 'finance/cash-accounts', titleKey: 'nav.erp.finance.cashAccounts', icon: 'ri-bank-line' },
          { id: 'accounting-receipts', path: 'finance/receipts', titleKey: 'nav.erp.finance.receipts', icon: 'ri-exchange-dollar-line' },
          { id: 'accounting-checks', path: 'finance/checks', titleKey: 'nav.erp.finance.checks', icon: 'ri-bank-card-line' },
          { id: 'accounting-chart', path: 'finance/chart', titleKey: 'nav.erp.finance.chart', icon: 'ri-book-open-line' },
          { id: 'accounting-journals', path: 'finance/journals', titleKey: 'nav.erp.finance.journals', icon: 'ri-file-list-3-line' },
          { id: 'accounting-ledger', path: 'finance/ledger', titleKey: 'nav.erp.finance.ledger', icon: 'ri-book-2-line' },
          { id: 'accounting-reports', path: 'finance/reports', titleKey: 'nav.erp.finance.reports', icon: 'ri-bar-chart-2-line' },
          { id: 'accounting-fiscal-year', path: 'finance/fiscal-year', titleKey: 'nav.erp.finance.fiscalYear', icon: 'ri-calendar-line' },
          { id: 'accounting-settings', path: 'finance/settings', titleKey: 'nav.erp.finance.settings', icon: 'ri-settings-3-line' },
        ],
      },
    ],
    legacyRedirects: [
      { from: 'accounting', to: 'finance' },
      { from: 'accounting/*', to: 'finance' },
      { from: 'accounting/chart', to: 'finance/chart' },
      { from: 'accounting/journals', to: 'finance/journals' },
      { from: 'accounting/ledger', to: 'finance/ledger' },
      { from: 'accounting/reports', to: 'finance/reports' },
      { from: 'accounting/fiscal-year', to: 'finance/fiscal-year' },
      { from: 'accounting/settings', to: 'finance/settings' },
      { from: 'accounting/persons', to: 'finance/persons' },
      { from: 'accounting/products', to: 'finance/products' },
      { from: 'accounting/invoices', to: 'finance/invoices' },
      { from: 'accounting/cash-accounts', to: 'finance/cash-accounts' },
      { from: 'accounting/receipts', to: 'finance/receipts' },
      { from: 'accounting/checks', to: 'finance/checks' },
      { from: 'accounting/warehouses', to: 'scm/warehouses' },
      { from: 'accounting/warehouse-stock', to: 'scm/stock' },
      { from: 'accounting/warehouse-inbound', to: 'scm/inbound' },
      { from: 'accounting/warehouse-outbound', to: 'scm/outbound' },
      { from: 'accounting/warehouse-audit', to: 'scm/audit' },
      { from: 'settings/accounting/:tab?', to: 'admin/settings/accounting/:tab?' },
      { from: 'settings/payment', to: 'admin/settings/accounting/payment' },
    ],
  },
  {
    id: 'crm',
    settingsKey: 'crm',
    basePath: '/crm',
    sidebarCategoryKey: 'nav.module.crm',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'crm-menu',
        path: 'crm/leads',
        titleKey: 'nav.module.crm',
        icon: 'ri-user-add-line',
        children: [
          { id: 'leads', path: 'crm/leads', titleKey: 'nav.erp.crm.leads', icon: 'ri-user-add-line' },
          { id: 'customers', path: 'crm/customers', titleKey: 'nav.erp.crm.customers', icon: 'ri-group-line' },
          { id: 'crm-deals', path: 'crm/deals', titleKey: 'nav.erp.crm.deals', icon: 'ri-funds-line' },
          { id: 'crm-companies', path: 'crm/companies', titleKey: 'nav.erp.crm.companies', icon: 'ri-building-line' },
          { id: 'crm-price-book', path: 'crm/price-book', titleKey: 'nav.erp.crm.priceBook', icon: 'ri-price-tag-3-line' },
          { id: 'crm-forms', path: 'crm/forms', titleKey: 'nav.erp.crm.forms', icon: 'ri-survey-line' },
          { id: 'crm-esign', path: 'crm/esign', titleKey: 'nav.erp.crm.esign', icon: 'ri-pen-nib-line' },
          { id: 'crm-content', path: 'crm/content', titleKey: 'nav.erp.crm.content', icon: 'ri-calendar-2-line' },
          { id: 'crm-pipelines', path: 'crm/pipelines', titleKey: 'nav.erp.crm.pipelines', icon: 'ri-git-branch-line' },
          { id: 'crm-forecast', path: 'crm/forecast', titleKey: 'nav.erp.crm.forecast', icon: 'ri-line-chart-line' },
          { id: 'crm-outreach', path: 'crm/outreach', titleKey: 'nav.erp.crm.outreach', icon: 'ri-mail-send-line' },
          { id: 'crm-audiences', path: 'crm/audiences', titleKey: 'nav.erp.crm.audiences', icon: 'ri-price-tag-3-line' },
          { id: 'crm-automation', path: 'crm/automation', titleKey: 'nav.erp.crm.automation', icon: 'ri-flashlight-line' },
          { id: 'crm-audit', path: 'crm/audit', titleKey: 'nav.erp.crm.audit', icon: 'ri-file-list-3-line' },
          { id: 'tickets', path: 'crm/tickets', titleKey: 'nav.erp.crm.tickets', icon: 'ri-customer-service-2-line' },
          { id: 'consultations', path: 'crm/consultations', titleKey: 'nav.erp.crm.consultations', icon: 'ri-discuss-line' },
        ],
      },
    ],
    legacyRedirects: [
      { from: 'leads', to: 'crm/leads' },
      { from: 'customers', to: 'crm/customers' },
      { from: 'tickets', to: 'crm/tickets' },
      { from: 'tickets/*', to: 'crm/tickets' },
      { from: 'consultations', to: 'crm/consultations' },
    ],
  },
  {
    id: 'pm',
    settingsKey: 'pm',
    legacySettingsKeys: ['projects'],
    basePath: '/pm',
    sidebarCategoryKey: 'nav.module.pm',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'pm-menu',
        path: 'pm/projects',
        titleKey: 'nav.erp.pm.group',
        icon: 'ri-folder-2-line',
        children: [
          { id: 'projects', path: 'pm/projects', titleKey: 'nav.erp.pm.projects', icon: 'ri-folder-2-line' },
          { id: 'tasks', path: 'pm/tasks', titleKey: 'nav.erp.pm.tasks', icon: 'ri-task-line' },
          { id: 'chat', path: 'pm/chat', titleKey: 'nav.erp.pm.chat', icon: 'ri-message-2-line' },
          { id: 'time-tracking', path: 'pm/time-tracking', titleKey: 'nav.erp.pm.timeTracking', icon: 'ri-time-line' },
          { id: 'pm-workload', path: 'pm/workload', titleKey: 'nav.erp.pm.workload', icon: 'ri-bar-chart-grouped-line' },
          { id: 'pm-connectors', path: 'pm/connectors', titleKey: 'nav.erp.pm.connectors', icon: 'ri-links-line' },
          { id: 'pm-audit', path: 'pm/audit', titleKey: 'nav.erp.pm.audit', icon: 'ri-file-list-3-line' },
          { id: 'appointments', path: 'pm/appointments', titleKey: 'nav.erp.pm.appointments', icon: 'ri-calendar-check-line' },
          { id: 'pm-planning', path: 'pm/planning', titleKey: 'nav.erp.pm.planning', icon: 'ri-git-commit-line' },
        ],
      },
    ],
    legacyRedirects: [
      { from: 'projects', to: 'pm/projects' },
      { from: 'projects/*', to: 'pm/projects' },
      { from: 'tasks', to: 'pm/tasks' },
      { from: 'tasks/*', to: 'pm/tasks' },
      { from: 'chat', to: 'pm/chat' },
      { from: 'time-tracking', to: 'pm/time-tracking' },
      { from: 'appointments', to: 'pm/appointments' },
      { from: 'appointments/*', to: 'pm/appointments' },
    ],
  },
  {
    id: 'scm',
    settingsKey: 'scm',
    basePath: '/scm',
    sidebarCategoryKey: 'nav.module.scm',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'scm-menu',
        path: 'scm/warehouses',
        titleKey: 'nav.erp.scm.group',
        icon: 'ri-building-4-line',
        children: [
          { id: 'accounting-warehouses', path: 'scm/warehouses', titleKey: 'nav.erp.scm.warehouses', icon: 'ri-building-4-line' },
          { id: 'accounting-warehouse-stock', path: 'scm/stock', titleKey: 'nav.erp.scm.stock', icon: 'ri-stack-line' },
          { id: 'accounting-warehouse-inbound', path: 'scm/inbound', titleKey: 'nav.erp.scm.inbound', icon: 'ri-inbox-archive-line' },
          { id: 'accounting-warehouse-outbound', path: 'scm/outbound', titleKey: 'nav.erp.scm.outbound', icon: 'ri-inbox-unarchive-line' },
          { id: 'accounting-warehouse-audit', path: 'scm/audit', titleKey: 'nav.erp.scm.audit', icon: 'ri-file-search-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'sales',
    settingsKey: 'sales',
    basePath: '/sales',
    sidebarCategoryKey: 'nav.module.sales',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'sales-menu',
        path: 'sales/invoices',
        titleKey: 'nav.erp.sales.group',
        icon: 'ri-file-list-3-line',
        children: [
          { id: 'invoices', path: 'sales/invoices', titleKey: 'nav.erp.sales.invoices', icon: 'ri-file-list-3-line' },
          { id: 'services', path: 'sales/catalog', titleKey: 'nav.erp.sales.catalog', icon: 'ri-service-line' },
          { id: 'storefront', path: 'sales/storefront', titleKey: 'nav.erp.sales.storefront', icon: 'ri-store-2-line' },
          { id: 'rahn-percent', path: 'sales/rahn-percent', titleKey: 'nav.erp.sales.rahnPercent', icon: 'ri-percent-line' },
          { id: 'campaigns', path: 'sales/campaigns', titleKey: 'nav.erp.sales.campaigns', icon: 'ri-megaphone-line' },
        ],
      },
    ],
    legacyRedirects: [
      { from: 'invoices', to: 'sales/invoices' },
      { from: 'invoices/*', to: 'sales/invoices' },
      { from: 'services', to: 'sales/catalog' },
      { from: 'services/*', to: 'sales/catalog' },
      { from: 'campaigns', to: 'sales/campaigns' },
      { from: 'campaigns/*', to: 'sales/campaigns' },
      { from: 'rahn-percent', to: 'sales/rahn-percent' },
      { from: 'rahn-percent/*', to: 'sales/rahn-percent' },
    ],
  },
  {
    id: 'mfg',
    settingsKey: 'mfg',
    basePath: '/mfg',
    sidebarCategoryKey: 'nav.module.mfg',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'mfg-menu',
        path: 'mfg',
        titleKey: 'nav.erp.mfg.overview',
        icon: 'ri-settings-5-line',
        children: [
          { id: 'mfg-overview', path: 'mfg', titleKey: 'nav.erp.mfg.overview', icon: 'ri-dashboard-line', requiredPermission: 'mfg.boms.view' },
          { id: 'mfg-boms', path: 'mfg/boms', titleKey: 'nav.erp.mfg.boms', icon: 'ri-list-check-2', requiredPermission: 'mfg.boms.view' },
          { id: 'mfg-work-orders', path: 'mfg/work-orders', titleKey: 'nav.erp.mfg.workOrders', icon: 'ri-hammer-line', requiredPermission: 'mfg.work_orders.view' },
          { id: 'mfg-quality', path: 'mfg/quality', titleKey: 'nav.erp.mfg.quality', icon: 'ri-shield-check-line', requiredPermission: 'mfg.quality.view' },
          { id: 'mfg-planning', path: 'mfg/planning', titleKey: 'nav.erp.mfg.planning', icon: 'ri-calendar-schedule-line', requiredPermission: 'mfg.planning.view' },
        ],
      },
    ],
    legacyRedirects: [{ from: 'mfg/', to: 'mfg' }],
  },
  {
    id: 'platform',
    settingsKey: 'platform',
    basePath: '/admin/platform',
    sidebarCategoryKey: 'nav.module.platform',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'platform-menu',
        path: 'admin/platform',
        titleKey: 'nav.erp.platform.group',
        icon: 'ri-cloud-line',
        children: [
          { id: 'platform-dashboard', path: 'admin/platform', titleKey: 'nav.erp.platform.dashboard', icon: 'ri-dashboard-line', requiredPermission: 'platform.view' },
          { id: 'platform-catalog', path: 'admin/platform/catalog', titleKey: 'nav.erp.siteBuilder.catalog', icon: 'ri-grid-line', requiredPermission: 'site_builder.catalog.view' },
          { id: 'platform-sites', path: 'admin/platform/sites', titleKey: 'nav.erp.siteBuilder.provisions', icon: 'ri-global-line', requiredPermission: 'site_builder.provision.view' },
          { id: 'platform-sites-new', path: 'admin/platform/sites/new', titleKey: 'nav.erp.siteBuilder.newSite', icon: 'ri-add-circle-line', requiredPermission: 'site_builder.provision.create' },
          { id: 'platform-announcements', path: 'admin/platform/announcements', titleKey: 'nav.erp.siteBuilder.notices', icon: 'ri-megaphone-line', requiredPermission: 'site_builder.provision.view' },
          { id: 'platform-servers', path: 'admin/platform/servers', titleKey: 'nav.erp.platform.servers', icon: 'ri-server-line', requiredPermission: 'platform.servers.view' },
          { id: 'platform-monitoring', path: 'admin/platform/monitoring', titleKey: 'nav.erp.platform.monitoring', icon: 'ri-pulse-line', requiredPermission: 'platform.view' },
          { id: 'platform-monitoring-reports', path: 'admin/platform/monitoring/reports', titleKey: 'nav.erp.platform.monitoringReports', icon: 'ri-file-chart-line', requiredPermission: 'platform.view' },
          { id: 'platform-projects', path: 'admin/platform/projects', titleKey: 'nav.erp.platform.projects', icon: 'ri-folder-3-line', requiredPermission: 'platform.projects.view' },
          { id: 'platform-resources', path: 'admin/platform/resources', titleKey: 'nav.erp.platform.resources', icon: 'ri-stack-line', requiredPermission: 'platform.resources.view' },
          { id: 'platform-services', path: 'admin/platform/services', titleKey: 'nav.erp.platform.services', icon: 'ri-apps-line', requiredPermission: 'platform.resources.view' },
          { id: 'platform-sources', path: 'admin/platform/sources', titleKey: 'nav.erp.platform.sources', icon: 'ri-git-branch-line', requiredPermission: 'platform.manage' },
          { id: 'platform-storages', path: 'admin/platform/storages', titleKey: 'nav.erp.platform.storages', icon: 'ri-database-2-line', requiredPermission: 'platform.manage' },
          { id: 'platform-backups', path: 'admin/platform/backups', titleKey: 'nav.erp.platform.backups', icon: 'ri-save-3-line', requiredPermission: 'platform.manage' },
          { id: 'platform-keys', path: 'admin/platform/keys', titleKey: 'nav.erp.platform.keys', icon: 'ri-key-line', requiredPermission: 'platform.servers.manage' },
          { id: 'platform-tokens', path: 'admin/platform/tokens', titleKey: 'nav.erp.platform.tokens', icon: 'ri-shield-keyhole-line', requiredPermission: 'platform.settings.manage' },
          { id: 'platform-variables', path: 'admin/platform/variables', titleKey: 'nav.erp.platform.variables', icon: 'ri-code-box-line', requiredPermission: 'platform.manage' },
          { id: 'platform-tags', path: 'admin/platform/tags', titleKey: 'nav.erp.platform.tags', icon: 'ri-price-tag-3-line', requiredPermission: 'platform.manage' },
          { id: 'platform-notifications', path: 'admin/platform/notifications', titleKey: 'nav.erp.platform.notifications', icon: 'ri-notification-3-line', requiredPermission: 'platform.settings.manage' },
          { id: 'platform-terminal', path: 'admin/platform/terminal', titleKey: 'nav.erp.platform.terminal', icon: 'ri-terminal-box-line', requiredPermission: 'platform.terminal' },
          { id: 'platform-settings', path: 'admin/platform/settings', titleKey: 'nav.erp.platform.settings', icon: 'ri-settings-3-line', requiredPermission: 'platform.settings.manage' },
        ],
      },
    ],
    legacyRedirects: [
      { from: 'admin/site-builder', to: 'admin/platform/sites' },
      { from: 'admin/site-builder/catalog', to: 'admin/platform/catalog' },
      { from: 'admin/site-builder/provisions/new', to: 'admin/platform/sites/new' },
      { from: 'admin/site-builder/provisions', to: 'admin/platform/sites' },
      { from: 'site-builder', to: 'admin/platform/sites' },
      { from: 'site-builder/catalog', to: 'admin/platform/catalog' },
      { from: 'site-builder/provisions/new', to: 'admin/platform/sites/new' },
      { from: 'site-builder/provisions', to: 'admin/platform/sites' },
    ],
  },
  {
    id: 'marketing',
    settingsKey: 'marketing',
    basePath: '/marketing',
    sidebarCategoryKey: 'nav.module.marketingSite',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'marketing-menu',
        path: 'marketing/pages',
        titleKey: 'nav.erp.marketing.group',
        icon: 'ri-global-line',
        children: [
          { id: 'marketing-pages', path: 'marketing/pages', titleKey: 'nav.erp.marketing.pages', icon: 'ri-file-text-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-magazine', path: 'marketing/magazine', titleKey: 'nav.erp.marketing.magazine', icon: 'ri-newspaper-line', requiredPermission: 'marketing.blog.view' },
          { id: 'marketing-media', path: 'marketing/media', titleKey: 'nav.erp.marketing.media', icon: 'ri-image-line', requiredPermission: 'marketing.media.view' },
          { id: 'marketing-blog', path: 'marketing/blog', titleKey: 'nav.erp.marketing.blog', icon: 'ri-article-line', requiredPermission: 'marketing.blog.view' },
          { id: 'marketing-poetry', path: 'marketing/poetry', titleKey: 'nav.erp.marketing.poetry', icon: 'ri-quill-pen-line', requiredPermission: 'marketing.blog.view' },
          { id: 'marketing-academy', path: 'marketing/academy', titleKey: 'nav.erp.marketing.academy', icon: 'ri-graduation-cap-line', requiredPermission: 'marketing.blog.view' },
          { id: 'marketing-portfolio', path: 'marketing/portfolio', titleKey: 'nav.erp.marketing.portfolio', icon: 'ri-gallery-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-portfolio-categories', path: 'marketing/portfolio-categories', titleKey: 'nav.erp.marketing.portfolioCategories', icon: 'ri-price-tag-3-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-blog-categories', path: 'marketing/blog-categories', titleKey: 'nav.erp.marketing.blogCategories', icon: 'ri-price-tag-3-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-seo-routes', path: 'marketing/seo-routes', titleKey: 'nav.erp.marketing.seoRoutes', icon: 'ri-search-eye-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-academy-lessons', path: 'marketing/academy-lessons', titleKey: 'nav.erp.marketing.academyLessons', icon: 'ri-list-check-2', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-faq', path: 'marketing/faq', titleKey: 'nav.erp.marketing.faq', icon: 'ri-question-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-nav-menus', path: 'marketing/nav-menus', titleKey: 'nav.erp.marketing.nav_menus', icon: 'ri-node-tree', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-popups', path: 'marketing/popups', titleKey: 'nav.erp.marketing.popups', icon: 'ri-window-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-popup-leads', path: 'marketing/popup-leads', titleKey: 'nav.erp.marketing.popup_leads', icon: 'ri-contacts-book-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-services', path: 'marketing/services', titleKey: 'nav.erp.marketing.services', icon: 'ri-service-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-solutions', path: 'marketing/solutions', titleKey: 'nav.erp.marketing.solutions', icon: 'ri-lightbulb-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-team', path: 'marketing/team', titleKey: 'nav.erp.marketing.team', icon: 'ri-team-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-announcements', path: 'marketing/announcements', titleKey: 'nav.erp.marketing.announcements', icon: 'ri-megaphone-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-testimonials', path: 'marketing/testimonials', titleKey: 'nav.erp.marketing.testimonials', icon: 'ri-chat-quote-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-downloads', path: 'marketing/downloads', titleKey: 'nav.erp.marketing.downloads', icon: 'ri-download-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-menus', path: 'settings/site/menus', titleKey: 'nav.erp.marketing.menus', icon: 'ri-menu-line', requiredPermission: 'marketing.pages.view' },
          { id: 'marketing-forms', path: 'marketing/forms', titleKey: 'nav.erp.marketing.forms', icon: 'ri-survey-line', requiredPermission: 'marketing.pages.view' },
          { id: 'theme-builder', path: 'settings/site/theme', titleKey: 'nav.erp.marketing.themeBuilder', icon: 'ri-palette-line', requiredPermission: 'marketing.pages.view' },
          { id: 'builder', path: 'builder', titleKey: 'nav.erp.marketing.builder', icon: 'ri-layout-masonry-line', requiredPermission: 'marketing.pages.view' },
          { id: 'builder-site', path: 'builder/site', titleKey: 'nav.erp.marketing.siteBuilder', icon: 'ri-home-gear-line', requiredPermission: 'marketing.pages.view' },
          { id: 'builder-collections', path: 'builder/collections', titleKey: 'nav.erp.marketing.builderCollections', icon: 'ri-database-2-line', requiredPermission: 'marketing.pages.view' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'org',
    settingsKey: 'org',
    basePath: '/org',
    sidebarCategoryKey: 'nav.module.org',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'org-menu',
        path: 'org',
        titleKey: 'nav.erp.org.overview',
        icon: 'ri-building-line',
        children: [
          { id: 'org-overview', path: 'org', titleKey: 'nav.erp.org.overview', icon: 'ri-dashboard-line' },
          { id: 'org-companies', path: 'org/companies', titleKey: 'nav.erp.org.companies', icon: 'ri-community-line' },
          { id: 'org-branches', path: 'org/branches', titleKey: 'nav.erp.org.branches', icon: 'ri-git-branch-line' },
          { id: 'org-transfers', path: 'org/transfers', titleKey: 'nav.erp.org.transfers', icon: 'ri-arrow-left-right-line' },
          { id: 'org-sequences', path: 'org/sequences', titleKey: 'nav.erp.org.sequences', icon: 'ri-list-ordered' },
          { id: 'org-consolidated', path: 'org/consolidated', titleKey: 'nav.erp.org.consolidated', icon: 'ri-pie-chart-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'workflow',
    settingsKey: 'workflow',
    basePath: '/workflow',
    sidebarCategoryKey: 'nav.module.workflow',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'workflow-menu',
        path: 'workflow',
        titleKey: 'nav.erp.workflow.overview',
        icon: 'ri-git-pull-request-line',
        children: [
          { id: 'workflow-overview', path: 'workflow', titleKey: 'nav.erp.workflow.overview', icon: 'ri-dashboard-line' },
          { id: 'workflow-inbox', path: 'workflow/inbox', titleKey: 'nav.erp.workflow.inbox', icon: 'ri-inbox-archive-line' },
          { id: 'workflow-definitions', path: 'workflow/definitions', titleKey: 'nav.erp.workflow.definitions', icon: 'ri-flow-chart' },
          { id: 'workflow-delegations', path: 'workflow/delegations', titleKey: 'nav.erp.workflow.delegations', icon: 'ri-user-shared-line' },
          { id: 'workflow-history', path: 'workflow/history', titleKey: 'nav.erp.workflow.history', icon: 'ri-history-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'bi',
    settingsKey: 'bi',
    basePath: '/bi',
    sidebarCategoryKey: 'nav.module.bi',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'bi-menu',
        path: 'bi',
        titleKey: 'nav.erp.bi.overview',
        icon: 'ri-bar-chart-grouped-line',
        children: [
          { id: 'bi-overview', path: 'bi', titleKey: 'nav.erp.bi.overview', icon: 'ri-dashboard-line' },
          { id: 'bi-kpis', path: 'bi/kpis', titleKey: 'nav.erp.bi.kpis', icon: 'ri-line-chart-line' },
          { id: 'bi-dashboards', path: 'bi/dashboards', titleKey: 'nav.erp.bi.dashboards', icon: 'ri-layout-grid-line' },
          { id: 'bi-subscriptions', path: 'bi/subscriptions', titleKey: 'nav.erp.bi.subscriptions', icon: 'ri-mail-send-line' },
          { id: 'bi-alerts', path: 'bi/alerts', titleKey: 'nav.erp.bi.alerts', icon: 'ri-alarm-warning-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'field_service',
    settingsKey: 'field_service',
    basePath: '/field-service',
    sidebarCategoryKey: 'nav.module.field_service',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'field_service-menu',
        path: 'field-service',
        titleKey: 'nav.erp.field_service.overview',
        icon: 'ri-customer-service-2-line',
        children: [
          { id: 'fs-overview', path: 'field-service', titleKey: 'nav.erp.field_service.overview', icon: 'ri-dashboard-line' },
          { id: 'fs-install-base', path: 'field-service/install-base', titleKey: 'nav.erp.field_service.installBase', icon: 'ri-computer-line' },
          { id: 'fs-orders', path: 'field-service/orders', titleKey: 'nav.erp.field_service.orders', icon: 'ri-tools-line' },
          { id: 'fs-technicians', path: 'field-service/technicians', titleKey: 'nav.erp.field_service.technicians', icon: 'ri-user-settings-line' },
          { id: 'fs-reports', path: 'field-service/reports', titleKey: 'nav.erp.field_service.reports', icon: 'ri-file-chart-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'qm',
    settingsKey: 'qm',
    basePath: '/qm',
    sidebarCategoryKey: 'nav.module.qm',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'qm-menu',
        path: 'qm',
        titleKey: 'nav.erp.qm.overview',
        icon: 'ri-shield-check-line',
        children: [
          { id: 'qm-overview', path: 'qm', titleKey: 'nav.erp.qm.overview', icon: 'ri-dashboard-line' },
          { id: 'qm-plans', path: 'qm/plans', titleKey: 'nav.erp.qm.plans', icon: 'ri-survey-line' },
          { id: 'qm-lots', path: 'qm/lots', titleKey: 'nav.erp.qm.lots', icon: 'ri-qr-code-line' },
          { id: 'qm-inspections', path: 'qm/inspections', titleKey: 'nav.erp.qm.inspections', icon: 'ri-checkbox-circle-line' },
          { id: 'qm-ncrs', path: 'qm/ncrs', titleKey: 'nav.erp.qm.ncrs', icon: 'ri-alert-line' },
          { id: 'qm-capas', path: 'qm/capas', titleKey: 'nav.erp.qm.capas', icon: 'ri-task-line' },
          { id: 'qm-analytics', path: 'qm/analytics', titleKey: 'nav.erp.qm.analytics', icon: 'ri-pie-chart-2-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'assets',
    settingsKey: 'assets',
    basePath: '/assets',
    sidebarCategoryKey: 'nav.module.assets',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'assets-menu',
        path: 'assets',
        titleKey: 'nav.erp.assets.overview',
        icon: 'ri-bank-card-line',
        children: [
          { id: 'assets-overview', path: 'assets', titleKey: 'nav.erp.assets.overview', icon: 'ri-dashboard-line' },
          { id: 'assets-items', path: 'assets/items', titleKey: 'nav.erp.assets.items', icon: 'ri-box-3-line' },
          { id: 'assets-depreciation', path: 'assets/depreciation', titleKey: 'nav.erp.assets.depreciation', icon: 'ri-calculator-line' },
          { id: 'assets-maintenance-plans', path: 'assets/maintenance-plans', titleKey: 'nav.erp.assets.maintenancePlans', icon: 'ri-calendar-check-line' },
          { id: 'assets-maintenance-orders', path: 'assets/maintenance-orders', titleKey: 'nav.erp.assets.maintenanceOrders', icon: 'ri-hammer-line' },
          { id: 'assets-insurances', path: 'assets/insurances', titleKey: 'nav.erp.assets.insurances', icon: 'ri-shield-user-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'authz',
    settingsKey: 'authz',
    basePath: '/authz',
    sidebarCategoryKey: 'nav.module.authz',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'authz-menu',
        path: 'authz',
        titleKey: 'nav.erp.authz.overview',
        icon: 'ri-shield-keyhole-line',
        children: [
          { id: 'authz-overview', path: 'authz', titleKey: 'nav.erp.authz.overview', icon: 'ri-dashboard-line' },
          { id: 'authz-roles', path: 'authz/roles', titleKey: 'nav.erp.authz.roles', icon: 'ri-user-star-line' },
          { id: 'authz-permissions', path: 'authz/permissions', titleKey: 'nav.erp.authz.permissions', icon: 'ri-node-tree' },
          { id: 'authz-policies', path: 'authz/policies', titleKey: 'nav.erp.authz.policies', icon: 'ri-file-shield-line' },
          { id: 'authz-simulator', path: 'authz/simulator', titleKey: 'nav.erp.authz.simulator', icon: 'ri-terminal-window-line' },
          { id: 'authz-audit-logs', path: 'authz/audit-logs', titleKey: 'nav.erp.authz.auditLogs', icon: 'ri-file-history-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'procurement',
    settingsKey: 'procurement',
    basePath: '/procurement',
    sidebarCategoryKey: 'nav.module.procurement',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'procurement-menu',
        path: 'procurement',
        titleKey: 'nav.erp.procurementOverview',
        icon: 'ri-shopping-cart-2-line',
        children: [
          { id: 'procurement-overview', path: 'procurement', titleKey: 'nav.erp.procurementOverview', icon: 'ri-dashboard-line' },
          { id: 'procurement-requests', path: 'procurement/requests', titleKey: 'nav.erp.procurementRequests', icon: 'ri-file-list-line' },
          { id: 'procurement-rfqs', path: 'procurement/rfqs', titleKey: 'nav.erp.procurementRfqs', icon: 'ri-question-answer-line' },
          { id: 'procurement-orders', path: 'procurement/orders', titleKey: 'nav.erp.procurementOrders', icon: 'ri-file-text-line' },
          { id: 'procurement-receipts', path: 'procurement/receipts', titleKey: 'nav.erp.procurementReceipts', icon: 'ri-inbox-archive-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'device_gateway',
    settingsKey: 'device_gateway',
    basePath: '/device-gateway',
    sidebarCategoryKey: 'nav.module.device_gateway',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'device_gateway-menu',
        path: 'device-gateway',
        titleKey: 'nav.erp.deviceGatewayOverview',
        icon: 'ri-printer-line',
        children: [
          { id: 'dev-overview', path: 'device-gateway', titleKey: 'nav.erp.deviceGatewayOverview', icon: 'ri-dashboard-line' },
          { id: 'dev-gateways', path: 'device-gateway/gateways', titleKey: 'nav.erp.deviceGatewayGateways', icon: 'ri-computer-line' },
          { id: 'dev-peripherals', path: 'device-gateway/peripherals', titleKey: 'nav.erp.deviceGatewayPeripherals', icon: 'ri-barcode-box-line' },
          { id: 'dev-print-jobs', path: 'device-gateway/print-jobs', titleKey: 'nav.erp.deviceGatewayPrintJobs', icon: 'ri-printer-cloud-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },



  {
    id: 'docs',
    settingsKey: 'docs',
    basePath: '/docs',
    sidebarCategoryKey: 'nav.module.docs',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'docs-menu',
        path: 'docs/contracts',
        titleKey: 'nav.erp.docs.group',
        icon: 'ri-file-text-line',
        children: [
          { id: 'contracts', path: 'docs/contracts', titleKey: 'nav.erp.docs.contracts', icon: 'ri-file-text-line' },
          { id: 'documents', path: 'docs/files', titleKey: 'nav.erp.docs.files', icon: 'ri-folder-line' },
        ],
      },
    ],
    legacyRedirects: [
      // NOTE: `contracts` is a live projects-group route (ContractsListPage,
      // LeadsListPage deep links) — it must NOT be claimed by the docs module.
      // Docs contracts stay reachable at their canonical `docs/contracts` path.
      { from: 'documents', to: 'docs/files' },
    ],
  },
  {
    id: 'ai_content',
    settingsKey: 'ai_content',
    basePath: '/ai-content',
    sidebarCategoryKey: 'nav.module.aiContent',
    defaultEnabled: false,
    menuItems: [
      {
        id: 'ai-content-menu',
        path: 'ai-content',
        titleKey: 'nav.erp.aiContent.group',
        icon: 'ri-robot-2-line',
        children: [
          { id: 'ai-content', path: 'ai-content', titleKey: 'nav.erp.aiContent.overview', icon: 'ri-dashboard-line' },
          { id: 'ai-content-jobs', path: 'ai-content/jobs', titleKey: 'nav.erp.aiContent.jobs', icon: 'ri-list-check-2' },
          { id: 'ai-content-calendar', path: 'ai-content/calendar', titleKey: 'nav.erp.aiContent.calendar', icon: 'ri-calendar-line' },
          { id: 'ai-content-products', path: 'ai-content/products', titleKey: 'nav.erp.aiContent.products', icon: 'ri-shopping-bag-line' },
          { id: 'ai-content-titles', path: 'ai-content/titles', titleKey: 'nav.erp.aiContent.titles', icon: 'ri-text' },
          { id: 'ai-content-pages', path: 'ai-content/pages', titleKey: 'nav.erp.aiContent.pages', icon: 'ri-file-list-3-line' },
          { id: 'ai-content-taxonomies', path: 'ai-content/taxonomies', titleKey: 'nav.erp.aiContent.taxonomies', icon: 'ri-folder-line' },
          { id: 'ai-content-attributes', path: 'ai-content/attributes', titleKey: 'nav.erp.aiContent.attributes', icon: 'ri-price-tag-3-line' },
          { id: 'ai-content-cms-pages', path: 'marketing/pages', titleKey: 'nav.erp.aiContent.cmsPages', icon: 'ri-pages-line' },
          { id: 'ai-content-settings', path: 'ai-content/settings', titleKey: 'nav.erp.aiContent.settings', icon: 'ri-settings-3-line' },
        ],
      },
    ],
    legacyRedirects: [],
  },
  {
    id: 'distribution',
    settingsKey: 'distribution',
    basePath: '/admin/marketplace',
    sidebarCategoryKey: 'nav.module.distribution',
    defaultEnabled: true,
    menuItems: [
      {
        id: 'distribution-menu',
        path: 'admin/marketplace/gitea',
        titleKey: 'nav.erp.platform.distribution',
        icon: 'ri-share-forward-line',
        children: [
          { id: 'marketplace-gitea', path: 'admin/marketplace/gitea', titleKey: 'nav.erp.distribution.marketplaceGitea', icon: 'ri-git-branch-line' },
        ],
      },
      {
        id: 'marketplace-menu',
        path: 'admin/marketplace/products',
        titleKey: 'nav.erp.platform.marketplace',
        icon: 'ri-store-2-line',
        children: [
          { id: 'marketplace-products', path: 'admin/marketplace/products', titleKey: 'nav.erp.distribution.marketplaceProducts', icon: 'ri-store-2-line' },
          { id: 'marketplace-basalam', path: 'admin/marketplace/basalam', titleKey: 'nav.erp.distribution.marketplaceBasalam', icon: 'ri-store-3-line' },
          { id: 'marketplace-categories', path: 'admin/marketplace/categories', titleKey: 'nav.erp.distribution.marketplaceCategories', icon: 'ri-folder-line' },
          { id: 'marketplace-orders', path: 'admin/marketplace/orders', titleKey: 'nav.erp.distribution.marketplaceOrders', icon: 'ri-shopping-bag-line' },
        ],
      },
      {
        id: 'licenses',
        path: 'admin/licenses',
        titleKey: 'nav.erp.platform.licenses',
        icon: 'ri-key-2-line',
      },
    ],
    legacyRedirects: [
      { from: 'marketplace/*', to: 'admin/marketplace' },
      { from: 'marketplace/products', to: 'admin/marketplace/products' },
      { from: 'marketplace/themes', to: 'admin/marketplace/themes' },
      { from: 'marketplace/categories', to: 'admin/marketplace/categories' },
      { from: 'marketplace/gitea', to: 'admin/marketplace/gitea' },
      { from: 'marketplace/basalam', to: 'admin/marketplace/basalam' },
      { from: 'marketplace/orders', to: 'admin/marketplace/orders' },
      { from: 'marketplace/modules/:id', to: 'admin/marketplace/modules/:id' },
      { from: 'licenses', to: 'admin/licenses' },
    ],
  },
  {
    id: 'admin',
    settingsKey: 'admin',
    legacySettingsKeys: ['general', 'bots'],
    basePath: '/admin',
    defaultEnabled: true,
    sidebarCategoryKey: 'nav.module.admin',
    menuItems: [
      {
        id: 'admin-menu',
        path: 'admin/settings',
        titleKey: 'nav.erp.admin.group',
        icon: 'ri-settings-3-line',
        children: [
          { id: 'users', path: 'admin/users', titleKey: 'nav.erp.admin.users', icon: 'ri-team-line', requiredPermission: 'core.users.view' },
          { id: 'logs', path: 'admin/logs', titleKey: 'nav.erp.admin.logs', icon: 'ri-file-list-2-line', requiredPermission: 'core.logs.view' },
          { id: 'visitor-statistics', path: 'admin/analytics/visitors', titleKey: 'nav.erp.admin.visitors', icon: 'ri-line-chart-line', requiredPermission: 'core.visitor_stats.view' },
          { id: 'settings', path: 'admin/settings', titleKey: 'nav.erp.admin.settings', icon: 'ri-settings-3-line', requiredPermission: 'core.settings.manage' },
          { id: 'payment-gateways', path: 'admin/integrations/payments', titleKey: 'nav.erp.admin.paymentGateways', icon: 'ri-bank-card-line', requiredPermission: 'core.settings.manage' },
          { id: 'payment-checkout', path: 'admin/integrations/payments/checkout', titleKey: 'nav.erp.admin.paymentCheckout', icon: 'ri-secure-payment-line', requiredPermission: 'core.settings.manage' },
          { id: 'hosting-infra', path: 'admin/hosting-infra', titleKey: 'nav.erp.admin.hostingInfra', icon: 'ri-server-line', requiredPermission: 'core.settings.manage' },
          { id: 'live-connect', path: 'admin/connect', titleKey: 'nav.erp.admin.connect', icon: 'ri-links-line' },
          { id: 'studio', path: 'admin/studio', titleKey: 'nav.erp.admin.studio', icon: 'ri-flow-chart' },
        ],
      },
    ],
    legacyRedirects: [
      { from: 'hosting-infra', to: 'admin/hosting-infra' },
      { from: 'bale-business', to: 'admin/integrations/bale' },
      { from: 'bots/business', to: 'admin/integrations/bale' },
      { from: 'modirpayamak', to: 'admin/integrations/modirpayamak' },
      { from: 'modirpayamak/*', to: 'admin/integrations/modirpayamak' },
      { from: 'logs', to: 'admin/logs' },
      { from: 'users', to: 'admin/users' },
      { from: 'visitor-statistics', to: 'admin/analytics/visitors' },
      { from: 'settings', to: 'admin/settings' },
      { from: 'settings/*', to: 'admin/settings' },
    ],
  },
]

export function getErpSubmodule(id: string): ErpSubModuleDef | undefined {
  return ERP_SUBMODULES.find((s) => s.id === id || s.settingsKey === id)
}

export function submoduleKeyForMenuId(menuId: string): string {
  if (menuId === 'bale-business') return 'bale_business'
  if (menuId === 'modirpayamak' || menuId.startsWith('modirpayamak-')) return 'modirpayamak'
  return ''
}

export function getErpModule(id: string): ErpModuleDef | undefined {
  return ERP_MODULES.find((m) => m.id === id)
}

export function erpCapability(menuId: string): string {
  return 'webinocrm_route_' + (menuId || 'home')
}

/** All legacy redirect pairs (flattened, longest paths should be registered first in App). */
export function getAllLegacyRedirects(): Array<{ from: string; to: string }> {
  const out: Array<{ from: string; to: string }> = []
  for (const mod of ERP_MODULES) {
    out.push(...mod.legacyRedirects)
  }
  return out
}

export function modulePath(moduleId: string, segment = ''): string {
  const mod = getErpModule(moduleId)
  if (!mod) return '/' + segment
  const base = mod.basePath.replace(/^\//, '')
  if (!segment) return '/' + base
  return '/' + base + '/' + segment.replace(/^\//, '')
}
