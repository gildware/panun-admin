<?php

namespace Modules\LeadManagement\Http\Controllers\Web\Admin;

use App\Support\SeekableRecordingResponse;
use App\Support\StoragePathPrefix;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadAiReview;
use Modules\LeadManagement\Entities\LeadCancellationReason;
use Modules\LeadManagement\Entities\LeadContactProof;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Entities\LeadProviderAttempt;
use Modules\LeadManagement\Entities\LeadReasonFollowupOption;
use Modules\LeadManagement\Entities\LeadStepEvent;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\LeadAiInsightService;
use Modules\LeadManagement\Services\LeadChangeLogService;
use Modules\LeadManagement\Services\LeadProgressService;
use Modules\LeadManagement\Support\LeadProgressCatalog as C;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

class LeadProgressController extends Controller
{
    public function __construct(private readonly LeadProgressService $progress) {}

    private function tracked(Lead $lead, bool $openOnly = true): LeadProgress
    {
        $p = $this->progress->ensure($lead);
        abort_unless($p, 404, 'This lead is not being tracked.');
        if ($openOnly && $p->step === C::CLOSED) {
            abort(response()->json(['message' => 'This lead is closed.'], 422));
        }

        return $p;
    }

    private function actor(): ?string
    {
        return Auth::id() ? (string) Auth::id() : null;
    }

    private function log(Lead $lead, string $key, string $label, mixed $old, mixed $new): void
    {
        if ((string) $old === (string) $new) {
            return;
        }
        app(LeadChangeLogService::class)->record($lead->id, [$key => ['label' => $label, 'old' => (string) ($old ?? '—'), 'new' => (string) ($new ?? '—')]]);
    }

    private function ok(string $message): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function attemptNextAvailable(array $data): ?Carbon
    {
        $response = (string) ($data['response'] ?? '');
        if (! C::providerAsksNextAvailable($response) || empty($data['next_available_at'])) {
            return null;
        }

        return Carbon::parse($data['next_available_at']);
    }

    public function nextStep(Request $request, Lead $lead): JsonResponse
    {
        $p = $this->tracked($lead);
        $data = $request->validate([
            'next_action' => ['required', Rule::in(array_keys(C::NEXT_ACTIONS))],
            'due_at' => ['required', 'date', 'after:now'],
            'waiting_on' => ['required', Rule::in(array_keys(C::WAITING_ON))],
            'note' => ['nullable', 'string', 'max:500', Rule::requiredIf($request->input('next_action') === 'other')],
        ], ['due_at.after' => 'Choose a time in the future.', 'note.required' => 'Describe the next step.']);

        $due = Carbon::parse($data['due_at']);
        $old = $lead->next_followup_at?->copy();
        $oldReason = $lead->next_followup_reason;
        if ($old && $old->isPast()) {
            LeadFollowup::create([
                'lead_id' => $lead->id,
                'followup_at' => null,
                'due_followup_at' => $old,
                'remarks' => null,
                'followup_status' => LeadFollowup::STATUS_RESCHEDULE,
                'urgency' => LeadFollowup::URGENCY_MEDIUM,
                'next_followup_at' => $due,
                'next_followup_reason' => $oldReason,
                'created_by' => Auth::id(),
            ]);
            $logs = app(LeadChangeLogService::class);
            $logs->recordFollowupMissedIfPast((int) $lead->id, $old, now());
            $logs->recordFollowupRescheduled((int) $lead->id, $old, $due, $oldReason);
        }

        $this->progress->setNextStep($lead, $p, $data['next_action'], $due, $data['note'] ?? null, $data['waiting_on']);
        $this->log($lead, 'next_followup_at', 'Followup_On', $old?->format('d F Y h:i a'), $due->format('d F Y h:i a'));
        $this->log($lead, 'lead_next_step', 'Next_step', $oldReason, $lead->next_followup_reason);

        return $this->ok('Next step saved. You will be reminded at '.$due->format('d M, h:i A').'.');
    }

