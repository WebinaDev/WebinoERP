<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Api\PaginatesApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Entities\IntegrationSetting;
use Modules\Integrations\Entities\ModirPayamakAccount;
use Modules\Integrations\Entities\ModirPayamakBalanceLedger;
use Modules\Integrations\Entities\ModirPayamakMessage;
use Modules\Integrations\Entities\ModirPayamakOrder;
use Modules\Integrations\Entities\ModirPayamakPackage;
use Modules\Integrations\Entities\ModirPayamakSecretary;
use Modules\Integrations\Entities\ModirPayamakTariff;
use Modules\Integrations\Services\ModirPayamakEdgeClient;
use Modules\Integrations\Services\ModirPayamakManager;

class ModirPayamakAdminController extends Controller
{
    use PaginatesApi;

    private const SECRETARY_TYPES = ['auto_reply', 'inbox_forward', 'code_reader', 'membership'];

    public function __construct(
        private ModirPayamakEdgeClient $edge,
        private ModirPayamakManager $manager
    ) {}

    public function dashboard(): JsonResponse
    {
        $configured = $this->edge->isConfigured();
        $credit = $configured ? $this->edge->myCredit() : ['data' => null];
        $stats = [
            'total_customers' => ModirPayamakAccount::query()->count(),
            'sent_today' => ModirPayamakBalanceLedger::query()
                ->where('type', 'send')
                ->whereDate('created_at', now()->toDateString())
                ->count(),
            'pending_orders' => ModirPayamakOrder::query()->where('status', 'pending')->count(),
            'reseller_credit' => is_array($credit['data'] ?? null) ? $credit['data'] : ($credit['data'] ?? null),
            'price_per_unit' => $this->manager->pricePerUnit(),
            'configured' => $configured,
        ];

        return response()->json([
            'data' => [
                'stats' => $stats,
                'configured' => $configured,
                'accounts' => $stats['total_customers'],
                'orders_pending' => $stats['pending_orders'],
                'orders_paid' => ModirPayamakOrder::query()->where('status', 'paid')->count(),
            ],
        ]);
    }

