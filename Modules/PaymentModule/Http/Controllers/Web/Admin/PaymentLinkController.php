<?php

namespace Modules\PaymentModule\Http\Controllers\Web\Admin;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Services\PaymentLinkRazorpayService;
use Modules\PaymentModule\Services\PaymentLinkService;
use Modules\PaymentModule\Services\PaymentLinkSettlementService;
use Modules\PaymentModule\Services\PaymentLinkWhatsAppService;
use Modules\PaymentModule\Services\RazorpayPayoutService;
use Modules\PaymentModule\Services\RazorpayReceivedPaymentService;
use Modules\PaymentModule\Services\RazorpayRefundListService;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

class PaymentLinkController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PaymentLinkService $paymentLinks,
        private readonly PaymentLinkRazorpayService $razorpayLinks,
        private readonly PaymentLinkSettlementService $settlement,
        private readonly PaymentLinkWhatsAppService $whatsapp,
        private readonly RazorpayReceivedPaymentService $receivedPayments,
        private readonly RazorpayRefundListService $refundList,
        private readonly RazorpayPayoutService $payouts
    ) {}

    public function index(Request $request): Renderable
    {
        $this->authorize('payment_link_manage');

        $tab = in_array($request->get('tab'), ['status', 'refunds', 'payouts'], true) ? (string) $request->get('tab') : 'generate';
        $razorpayBalance = $tab === 'status' ? $this->receivedPayments->currentBalance() : null;
        $canIssueRefund = false;

        if ($tab === 'payouts') {
            $request->validate([
                'search' => 'nullable|string|max:191',
                'payout_status' => 'nullable|string|in:all,pending,issued,processing,processed,failed,cancelled,reversed,queued',
            ]);

            $result = $this->payouts->list([
                'search' => trim((string) $request->get('search', '')),
                'status' => trim((string) $request->get('payout_status', 'all')) ?: 'all',
            ]);
            $customerId = trim((string) $request->query('customer_id', old('customer_id', '')));
            $bookingId = trim((string) $request->query('booking_id', old('booking_id', '')));

            return view('paymentmodule::admin.payment-links.index', [
                'tab' => 'payouts',
                'razorpayBalance' => null,
                'canIssueRefund' => false,
                'links' => collect(),
                'status' => 'all',
                'purpose' => 'all',
                'search' => trim((string) $request->get('search', '')),
                'payoutStatus' => trim((string) $request->get('payout_status', 'all')) ?: 'all',
                'razorpayPayouts' => $result['payouts'],
                'razorpayPayoutSummary' => $result['summary'],
                'payoutCapability' => $this->payouts->capability(),
                'payoutSettings' => $this->payouts->settings(),
                'payoutPrefill' => [
                    'customer_id' => $customerId,
                    'booking_id' => $bookingId,
                    'customer' => $this->payouts->customerPrefill($customerId),
                ],
                'openPayoutModal' => $request->filled('customer_id') || $request->filled('booking_id') || old('kind') !== null,
                'prefill' => [
                    'purpose' => PaymentLink::PURPOSE_BOOKING,
                    'booking_id' => '',
                    'lead_id' => '',
                    'provider_id' => '',
                    'payer_id' => '',
                ],
                'confirmationAmount' => $this->settlement->confirmationAmount(),
                'whatsappTemplateStatuses' => [],
                'openGenerateModal' => false,
                'summary' => [
                    'total' => 0,
                    'pending' => 0,
                    'paid' => 0,
                    'expired' => 0,
                    'paid_amount' => 0,
                ],
            ]);
        }

        if ($tab === 'refunds') {
            $request->validate([
                'search' => 'nullable|string|max:191',
                'refund_status' => 'nullable|string|in:all,pending,processed,failed',
                'period' => 'nullable|string|in:all,this_month,last_month,last_90,custom',
                'date_from' => 'nullable|date_format:Y-m-d',
                'date_to' => 'nullable|date_format:Y-m-d',
            ]);

            $result = $this->refundList->list([
                'search' => trim((string) $request->get('search', '')),
                'status' => trim((string) $request->get('refund_status', 'all')),
                'period' => trim((string) $request->get('period', 'all')),
                'date_from' => trim((string) $request->get('date_from', '')),
                'date_to' => trim((string) $request->get('date_to', '')),
                'page' => (int) $request->get('page', 1),
            ]);

            return view('paymentmodule::admin.payment-links.index', [
                'tab' => 'refunds',
                'razorpayBalance' => null,
                'canIssueRefund' => $canIssueRefund,
                'links' => collect(),
                'status' => 'all',
                'purpose' => 'all',
                'search' => trim((string) $request->get('search', '')),
                'refundStatus' => trim((string) $request->get('refund_status', 'all')) ?: 'all',
                'period' => $result['range']['period'] ?? 'all',
                'dateFrom' => $result['range']['date_from'] ?? '',
                'dateTo' => $result['range']['date_to'] ?? '',
                'razorpayRefunds' => $result['refunds'],
                'razorpayRefundSummary' => $result['summary'],
                'razorpayFetchError' => $result['fetch_error'],
                'razorpayFetchedFrom' => $result['fetched_from'],
                'razorpayRange' => $result['range'],
                'prefill' => [
                    'purpose' => PaymentLink::PURPOSE_BOOKING,
                    'booking_id' => '',
                    'lead_id' => '',
                    'provider_id' => '',
                    'payer_id' => '',
                ],
                'confirmationAmount' => $this->settlement->confirmationAmount(),
                'whatsappTemplateStatuses' => [],
                'openGenerateModal' => false,
                'summary' => [
                    'total' => 0,
                    'pending' => 0,
                    'paid' => 0,
                    'expired' => 0,
                    'paid_amount' => 0,
                ],
            ]);
        }

        if ($tab === 'status') {
            $request->validate([
                'search' => 'nullable|string|max:191',
                'pay_status' => 'nullable|string|in:received,all,failed,refunded,authorized',
                'source' => 'nullable|string|in:all,payment_link,app',
                'method' => 'nullable|string|in:all,upi,card,netbanking,wallet',
                'period' => 'nullable|string|in:all,this_month,last_month,last_90,custom',
                'date_from' => 'nullable|date_format:Y-m-d',
                'date_to' => 'nullable|date_format:Y-m-d',
            ]);

            $result = $this->receivedPayments->list([
                'search' => trim((string) $request->get('search', '')),
                'status' => trim((string) $request->get('pay_status', 'received')),
                'source' => trim((string) $request->get('source', 'all')),
                'method' => trim((string) $request->get('method', 'all')),
                'period' => trim((string) $request->get('period', 'all')),
                'date_from' => trim((string) $request->get('date_from', '')),
                'date_to' => trim((string) $request->get('date_to', '')),
                'page' => (int) $request->get('page', 1),
            ]);

            if (! $canIssueRefund) {
                $result['payments']->setCollection(
                    $result['payments']->getCollection()->map(function (array $row) {
                        $row['can_refund'] = false;

                        return $row;
                    })
                );
            }

            return view('paymentmodule::admin.payment-links.index', [
                'tab' => 'status',
                'razorpayBalance' => $razorpayBalance,
                'canIssueRefund' => $canIssueRefund,
                'links' => collect(),
                'status' => 'all',
                'purpose' => 'all',
                'search' => trim((string) $request->get('search', '')),
                'payStatus' => trim((string) $request->get('pay_status', 'received')) ?: 'received',
                'source' => trim((string) $request->get('source', 'all')) ?: 'all',
                'method' => trim((string) $request->get('method', 'all')) ?: 'all',
                'period' => $result['range']['period'] ?? 'all',
                'dateFrom' => $result['range']['date_from'] ?? '',
                'dateTo' => $result['range']['date_to'] ?? '',
                'razorpayPayments' => $result['payments'],
                'razorpaySummary' => $result['summary'],
                'razorpayFetchError' => $result['fetch_error'],
                'razorpayFetchedFrom' => $result['fetched_from'],
                'razorpayRange' => $result['range'],
                'prefill' => [
                    'purpose' => PaymentLink::PURPOSE_BOOKING,
                    'booking_id' => '',
                    'lead_id' => '',
                    'provider_id' => '',
                    'payer_id' => '',
                ],
                'confirmationAmount' => $this->settlement->confirmationAmount(),
                'whatsappTemplateStatuses' => [],
                'openGenerateModal' => false,
                'summary' => [
                    'total' => 0,
                    'pending' => 0,
                    'paid' => 0,
                    'expired' => 0,
                    'paid_amount' => 0,
                ],
            ]);
        }

        $request->validate([
            'status' => 'nullable|string|in:all,pending,paid,expired,cancelled,refunded',
            'purpose' => 'nullable|string|in:all,booking,lead_confirmation,provider_collect',
            'search' => 'nullable|string|max:191',
        ]);

        $this->expirePendingLinks();

        $status = trim((string) $request->get('status', 'all'));
        $purpose = trim((string) $request->get('purpose', 'all'));
        $search = trim((string) $request->get('search', ''));

        $allowedPurposes = [
            PaymentLink::PURPOSE_BOOKING,
            PaymentLink::PURPOSE_LEAD,
            PaymentLink::PURPOSE_PROVIDER,
        ];

        $query = PaymentLink::query()->with('creator')->whereIn('purpose', $allowedPurposes)->latest();

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($purpose !== '' && $purpose !== 'all') {
            $query->where('purpose', $purpose);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $like = '%'.$search.'%';
                $builder->where('payer_name', 'like', $like)
                    ->orWhere('payer_phone', 'like', $like)
                    ->orWhere('payer_email', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhere('razorpay_payment_id', 'like', $like)
                    ->orWhere('razorpay_order_id', 'like', $like)
                    ->orWhere('share_token', 'like', $like)
                    ->orWhere('context_id', 'like', $like);
                if (\Illuminate\Support\Facades\Schema::hasColumn('payment_links', 'razorpay_payment_link_id')) {
                    $builder->orWhere('razorpay_payment_link_id', 'like', $like);
                }
            });
        }

        $links = $query->paginate(25)->appends($request->except(['link', 'page']));
        $this->ensureHostedLinks($links->getCollection());
        $this->hydrateContextLabels($links->getCollection());
        $this->hydrateRefundStatuses($links->getCollection());
        $links->setCollection(
            $links->getCollection()->map(function (PaymentLink $link) use ($canIssueRefund) {
                $link->detail = $this->paymentLinkDetail($link, $canIssueRefund);

                return $link;
            })
        );

        $openLinkDetail = $this->openPaymentLinkDetail((string) $request->query('link', ''), $canIssueRefund);

        $prefillPurpose = (string) $request->query('generate', $request->query('purpose_prefill', PaymentLink::PURPOSE_BOOKING));
        if (! in_array($prefillPurpose, $allowedPurposes, true)) {
            $prefillPurpose = PaymentLink::PURPOSE_BOOKING;
        }

        return view('paymentmodule::admin.payment-links.index', [
            'tab' => 'generate',
            'razorpayBalance' => $razorpayBalance,
            'canIssueRefund' => $canIssueRefund,
            'links' => $links,
            'status' => $status === '' ? 'all' : $status,
            'purpose' => $purpose === '' ? 'all' : $purpose,
            'search' => $search,
            'prefill' => [
                'purpose' => $prefillPurpose,
                'booking_id' => (string) $request->query('booking_id', ''),
                'lead_id' => (string) $request->query('lead_id', ''),
                'provider_id' => (string) $request->query('provider_id', ''),
                'payer_id' => (string) $request->query('payer_id', ''),
            ],
            'confirmationAmount' => $this->settlement->confirmationAmount(),
            'whatsappTemplateStatuses' => $this->whatsapp->templateStatuses(),
            'openLinkDetail' => $openLinkDetail,
            'openGenerateModal' => ! $openLinkDetail && (
                $request->filled('generate')
                || $request->filled('booking_id')
                || $request->filled('lead_id')
                || $request->filled('provider_id')
                || old('purpose') !== null
            ),
            'summary' => [
                'total' => PaymentLink::query()->whereIn('purpose', $allowedPurposes)->count(),
                'pending' => PaymentLink::query()->whereIn('purpose', $allowedPurposes)->where('status', PaymentLink::STATUS_PENDING)->count(),
                'paid' => PaymentLink::query()->whereIn('purpose', $allowedPurposes)->where('status', PaymentLink::STATUS_PAID)->count(),
                'expired' => PaymentLink::query()->whereIn('purpose', $allowedPurposes)->where('status', PaymentLink::STATUS_EXPIRED)->count(),
                'cancelled' => PaymentLink::query()->whereIn('purpose', $allowedPurposes)->where('status', PaymentLink::STATUS_CANCELLED)->count(),
                'paid_amount' => (float) PaymentLink::query()->whereIn('purpose', $allowedPurposes)->where('status', PaymentLink::STATUS_PAID)->sum('amount'),
                'pending_amount' => (float) PaymentLink::query()->whereIn('purpose', $allowedPurposes)->where('status', PaymentLink::STATUS_PENDING)->sum('amount'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('payment_link_manage');

        $validated = $request->validate([
            'purpose' => 'required|in:booking,lead_confirmation,provider_collect',
            'payer_id' => 'nullable|uuid|required_if:purpose,provider_collect',
            'booking_id' => 'nullable|uuid|required_if:purpose,booking',
            'lead_id' => 'nullable|integer|required_if:purpose,lead_confirmation',
            'amount' => 'required|numeric|min:1|max:500000',
            'note' => 'nullable|string|max:500',
            'return_lead_id' => 'nullable|integer',
            'return_booking_id' => 'nullable|uuid',
            'in_modal' => 'nullable|boolean',
        ]);

        $link = $this->paymentLinks->create($validated, (string) auth()->id());
        $this->cancelOtherPendingBookingLinks($validated, $link);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => translate('Payment_link_generated'),
                'share_url' => $link->shareUrl(),
                'amount' => round((float) $link->amount, 2),
                'status' => $link->status,
                'id' => $link->id,
            ]);
        }

        $returnLeadId = (int) ($validated['return_lead_id'] ?? 0);
        if ($returnLeadId > 0
            && ($validated['purpose'] ?? '') === PaymentLink::PURPOSE_LEAD
            && (int) ($validated['lead_id'] ?? 0) === $returnLeadId
        ) {
            $leadUrl = route('admin.lead.show', $returnLeadId);
            if ($request->boolean('in_modal')) {
                $leadUrl .= '?in_modal=1';
            }

            return redirect()
                ->to($leadUrl)
                ->with('success', translate('Payment_link_generated'))
                ->with('payment_link_share_url', $link->shareUrl());
        }

        $returnBookingUrl = $this->bookingReturnUrl($request, $validated);
        if ($returnBookingUrl !== null) {
            return redirect()
                ->to($returnBookingUrl)
                ->with('success', translate('Payment_link_generated'))
                ->with('payment_link_share_url', $link->shareUrl());
        }

        return redirect()
            ->route('admin.payments.index', ['tab' => 'generate', 'link' => $link->id])
            ->with('success', translate('Payment_link_generated'));
    }

    public function show(string $id): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        PaymentLink::query()->findOrFail($id);

        return redirect()->route('admin.payments.index', [
            'tab' => 'generate',
            'link' => $id,
        ]);
    }

    public function cancel(string $id): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        $link = PaymentLink::query()->findOrFail($id);
        try {
            $this->paymentLinks->cancel($link, (string) auth()->id());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()
            ->route('admin.payments.index', ['tab' => 'generate'])
            ->with('success', translate('Payment_link_cancelled'));
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        $link = PaymentLink::query()->findOrFail($id);
        try {
            $this->paymentLinks->cancel($link, (string) auth()->id());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $returnLeadId = (int) $request->input('return_lead_id', 0);
        if ($returnLeadId > 0) {
            $leadUrl = route('admin.lead.show', $returnLeadId);
            if ($request->boolean('in_modal')) {
                $leadUrl .= '?in_modal=1';
            }

            return redirect()
                ->to($leadUrl)
                ->with('success', translate('Payment_link_deleted'));
        }

        $returnBookingUrl = $this->bookingReturnUrl($request);
        if ($returnBookingUrl !== null) {
            return redirect()
                ->to($returnBookingUrl)
                ->with('success', translate('Payment_link_deleted'));
        }

        return redirect()
            ->route('admin.payments.index', ['tab' => 'generate'])
            ->with('success', translate('Payment_link_cancelled'));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function bookingReturnUrl(Request $request, array $validated = []): ?string
    {
        $returnBookingId = trim((string) ($validated['return_booking_id'] ?? $request->input('return_booking_id', '')));
        if ($returnBookingId === '') {
            return null;
        }

        $bookingId = trim((string) ($validated['booking_id'] ?? $request->input('booking_id', $returnBookingId)));
        if ($bookingId !== '' && $bookingId !== $returnBookingId) {
            return null;
        }

        $url = route('admin.booking.details', $returnBookingId);
        if ($request->boolean('in_modal')) {
            $url .= '?in_modal=1';
        }

        return $url;
    }

    /**
     * Booking remaining-payment links are generated by staff for the latest due.
     * A new link replaces any earlier pending booking link.
     *
     * @param  array<string, mixed>  $validated
     */
    private function cancelOtherPendingBookingLinks(array $validated, PaymentLink $link): void
    {
        $returnBookingId = trim((string) ($validated['return_booking_id'] ?? ''));
        $bookingId = trim((string) ($validated['booking_id'] ?? ''));
        if ($returnBookingId === ''
            || ($validated['purpose'] ?? '') !== PaymentLink::PURPOSE_BOOKING
            || $bookingId === ''
            || $bookingId !== $returnBookingId
        ) {
            return;
        }

        $previous = PaymentLink::query()
            ->where('purpose', PaymentLink::PURPOSE_BOOKING)
            ->where('context_type', 'booking')
            ->where('context_id', $bookingId)
            ->where('status', PaymentLink::STATUS_PENDING)
            ->where('id', '!=', $link->id)
            ->get();

        foreach ($previous as $oldLink) {
            try {
                $this->paymentLinks->cancel($oldLink, (string) auth()->id());
            } catch (\Throwable $e) {
                // Keep the newly generated link even if an older pending link cannot be cancelled.
            }
        }
    }

    public function refund(Request $request): RedirectResponse
    {
        $this->authorize('payment_link_manage');

        return redirect()
            ->route('admin.payments.index', ['tab' => 'status'])
            ->with('error', translate('Razorpay_refund_from_booking_only'));
    }

    public function sendWhatsApp(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $this->authorize('payment_link_manage');

        $validated = $request->validate([
            'phone' => 'nullable|string|max:32',
        ]);

        $link = PaymentLink::query()->findOrFail($id);
        $link = $this->razorpayLinks->ensureHostedLink($this->paymentLinks->refreshStatus($link));
        $this->hydrateContextLabels(collect([$link]));
        $this->whatsapp->send($link, $validated['phone'] ?? null);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => translate('Payment_link_whatsapp_sent'),
            ]);
        }

        return redirect()
            ->route('admin.payments.index', ['tab' => 'generate'])
            ->with('success', translate('Payment_link_whatsapp_sent'));
    }

    public function searchCustomers(Request $request): JsonResponse
    {
        $this->authorize('payment_link_manage');

        return response()->json($this->customerResults($request));
    }

    public function searchProviders(Request $request): JsonResponse
    {
        $this->authorize('payment_link_manage');

        return response()->json($this->providerResults($request));
    }

    public function searchBookings(Request $request): JsonResponse
    {
        $this->authorize('payment_link_manage');

        $q = trim((string) $request->query('q', $request->query('term', '')));
        $selected = trim((string) $request->query('selected', ''));

        $query = Booking::query()->with(['customer', 'booking_partial_payments']);
        if ($selected !== '') {
            $booking = $query->where('id', $selected)->first();

            return response()->json(['results' => $booking ? [$this->bookingOption($booking)] : []]);
        }

        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(function ($builder) use ($like) {
                $builder->where('readable_id', 'like', $like)
                    ->orWhere('id', 'like', $like)
                    ->orWhereHas('customer', function ($customer) use ($like) {
                        $customer->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
            });
        }

        $results = $query->latest()->limit(40)->get()
            ->filter(fn (Booking $booking) => $this->settlement->bookingCanReceivePayment($booking) && $this->settlement->bookingRemainingDue($booking) >= 1)
            ->take(20)
            ->map(fn (Booking $booking) => $this->bookingOption($booking))
            ->values()
            ->all();

        return response()->json(['results' => $results]);
    }

    public function searchLeads(Request $request): JsonResponse
    {
        $this->authorize('payment_link_manage');

        $q = trim((string) $request->query('q', $request->query('term', '')));
        $selected = trim((string) $request->query('selected', ''));

        $query = Lead::query()->where('lead_type', Lead::TYPE_CUSTOMER);
        if ($selected !== '') {
            $lead = $query->where('id', $selected)->first();

            return response()->json(['results' => $lead ? [$this->leadOption($lead)] : []]);
        }

        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(function ($builder) use ($like, $q) {
                $builder->where('name', 'like', $like)->orWhere('phone_number', 'like', $like);
                if (ctype_digit($q)) {
                    $builder->orWhere('id', $q);
                }
            });
        }

        $results = $query->latest('id')->limit(20)->get()->map(fn (Lead $lead) => $this->leadOption($lead))->values()->all();

        return response()->json(['results' => $results]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $this->authorize('payment_link_manage');

        $purpose = (string) $request->query('purpose', '');
        if ($purpose === PaymentLink::PURPOSE_BOOKING) {
            $booking = Booking::query()->with('booking_partial_payments')->find($request->query('id'));
            if (! $booking) {
                return response()->json(['ok' => false], 404);
            }

            return response()->json([
                'ok' => true,
                'amount' => $this->settlement->bookingRemainingDue($booking),
                'hint' => translate('Due_amount').': '.with_currency_symbol($this->settlement->bookingRemainingDue($booking)),
            ]);
        }

        if ($purpose === PaymentLink::PURPOSE_LEAD) {
            return response()->json([
                'ok' => true,
                'amount' => $this->settlement->confirmationAmount(),
                'hint' => translate('Booking_confirmation_amount').': '.with_currency_symbol($this->settlement->confirmationAmount()),
            ]);
        }

        if ($purpose === PaymentLink::PURPOSE_PROVIDER) {
            $payable = $this->settlement->providerPayable((string) $request->query('id'));

            return response()->json([
                'ok' => true,
                'amount' => $payable >= 1 ? $payable : null,
                'hint' => translate('Provider_ledger_payable_current').': '.with_currency_symbol($payable),
            ]);
        }

        return response()->json(['ok' => true, 'amount' => null, 'hint' => '']);
    }

    /**
     * @return array{results: list<array{id: string, text: string}>}
     */
    private function customerResults(Request $request): array
    {
        $q = trim((string) $request->query('q', $request->query('term', '')));
        $selected = $request->query('selected');

        if ($selected) {
            $customer = User::query()->inCustomerDirectory()->where('id', $selected)->first();

            return ['results' => $customer ? [$this->customerOption($customer)] : []];
        }

        $query = User::query()->inCustomerDirectory()->select('id', 'first_name', 'last_name', 'phone', 'email');
        if ($q !== '') {
            $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($terms as $term) {
                $like = '%'.$term.'%';
                $query->where(function ($builder) use ($like) {
                    $builder->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            }
        }

        return [
            'results' => $query->orderBy('first_name')->limit(30)->get()->map(fn (User $customer) => $this->customerOption($customer))->values()->all(),
        ];
    }

    /**
     * @return array{results: list<array{id: string, text: string}>}
     */
    private function providerResults(Request $request): array
    {
        $q = trim((string) $request->query('q', $request->query('term', '')));
        $selected = $request->query('selected');

        if ($selected) {
            $provider = Provider::query()->where('id', $selected)->first();

            return ['results' => $provider ? [$this->providerOption($provider)] : []];
        }

        $query = Provider::query();
        if ($q !== '') {
            $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($terms as $term) {
                $like = '%'.$term.'%';
                $query->where(function ($builder) use ($like) {
                    $builder->where('company_name', 'like', $like)
                        ->orWhere('contact_person_name', 'like', $like)
                        ->orWhere('contact_person_phone', 'like', $like)
                        ->orWhere('company_phone', 'like', $like);
                });
            }
        }

        return [
            'results' => $query->orderBy('company_name')->limit(30)->get()->map(fn (Provider $provider) => $this->providerOption($provider))->values()->all(),
        ];
    }

    /**
     * @return array{id: string, text: string}
     */
    private function customerOption(User $customer): array
    {
        $name = trim(($customer->first_name ?? '').' '.($customer->last_name ?? '')) ?: translate('Customer');

        return [
            'id' => (string) $customer->id,
            'text' => $name.' - '.($customer->phone ?? ''),
        ];
    }

    /**
     * @return array{id: string, text: string}
     */
    private function providerOption(Provider $provider): array
    {
        $name = trim((string) ($provider->company_name ?? '')) ?: trim((string) ($provider->contact_person_name ?? '')) ?: translate('Provider');
        $phone = trim((string) ($provider->contact_person_phone ?? $provider->company_phone ?? ''));

        return [
            'id' => (string) $provider->id,
            'text' => $phone !== '' ? $name.' - '.$phone : $name,
        ];
    }

    /**
     * @return array{id: string, text: string, amount: float}
     */
    private function bookingOption(Booking $booking): array
    {
        $customer = trim(($booking->customer->first_name ?? '').' '.($booking->customer->last_name ?? ''));
        $due = $this->settlement->bookingRemainingDue($booking);

        return [
            'id' => (string) $booking->id,
            'text' => ($booking->readable_id ?: $booking->id).' · '.($customer !== '' ? $customer : translate('Customer')).' · '.with_currency_symbol($due),
            'amount' => $due,
        ];
    }

    /**
     * @return array{id: string, text: string}
     */
    private function leadOption(Lead $lead): array
    {
        return [
            'id' => (string) $lead->id,
            'text' => '#'.$lead->id.' · '.($lead->name ?: translate('Customer')).' · '.($lead->phone_number ?? ''),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PaymentLink>  $links
     */
    private function ensureHostedLinks($links): void
    {
        foreach ($links as $index => $link) {
            if ($link instanceof PaymentLink && $link->isPending()) {
                $links[$index] = $this->razorpayLinks->ensureHostedLink($link);
            }
        }
    }

    private function expirePendingLinks(): void
    {
        PaymentLink::query()
            ->where('status', PaymentLink::STATUS_PENDING)
            ->where('expires_at', '<', now())
            ->update(['status' => PaymentLink::STATUS_EXPIRED]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PaymentLink>  $links
     */
    private function hydrateContextLabels($links): void
    {
        $bookingIds = $links->filter(fn (PaymentLink $link) => $link->purpose === PaymentLink::PURPOSE_BOOKING || $link->applied_booking_id)
            ->flatMap(fn (PaymentLink $link) => array_filter([(string) $link->context_id, (string) $link->applied_booking_id]))
            ->unique()
            ->values();
        $leadIds = $links->filter(fn (PaymentLink $link) => $link->purpose === PaymentLink::PURPOSE_LEAD)->pluck('context_id')->filter()->unique();

        $bookings = $bookingIds->isEmpty() ? collect() : Booking::query()->whereIn('id', $bookingIds)->get(['id', 'readable_id'])->keyBy('id');
        $leads = $leadIds->isEmpty() ? collect() : Lead::query()->whereIn('id', $leadIds)->get(['id', 'name'])->keyBy('id');

        foreach ($links as $link) {
            $link->context_label = null;
            $link->context_url = null;
            if ($link->purpose === PaymentLink::PURPOSE_BOOKING && $link->context_id && $bookings->has($link->context_id)) {
                $booking = $bookings->get($link->context_id);
                $link->context_label = $booking->readable_id ?: $booking->id;
                $link->context_url = route('admin.booking.details', [$booking->id]);
            } elseif ($link->purpose === PaymentLink::PURPOSE_LEAD && $link->context_id && $leads->has((int) $link->context_id)) {
                $lead = $leads->get((int) $link->context_id);
                $link->context_label = '#'.$lead->id.' '.($lead->name ?: '');
                $link->context_url = route('admin.lead.show', $lead->id);
            } elseif ($link->purpose === PaymentLink::PURPOSE_PROVIDER && $link->payer_id) {
                $link->context_label = $link->payer_name;
                $link->context_url = route('admin.provider.details', [$link->payer_id, 'web_page' => 'payment']);
            }

            if ($link->applied_booking_id && $bookings->has($link->applied_booking_id) && $link->purpose === PaymentLink::PURPOSE_LEAD) {
                $booking = $bookings->get($link->applied_booking_id);
                $link->applied_booking_label = $booking->readable_id ?: $booking->id;
                $link->applied_booking_url = route('admin.booking.details', [$booking->id]);
            }
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PaymentLink>  $links
     */
    private function hydrateRefundStatuses($links): void
    {
        $paymentIds = $links->pluck('razorpay_payment_id')->filter()->unique()->values()->all();
        $refunds = $this->receivedPayments->refundsForPayments($paymentIds);

        foreach ($links as $link) {
            $paymentRefunds = collect($refunds->get((string) $link->razorpay_payment_id, collect()));
            $latest = $paymentRefunds->sortByDesc('created_at')->first();
            $status = (string) ($latest->status ?? '');
            $refunded = (float) ($link->refunded_amount ?? 0);
            $link->refund_status = $status;
            $link->refund_id = (string) ($latest->razorpay_refund_id ?? $link->razorpay_refund_id ?? '');
            $link->refund_status_label = $this->receivedPayments->refundStatusLabel(
                $status !== '' ? $status : ($refunded >= 0.01 ? 'processed' : ''),
                $refunded,
                $link->refundableAmount()
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function openPaymentLinkDetail(string $id, bool $canIssueRefund): ?array
    {
        $id = trim($id);
        if ($id === '') {
            return null;
        }

        $link = PaymentLink::query()->with('creator')->find($id);
        if (! $link) {
            return null;
        }

        $link = $this->paymentLinks->refreshStatus($link);
        $link = $this->razorpayLinks->ensureHostedLink($link);
        $this->hydrateContextLabels(collect([$link]));
        $this->hydrateRefundStatuses(collect([$link]));

        return $this->paymentLinkDetail($link, $canIssueRefund);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentLinkDetail(PaymentLink $link, bool $canIssueRefund): array
    {
        $canRefund = $canIssueRefund && $link->canRefund();
        $refundPayment = $canRefund ? [
            'payment_id' => $link->razorpay_payment_id,
            'payer_name' => $link->payer_name,
            'record_label' => $link->context_label ?? null,
            'amount' => (float) $link->amount,
            'amount_refunded' => (float) ($link->refunded_amount ?? 0),
            'refundable_amount' => $link->refundableAmount(),
            'booking_id' => $link->applied_booking_id ?: ($link->purpose === PaymentLink::PURPOSE_BOOKING ? $link->context_id : null),
            'can_refund' => true,
        ] : null;

        return [
            'id' => (string) $link->id,
            'amount_label' => with_currency_symbol($link->amount),
            'status' => (string) $link->status,
            'status_label' => translate(ucfirst((string) $link->status)),
            'purpose' => (string) $link->purpose,
            'purpose_label' => $link->purposeLabel(),
            'payer_name' => (string) ($link->payer_name ?: ''),
            'payer_phone' => (string) ($link->payer_phone ?: ''),
            'payer_type' => (string) ($link->payer_type ?: ''),
            'payer_type_label' => translate(ucfirst((string) $link->payer_type)),
            'whatsapp_other_phones' => $link->isPending() ? $this->whatsapp->recipientChoices($link)['other_phones'] : [],
            'context_label' => (string) ($link->context_label ?? ''),
            'context_url' => (string) ($link->context_url ?? ''),
            'applied_booking_label' => (string) ($link->applied_booking_label ?? ''),
            'applied_booking_url' => (string) ($link->applied_booking_url ?? ''),
            'note' => (string) ($link->note ?: ''),
            'created_by' => trim(($link->creator->first_name ?? '').' '.($link->creator->last_name ?? '')),
            'created_at' => $link->created_at?->format('d M Y, h:i A') ?: '',
            'expires_at' => $link->expires_at?->format('d M Y, h:i A') ?: '',
            'paid_at' => $link->paid_at?->format('d M Y, h:i A') ?: '',
            'refunded_label' => ((float) ($link->refunded_amount ?? 0)) > 0 ? with_currency_symbol($link->refunded_amount) : '',
            'refundable_label' => $link->isPaid() ? with_currency_symbol($link->refundableAmount()) : '',
            'refund_status_label' => (string) ($link->refund_status_label ?: ''),
            'share_url' => $link->shareUrl(),
            'razorpay_payment_id' => (string) ($link->razorpay_payment_id ?: ''),
            'razorpay_order_id' => (string) ($link->razorpay_order_id ?: ''),
            'razorpay_payment_link_id' => (string) ($link->razorpay_payment_link_id ?: ''),
            'refund_id' => (string) ($link->refund_id ?: ($link->razorpay_refund_id ?: '')),
            'can_delete' => $link->canDelete(),
            'can_refund' => $canRefund,
            'can_whatsapp' => $link->isPending(),
            'delete_url' => route('admin.payment-links.delete', $link->id),
            'whatsapp_url' => route('admin.payment-links.whatsapp', $link->id),
            'whatsapp_template' => match ($link->purpose) {
                PaymentLink::PURPOSE_LEAD => 'payment_link_booking_confirmation',
                PaymentLink::PURPOSE_PROVIDER => 'payment_link_provider_balance',
                default => 'payment_link_customer_booking',
            },
            'refund_payment' => $refundPayment,
        ];
    }
}