    public function details(Request $request, Lead $lead): JsonResponse
    {
        $p = $this->tracked($lead);
        $data = $request->validate([
            'urgency' => ['nullable', Rule::in(array_keys(C::URGENCY))],
            'discussion_mode' => ['nullable', Rule::in(array_keys(C::DISCUSSION_MODES))],
            'discussion_choice' => ['nullable', Rule::in(array_keys(C::DISCUSSION_CHOICES))],
            'discussion_attempt_id' => ['nullable', 'integer'],
            'quoted_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'customer_budget' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'budget_unknown' => ['nullable', 'boolean'],
            'price_component' => ['nullable', Rule::in(array_keys(C::PRICE_COMPONENTS))],
            'price_agreed' => ['nullable', 'boolean'],
            'quoted_by' => ['nullable', Rule::in(array_keys(C::QUOTED_BY))],
            'quote_after_visit' => ['nullable', 'boolean'],
            'price_quoted_choice' => ['nullable', Rule::in(['yes', 'visit', 'wait', 'none'])],
            'budget_shared_choice' => ['nullable', Rule::in(['yes', 'no'])],
            'price_agreed_choice' => ['nullable', Rule::in(['yes', 'no'])],
            'customer_price_note' => ['nullable', 'string', 'max:500'],
            'second_provider_checked' => ['nullable', 'boolean'],
            'zone_id' => [$request->exists('zone_id') ? 'required' : 'nullable', 'uuid', 'exists:zones,id'],
            'service_category' => [$request->exists('service_category') ? 'required' : 'nullable', 'uuid', 'exists:categories,id'],
            'service_subcategory' => ['nullable', 'uuid', 'exists:categories,id'],
        ]);

        $quote = $request->exists('quoted_price')
            ? (! empty($data['quoted_price']) ? round((float) $data['quoted_price'], 2) : null)
            : ($p->quoted_price ? (float) $p->quoted_price : null);
        $unknown = $request->exists('budget_unknown') ? $request->boolean('budget_unknown') : (bool) $p->budget_unknown;
        $budget = $request->exists('customer_budget') || $request->exists('budget_unknown')
            ? (! $unknown && ! empty($data['customer_budget']) ? round((float) $data['customer_budget'], 2) : null)
            : ($p->customer_budget ? (float) $p->customer_budget : null);
        $agreed = $request->exists('price_agreed') ? $request->boolean('price_agreed') : (bool) $p->price_agreed;
        $discussionChoice = $data['discussion_choice'] ?? null;
        if ($discussionChoice === 'not_yet') {
            $data['discussion_mode'] = null;
        } elseif ($discussionChoice === 'book_direct') {
            $data['discussion_mode'] = 'not_needed';
        } elseif ($discussionChoice === 'yes') {
            $talkedMode = $data['discussion_mode'] ?? null;
            if (! in_array($talkedMode, array_keys(C::DISCUSSION_TALKED_MODES), true)) {
                return response()->json(['message' => 'Choose how they talked about the job.'], 422);
            }
            if (empty($data['discussion_attempt_id'])) {
                return response()->json(['message' => 'Choose the provider they talked with.'], 422);
            }
        }
        $discussionMode = ($request->exists('discussion_mode') || $request->exists('discussion_choice'))
            ? ($data['discussion_mode'] ?? null)
            : $p->discussion_mode;
        $priceForm = $request->exists('price_quoted_choice') || $request->exists('quote_after_visit');
        $quotedChoice = $data['price_quoted_choice'] ?? null;
        $afterVisit = $request->exists('quote_after_visit')
            ? $request->boolean('quote_after_visit')
            : $this->progress->progressQuotesAfterVisit($p);
        $waitingQuote = in_array($quotedChoice, ['visit', 'wait'], true);
        $quoteNotNeeded = $quotedChoice === 'none';
        if ($waitingQuote) {
            $afterVisit = $discussionMode === 'site_visit' || $quotedChoice === 'visit';
            if ($discussionMode !== 'site_visit') {
                $afterVisit = false;
            }
        } elseif ($quotedChoice === 'yes' || $quoteNotNeeded) {
            $afterVisit = false;
        }
        if ($waitingQuote || $afterVisit || $quoteNotNeeded) {
            $quote = null;
            $agreed = false;
            $budget = null;
            $unknown = false;
        } elseif ($quote) {
            $afterVisit = false;
        } elseif (! $quote && $discussionMode === 'site_visit' && ! $request->exists('quote_after_visit')) {
            $afterVisit = true;
        }
        if ($priceForm && ! $waitingQuote && ! $afterVisit && ! $quoteNotNeeded && $quotedChoice !== 'yes' && ! $quote) {
            return response()->json(['message' => 'Choose whether the price has been quoted.'], 422);
        }
        if ($priceForm && $quotedChoice === 'yes' && ! $quote) {
            return response()->json(['message' => 'Enter the quoted price.'], 422);
        }
        if ($agreed && ! $quote) {
            return response()->json(['message' => 'Enter the quoted price before marking it agreed.'], 422);
        }
        $customerSaid = trim((string) ($data['customer_price_note'] ?? $this->progress->progressCustomerPriceNote($p)));
        if ($priceForm && $quote) {
            $agreedChoice = $data['price_agreed_choice'] ?? null;
            if ($agreedChoice !== 'yes' && $agreedChoice !== 'no') {
                return response()->json(['message' => 'Choose whether the customer agreed to the price.'], 422);
            }
            $agreed = $agreedChoice === 'yes';
            if (! $agreed && $customerSaid === '') {
                return response()->json(['message' => 'Write what the customer said.'], 422);
            }
            if ($agreed) {
                $customerSaid = '';
            }
        }
        if ($afterVisit || $waitingQuote || $quoteNotNeeded) {
            $customerSaid = '';
        }
        if (($quote || $afterVisit) && empty($discussionMode) && C::stepIndex($p->step) >= C::stepIndex(C::DISCUSSION)) {
            return response()->json(['message' => 'Choose how the provider spoke with the customer.'], 422);
        }
        if ($request->exists('price_agreed') && ! $quote && ! $afterVisit && ! $waitingQuote && ! $quoteNotNeeded) {
            return response()->json(['message' => 'Choose whether the price has been quoted.'], 422);
        }

        $attempt = ! empty($data['discussion_attempt_id'])
            ? LeadProviderAttempt::query()->where('lead_id', $lead->id)->find($data['discussion_attempt_id'])
            : null;

        $before = $p->only(['urgency', 'discussion_mode', 'quoted_price', 'customer_budget', 'price_agreed']);
        $fill = [];
        if ($request->exists('urgency')) {
            $fill['urgency'] = $data['urgency'] ?: null;
        }
        if ($request->exists('discussion_mode') || $request->exists('discussion_choice')) {
            $fill['discussion_mode'] = $discussionMode ?: null;
        }
        if ($request->exists('quoted_price') || $afterVisit || $waitingQuote || $quoteNotNeeded) {
            $fill['quoted_price'] = $quote;
            $fill['price_component'] = $data['price_component'] ?? ($quote ? ($p->price_component ?: 'total') : null);
        } elseif ($request->exists('price_component')) {
            $fill['price_component'] = $data['price_component'];
        }
        if ($priceForm && ! $agreed && ! $afterVisit) {
            $fill['budget_unknown'] = empty($p->customer_budget);
            if ($fill['budget_unknown']) {
                $fill['customer_budget'] = null;
            }
        } elseif ($request->exists('customer_budget') || $request->exists('budget_unknown')) {
            $fill['customer_budget'] = $budget;
            $fill['budget_unknown'] = $unknown;
        }
        if ($request->exists('price_agreed') || $priceForm || ($afterVisit && ! $quote)) {
            $fill['price_agreed'] = $agreed;
        }
        if (Schema::hasColumn('lead_progress', 'customer_price_note') && ($priceForm || $request->exists('customer_price_note'))) {
            $fill['customer_price_note'] = $customerSaid !== '' ? $customerSaid : null;
        }
        if ($request->exists('quoted_by')) {
            $fill['quoted_by'] = $data['quoted_by'] ?: null;
        } elseif ($quote) {
            $fill['quoted_by'] = $this->progress->inferredQuotedBy($discussionMode, false);
        } elseif (($waitingQuote || $quoteNotNeeded) && ! $afterVisit) {
            $fill['quoted_by'] = null;
        }
        if (Schema::hasColumn('lead_progress', 'quote_after_visit')
            && ($request->exists('quote_after_visit') || $request->exists('quoted_price') || $request->exists('discussion_mode') || $priceForm)) {
            $fill['quote_after_visit'] = $afterVisit && ! $quote;
            if ($fill['quote_after_visit']) {
                $fill['quoted_by'] = 'provider_visit';
                $fill['quoted_price'] = null;
                $fill['price_agreed'] = false;
                if (Schema::hasColumn('lead_progress', 'customer_price_note')) {
                    $fill['customer_price_note'] = null;
                }
            }
        }
        if (Schema::hasColumn('lead_progress', 'no_quote')) {
            if ($quote || $quoteNotNeeded) {
                $fill['no_quote'] = false;
            } elseif ($waitingQuote) {
                $fill['no_quote'] = true;
            }
        }
        if (Schema::hasColumn('lead_progress', 'quote_not_needed') && $priceForm) {
            $fill['quote_not_needed'] = $quoteNotNeeded;
        }
        if ($request->exists('second_provider_checked')) {
            $fill['second_provider_checked'] = $request->boolean('second_provider_checked');
        }
        $p->fill($fill);
        if ($attempt) {
            $p->discussion_provider_id = $attempt->provider_id;
            $p->discussion_provider_name = $attempt->provider_name;
        } elseif ($request->exists('discussion_attempt_id')) {
            $p->discussion_provider_id = null;
            $p->discussion_provider_name = null;
        }
        $p->save();

        if ($request->exists('zone_id') || $request->exists('service_category') || $request->exists('service_subcategory')) {
            $history = LeadTypeHistory::currentFor((int) $lead->id, Lead::TYPE_CUSTOMER);
            $existing = is_array($history?->data) ? $history->data : [];
            $payload = $existing;
            foreach (['zone_id', 'service_category', 'service_subcategory'] as $key) {
                if ($request->exists($key)) {
                    $payload[$key] = $data[$key] ?: null;
                }
            }
            if ($history) {
                $history->update(['data' => $payload]);
            } else {
                LeadTypeHistory::create([
                    'lead_id' => $lead->id,
                    'type' => Lead::TYPE_CUSTOMER,
                    'data' => $payload,
                    'created_by' => Auth::id(),
                ]);
            }
            $this->log($lead, 'progress_zone', 'Zone', $existing['zone_id'] ?? null, $payload['zone_id'] ?? null);
            $this->log($lead, 'progress_category', 'Category', $existing['service_category'] ?? null, $payload['service_category'] ?? null);
        }

        $labels = ['urgency' => 'Urgency', 'discussion_mode' => 'Provider_discussion', 'quoted_price' => 'Quoted_price', 'customer_budget' => 'Customer_budget', 'price_agreed' => 'Price_agreed'];
        foreach ($labels as $k => $label) {
            $fmt = fn ($v) => match ($k) {
                'urgency' => C::label(C::URGENCY, $v),
                'discussion_mode' => C::label(C::DISCUSSION_MODES, $v),
                'price_agreed' => $v ? 'Yes' : 'No',
                default => $v ? '₹'.number_format((float) $v) : '—',
            };
            $this->log($lead, 'progress_'.$k, $label, $fmt($before[$k]), $fmt($p->$k));
        }

        $this->progress->autoAdvance($lead, $p);

        return $this->ok('Details saved.');
    }