    public function proxy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'method' => 'required|string|in:GET,POST,PUT,PATCH,DELETE',
            'path' => 'required|string|max:500',
            'body' => 'nullable|array',
            'query' => 'nullable|array',
        ]);
        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }
        $result = $this->edge->request($data['method'], $data['path'], $data['body'] ?? [], $data['query'] ?? []);

        return response()->json(['data' => $result['data'], 'meta' => $result['meta']], $result['ok'] ? 200 : 422);
    }

    public function customers(Request $request): JsonResponse
    {
        try {
            $accounts = $this->customersWithLicenses();

            if ($request->boolean('paginate')) {
                $page = max(1, (int) $request->query('page', 1));
                $perPage = $this->perPage($request);
                $slice = array_slice($accounts, ($page - 1) * $perPage, $perPage);

                return response()->json([
                    'data' => $slice,
                    'meta' => [
                        'current_page' => $page,
                        'per_page' => $perPage,
                        'total' => count($accounts),
                        'last_page' => max(1, (int) ceil(count($accounts) / $perPage)),
                    ],
                ]);
            }

            return response()->json(['data' => ['accounts' => $accounts]]);
        } catch (\Illuminate\Database\QueryException|\Throwable) {
            if ($request->boolean('paginate')) {
                return response()->json([
                    'data' => [],
                    'meta' => [
                        'current_page' => 1,
                        'per_page' => $this->perPage($request),
                        'total' => 0,
                        'last_page' => 1,
                    ],
                ]);
            }

            return response()->json(['data' => ['accounts' => []]]);
        }
    }

    /**
     * Every licensed domain, including sites that do not have an SMS wallet yet.
     *
     * @return list<array<string, mixed>>
     */
    protected function customersWithLicenses(): array
    {
        $byDomain = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('modirpayamak_accounts')) {
            foreach (ModirPayamakAccount::query()->orderBy('domain')->get() as $account) {
                $public = $this->manager->formatAccountPublic($account);
                $byDomain[$public['domain']] = $public;
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('core_licenses')) {
            $grouped = [];
            foreach (\Modules\Core\Entities\CoreLicense::query()->orderByDesc('id')->get() as $license) {
                $domain = $this->manager->normalizeDomain((string) $license->domain);
                if ($domain === '') {
                    continue;
                }
                if (! isset($grouped[$domain])) {
                    $grouped[$domain] = $license;
                } elseif ($license->status === 'active') {
                    $grouped[$domain] = $license;
                }
            }
            foreach ($grouped as $domain => $license) {
                $name = trim((string) ($license->project_name ?? ''));
                if (isset($byDomain[$domain])) {
                    $byDomain[$domain]['project_name'] = $name;
                    $byDomain[$domain]['license_status'] = (string) $license->status;
                    continue;
                }
                $byDomain[$domain] = [
                    'id' => 'license:'.$domain,
                    'domain' => $domain,
                    'balance' => 0,
                    'default_from' => null,
                    'status' => 'none',
                    'expires_at' => optional($license->expires_at)?->toIso8601String(),
                    'numbers' => [],
                    'domain_numbers_ready' => \Illuminate\Support\Facades\Schema::hasTable('modirpayamak_domain_numbers'),
                    'project_name' => $name,
                    'license_status' => (string) $license->status,
                    'virtual' => true,
                ];
            }
        }
        ksort($byDomain);

        return array_values($byDomain);
    }

    public function customerBalance(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'amount' => 'required|numeric',
            'type' => 'nullable|in:adjust,refund',
            'note' => 'nullable|string|max:500',
        ]);
        $domain = $this->manager->normalizeDomain($data['domain']);
        $meta = [];
        if (! empty($data['note'])) {
            $meta['note'] = $data['note'];
        }
        $account = $this->manager->credit($domain, (float) $data['amount'], $data['type'] ?? 'adjust', null, $meta);

        return response()->json([
            'data' => [
                'account' => $this->manager->formatAccountPublic($account),
            ],
            'message' => __('messages.balance_updated'),
        ]);
    }

    public function customerLedger(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);
        $domain = $this->manager->normalizeDomain($data['domain']);
        $account = $this->manager->getOrCreateAccount($domain);

        return response()->json([
            'data' => [
                'ledger' => $this->manager->getLedger($domain, (int) ($data['page'] ?? 1), (int) ($data['limit'] ?? 50)),
                'account' => $this->manager->formatAccountPublic($account),
            ],
        ]);
    }

    public function packagesIndex(Request $request): JsonResponse
    {
        try {
            $packages = ModirPayamakPackage::query()->orderBy('sort_order')->get()
                ->map(fn (ModirPayamakPackage $p) => $this->manager->formatPackage($p))
                ->values()
                ->all();

            if ($request->boolean('paginate')) {
                return $this->paginatedResponse(ModirPayamakPackage::query()->orderBy('sort_order')->paginate($this->perPage($request)));
            }

            return response()->json(['data' => ['packages' => $packages]]);
        } catch (\Illuminate\Database\QueryException|\Throwable) {
            if ($request->boolean('paginate')) {
                return response()->json([
                    'data' => [],
                    'meta' => [
                        'current_page' => 1,
                        'per_page' => $this->perPage($request),
                        'total' => 0,
                        'last_page' => 1,
                    ],
                ]);
            }

            return response()->json(['data' => ['packages' => []]]);
        }
    }

    public function packagesStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'nullable|integer|min:1',
            'name' => 'required|string|max:150',
            'amount' => 'required|numeric|min:0',
            'sms_units' => 'nullable|integer|min:0',
            'bonus' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'status' => 'nullable|string|in:active,inactive',
            'sort_order' => 'nullable|integer|min:0',
            'sort' => 'nullable|integer|min:0',
        ]);

        $smsUnits = (int) ($data['sms_units'] ?? $data['bonus'] ?? 0);
        $sortOrder = (int) ($data['sort_order'] ?? $data['sort'] ?? 0);
        $isActive = array_key_exists('is_active', $data)
            ? (bool) $data['is_active']
            : (($data['status'] ?? 'active') === 'active');

        $payload = [
            'name' => $data['name'],
            'amount' => $data['amount'],
            'sms_units' => $smsUnits,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
        ];

        if (! empty($data['id'])) {
            $package = ModirPayamakPackage::query()->findOrFail((int) $data['id']);
            $package->update($payload);
        } else {
            $package = ModirPayamakPackage::query()->create($payload);
        }

        return response()->json([
            'data' => ['id' => $package->id, 'package' => $this->manager->formatPackage($package->fresh())],
            'message' => __('messages.package_saved'),
        ], empty($data['id']) ? 201 : 200);
    }

    public function packagesDestroy(ModirPayamakPackage $package): JsonResponse
    {
        $package->delete();

        return response()->json(['data' => ['message' => __('messages.deleted')]]);
    }

    public function tariffsIndex(): JsonResponse
    {
        try {
            return response()->json([
                'data' => [
                    'tariffs' => ModirPayamakTariff::query()->orderBy('sort')->orderBy('line_type')->orderBy('operator')->get(),
                    'tax_percent' => (float) IntegrationSetting::getString('modirpayamak', 'sms_tax_percent', '10'),
                    'surcharge_rial' => (float) IntegrationSetting::getString('modirpayamak', 'sms_surcharge_rial', '40'),
                ],
            ]);
        } catch (\Illuminate\Database\QueryException|\Throwable) {
            return response()->json([
                'data' => [
                    'tariffs' => [],
                    'tax_percent' => 10.0,
                    'surcharge_rial' => 40.0,
                ],
            ]);
        }
    }

    public function tariffsStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'nullable|integer|min:1',
            'line_type' => 'required|string|max:50',
            'operator' => 'required|string|in:mci,other',
            'rate_fa' => 'required|numeric|min:0',
            'rate_la' => 'required|numeric|min:0',
            'sort' => 'nullable|integer',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $payload = [
            'line_type' => trim($data['line_type']),
            'operator' => $data['operator'],
            'rate_fa' => (float) $data['rate_fa'],
            'rate_la' => (float) $data['rate_la'],
            'sort' => (int) ($data['sort'] ?? 0),
            'status' => $data['status'] ?? 'active',
        ];

        if (! empty($data['id'])) {
            $tariff = ModirPayamakTariff::query()->findOrFail((int) $data['id']);
            $tariff->update($payload);
        } else {
            $tariff = ModirPayamakTariff::query()->create($payload);
        }

        return response()->json(['data' => ['id' => $tariff->id], 'message' => __('messages.tariff_saved')]);
    }

    public function tariffsDestroy(int $id): JsonResponse
    {
        $tariff = ModirPayamakTariff::query()->findOrFail($id);
        $tariff->delete();

        return response()->json(['data' => ['message' => __('messages.deleted')]]);
    }

    public function secretariesIndex(Request $request): JsonResponse
    {
        $domain = $this->manager->normalizeDomain((string) $request->query('domain', ''));
        if ($domain === '') {
            return response()->json(['message' => __('messages.domain_is_required')], 422);
        }

        $rows = ModirPayamakSecretary::query()
            ->where('domain', $domain)
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => ['secretaries' => $rows]]);
    }

    public function secretariesStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'id' => 'nullable|integer|min:1',
            'type' => 'nullable|string|in:'.implode(',', self::SECRETARY_TYPES),
            'name' => 'nullable|string|max:191',
            'keywords' => 'nullable|string|max:2000',
            'reply_body' => 'nullable|string',
            'pattern_code' => 'nullable|string|max:100',
            'forward_to' => 'nullable|string|max:40',
            'enabled' => 'nullable|boolean',
        ]);

        $domain = $this->manager->normalizeDomain($data['domain']);
        $type = $data['type'] ?? 'auto_reply';
        $keywords = trim((string) ($data['keywords'] ?? '*'));
        if ($keywords === '') {
            $keywords = '*';
        }

        $payload = [
            'domain' => $domain,
            'type' => $type,
            'name' => trim((string) ($data['name'] ?? $type)) ?: $type,
            'keywords' => $keywords,
            'reply_body' => (string) ($data['reply_body'] ?? ''),
            'pattern_code' => (string) ($data['pattern_code'] ?? ''),
            'forward_to' => (string) ($data['forward_to'] ?? ''),
            'enabled' => array_key_exists('enabled', $data) ? (bool) $data['enabled'] : true,
        ];

        if (! empty($data['id'])) {
            $rule = ModirPayamakSecretary::query()
                ->where('domain', $domain)
                ->where('id', (int) $data['id'])
                ->firstOrFail();
            $rule->update($payload);
        } else {
            $rule = ModirPayamakSecretary::query()->create($payload);
        }

        return response()->json(['data' => ['ok' => true, 'rule' => $rule], 'message' => __('messages.saved')]);
    }

    public function secretariesDestroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'id' => 'required|integer|min:1',
        ]);
        $domain = $this->manager->normalizeDomain($data['domain']);
        $deleted = ModirPayamakSecretary::query()
            ->where('domain', $domain)
            ->where('id', (int) $data['id'])
            ->delete();

        if (! $deleted) {
            return response()->json(['message' => __('messages.secretary_rule_not_found')], 404);
        }

        return response()->json(['data' => ['ok' => true, 'id' => (int) $data['id']]]);
    }

    public function orders(Request $request): JsonResponse
    {
        try {
            $paginator = ModirPayamakOrder::query()->with('package')->orderByDesc('created_at')->paginate($this->perPage($request));
            $orders = collect($paginator->items())->map(function (ModirPayamakOrder $order) {
                return [
                    'id' => $order->id,
                    'domain' => $order->domain,
                    'package_id' => $order->package_id,
                    'amount' => (float) $order->amount,
                    'credit_amount' => (float) ($order->credit_amount ?? $order->package?->sms_units ?? 0),
                    'status' => $order->status,
                    'authority' => $order->authority,
                    'ref_id' => $order->ref_id,
                    'created_at' => optional($order->created_at)?->toIso8601String(),
                ];
            })->values()->all();

            return response()->json([
                'data' => [
                    'orders' => $orders,
                ],
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        } catch (\Illuminate\Database\QueryException|\Throwable) {
            return response()->json([
                'data' => [
                    'orders' => [],
                ],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $this->perPage($request),
                    'total' => 0,
                ],
            ]);
        }
    }

    public function adminSend(Request $request): JsonResponse
    {
        $rawPayload = $request->input('payload');
        if (is_string($rawPayload) && $rawPayload !== '') {
            $decoded = json_decode($rawPayload, true);
            if (is_array($decoded)) {
                $request->merge($decoded);
            }
        }

        $data = $request->validate([
            'domain' => 'nullable|string|max:255',
            'message' => 'nullable|string',
            'code' => 'nullable|string|max:100',
            'sending_type' => 'nullable|string|in:webservice,pattern',
            'recipients' => 'required|array|min:1',
            'recipients.*' => 'string|max:40',
            'from_number' => 'nullable|string',
            'params' => 'nullable|array',
            'debit_tenant' => 'nullable|boolean',
        ]);

        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }

        $sendingType = $data['sending_type'] ?? (! empty($data['code']) ? 'pattern' : 'webservice');
        $from = $data['from_number'] ?? $this->edge->defaultFrom();
        $recipients = array_values($data['recipients']);

        if ($sendingType === 'pattern') {
            $code = (string) ($data['code'] ?? '');
            if ($code === '') {
                return response()->json(['message' => __('messages.pattern_code_is_required')], 422);
            }
            $params = is_array($data['params'] ?? null) ? $data['params'] : [];
            $result = $this->edge->sendPattern($from, $code, $recipients, $params);
            $messageBody = $code;
        } else {
            $message = (string) ($data['message'] ?? '');
            if ($message === '') {
                return response()->json(['message' => __('messages.message_is_required')], 422);
            }
            $result = $this->edge->sendWebservice($from, $message, $recipients);
            $messageBody = $message;
        }

        if (! $result['ok']) {
            return response()->json(['message' => $result['message'] ?: 'Send failed'], 422);
        }

        $account = null;
        $debit = (bool) ($data['debit_tenant'] ?? false);
        $domain = $this->manager->normalizeDomain((string) ($data['domain'] ?? ''));
        $cost = count($recipients) * $this->manager->pricePerUnit();
        if ($debit) {
            if ($domain === '') {
                return response()->json(['message' => __('messages.domain_is_required')], 422);
            }
            $account = $this->manager->debit($domain, $cost, 'send');
        }

        ModirPayamakMessage::query()->create([
            'domain' => $domain !== '' ? $domain : null,
            'sending_type' => $sendingType,
            'from_number' => $from,
            'pattern_code' => $sendingType === 'pattern' ? ($data['code'] ?? null) : null,
            'message' => $messageBody,
            'recipients' => $recipients,
            'status' => 'sent',
            'cost' => $debit ? $cost : 0,
            'edge_payload' => is_array($result['data'] ?? null) ? $result['data'] : ['raw' => $result['data']],
        ]);

        return response()->json([
            'data' => [
                'ok' => true,
                'edge' => $result['data'],
                'account' => $account ? $this->manager->formatAccountPublic($account) : null,
            ],
        ]);
    }

    public function attachNumber(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'number' => 'required|string|max:50',
            'role' => 'nullable|string|in:service,personal,marketing',
            'label' => 'nullable|string|max:255',
        ]);
        $number = $this->manager->attachDomainNumber(
            $data['domain'],
            $data['number'],
            $data['role'] ?? 'service',
            (string) ($data['label'] ?? '')
        );
        $domain = $this->manager->normalizeDomain($data['domain']);

        return response()->json([
            'data' => [
                'message' => __('messages.number_attached'),
                'number' => $number,
                'attachments' => $this->manager->getNumberAttachments($data['number']),
                'account' => $this->manager->formatAccountPublic($this->manager->getOrCreateAccount($domain)),
            ],
            'message' => __('messages.number_attached'),
        ]);
    }

    public function detachNumber(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'role' => 'nullable|string|in:service,personal,marketing',
            'number' => 'nullable|string|max:50',
        ]);
        $domain = $this->manager->normalizeDomain($data['domain']);
        $this->manager->detachDomainNumber($domain, $data['role'] ?? 'service', $data['number'] ?? null);

        return response()->json([
            'data' => [
                'message' => __('messages.number_detached'),
                'account' => $this->manager->formatAccountPublic($this->manager->getOrCreateAccount($domain)),
            ],
            'message' => __('messages.number_detached'),
        ]);
    }

    public function attachPattern(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'scope' => 'required|string|in:order_customer,order_admin,site',
            'event_key' => 'required|string|max:80',
            'pattern_code' => 'required|string|max:100',
            'param_map' => 'nullable',
        ]);
        $paramMap = $data['param_map'] ?? null;
        if (is_string($paramMap) && $paramMap !== '') {
            $decoded = json_decode($paramMap, true);
            $paramMap = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($paramMap)) {
            $paramMap = null;
        }

        $result = $this->manager->attachPattern(
            $data['domain'],
            $data['scope'],
            $data['event_key'],
            $data['pattern_code'],
            $paramMap
        );

        return response()->json([
            'data' => [
                'message' => __('messages.pattern_attached_to_shop'),
                'result' => $result,
                'registry' => $this->manager->listPatternRegistry($data['domain']),
            ],
            'message' => __('messages.pattern_attached_to_shop'),
        ]);
    }

    public function detachPattern(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => 'required|string|max:255',
            'scope' => 'required|string|in:order_customer,order_admin,site',
            'event_key' => 'required|string|max:80',
        ]);
        $registry = $this->manager->detachPattern($data['domain'], $data['scope'], $data['event_key']);

        return response()->json([
            'data' => [
                'message' => __('messages.pattern_detached'),
                'registry' => $registry,
            ],
            'message' => __('messages.pattern_detached'),
        ]);
    }

    public function patternRegistry(Request $request): JsonResponse
    {
        $domain = $this->manager->normalizeDomain((string) $request->query('domain', ''));

        return response()->json([
            'data' => [
                'registry' => $this->manager->listPatternRegistry($domain),
                'events' => array_merge(ModirPayamakManager::ORDER_EVENTS, ModirPayamakManager::SITE_EVENTS),
            ],
        ]);
    }

    public function reportsOutbox(Request $request): JsonResponse
    {
        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }
        try {
            $result = $this->edge->reportOutbox(
                (int) $request->query('page', 1),
                (int) $request->query('limit', 20),
                (array) $request->query('filters', [])
            );
            $rows = $result['ok']
                ? $this->manager->withPatternText(\Modules\Integrations\Services\ModirPayamakReportRows::messages($result['data'] ?? null))
                : [];

            return response()->json([
                'data' => ['entries' => $rows, 'messages' => $rows],
                'meta' => $result['meta'] ?? [],
            ], $result['ok'] ? 200 : 422);
        } catch (\Illuminate\Database\QueryException|\Throwable) {
            return response()->json(['data' => []]);
        }
    }

    public function reportsInbox(Request $request): JsonResponse
    {
        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }
        try {
            $result = $this->edge->reportInbox(
                (int) $request->query('page', 1),
                (int) $request->query('limit', 20),
                (array) $request->query('filters', [])
            );
            $rows = \Modules\Integrations\Services\ModirPayamakReportRows::messages($result['data'] ?? null);

            return response()->json([
                'data' => ['entries' => $rows, 'messages' => $rows],
                'meta' => $result['meta'] ?? [],
            ], $result['ok'] ? 200 : 422);
        } catch (\Illuminate\Database\QueryException|\Throwable) {
            return response()->json(['data' => []]);
        }
    }

    public function reportOutboxDetail(string $id): JsonResponse
    {
        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }
        $result = $this->edge->reportOutboxById($id);
        $data = $result['data'] ?? null;
        if (is_array($data) && ! array_is_list($data)) {
            $rows = $this->manager->withPatternText([\Modules\Integrations\Services\ModirPayamakReportRows::message($data)]);
            $data = $rows[0] ?? $data;
        }

        return response()->json(['data' => $data], $result['ok'] ? 200 : 422);
    }

    public function patterns(Request $request): JsonResponse
    {
        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }
        try {
            try {
                app(\Modules\Integrations\Services\ModirPayamakPatternSync::class)->reconcileCached('');
            } catch (\Throwable) {
                // A rejected provider rename must not hide the pattern list.
            }
            $result = $this->edge->listPatterns($request->query());
            $rows = \Modules\Integrations\Services\ModirPayamakReportRows::patterns($result['data'] ?? null);

            return response()->json([
                'data' => ['data' => $rows, 'patterns' => $rows],
            ], $result['ok'] ? 200 : 422);
        } catch (\Illuminate\Database\QueryException|\Throwable) {
            return response()->json(['data' => []]);
        }
    }

    public function numbers(Request $request): JsonResponse
    {
        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }
        $result = $this->edge->listNumbers($request->query());

        return response()->json(['data' => $result['data']], $result['ok'] ? 200 : 422);
    }

    public function phonebooks(Request $request): JsonResponse
    {
        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }
        if ($request->isMethod('post')) {
            $payload = $request->validate(['name' => 'required|string|max:150', 'title' => 'nullable|string|max:150']);
            if (empty($payload['title'])) {
                $payload['title'] = $payload['name'];
            }
            $result = $this->edge->createPhonebook($payload);

            return response()->json(['data' => $result['data']], $result['ok'] ? 201 : 422);
        }
        $result = $this->edge->listPhonebooks($request->query());

        return response()->json(['data' => $result['data']], $result['ok'] ? 200 : 422);
    }

    public function phonebookContacts(Request $request, int $id): JsonResponse
    {
        if (! $this->edge->isConfigured()) {
            abort(503, __('messages.modirpayamak_is_not_configured'));
        }
        if ($request->isMethod('post')) {
            $payload = $request->validate([
                'number' => 'required|string|max:40',
                'name' => 'nullable|string|max:150',
                'phone' => 'nullable|string|max:40',
            ]);
            if (empty($payload['phone'])) {
                $payload['phone'] = $payload['number'];
            }
            $result = $this->edge->createPhonebookContact($id, $payload);

            return response()->json(['data' => $result['data']], $result['ok'] ? 201 : 422);
        }
        $result = $this->edge->listPhonebookContacts($id, $request->query());

        return response()->json(['data' => $result['data']], $result['ok'] ? 200 : 422);
    }

    public function messages(Request $request): JsonResponse
    {
        $domain = $this->manager->normalizeDomain((string) $request->query('domain', ''));
        $page = max(1, (int) $request->query('page', 1));
        $limit = min(100, max(1, (int) $request->query('limit', 20)));

        $query = ModirPayamakMessage::query()->orderByDesc('id');
        if ($domain !== '') {
            $query->where('domain', $domain);
        }
        $rows = $query->forPage($page, $limit)->get()->map(fn (ModirPayamakMessage $m) => [
            'id' => $m->id,
            'domain' => $m->domain,
            'status' => $m->status,
            'sending_type' => $m->sending_type,
            'cost' => (float) $m->cost,
            'message' => $m->message,
            'pattern_message' => $m->message,
            'from_number' => $m->from_number,
            'pattern_code' => $m->pattern_code,
            'edge_payload' => $m->edge_payload,
            'created_at' => optional($m->created_at)?->toIso8601String(),
        ])->values()->all();
        $rows = $this->manager->withPatternText($rows);
        foreach ($rows as $index => $row) {
            unset($rows[$index]['edge_payload']);
        }

        return response()->json(['data' => ['messages' => $rows]]);
    }

    /**
     * Process inbox against domain secretary rules and send replies via Edge.
     *
     * @return JsonResponse
     */
    public function secretariesProcess(Request $request): JsonResponse
    {
        $domain = $this->manager->normalizeDomain((string) ($request->input('domain') ?? $request->query('domain', '')));
        if ($domain === '') {
            return response()->json(['message' => __('messages.domain_is_required')], 422);
        }
        if (! (bool) config('integrations.modirpayamak.mock', false) && ! $this->edge->isConfigured()) {
            return response()->json([
                'message' => __('messages.modirpayamak_edge_is_not_configured_secretaries_cannot_proce'),
                'unavailable' => true,
                'processed' => 0,
                'matched' => 0,
                'replied' => 0,
                'results' => [],
            ], 503);
        }

        $rules = ModirPayamakSecretary::query()
            ->where('domain', $domain)
            ->where('enabled', true)
            ->orderBy('id')
            ->get();

        if ($rules->isEmpty()) {
            return response()->json([
                'data' => [
                    'ok' => true,
                    'processed' => 0,
                    'matched' => 0,
                    'replied' => 0,
                    'results' => [],
                    'reason' => 'no_rules',
                ],
            ]);
        }

        $inbox = $this->edge->reportInbox(1, 100);
        if (! ($inbox['ok'] ?? false)) {
            return response()->json([
                'message' => $inbox['message'] ?: 'Inbox unavailable',
                'unavailable' => true,
                'processed' => 0,
                'matched' => 0,
                'replied' => 0,
                'results' => [],
                'reason' => 'inbox_unavailable',
            ], 503);
        }

        $data = is_array($inbox['data']) ? $inbox['data'] : [];
        $messages = $data['entries'] ?? $data['messages'] ?? $data['data'] ?? [];
        if (! is_array($messages)) {
            $messages = [];
        }
        $messages = array_values(array_filter($messages, 'is_array'));

        $processed = 0;
        $matched = 0;
        $replied = 0;
        $results = [];
        $fromNumber = $this->edge->defaultFrom();

        foreach ($messages as $msg) {
            $text = (string) ($msg['message'] ?? $msg['text'] ?? $msg['body'] ?? '');
            $from = (string) ($msg['from'] ?? $msg['sender'] ?? $msg['recipient'] ?? '');
            $processed++;

            $rule = null;
            foreach ($rules as $candidate) {
                if ($this->secretaryMatches($candidate->keywords ?? '*', $text)) {
                    $rule = $candidate;
                    break;
                }
            }
            if (! $rule) {
                continue;
            }
            $matched++;

            [$to, $reply] = $this->secretaryAction($rule, $from, $text);
            $ok = false;
            $error = null;
            if ($to === '' || $reply === '') {
                $error = $to === '' ? 'no_target' : 'empty_reply';
            } else {
                if (filled($rule->pattern_code)) {
                    $send = $this->edge->sendPattern($fromNumber, (string) $rule->pattern_code, [$to], [
                        'message' => $text,
                        'phone' => $from,
                    ]);
                } else {
                    $send = $this->edge->sendWebservice($fromNumber, $reply, [$to]);
                }
                $ok = (bool) ($send['ok'] ?? false);
                $error = $ok ? null : (string) ($send['message'] ?? 'send_failed');
            }
            if ($ok) {
                $replied++;
            }
            $results[] = [
                'rule_id' => $rule->id,
                'type' => $rule->type,
                'phone' => $to,
                'ok' => $ok,
                'error' => $error,
            ];
        }

        $out = [
            'ok' => true,
            'processed' => $processed,
            'matched' => $matched,
            'replied' => $replied,
            'results' => $results,
        ];
        if ($processed === 0) {
            $out['reason'] = 'no_messages';
        } elseif ($matched === 0) {
            $out['reason'] = 'no_match';
        }

        return response()->json(['data' => $out]);
    }

    /**
     * Send order-event SMS using pattern registry for the domain.
     * Requires event_key + recipients (or phone). Never returns silent skipped=true.
     */
    public function ordersNotify(Request $request, bool $test = false): JsonResponse
    {
        $domain = $this->manager->normalizeDomain((string) ($request->input('domain') ?? $request->query('domain', '')));
        if ($domain === '') {
            return response()->json(['message' => __('messages.domain_is_required')], 422);
        }

        $eventKey = trim((string) $request->input('event_key', ''));
        if ($eventKey === '') {
            return response()->json([
                'message' => 'event_key is required',
                'ok' => false,
                'results' => [],
                'reason' => 'no_event',
            ], 422);
        }

        if (! in_array($eventKey, ModirPayamakManager::ORDER_EVENTS, true)
            && ! in_array($eventKey, ModirPayamakManager::SITE_EVENTS, true)) {
            return response()->json([
                'message' => __('messages.unknown_event_key').$eventKey,
                'ok' => false,
                'event_key' => $eventKey,
                'results' => [],
                'reason' => 'unknown_event',
            ], 422);
        }

        if (! (bool) config('integrations.modirpayamak.mock', false) && ! $this->edge->isConfigured()) {
            return response()->json([
                'message' => __('messages.modirpayamak_edge_is_not_configured_order_notify_unavailable'),
                'unavailable' => true,
                'ok' => false,
                'event_key' => $eventKey,
                'results' => [],
                'reason' => 'edge_not_configured',
            ], 503);
        }

        $order = is_array($request->input('order')) ? $request->input('order') : [];
        $params = $request->input('params');
        if (! is_array($params)) {
            $params = $order;
        }
        $params = array_merge(['event' => $eventKey, 'test' => $test ? '1' : '0'], $params);
        $from = (string) ($request->input('from_number') ?? $this->edge->defaultFrom());
        $registry = $this->manager->listPatternRegistry($domain);

        $rawRecipients = $request->input('recipients');
        $explicitScope = $request->input('scope');
        $role = strtolower(trim((string) $request->input('role', '')));
        $scopeFromRole = match ($role) {
            'admin', 'order_admin' => 'order_admin',
            'customer', 'order_customer' => 'order_customer',
            default => null,
        };
        $isLegacyList = is_array($rawRecipients) && array_is_list($rawRecipients);
        $isRoutedObject = is_array($rawRecipients) && ! $isLegacyList;

        // Legacy / manual path: explicit phone list or explicit scope (test sends from the dashboard).
        if ($isLegacyList || (! $isRoutedObject && ($test || is_string($explicitScope) && $explicitScope !== '' || $scopeFromRole !== null))) {
            $scope = is_string($explicitScope) && in_array($explicitScope, ModirPayamakManager::PATTERN_SCOPES, true)
                ? $explicitScope : ($scopeFromRole ?? 'order_customer');
            $phones = $isLegacyList ? $rawRecipients : [(string) ($request->input('phone') ?? '')];
            $phones = array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? $this->normalizeMobile((string) $v) : '', $phones)));
            if ($phones === []) {
                return response()->json(['ok' => false, 'event_key' => $eventKey, 'results' => [], 'reason' => 'no_recipients', 'message' => 'phone or recipients required'], 422);
            }
            $code = $this->patternFor($registry, $domain, $scope, $eventKey);
            if ($code === '') {
                return response()->json(['ok' => false, 'event_key' => $eventKey, 'results' => [], 'reason' => 'pattern_not_bound', 'message' => __('messages.no_pattern_bound_for_event').$eventKey], 422);
            }
            $params = $this->mappedPatternParams($domain, $scope, $eventKey, $code, $params, $test);
            $results = [];
            $allOk = true;
            foreach ($phones as $to) {
                $r = $this->sendOne($domain, $from, $code, $to, $params, $scope, ! $test);
                $allOk = $allOk && $r['ok'];
                $results[] = $r;
            }

            $failMessage = '';
            foreach ($results as $row) {
                if (empty($row['ok']) && ! empty($row['message'])) {
                    $failMessage = (string) $row['message'];
                    break;
                }
            }

            return response()->json([
                'message' => $failMessage,
                'data' => [
                    'ok' => $allOk, 'event_key' => $eventKey, 'test' => $test, 'scope' => $scope,
                    'results' => $results, 'reason' => $allOk ? null : 'send_failed',
                    'message' => $failMessage,
                ],
            ], $allOk ? 200 : 422);
        }

        // Automatic order-status path: route per the shop's per-event customer/admin toggles.
        $shop = app(\Modules\Integrations\Services\ModirPayamakSiteSmsService::class)->getShopSettings($domain);
        if (array_key_exists('enabled', $shop) && ! $shop['enabled']) {
            return response()->json(['data' => ['ok' => false, 'event_key' => $eventKey, 'results' => ['customer' => null, 'admin' => []], 'reason' => 'shop_sms_disabled']]);
        }
        [$wantCustomer, $wantAdmin] = $this->resolveRoles($shop, $eventKey, $isRoutedObject ? $rawRecipients : null);

        $customerPhone = '';
        foreach ([
            $isRoutedObject ? ($rawRecipients['customer_phone'] ?? '') : '',
            $order['customer_phone'] ?? '', $order['mobile'] ?? '', $order['billing_phone'] ?? '',
            $request->input('phone') ?? '',
        ] as $cand) {
            $n = is_scalar($cand) ? $this->normalizeMobile((string) $cand) : '';
            if ($n !== '') {
                $customerPhone = $n;
                break;
            }
        }

        $out = ['customer' => null, 'admin' => []];
        $anySent = false;
        $allOk = true;
        if ($wantCustomer) {
            if ($customerPhone === '') {
                // Never fall back to the admin number when the customer has no phone.
                $out['customer'] = ['ok' => false, 'skipped' => true, 'reason' => 'no_customer_phone'];
            } else {
                $code = $this->patternFor($registry, $domain, 'order_customer', $eventKey);
                if ($code === '') {
                    $out['customer'] = ['ok' => false, 'phone' => $customerPhone, 'reason' => 'pattern_not_bound'];
                    $allOk = false;
                } else {
                    $customerParams = $this->mappedPatternParams($domain, 'order_customer', $eventKey, $code, $params, $test);
                    $out['customer'] = $this->sendOne($domain, $from, $code, $customerPhone, $customerParams, 'customer', ! $test);
                    $anySent = true;
                    $allOk = $allOk && $out['customer']['ok'];
                }
            }
        }
        if ($wantAdmin) {
            $admins = $this->adminPhones($shop);
            $code = $admins !== [] ? $this->patternFor($registry, $domain, 'order_admin', $eventKey) : '';
            if ($admins === []) {
                $out['admin'][] = ['ok' => false, 'skipped' => true, 'reason' => 'no_admin_phones'];
            } elseif ($code === '') {
                $out['admin'][] = ['ok' => false, 'reason' => 'pattern_not_bound'];
                $allOk = false;
            } else {
                $adminParams = $this->mappedPatternParams($domain, 'order_admin', $eventKey, $code, $params, $test);
                foreach ($admins as $to) {
                    $r = $this->sendOne($domain, $from, $code, $to, $adminParams, 'admin', ! $test);
                    $out['admin'][] = $r;
                    $anySent = true;
                    $allOk = $allOk && $r['ok'];
                }
            }
        }

        $reason = null;
        if (! $wantCustomer && ! $wantAdmin) {
            $reason = 'event_off';
        } elseif (! $anySent) {
            $reason = $allOk ? 'no_recipients' : 'pattern_not_bound';
        } elseif (! $allOk) {
            $reason = 'send_failed';
        }

        return response()->json(['data' => [
            'ok' => $anySent && $allOk,
            'event_key' => $eventKey,
            'test' => $test,
            'routing' => ['customer' => $wantCustomer, 'admin' => $wantAdmin],
            'results' => $out,
            'reason' => $reason,
        ]], ($anySent && ! $allOk) ? 422 : 200);
    }

    /**
     * ERP shop settings are authoritative; the plugin's `recipients` object is used only
     * when the ERP has no row for this event (older ERP state / plugin-only cache).
     *
     * @param  array<string, mixed>  $shop
     * @param  array<string, mixed>|null  $hint
     * @return array{0: bool, 1: bool}
     */
    protected function resolveRoles(array $shop, string $eventKey, ?array $hint): array
    {
        $events = is_array($shop['events'] ?? null) ? $shop['events'] : [];
        $row = $events[$eventKey] ?? null;
        if (is_array($row) && (array_key_exists('customer', $row) || array_key_exists('admin', $row))) {
            $c = filter_var($row['customer'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $a = filter_var($row['admin'] ?? false, FILTER_VALIDATE_BOOLEAN);
        } elseif ($hint !== null) {
            $c = filter_var($hint['customer'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $a = filter_var($hint['admin'] ?? false, FILTER_VALIDATE_BOOLEAN);
        } else {
            // Backward compatible default for old plugins with no settings: customer only.
            $c = true;
            $a = false;
        }
        if (str_starts_with($eventKey, 'stock_') || in_array($eventKey, ['low_stock', 'out_of_stock'], true)) {
            $c = false;
        }

        return [$c, $a];
    }

    /** @return list<string> */
    protected function adminPhones(array $shop): array
    {
        $raw = $shop['admin_phones'] ?? ($shop['admin_phone'] ?? []);
        if (is_string($raw)) {
            $raw = preg_split('/[\s,،;]+/u', $raw) ?: [];
        }
        $out = [];
        foreach ((array) $raw as $p) {
            $n = is_scalar($p) ? $this->normalizeMobile((string) $p) : '';
            if ($n !== '' && ! in_array($n, $out, true)) {
                $out[] = $n;
            }
        }

        return $out;
    }

    /** @param  list<array<string, mixed>>  $registry */
    protected function patternFor(array $registry, string $domain, string $scope, string $eventKey): string
    {
        foreach ($registry as $r) {
            if (is_array($r) && ($r['scope'] ?? '') === $scope && ($r['event_key'] ?? '') === $eventKey) {
                $code = trim((string) ($r['ippanel_code'] ?? ''));
                if ($code !== '') {
                    return $code;
                }
            }
        }
        $tpl = app(\Modules\Integrations\Services\ModirPayamakSiteSmsService::class)->listTemplates($domain, $scope, $eventKey);
        foreach ($tpl as $t) {
            if (($t['enabled'] ?? true) && ! empty($t['pattern_code'])) {
                return (string) $t['pattern_code'];
            }
        }

        return '';
    }

    /**
     * IPPanel accepts only the pattern's own variables, not the raw order snapshot.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, string>
     */
    protected function mappedPatternParams(string $domain, string $scope, string $eventKey, string $code, array $context, bool $test): array
    {
        $map = $this->paramMapFor($domain, $scope, $eventKey);
        $vars = \Modules\Integrations\Services\ModirPayamakShortcodes::expand($context);
        $names = array_keys($map);
        if ($names === [] && $code !== '') {
            $detail = $this->edge->getPattern($code);
            $row = \Modules\Integrations\Services\ModirPayamakReportRows::pattern($detail['data'] ?? null);
            foreach ((array) ($row['variable'] ?? []) as $var) {
                if (is_array($var) && ! empty($var['name'])) {
                    $names[] = (string) $var['name'];
                }
            }
        }
        if ($names === []) {
            return [];
        }
        $out = [];
        foreach ($names as $name) {
            $rendered = \Modules\Integrations\Services\ModirPayamakShortcodes::resolveExpression(
                $name,
                isset($map[$name]) ? (string) $map[$name] : ''
            );
            foreach ($vars as $key => $value) {
                $rendered = str_replace('{'.$key.'}', $value, $rendered);
            }
            if ($test) {
                $rendered = preg_replace('/\{[A-Za-z0-9_]+\}/', 'تست', $rendered) ?? $rendered;
                if (trim($rendered) === '') {
                    $rendered = 'تست';
                }
            }
            $out[$name] = $rendered;
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    protected function paramMapFor(string $domain, string $scope, string $eventKey): array
    {
        foreach ($this->manager->listPatternRegistry($domain) as $row) {
            if (! is_array($row) || ($row['scope'] ?? '') !== $scope || ($row['event_key'] ?? '') !== $eventKey) {
                continue;
            }
            if (is_array($row['param_map'] ?? null) && $row['param_map'] !== []) {
                return $this->stringMap($row['param_map']);
            }
        }
        $templates = app(\Modules\Integrations\Services\ModirPayamakSiteSmsService::class)->listTemplates($domain, $scope, $eventKey);
        foreach ($templates as $template) {
            if (is_array($template['param_map'] ?? null) && $template['param_map'] !== []) {
                return $this->stringMap($template['param_map']);
            }
        }

        return [];
    }

    /**
     * @param  array<mixed>  $map
     * @return array<string, string>
     */
    protected function stringMap(array $map): array
    {
        $out = [];
        foreach ($map as $key => $value) {
            if (! is_scalar($value)) {
                continue;
            }
            $name = trim((string) $key);
            if ($name !== '') {
                $out[$name] = (string) $value;
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    protected function sendOne(string $domain, string $from, string $code, string $to, array $params, string $role = '', bool $charge = true): array
    {
        // Mock mode simulates the edge locally (MODIRPAYAMAK_MOCK=true, forced in
        // phpunit): no real SMS leaves the box, so no balance gate and no debit.
        $charge = $charge && ! (bool) config('integrations.modirpayamak.mock', false);
        $price = $this->manager->pricePerUnit();
        if ($charge) {
            $account = $this->manager->getOrCreateAccount($domain);
            if ((float) $account->balance < $price) {
                return [
                    'phone' => $to,
                    'ok' => false,
                    'pattern_code' => $code,
                    'message' => 'insufficient_balance',
                    'reason' => 'insufficient_balance',
                ];
            }
        }
        $send = $this->edge->sendPattern($from, $code, [$to], $params);
        $ok = (bool) ($send['ok'] ?? false);
        if ($ok && $charge) {
            try {
                $this->manager->debit($domain, $price, 'send', null, [
                    'phone' => $to,
                    'pattern' => $code,
                    'role' => $role,
                ]);
            } catch (\Throwable) {
                // The provider already accepted the message.
            }
        }
        if ($ok) {
            $this->manager->recordMessage(
                $domain,
                'pattern',
                (string) ($params['message'] ?? $code),
                [$to],
                $from,
                'sent',
                $charge ? $price : 0,
                $code,
                [
                    'event_key' => $params['event'] ?? null,
                    'role' => $role,
                    'edge' => $send['data'] ?? null,
                ],
            );
        }

        return [
            'phone' => $to, 'ok' => $ok, 'pattern_code' => $code,
            'message' => $ok ? null : (string) ($send['message'] ?? 'send_failed'),
            'reason' => $ok ? null : 'send_failed',
            'edge' => $send['data'] ?? null,
        ];
    }

    protected function normalizeMobile(string $phone): string
    {
        $phone = strtr($phone, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
        $d = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($d, '0098')) {
            $d = substr($d, 4);
        } elseif (str_starts_with($d, '98') && strlen($d) === 12) {
            $d = substr($d, 2);
        }
        if (strlen($d) === 10 && str_starts_with($d, '9')) {
            $d = '0'.$d;
        }

        return preg_match('/^09\d{9}$/', $d) ? $d : '';
    }

    protected function secretaryMatches(string $keywords, string $text): bool
    {
        $parts = preg_split('/[,\n،]+/u', $keywords) ?: [];
        foreach ($parts as $keyword) {
            $keyword = trim($keyword);
            if ($keyword === '*') {
                return true;
            }
            if ($keyword !== '' && mb_stripos($text, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function secretaryAction(ModirPayamakSecretary $rule, string $from, string $text): array
    {
        $vars = ['{message}' => $text, '{phone}' => $from, '{from}' => $from];
        if ($rule->type === 'inbox_forward') {
            $to = trim((string) $rule->forward_to);
            $body = trim((string) $rule->reply_body);

            return [$to, $body !== '' ? strtr($body, $vars) : $from.': '.$text];
        }

        return [$from, strtr(trim((string) $rule->reply_body), $vars)];
    }


}