    public function storeAttempt(Request $request, Lead $lead): JsonResponse
    {
        $p = $this->tracked($lead);
        $data = $request->validate([
            'provider_id' => ['nullable', 'string', 'max:64'],
            'provider_name' => ['nullable', 'string', 'max:200', 'required_without:provider_id'],
            'response' => ['required', Rule::in(C::providerResponseKeys())],
            'next_available_at' => ['nullable', 'date', Rule::requiredIf(fn () => C::providerNextAvailableRequired($request->input('response')))],
            'quote' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:500'],
            'contact_method' => ['required', Rule::in(array_keys(C::CONTACT_METHODS))],
            'call_ref' => ['nullable', 'string', 'max:40', 'required_if:contact_method,call'],
            'proof_id' => ['nullable', 'integer'],
            'contacted_who' => ['nullable', 'string', 'max:150'],
            'channel' => ['nullable', Rule::in(array_keys(C::PROOF_CHANNELS))],
            'other_note' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'max:15360', 'mimes:jpg,jpeg,png,webp,pdf,txt,mp3,m4a,wav,ogg,aac,webm,mp4'],
        ], [
            'provider_name.required_without' => 'Choose or type a provider.',
            'contact_method.required' => 'Choose how they were contacted.',
            'call_ref.required_if' => 'Choose the call log.',
            'response.required' => 'Choose what the provider said.',
            'next_available_at.required' => C::providerNextAvailable($request->input('response'))['label'] ?? 'Enter the next available time.',
        ]);

        $provider = ! empty($data['provider_id']) ? Provider::query()->find($data['provider_id']) : null;
        $name = $provider ? (trim((string) $provider->company_name) ?: trim((string) $provider->contact_person_name)) : trim((string) ($data['provider_name'] ?? ''));
        if ($name === '') {
            return response()->json(['message' => 'Choose or type a provider.'], 422);
        }
        if (! $p->urgency) {
            return response()->json(['message' => 'Record urgency first.'], 422);
        }

        $contact = $this->resolveAttemptContact($request, $lead, $data, $name, $provider?->id ? (string) $provider->id : null);
        if ($contact instanceof JsonResponse) {
            return $contact;
        }

        $row = [
            'lead_id' => $lead->id,
            'provider_id' => $provider?->id,
            'provider_name' => $name,
            'response' => $data['response'],
            'quote' => ! empty($data['quote']) ? $data['quote'] : null,
            'note' => $data['note'] ?? null,
            'created_by' => $this->actor(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('lead_provider_attempts', 'staff_locked')) {
            $row['staff_locked'] = true;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('lead_provider_attempts', 'call_status') && ! empty($contact['call_status'])) {
            $row['call_status'] = $contact['call_status'];
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('lead_provider_attempts', 'next_available_at')) {
            $row['next_available_at'] = $this->attemptNextAvailable($data);
        }
        foreach (['contact_method', 'followup_id', 'superfone_call_id', 'proof_id'] as $column) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('lead_provider_attempts', $column) && array_key_exists($column, $contact)) {
                $row[$column] = $contact[$column];
            }
        }

        $attempt = LeadProviderAttempt::query()->create(array_filter($row, fn ($value) => $value !== null));
        if ($attempt->response === 'available') {
            if (! $p->discussion_provider_name) {
                $p->discussion_provider_id = $attempt->provider_id;
                $p->discussion_provider_name = $attempt->provider_name;
            }
            if ($attempt->quote && ! $p->quoted_price) {
                $p->quoted_price = $attempt->quote;
                $p->price_component ??= 'total';
            }
            $p->save();
        }
        $this->progress->autoAdvance($lead, $p);

        return $this->ok('Provider attempt saved.');
    }

    public function updateAttempt(Request $request, Lead $lead, LeadProviderAttempt $attempt): JsonResponse
    {
        abort_unless((int) $attempt->lead_id === (int) $lead->id, 404);
        $p = $this->tracked($lead);
        $data = $request->validate([
            'response' => ['required', Rule::in(C::providerResponseKeys($attempt->response))],
            'next_available_at' => ['nullable', 'date', Rule::requiredIf(fn () => C::providerNextAvailableRequired($request->input('response')))],
            'note' => ['nullable', 'string', 'max:500'],
            'contact_method' => ['nullable', Rule::in(array_keys(C::CONTACT_METHODS))],
            'call_ref' => ['nullable', 'string', 'max:40'],
            'proof_id' => ['nullable', 'integer'],
            'contacted_who' => ['nullable', 'string', 'max:150'],
            'channel' => ['nullable', Rule::in(array_keys(C::PROOF_CHANNELS))],
            'other_note' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'max:15360', 'mimes:jpg,jpeg,png,webp,pdf,txt,mp3,m4a,wav,ogg,aac,webm,mp4'],
        ], [
            'response.required' => 'Choose what the provider said.',
            'next_available_at.required' => C::providerNextAvailable($request->input('response'))['label'] ?? 'Enter the next available time.',
        ]);

        $old = (string) $attempt->response;
        $oldNote = (string) ($attempt->note ?? '');
        $systemNotes = ['Logged from provider call', 'Response updated by staff', 'Joined conference call', 'Assigned as temporary provider'];
        $note = trim((string) ($data['note'] ?? ''));
        $attempt->response = $data['response'];
        $oldNext = $attempt->next_available_at?->format('d M Y, h:i A');
        if (\Illuminate\Support\Facades\Schema::hasColumn('lead_provider_attempts', 'next_available_at')) {
            $attempt->next_available_at = $this->attemptNextAvailable($data);
        }
        if ($note !== '') {
            $attempt->note = $note;
        } elseif (! in_array($oldNote, $systemNotes, true)) {
            $attempt->note = null;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('lead_provider_attempts', 'staff_locked')) {
            $attempt->staff_locked = true;
        } elseif ($attempt->note === 'Logged from provider call') {
            $attempt->note = 'Response updated by staff';
        }
        if (! empty($data['contact_method'])) {
            if ($data['contact_method'] === 'call' && empty($data['call_ref'])) {
                $contact = [
                    'contact_method' => 'call',
                    'followup_id' => $attempt->followup_id,
                    'superfone_call_id' => $attempt->superfone_call_id,
                    'proof_id' => null,
                    'call_status' => $attempt->call_status,
                ];
            } elseif ($data['contact_method'] === 'other' && empty($data['proof_id']) && ! $request->hasFile('file') && $attempt->proof_id) {
                $contact = [
                    'contact_method' => 'other',
                    'followup_id' => null,
                    'superfone_call_id' => null,
                    'proof_id' => $attempt->proof_id,
                    'call_status' => null,
                ];
            } else {
                $contact = $this->resolveAttemptContact($request, $lead, $data, (string) $attempt->provider_name, $attempt->provider_id ? (string) $attempt->provider_id : null);
            }
            if ($contact instanceof JsonResponse) {
                return $contact;
            }
            foreach (['contact_method', 'followup_id', 'superfone_call_id', 'proof_id'] as $column) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('lead_provider_attempts', $column) && array_key_exists($column, $contact)) {
                    $attempt->{$column} = $contact[$column];
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('lead_provider_attempts', 'call_status')) {
                $attempt->call_status = $contact['call_status'] ?? ($data['contact_method'] === 'call' ? $attempt->call_status : null);
            }
        }
        $attempt->save();
        $this->log($lead, 'provider_response', $attempt->provider_name.' response', C::providerResponseLabel($old), C::providerResponseLabel($attempt->response));
        $newNext = $attempt->next_available_at?->format('d M Y, h:i A');
        $this->log($lead, 'provider_next_available', $attempt->provider_name.' next available', $oldNext ?: '—', $newNext ?: '—');
        $shownOldNote = in_array($oldNote, $systemNotes, true) ? '' : $oldNote;
        $shownNewNote = in_array((string) ($attempt->note ?? ''), $systemNotes, true) ? '' : (string) ($attempt->note ?? '');
        if ($shownOldNote !== $shownNewNote) {
            $this->log($lead, 'provider_note', $attempt->provider_name.' note', $shownOldNote !== '' ? $shownOldNote : '—', $shownNewNote !== '' ? $shownNewNote : '—');
        }

        if ($attempt->response === 'available') {
            if (! $p->discussion_provider_name) {
                $p->discussion_provider_id = $attempt->provider_id;
                $p->discussion_provider_name = $attempt->provider_name;
            }
            if ($attempt->quote && ! $p->quoted_price) {
                $p->quoted_price = $attempt->quote;
                $p->price_component ??= 'total';
            }
            $p->save();
        } elseif ($old === 'available') {
            $sameProvider = $p->discussion_provider_id
                ? (string) $p->discussion_provider_id === (string) $attempt->provider_id
                : (string) $p->discussion_provider_name === (string) $attempt->provider_name;
            if ($sameProvider) {
                $next = LeadProviderAttempt::query()
                    ->where('lead_id', $lead->id)
                    ->where('response', 'available')
                    ->orderByDesc('id')
                    ->first();
                $p->discussion_provider_id = $next?->provider_id;
                $p->discussion_provider_name = $next?->provider_name;
                $p->save();
            }
        }
        $this->progress->autoAdvance($lead, $p);

        return $this->ok('Provider response saved.');
    }

    public function destroyAttempt(Lead $lead, LeadProviderAttempt $attempt): JsonResponse
    {
        abort_unless((int) $attempt->lead_id === (int) $lead->id, 404);
        $this->tracked($lead);
        $attempt->delete();

        return $this->ok('Provider attempt removed.');
    }

    public function confirmationLink(Lead $lead): JsonResponse
    {
        $this->tracked($lead, false);
        abort_unless(class_exists(\Modules\PaymentModule\Services\PaymentLinkSettlementService::class), 404);

        return response()->json([
            'success' => true,
            ...app(\Modules\PaymentModule\Services\PaymentLinkSettlementService::class)->leadConfirmationStatus($lead),
        ]);
    }

    public function advance(Request $request, Lead $lead): JsonResponse
    {
        $p = $this->tracked($lead);
        $data = $request->validate([
            'advance_status' => ['required', Rule::in(['not_asked', 'pay_now', 'pay_on_site', 'qr_sent', 'requested', 'paid', 'refused', 'waiver_requested', 'waived'])],
            'advance_note' => ['nullable', 'string', 'max:500'],
        ]);
        $status = $data['advance_status'];
        $note = trim((string) ($data['advance_note'] ?? ''));
        $manager = LeadProgressService::isManager();

        if ($status === 'waived' && ! $manager) {
            return response()->json(['message' => 'Only a manager can waive the booking confirmation amount. Request a waiver instead.'], 422);
        }
        if (in_array($status, ['waiver_requested', 'waived'], true) && mb_strlen($note) < 5) {
            return response()->json(['message' => 'Explain why the booking confirmation amount should be waived.'], 422);
        }

        $old = $p->advance_status;
        $p->advance_status = $status;
        $p->advance_note = $note !== '' ? $note : null;
        if ($status === 'waiver_requested') {
            $p->fill(['waiver_requested_by' => $this->actor(), 'waiver_requested_at' => now(), 'waiver_decided_by' => null, 'waiver_decided_at' => null]);
        }
        if ($status === 'waived') {
            $p->fill(['waiver_decided_by' => $this->actor(), 'waiver_decided_at' => now()]);
        }
        $p->save();
        $this->log($lead, 'progress_advance', 'Advance_payment', C::label(C::ADVANCE, $old), C::label(C::ADVANCE, $status));

        if ($status === 'waiver_requested') {
            $this->progress->notifyManagers('Booking confirmation waiver requested', 'Lead #'.$lead->id.': '.$note, route('admin.lead.progress.reviews'), 'waiver-'.$lead->id.'-'.now()->timestamp);

            return $this->ok('Waiver request sent to a manager.');
        }

        return $this->ok(match ($status) {
            'pay_now' => 'Customer will pay before the booking.',
            'pay_on_site' => 'Customer will pay on the site visit.',
            'qr_sent' => 'QR sent. Mark payment received when the customer pays.',
            'requested' => 'Payment link is ready. Copy it and share it with the customer.',
            'paid' => 'Payment received. Create the booking.',
            'refused' => 'Customer does not want to pay. Cancel the lead.',
            'not_asked' => 'Ask the customer for the booking confirmation amount.',
            default => 'Booking confirmation amount saved.',
        });
    }

    public function decideWaiver(Request $request, Lead $lead): RedirectResponse|JsonResponse
    {
        abort_unless(LeadProgressService::isManager(), 403);
        $p = $this->tracked($lead, false);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject']]);
        if ($p->advance_status === 'waiver_requested') {
            $approved = $data['decision'] === 'approve';
            $p->update(['advance_status' => $approved ? 'waived' : 'not_asked', 'waiver_decided_by' => $this->actor(), 'waiver_decided_at' => now()]);
            $this->log($lead, 'progress_advance', 'Advance_payment', C::ADVANCE['waiver_requested'], $approved ? 'Waived' : 'Waiver rejected');
            $this->progress->notifyUser($p->waiver_requested_by, $approved ? 'Booking confirmation waiver approved' : 'Booking confirmation waiver rejected', 'Lead #'.$lead->id, route('admin.lead.show', $lead->id), 'waiver-decision-'.$lead->id.'-'.now()->timestamp);
        }
        if ($request->expectsJson()) {
            return $this->ok('Decision saved.');
        }
        toastr()->success('Decision saved.');

        return back();
    }

    public function storeProof(Request $request, Lead $lead): JsonResponse
    {
        $p = $this->tracked($lead);
        $data = $request->validate([
            'contacted_who' => ['nullable', 'string', 'max:150', 'required_without:account'],
            'account' => ['nullable', 'string', 'max:100', 'required_without:contacted_who'],
            'channel' => ['required', Rule::in(array_keys(C::PROOF_CHANNELS))],
            'note' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'max:15360', 'mimes:jpg,jpeg,png,webp,pdf,txt,mp3,m4a,wav,ogg,aac,webm,mp4'],
        ], [
            'contacted_who.required_without' => 'Enter who we contacted.',
            'account.required_without' => 'Enter who we contacted.',
        ]);

        $proof = $this->storeOtherContact($lead, $request->file('file'), [
            'channel' => $data['channel'],
            'contacted_who' => trim((string) ($data['contacted_who'] ?? $data['account'] ?? '')),
            'account' => trim((string) ($data['account'] ?? $data['contacted_who'] ?? '')),
            'note' => $data['note'] ?? null,
        ]);
        if ($proof instanceof JsonResponse) {
            return $proof;
        }
        $this->progress->autoAdvance($lead, $p);

        return $this->ok('Other contact saved.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|JsonResponse
     */
    private function resolveAttemptContact(Request $request, Lead $lead, array $data, string $providerName, ?string $providerId = null): array|JsonResponse
    {
        $method = (string) ($data['contact_method'] ?? '');
        if ($method === 'not_contacted') {
            return response()->json(['message' => 'Record how the provider was contacted.'], 422);
        }
        if ($method === 'call') {
            $ref = trim((string) ($data['call_ref'] ?? ''));
            if ($ref !== 'initial' && ! preg_match('/^(followup|superfone|initial):(\d+)$/', $ref, $m)) {
                return response()->json(['message' => 'Choose the call log.'], 422);
            }
            $followupId = null;
            $superfoneId = null;
            $status = null;
            if ($ref === 'initial' || ($m[1] ?? '') === 'initial') {
                return response()->json(['message' => 'Choose a call log to this provider.'], 422);
            } elseif (($m[1] ?? '') === 'followup') {
                $followup = LeadFollowup::query()->where('lead_id', $lead->id)->whereKey((int) $m[2])->first();
                if (! $followup) {
                    return response()->json(['message' => 'That call log is not on this lead.'], 422);
                }
                $superfone = \Modules\LeadManagement\Entities\SuperfoneCall::query()->where('lead_followup_id', $followup->id)->first();
                if (! $this->callLogMatchesProvider($providerId, $providerName, $followup, $superfone)) {
                    return response()->json(['message' => 'Choose a call log to this provider.'], 422);
                }
                $followupId = (int) $followup->id;
                $superfoneId = $superfone?->id ? (int) $superfone->id : null;
                $status = $this->progress->callStatusFrom($followup->call_status ?: $superfone?->wrapup_call_status, $superfone?->outcome);
            } else {
                $call = \Modules\LeadManagement\Entities\SuperfoneCall::query()->where('lead_id', $lead->id)->whereKey((int) ($m[2] ?? 0))->first();
                if (! $call) {
                    return response()->json(['message' => 'That call log is not on this lead.'], 422);
                }
                $followup = $call->lead_followup_id ? LeadFollowup::query()->find($call->lead_followup_id) : null;
                if (! $this->callLogMatchesProvider($providerId, $providerName, $followup, $call)) {
                    return response()->json(['message' => 'Choose a call log to this provider.'], 422);
                }
                $superfoneId = (int) $call->id;
                $followupId = $call->lead_followup_id ? (int) $call->lead_followup_id : null;
                $status = $this->progress->callStatusFrom($call->wrapup_call_status, $call->outcome);
            }

            return [
                'contact_method' => 'call',
                'followup_id' => $followupId,
                'superfone_call_id' => $superfoneId,
                'proof_id' => null,
                'call_status' => $status,
            ];
        }

        if ($method !== 'other') {
            return response()->json(['message' => 'Choose how they were contacted.'], 422);
        }

        $proofId = ! empty($data['proof_id']) ? (int) $data['proof_id'] : 0;
        if ($proofId > 0) {
            $proof = LeadContactProof::query()->where('lead_id', $lead->id)->whereKey($proofId)->first();
            if (! $proof) {
                return response()->json(['message' => 'Choose an other contact on this lead.'], 422);
            }
        } else {
            $who = trim((string) ($data['contacted_who'] ?? ''));
            if ($who === '') {
                $who = $providerName;
            }
            if ($who === '' || empty($data['channel']) || ! $request->hasFile('file')) {
                return response()->json(['message' => 'Add who, how, and proof for the other contact.'], 422);
            }
            $proof = $this->storeOtherContact($lead, $request->file('file'), [
                'channel' => $data['channel'],
                'contacted_who' => $who,
                'account' => $who,
                'note' => $data['other_note'] ?? null,
            ]);
            if ($proof instanceof JsonResponse) {
                return $proof;
            }
            $proofId = (int) $proof->id;
        }

        return [
            'contact_method' => 'other',
            'followup_id' => null,
            'superfone_call_id' => null,
            'proof_id' => $proofId,
            'call_status' => null,
        ];
    }

    private function callLogMatchesProvider(?string $providerId, string $providerName, ?LeadFollowup $followup, $call): bool
    {
        $ids = [];
        if ($followup?->called_provider_id) {
            $ids[] = (string) $followup->called_provider_id;
        }
        if ($call && ! empty($call->provider_id)) {
            $ids[] = (string) $call->provider_id;
        }
        if ($followup && $followup->isConferenceCall()) {
            foreach ($followup->conferenceParticipantList() as $part) {
                if (($part['type'] ?? '') === 'provider' && ! empty($part['id'])) {
                    $ids[] = (string) $part['id'];
                }
            }
        }
        if ($providerId && in_array($providerId, $ids, true)) {
            return true;
        }
        $names = array_filter([
            trim((string) ($followup?->called_name ?? '')),
            trim((string) ($call->provider?->company_name ?? '')),
        ]);
        foreach ($names as $name) {
            if ($providerName !== '' && strcasecmp($name, $providerName) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{channel: string, contacted_who: string, account: string, note: ?string}  $data
     */
    private function storeOtherContact(Lead $lead, $file, array $data): LeadContactProof|JsonResponse
    {
        $mime = (string) $file->getMimeType();
        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf', 'text/plain'];
        if (! in_array($mime, $allowed, true) && ! str_starts_with($mime, 'audio/') && ! in_array($mime, ['video/webm', 'video/mp4'], true)) {
            return response()->json(['message' => 'Upload a screenshot, PDF, text export or audio recording.'], 422);
        }
        $disk = getDisk();
        $ext = strtolower($file->getClientOriginalExtension() ?: ($file->extension() ?: 'bin'));
        $name = now()->toDateString().'-'.Str::uuid().'.'.preg_replace('/[^a-z0-9]/', '', $ext);
        $stored = Storage::disk($disk)->put(StoragePathPrefix::apply('lead-proofs/'.$name), file_get_contents($file->getRealPath()));
        if (! $stored) {
            return response()->json(['message' => 'Could not upload the file.'], 422);
        }

        $row = [
            'lead_id' => $lead->id,
            'channel' => $data['channel'],
            'account' => mb_substr($data['account'] !== '' ? $data['account'] : $data['contacted_who'], 0, 100),
            'disk' => $disk,
            'path' => $name,
            'mime' => $mime,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'created_by' => $this->actor(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('lead_contact_proofs', 'contacted_who')) {
            $row['contacted_who'] = mb_substr($data['contacted_who'], 0, 150);
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('lead_contact_proofs', 'note')) {
            $row['note'] = filled($data['note'] ?? null) ? mb_substr(trim((string) $data['note']), 0, 500) : null;
        }

        return LeadContactProof::query()->create($row);
    }

    public function showProof(LeadContactProof $proof)
    {
        abort_unless(Lead::query()->whereKey($proof->lead_id)->exists() || is_super_admin(), 404);
        $res = SeekableRecordingResponse::fromDisk($proof->disk, StoragePathPrefix::apply('lead-proofs/'.$proof->path), $proof->mime, $proof->path);
        $res->headers->set('X-Content-Type-Options', 'nosniff');

        return $res;
    }

    public function refreshAi(Lead $lead, LeadAiInsightService $ai): JsonResponse
    {
        $p = $this->tracked($lead, false);
        if (! $ai->enabled()) {
            return response()->json(['message' => 'AI is not configured.'], 422);
        }
        try {
            if ($p->step === C::CLOSED) {
                abort_unless(LeadProgressService::isManager(), 403);
                $ai->review($lead, $p);
            } else {
                $ai->refreshSummary($lead, $p, true);
            }
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'AI could not update this lead right now.'], 422);
        }

        return $this->ok('AI updated.');
    }

    public function board(Request $request)
    {
        abort_unless(LeadProgressService::ready(), 404);
        $step = (string) $request->query('step', '');
        $owner = (string) $request->query('owner', '');
        $overdue = $request->boolean('overdue');

        $base = LeadProgress::query()->where('lead_progress.step', '!=', C::CLOSED)
            ->join('leads', 'leads.id', '=', 'lead_progress.lead_id')
            ->whereNull('leads.deleted_at')
            ->where('leads.lead_type', Lead::TYPE_CUSTOMER);
        if ($owner !== '') {
            $base->where('leads.handled_by', $owner);
        }
        $counts = (clone $base)->selectRaw('lead_progress.step, count(*) as n')->groupBy('lead_progress.step')->pluck('n', 'step');
        $overdueCount = (clone $base)->where('leads.next_followup_at', '<', now())->count();

        $rows = (clone $base)
            ->when(isset(C::openSteps()[$step]), fn ($q) => $q->where('lead_progress.step', $step))
            ->when($overdue, fn ($q) => $q->where('leads.next_followup_at', '<', now()))
            ->select('lead_progress.*')
            ->with('lead')
            ->orderByRaw('leads.next_followup_at is null')
            ->orderBy('leads.next_followup_at')
            ->paginate(50)->withQueryString();

        $owners = $this->names(Lead::query()->whereIn('id', LeadProgress::query()->where('step', '!=', C::CLOSED)->select('lead_id'))->pluck('handled_by')->all());
        $names = $this->names($rows->getCollection()->pluck('lead.handled_by')->all());
        $service = $this->progress;

        return view('leadmanagement::admin.leads.progress.board', compact('rows', 'counts', 'overdueCount', 'step', 'owner', 'overdue', 'owners', 'names', 'service'));
    }

    public function reviews(Request $request)
    {
        abort_unless(LeadProgressService::ready(), 404);
        abort_unless(LeadProgressService::isManager(), 403);
        $status = (string) $request->query('status', 'flagged');
        if (! in_array($status, ['flagged', 'clear', 'reviewed', 'all'], true)) {
            $status = 'flagged';
        }
        $waivers = LeadProgress::query()->where('advance_status', 'waiver_requested')->where('step', '!=', C::CLOSED)
            ->whereHas('lead')->with('lead')->orderBy('waiver_requested_at')->get();
        $reviews = LeadAiReview::query()->whereHas('lead')->with('lead')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(20)->withQueryString();
        $counts = LeadAiReview::query()->whereHas('lead')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $progress = LeadProgress::query()->whereIn('lead_id', $reviews->getCollection()->pluck('lead_id'))->get()->keyBy('lead_id');
        $names = $this->names(array_merge(
            $waivers->pluck('waiver_requested_by')->all(),
            $reviews->getCollection()->pluck('lead.handled_by')->all(),
            $reviews->getCollection()->pluck('reviewed_by')->all(),
        ));

        return view('leadmanagement::admin.leads.progress.reviews', compact('waivers', 'reviews', 'counts', 'status', 'progress', 'names'));
    }

    public function resolveReview(Request $request, LeadAiReview $review): RedirectResponse
    {
        abort_unless(LeadProgressService::isManager(), 403);
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:500']]);
        $review->update(['status' => 'reviewed', 'reviewed_by' => $this->actor(), 'reviewed_at' => now(), 'review_note' => $data['review_note'] ?? null]);
        toastr()->success('Marked as reviewed.');

        return back();
    }

    public function report(Request $request)
    {
        abort_unless(LeadProgressService::ready(), 404);
        $parse = function ($v, Carbon $fallback) {
            try {
                return $v ? Carbon::parse($v) : $fallback;
            } catch (\Throwable) {
                return $fallback;
            }
        };
        $from = $parse($request->query('from'), now()->subDays(29))->startOfDay();
        $to = $parse($request->query('to'), now())->endOfDay();

        $closed = LeadProgress::query()->where('step', C::CLOSED)->whereBetween('closed_at', [$from, $to])->whereHas('lead')->with('lead.source')->get();
        $lost = $closed->whereIn('outcome', ['cancelled', 'non_responsive']);
        $reviews = LeadAiReview::query()->whereIn('lead_id', $closed->pluck('lead_id'))->get()->keyBy('lead_id');
        $reasons = LeadCancellationReason::query()->pluck('name', 'id');
        $options = LeadReasonFollowupOption::query()->whereIn('id', $lost->pluck('cancel_option_id')->filter()->unique())->pluck('name', 'id');

        $outcomes = $closed->countBy('outcome')->sortDesc();
        $causes = $lost->groupBy(fn ($p) => $p->outcome === 'non_responsive' ? 'Non-responsive' : ($reasons[$p->cancel_reason_id] ?? 'Unknown'))
            ->map(fn ($g) => ['count' => $g->count(), 'subs' => $g->filter(fn ($p) => $p->cancel_option_id)->countBy(fn ($p) => $options[$p->cancel_option_id] ?? 'Other')->sortDesc()])
            ->sortByDesc('count');
        $aiCauses = $lost->map(fn ($p) => $reviews->get($p->lead_id)?->cause)->filter()->countBy()->sortDesc();
        $lostSteps = $lost->countBy(fn ($p) => $p->closed_from_step ?: C::NEW)->sortDesc();
        $mismatches = $reviews->where('mismatch', true)->count();
        $postDiscussion = $lost->filter(fn ($p) => C::stepIndex($p->closed_from_step) >= C::stepIndex(C::DISCUSSION))->count();
        $preProvider = $lost->count() - $postDiscussion;
        $secondChecked = $lost->filter(fn ($p) => $p->second_provider_checked === true)->count();
        $offPlatform = $closed->where('off_platform_contact', true)->count();
        $slaMinutes = (int) config('leadmanagement.progress.first_contact_sla_minutes', 15);
        $slaMissed = $closed->filter(fn ($p) => $p->hours_to_first_contact !== null && ($p->hours_to_first_contact * 60) > $slaMinutes)->count();
        $priced = $closed->filter(fn ($p) => $p->quoted_price && $p->customer_budget);
        $gapByCategory = [];
        foreach ($priced as $p) {
            $data = app(LeadProgressService::class)->customerData($p->lead);
            $catId = (string) ($data['service_category'] ?? '');
            $svcId = (string) ($data['service_name'] ?? $data['service_subcategory'] ?? '');
            $cat = $catId !== '' ? (\Modules\CategoryManagement\Entities\Category::withoutGlobalScopes()->whereKey($catId)->value('name') ?: 'Unknown') : 'Unknown';
            $svc = 'Unknown';
            if ($svcId !== '') {
                $svc = (string) (\Modules\ServiceManagement\Entities\Service::withoutGlobalScopes()->whereKey($svcId)->value('name')
                    ?: \Modules\CategoryManagement\Entities\Category::withoutGlobalScopes()->whereKey($svcId)->value('name')
                    ?: $svcId);
            }
            $key = $cat.' · '.$svc;
            $gapByCategory[$key][] = ((float) $p->quoted_price / (float) $p->customer_budget - 1) * 100;
        }
        $gapByCategory = collect($gapByCategory)->map(fn ($vals, $label) => ['label' => $label, 'count' => count($vals), 'median' => round(collect($vals)->median())])->sortByDesc('count')->values();
        $sourceSplit = ['ads' => ['booked' => 0, 'lost' => 0], 'direct' => ['booked' => 0, 'lost' => 0]];
        foreach ($closed as $p) {
            $source = strtolower((string) ($p->lead->source?->name ?? ''));
            $bucket = (str_contains($source, 'ad') || str_contains($source, 'ai') || str_contains($source, 'web') || str_contains($source, 'facebook') || str_contains($source, 'instagram')) ? 'ads' : 'direct';
            if ($p->outcome === 'booked') {
                $sourceSplit[$bucket]['booked']++;
            } elseif (in_array($p->outcome, ['cancelled', 'non_responsive'], true)) {
                $sourceSplit[$bucket]['lost']++;
            }
        }
        $priceGaps = $priced->map(fn ($p) => ['p' => $p, 'gap' => (float) $p->quoted_price - (float) $p->customer_budget, 'pct' => ((float) $p->quoted_price / (float) $p->customer_budget - 1) * 100])
            ->sortByDesc('pct')->values();
        $avgGap = fn ($set) => $set->isEmpty() ? null : round($set->avg('pct'));
        $gapSummary = [
            'booked' => $avgGap($priceGaps->filter(fn ($r) => $r['p']->outcome === 'booked')),
            'lost' => $avgGap($priceGaps->filter(fn ($r) => in_array($r['p']->outcome, ['cancelled', 'non_responsive'], true))),
        ];

        $stepEvents = LeadStepEvent::query()->where('kind', 'step')->where('step', '!=', C::CLOSED)->whereNotNull('ended_at')
            ->whereBetween('ended_at', [$from, $to])->get(['step', 'started_at', 'ended_at']);
        $durations = [];
        foreach (C::openSteps() as $key => $label) {
            $set = $stepEvents->where('step', $key)->filter(fn ($e) => $e->started_at);
            if ($set->isNotEmpty()) {
                $durations[$label] = ['count' => $set->count(), 'avg' => (int) $set->avg(fn ($e) => max(0, $e->ended_at->getTimestamp() - $e->started_at->getTimestamp()))];
            }
        }

        $attempts = LeadProviderAttempt::query()->whereBetween('created_at', [$from, $to])->get();
        $bookedProviders = $closed->where('outcome', 'booked')->countBy(fn ($p) => (string) ($p->discussion_provider_id ?: mb_strtolower((string) $p->discussion_provider_name)));
        $failedReason = LeadCancellationReason::query()->where('code', 'provider_failed')->value('id');
        $failedProviders = $lost->filter(fn ($p) => $failedReason && (int) $p->cancel_reason_id === (int) $failedReason)
            ->countBy(fn ($p) => (string) ($p->discussion_provider_id ?: mb_strtolower((string) $p->discussion_provider_name)));
        $providers = $attempts->groupBy(fn ($a) => (string) ($a->provider_id ?: mb_strtolower($a->provider_name)))->map(fn ($g, $k) => [
            'name' => $g->first()->provider_name,
            'tried' => $g->count(),
            'available' => $g->where('response', 'available')->count(),
            'unavailable' => $g->whereIn('response', C::providerUnavailableResponses())->count(),
            'dropped' => $g->where('response', 'dropped_out')->count(),
            'booked' => (int) ($bookedProviders[$k] ?? 0),
            'failed' => (int) ($failedProviders[$k] ?? 0),
        ])->sortByDesc('tried')->take(30)->values();

        $actions = LeadStepEvent::query()->where('kind', 'action')->whereIn('status', ['done', 'late'])->whereBetween('ended_at', [$from, $to])->get(['lead_id', 'status']);
        $open = LeadProgress::query()->where('step', '!=', C::CLOSED)->whereHas('lead')->with('lead:id,handled_by,next_followup_at')->get();
        $actionOwners = Lead::query()->whereIn('id', $actions->pluck('lead_id')->unique())->pluck('handled_by', 'id');
        $staff = [];
        $row = fn ($id) => ['id' => $id, 'open' => 0, 'overdue' => 0, 'done' => 0, 'late' => 0, 'booked' => 0, 'lost' => 0, 'mismatch' => 0, 'off_platform' => 0, 'second' => 0, 'sla_missed' => 0, 'closed' => 0];
        $key = fn ($id) => Lead::assigneeIsHuman($id) ? (string) $id : '';
        foreach ($open as $p) {
            $k = $key($p->lead->handled_by);
            $staff[$k] ??= $row($k);
            $staff[$k]['open']++;
            $staff[$k]['overdue'] += $p->lead->next_followup_at?->isPast() ? 1 : 0;
        }
        foreach ($actions as $a) {
            $k = $key($actionOwners[$a->lead_id] ?? null);
            $staff[$k] ??= $row($k);
            $staff[$k][$a->status]++;
        }
        foreach ($closed as $p) {
            $k = $key($p->lead->handled_by);
            $staff[$k] ??= $row($k);
            $staff[$k]['booked'] += $p->outcome === 'booked' ? 1 : 0;
            $staff[$k]['lost'] += in_array($p->outcome, ['cancelled', 'non_responsive'], true) ? 1 : 0;
            $staff[$k]['mismatch'] += $reviews->get($p->lead_id)?->mismatch ? 1 : 0;
            $staff[$k]['off_platform'] += $p->off_platform_contact ? 1 : 0;
            $staff[$k]['second'] += $p->second_provider_checked ? 1 : 0;
            $staff[$k]['sla_missed'] += ($p->hours_to_first_contact !== null && ($p->hours_to_first_contact * 60) > $slaMinutes) ? 1 : 0;
            $staff[$k]['closed']++;
        }
        $staff = collect($staff)->sortByDesc(fn ($s) => $s['open'] + $s['booked'] + $s['lost'])->values();
        $names = $this->names($staff->pluck('id')->all());

        return view('leadmanagement::admin.leads.progress.report', compact('from', 'to', 'closed', 'lost', 'outcomes', 'causes', 'aiCauses', 'lostSteps', 'mismatches', 'reviews', 'priceGaps', 'gapSummary', 'durations', 'providers', 'staff', 'names', 'postDiscussion', 'preProvider', 'secondChecked', 'offPlatform', 'slaMissed', 'gapByCategory', 'sourceSplit'));
    }

    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($i) => $i === null ? '' : (string) $i, $ids), fn ($i) => Lead::assigneeIsHuman($i))));
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->get(['id', 'first_name', 'last_name', 'email'])
            ->mapWithKeys(fn ($u) => [(string) $u->id => trim($u->first_name.' '.$u->last_name) ?: (string) $u->email])->all();
    }
}
