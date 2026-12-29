<?php

namespace Modules\AdminModule\Services\AiManager;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\LeadManagement\Entities\Lead;

class AiManagerIssuePresenter
{
    /** @var array<string, string> */
    private const WHY = [
        'lead.no_followup' => 'Nobody is reminded to contact this lead, so the customer can go cold.',
        'lead.followup_overdue' => 'The customer was due a callback. Contact them and log what happened.',
        'lead.never_contacted' => 'This lead has not been contacted yet. Make the first call or WhatsApp.',
        'lead.unassigned' => 'No employee owns this lead, so nobody is responsible for the next contact.',
        'lead.customer_missing_fields' => 'Provider hunting cannot start until these lead details are filled.',
        'lead.booked_without_booking' => 'The lead says booked, but the booking is not linked with this lead.',
        'lead.reschedule_loop' => 'The follow-up keeps moving without a real conversation. Call the customer.',
        'lead.stuck_unknown' => 'The lead was contacted, but the type is still Unknown. Set Customer or Provider.',
        'lead.provider_missing_fields' => 'This provider lead cannot move forward until the missing details are filled.',
        'lead.closed_without_reason' => 'The lead was closed without a reason, so the team cannot tell why.',
        'lead.open_but_has_booking' => 'A booking already exists, but the lead is still open.',
        'lead.hunting_stale' => 'Hunting has been open with no provider interest. Re-target or close it.',
        'lead.customer_not_hunting' => 'This customer lead is ready, but it is not on the Open Jobs Board.',
        'lead.provider_already_exists' => 'This phone already belongs to an approved provider. Close the lead.',
        'lead.provider_completed_no_provider' => 'Onboarding looks finished, but no provider account is linked.',
        'lead.low_quality_closed' => 'The closed lead is missing remarks or pipeline details the team needs later.',
        'booking.unassigned' => 'This active booking has no employee assigned to follow it.',
        'booking.no_provider_near_schedule' => 'The service time is close and no provider is assigned.',
        'booking.no_followup_scheduled' => 'No customer or provider follow-up is scheduled for this booking.',
        'booking.ongoing_too_long' => 'This booking has stayed ongoing longer than expected. Complete, hold, or reschedule it.',
        'booking.pending_cancellation_stale' => 'The customer asked to cancel and is still waiting for a decision.',
        'booking.verification_pending' => 'This booking is still unverified. Confirm the details with the customer.',
        'booking.offline_payment_pending' => 'An offline payment is waiting. Verify or deny it.',
        'booking.completed_unpaid' => 'The job is completed, but payment is still pending.',
        'booking.feedback_missing' => 'The booking is completed. Collect customer or provider feedback, or skip it if it is not needed.',
        'booking.missing_fields' => 'This booking is missing details the team needs to run the job.',
        'booking.reopen_unresolved' => 'This booking was reopened and is still unresolved.',
        'booking.followup_overdue' => 'A scheduled booking follow-up is overdue. Contact the customer or provider.',
        'booking.accepted_past_schedule' => 'The scheduled time has passed and the booking is still accepted.',
        'call.awaiting_callback' => 'A missed call has no callback logged. Call the customer back.',
        'call.answered_no_notes' => 'The call was answered, but no remarks were saved.',
        'call.unlinked' => 'This call is not linked to a lead or booking.',
        'whatsapp.human_waiting' => 'The customer asked to speak with a person and is still waiting for a reply.',
        'whatsapp.unread_inbound' => 'A customer WhatsApp message has not been opened yet.',
        'intake.web_provider_request_stale' => 'A provider request from the website is waiting for review.',
        'intake.app_custom_request_stale' => 'A custom request from the app is waiting for review.',
        'task.overdue' => 'This task is past its due date.',
        'task.no_assignee' => 'This task has nobody assigned.',
        'task.no_due_date' => 'This task has no due date, so it can be forgotten.',
        'provider.onboarding_pending' => 'A provider onboarding request is waiting for approve or deny.',
        'provider.change_request_pending' => 'A provider change request is waiting for a decision.',
        'provider.withdraw_pending' => 'A provider withdraw request is waiting for a decision.',
        'customer.duplicate_phone' => 'Two customers share the same phone number.',
        'customer.phone_format' => 'This customer phone number is not in the expected format.',
    ];

    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'zone' => 'Zone',
        'zone_id' => 'Zone',
        'area' => 'Area',
        'area_id' => 'Area',
        'service category' => 'Service category',
        'service_category' => 'Service category',
        'sub-category' => 'Sub-category',
        'service_subcategory' => 'Sub-category',
        'expected service date' => 'Expected service date',
        'estimated_service_at' => 'Expected service date',
        'job details' => 'Job details',
        'service_description' => 'Job details',
        'remarks' => 'Remarks',
        'district' => 'District',
        'district_id' => 'District',
        'zones' => 'Zones',
        'zone_ids' => 'Zones',
        'service_address_id' => 'Service address',
        'sub_category_id' => 'Sub-category',
    ];

    /**
     * @param  iterable<int, AiManagerFinding>  $findings
     * @return array<string, array<string, mixed>>
     */
    public function forFindings(iterable $findings): array
    {
        $items = Collection::make($findings instanceof Paginator ? $findings->items() : $findings)->values();
        if ($items->isEmpty()) {
            return [];
        }

        $context = $this->loadContext($items);
        $presented = [];
        foreach ($items as $finding) {
            $presented[(string) $finding->id] = $this->present($finding, $context);
        }

        return $presented;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function present(AiManagerFinding $finding, array $context = []): array
    {
        if ($context === []) {
            $context = $this->loadContext(collect([$finding]));
        }

        $ruleKey = (string) $finding->rule_key;
        $facts = [];
        $who = '';
        $phone = '';
        $record = $this->recordLabel($finding);
        $what = $this->plainProblem($finding);
        $summary = $what;
        $quote = '';
        $openUrl = app(AiManagerFindingService::class)->fixUrl($finding);
        $openLabel = 'Open record';

        if ($finding->entity_type === 'lead') {
            $lead = $context['leads'][(string) $finding->entity_id] ?? null;
            if ($lead) {
                $who = $this->leadName($lead);
                $phone = trim((string) ($lead->phone_number ?? ''));
                $record = 'Lead #'.$lead->id;
                $facts[] = ['label' => 'Lead type', 'value' => Lead::leadTypes()[$lead->lead_type] ?? ucfirst((string) $lead->lead_type)];
                if (! empty($lead->date_time_of_lead_received)) {
                    $facts[] = ['label' => 'Lead received', 'value' => $this->when($lead->date_time_of_lead_received)];
                }
                if (! empty($lead->next_followup_at)) {
                    $facts[] = ['label' => 'Current follow-up', 'value' => $this->when($lead->next_followup_at)];
                } elseif (in_array($ruleKey, ['lead.no_followup', 'lead.followup_overdue'], true)) {
                    $facts[] = ['label' => 'Current follow-up', 'value' => 'Not set'];
                }
                if (trim((string) ($lead->next_followup_reason ?? '')) !== '') {
                    $facts[] = ['label' => 'Follow-up reason', 'value' => $this->clip((string) $lead->next_followup_reason, 120)];
                }
                if (trim((string) ($lead->remarks ?? '')) !== '') {
                    $facts[] = ['label' => 'Lead remarks', 'value' => $this->clip((string) $lead->remarks, 140)];
                }
                $what = $this->withContact($who, $phone, $record, $this->plainProblem($finding));
                $summary = $this->plainProblem($finding);
                $openLabel = 'Open lead';
            }
        } elseif (in_array($finding->entity_type, ['booking', 'booking_followup'], true)) {
            $booking = $finding->entity_type === 'booking'
                ? ($context['bookings'][(string) $finding->entity_id] ?? null)
                : ($context['followup_bookings'][(string) $finding->entity_id] ?? null);
            $followup = $finding->entity_type === 'booking_followup'
                ? ($context['followups'][(string) $finding->entity_id] ?? null)
                : null;
            if ($booking) {
                [$who, $phone] = $this->bookingContact($booking, $context);
                $record = trim((string) ($booking->readable_id ?? '')) ?: 'Booking';
                $facts[] = ['label' => 'Booking', 'value' => $record];
                if ($who === '') {
                    $facts[] = ['label' => 'Customer', 'value' => 'Not linked on this booking'];
                }
                if (! empty($booking->booking_status)) {
                    $facts[] = ['label' => 'Status', 'value' => ucfirst(str_replace('_', ' ', (string) $booking->booking_status))];
                }
                if (! empty($booking->service_schedule)) {
                    $facts[] = ['label' => 'Scheduled', 'value' => $this->when($booking->service_schedule)];
                }
                if (trim((string) ($booking->service_description ?? '')) !== '') {
                    $facts[] = ['label' => 'Job details', 'value' => $this->clip((string) $booking->service_description, 140)];
                }
                if ($followup && ! empty($followup->date)) {
                    $facts[] = ['label' => 'Follow-up due', 'value' => $this->when($followup->date)];
                    if (! empty($followup->for)) {
                        $facts[] = ['label' => 'Follow-up for', 'value' => ucfirst((string) $followup->for)];
                    }
                }
                $what = $this->bookingWhat($finding, $booking, $who, $phone);
                $summary = $finding->rule_key === 'booking.feedback_missing'
                    ? 'This booking was completed. Customer or provider feedback is still missing.'
                    : $this->plainProblem($finding);
                $openLabel = 'Open booking';
            }
        } elseif ($finding->entity_type === 'whatsapp_user') {
            $user = $context['whatsapp'][(string) $finding->entity_id] ?? null;
            if ($user) {
                $who = trim((string) ($user->name ?? '')) ?: 'WhatsApp customer';
                $phone = trim((string) ($user->phone ?? ''));
                $record = 'WhatsApp chat';
                if (! empty($user->type)) {
                    $facts[] = ['label' => 'Chat type', 'value' => ucfirst(strtolower((string) $user->type))];
                }
                if ($ruleKey === 'whatsapp.human_waiting' && ! empty($user->human_support_requested_at)) {
                    $facts[] = ['label' => 'Asked for a person', 'value' => $this->when($user->human_support_requested_at)];
                    $facts[] = ['label' => 'Waiting', 'value' => Carbon::parse($user->human_support_requested_at)->diffForHumans(null, true)];
                }
                $message = $context['whatsapp_messages'][$phone] ?? null;
                if ($message) {
                    $quote = $this->clip((string) ($message->message_text ?? ''), 180);
                    if (! empty($message->created_at)) {
                        $facts[] = ['label' => 'Last customer message', 'value' => $this->when($message->created_at)];
                    }
                    if ($ruleKey === 'whatsapp.unread_inbound') {
                        $facts[] = ['label' => 'Message status', 'value' => empty($message->admin_seen_at) ? 'Unread' : 'Opened'];
                    }
                }
                $what = $this->whatsappWhat($finding, $who, $phone, $user, $quote);
                $summary = $this->whatsappSummary($finding, $user);
                $openLabel = 'Open chat';
                if ($phone !== '') {
                    try {
                        $openUrl = AiManagerFocus::url(
                            route('admin.whatsapp.conversations.index', [
                                'channel' => 'whatsapp',
                                'tab' => $ruleKey === 'whatsapp.human_waiting' ? 'human_support' : 'chats',
                                'phone' => $phone,
                            ]),
                            app(AiManagerFindingService::class)->focusKey($finding)
                        );
                    } catch (\Throwable) {
                        $openUrl = app(AiManagerFindingService::class)->fixUrl($finding);
                    }
                }
            }
        } elseif ($finding->entity_type === 'call') {
            $call = $context['calls'][(string) $finding->entity_id] ?? null;
            if ($call) {
                [$who, $phone] = $this->callContact($call, $context);
                $record = 'Call';
                if (! empty($call->started_at)) {
                    $facts[] = ['label' => 'Call time', 'value' => $this->when($call->started_at)];
                }
                if (! empty($call->outcome)) {
                    $facts[] = ['label' => 'Outcome', 'value' => ucfirst((string) $call->outcome)];
                }
                if (! empty($call->direction)) {
                    $facts[] = ['label' => 'Direction', 'value' => ucfirst((string) $call->direction)];
                }
                $what = $this->callWhat($finding, $who, $phone, $call);
                $summary = $finding->rule_key === 'call.awaiting_callback'
                    ? 'Missed call'.(! empty($call->started_at) ? ' at '.$this->when($call->started_at) : '').'. No callback is logged.'
                    : $this->plainProblem($finding);
                $openLabel = 'Open call';
            }
        } elseif ($finding->entity_type === 'provider') {
            $provider = $context['providers'][(string) $finding->entity_id] ?? null;
            if ($provider) {
                $who = trim((string) ($provider->company_name ?? '')) ?: 'Provider';
                $phone = trim((string) ($provider->company_phone ?? ''));
                $record = 'Provider';
                if (! empty($provider->created_at)) {
                    $facts[] = ['label' => 'Requested', 'value' => $this->when($provider->created_at)];
                }
                $what = $this->namedProblem($who, $phone, $this->plainProblem($finding));
                $summary = $this->plainProblem($finding);
                $openLabel = 'Open provider';
            }
        } elseif ($finding->entity_type === 'customer') {
            $customer = $context['users'][(string) $finding->entity_id] ?? null;
            if ($customer) {
                $who = $this->userName($customer);
                $phone = trim((string) ($customer->phone ?? ''));
                $record = 'Customer';
                $what = $this->namedProblem($who, $phone, $this->plainProblem($finding));
                $summary = $this->plainProblem($finding);
                $openLabel = 'Open customer';
            }
        } elseif ($finding->entity_type === 'task_ticket') {
            $ticket = $context['tasks'][(string) $finding->entity_id] ?? null;
            if ($ticket) {
                $who = trim((string) ($ticket->title ?? '')) ?: 'Task';
                $record = 'Task';
                if (! empty($ticket->end_date)) {
                    $facts[] = ['label' => 'Due', 'value' => $this->when($ticket->end_date)];
                }
                if (trim((string) ($ticket->description ?? '')) !== '') {
                    $facts[] = ['label' => 'Task details', 'value' => $this->clip((string) $ticket->description, 140)];
                }
                $what = $who.': '.$this->plainProblem($finding);
                $summary = $this->plainProblem($finding);
                $openLabel = 'Open task';
            }
        } elseif ($finding->entity_type === 'web_request') {
            $request = $context['requests'][(string) $finding->entity_id] ?? null;
            if ($request) {
                $who = trim((string) ($request->name ?? '')) ?: 'Request';
                $phone = trim((string) ($request->phone ?? $request->phone_number ?? ''));
                $record = 'Request';
                if (! empty($request->created_at)) {
                    $facts[] = ['label' => 'Received', 'value' => $this->when($request->created_at)];
                }
                if (trim((string) ($request->details ?? $request->description ?? '')) !== '') {
                    $facts[] = ['label' => 'Request details', 'value' => $this->clip((string) ($request->details ?? $request->description), 140)];
                }
                $what = $this->namedProblem($who, $phone, $this->plainProblem($finding));
                $summary = $this->plainProblem($finding);
                $openLabel = 'Open request';
            }
        }

        $missing = $this->missingFields((string) $finding->problem);
        if ($missing !== []) {
            $facts[] = ['label' => 'Missing details', 'value' => implode(', ', $missing)];
            if (str_contains(strtolower((string) $finding->problem), 'missing:')) {
                $what = $this->withContact($who, $phone, $record, 'Missing details: '.implode(', ', $missing).'.');
                $summary = 'Missing details: '.implode(', ', $missing).'.';
            }
        }

        $steps = $this->supportSteps($finding, $who, $phone, $quote, $openLabel);
        $openUrl = app(AiManagerFindingService::class)->withIssueParam($openUrl, (string) $finding->id);

        return [
            'who' => $who,
            'phone' => $phone,
            'record' => $record,
            'what' => $what !== '' ? $what : (string) $finding->problem,
            'summary' => $summary !== '' ? $summary : ($what !== '' ? $what : (string) $finding->problem),
            'why' => self::WHY[$ruleKey] ?? 'This record needs attention from support.',
            'facts' => $facts,
            'quote' => $quote,
            'steps' => $steps,
            'open_label' => $openLabel,
            'open_url' => $openUrl,
        ];
    }

    /**
     * @param  Collection<int, AiManagerFinding>  $findings
     * @return array<string, mixed>
     */
    private function loadContext(Collection $findings): array
    {
        $ids = fn (string $type) => $findings->where('entity_type', $type)->pluck('entity_id')->filter()->unique()->values()->all();

        $leadIds = $ids('lead');
        $bookingIds = $ids('booking');
        $followupIds = $ids('booking_followup');
        $whatsappIds = $ids('whatsapp_user');
        $callIds = $ids('call');
        $providerIds = $ids('provider');
        $customerIds = $ids('customer');
        $taskIds = $ids('task_ticket');
        $requestIds = $ids('web_request');

        $followups = [];
        if ($followupIds !== [] && Schema::hasTable('booking_followups')) {
            $followups = DB::table('booking_followups')->whereIn('id', $followupIds)->get()->keyBy(fn ($row) => (string) $row->id)->all();
            $bookingIds = array_values(array_unique(array_merge($bookingIds, array_map(fn ($row) => (string) $row->booking_id, $followups))));
        }

        $bookings = [];
        if ($bookingIds !== [] && Schema::hasTable('bookings')) {
            $bookings = DB::table('bookings')->whereIn('id', $bookingIds)->get()->keyBy(fn ($row) => (string) $row->id)->all();
            foreach ($bookings as $booking) {
                if (! empty($booking->customer_id)) {
                    $customerIds[] = (string) $booking->customer_id;
                }
                if (! empty($booking->lead_id)) {
                    $leadIds[] = (string) $booking->lead_id;
                }
            }
        }

        $followupBookings = [];
        foreach ($followups as $id => $followup) {
            $followupBookings[$id] = $bookings[(string) $followup->booking_id] ?? null;
        }

        $whatsapp = [];
        $whatsappMessages = [];
        if ($whatsappIds !== [] && Schema::hasTable('whatsapp_users')) {
            $numericIds = array_values(array_filter($whatsappIds, fn ($id) => ctype_digit((string) $id)));
            $phones = array_values(array_filter($whatsappIds, fn ($id) => ! ctype_digit((string) $id)));
            $query = DB::table('whatsapp_users');
            $query->where(function ($inner) use ($numericIds, $phones) {
                if ($numericIds !== []) {
                    $inner->whereIn('id', $numericIds);
                }
                if ($phones !== []) {
                    $method = $numericIds !== [] ? 'orWhereIn' : 'whereIn';
                    $inner->{$method}('phone', $phones);
                }
            });
            foreach ($query->get() as $row) {
                $whatsapp[(string) $row->id] = $row;
                $whatsapp[(string) $row->phone] = $row;
            }
            if (Schema::hasTable('whatsapp_messages')) {
                $phoneList = array_values(array_unique(array_filter(array_map(fn ($row) => (string) $row->phone, $whatsapp))));
                if ($phoneList !== []) {
                    $latest = DB::table('whatsapp_messages')
                        ->whereIn('phone', $phoneList)
                        ->where('direction', 'IN')
                        ->orderByDesc('created_at')
                        ->get();
                    foreach ($latest as $message) {
                        $phone = (string) $message->phone;
                        if (! isset($whatsappMessages[$phone])) {
                            $whatsappMessages[$phone] = $message;
                        }
                    }
                }
            }
        }

        $calls = $this->keyed('superfone_calls', $callIds);
        foreach ($calls as $call) {
            if (! empty($call->lead_id)) {
                $leadIds[] = (string) $call->lead_id;
            }
            if (! empty($call->customer_user_id)) {
                $customerIds[] = (string) $call->customer_user_id;
            }
        }

        return [
            'leads' => $this->keyed('leads', array_values(array_unique($leadIds))),
            'bookings' => $bookings,
            'followups' => $followups,
            'followup_bookings' => $followupBookings,
            'whatsapp' => $whatsapp,
            'whatsapp_messages' => $whatsappMessages,
            'calls' => $calls,
            'providers' => $this->keyed('providers', $providerIds, 'id'),
            'users' => $this->keyed('users', array_values(array_unique($customerIds)), 'id'),
            'tasks' => $this->keyed('task_tickets', $taskIds),
            'requests' => $this->keyed('web_provider_requests', $requestIds) + $this->keyed('app_custom_requests', $requestIds),
        ];
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, object>
     */
    private function keyed(string $table, array $ids, string $key = 'id'): array
    {
        if ($ids === [] || ! Schema::hasTable($table)) {
            return [];
        }

        return DB::table($table)->whereIn($key, $ids)->get()->keyBy(fn ($row) => (string) $row->{$key})->all();
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{0: string, 1: string}
     */
    private function bookingContact(object $booking, array $context): array
    {
        $customer = $context['users'][(string) ($booking->customer_id ?? '')] ?? null;
        if ($customer) {
            return [$this->userName($customer), trim((string) ($customer->phone ?? ''))];
        }
        $lead = $context['leads'][(string) ($booking->lead_id ?? '')] ?? null;
        if ($lead) {
            return [$this->leadName($lead), trim((string) ($lead->phone_number ?? ''))];
        }

        return ['', ''];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{0: string, 1: string}
     */
    private function callContact(object $call, array $context): array
    {
        $phone = trim((string) ($call->customer_phone ?? ''));
        $lead = $context['leads'][(string) ($call->lead_id ?? '')] ?? null;
        if ($lead) {
            return [$this->leadName($lead), $phone !== '' ? $phone : trim((string) ($lead->phone_number ?? ''))];
        }
        $customer = $context['users'][(string) ($call->customer_user_id ?? '')] ?? null;
        if ($customer) {
            return [$this->userName($customer), $phone !== '' ? $phone : trim((string) ($customer->phone ?? ''))];
        }

        return [$phone !== '' ? 'Caller' : '', $phone];
    }

    private function leadName(object $lead): string
    {
        $name = trim((string) ($lead->name ?? ''));
        if ($name === '' || strcasecmp($name, 'Unknown') === 0) {
            return 'Unnamed lead';
        }

        return $name;
    }

    private function userName(object $user): string
    {
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $name !== '' ? $name : 'Customer';
    }

    private function recordLabel(AiManagerFinding $finding): string
    {
        return match ($finding->entity_type) {
            'lead' => 'Lead #'.$finding->entity_id,
            'booking', 'booking_followup' => 'Booking',
            'whatsapp_user' => 'WhatsApp chat',
            'call' => 'Call',
            'provider' => 'Provider',
            'customer' => 'Customer',
            'task_ticket' => 'Task',
            'web_request' => 'Request',
            default => ucfirst(str_replace('_', ' ', (string) $finding->entity_type)),
        };
    }

    private function plainProblem(AiManagerFinding $finding): string
    {
        $problem = $this->stripLeadPrefix((string) $finding->problem);
        $missing = $this->missingFields((string) $finding->problem);
        if ($missing !== [] && str_contains(strtolower($problem), 'missing:')) {
            return 'Missing details: '.implode(', ', $missing).'.';
        }
        if ($finding->rule_key === 'lead.low_quality_closed' && preg_match('/score of (\d+).*below (\d+)/i', $problem, $match)) {
            return 'This closed lead is missing remarks or pipeline details. Quality score is '.$match[1].', and the team needs at least '.$match[2].'.';
        }

        return $problem;
    }

    private function namedProblem(string $who, string $phone, string $problem): string
    {
        $contact = trim($who.($phone !== '' ? ' ('.$phone.')' : ''));
        if ($contact === '') {
            return $problem;
        }
        if ($who !== '' && str_starts_with($problem, $who)) {
            return $contact.substr($problem, strlen($who));
        }

        return $contact.': '.$problem;
    }

    private function withContact(string $who, string $phone, string $record, string $problem): string
    {
        $contact = $who !== '' ? $who : $record;
        if ($phone !== '') {
            $contact .= ' ('.$phone.')';
        }
        if ($record !== '' && $who !== '') {
            $contact .= ', '.$record;
        }

        return trim($contact.': '.$problem);
    }

    private function bookingWhat(AiManagerFinding $finding, object $booking, string $who, string $phone): string
    {
        $bookingLabel = trim((string) ($booking->readable_id ?? '')) ?: 'This booking';
        $customer = $who !== '' ? $who.($phone !== '' ? ' ('.$phone.')' : '') : '';
        $scheduled = ! empty($booking->service_schedule) ? ' scheduled for '.$this->when($booking->service_schedule) : '';

        $detail = match ($finding->rule_key) {
            'booking.feedback_missing' => 'was completed'.($scheduled !== '' ? ' and'.$scheduled : '').'. Customer or provider feedback is still missing.',
            default => $this->plainProblem($finding),
        };

        if ($customer !== '') {
            return $bookingLabel.' for '.$customer.' '.$detail;
        }

        return $bookingLabel.' '.$detail;
    }

    private function whatsappSummary(AiManagerFinding $finding, object $user): string
    {
        if ($finding->rule_key === 'whatsapp.human_waiting') {
            $when = ! empty($user->human_support_requested_at) ? ' at '.$this->when($user->human_support_requested_at) : '';

            return 'Asked to speak with a person'.$when.' and has not received a reply.';
        }
        if ($finding->rule_key === 'whatsapp.unread_inbound') {
            return 'Sent a WhatsApp message that nobody has opened yet.';
        }

        return $this->plainProblem($finding);
    }

    private function whatsappWhat(AiManagerFinding $finding, string $who, string $phone, object $user, string $quote): string
    {
        $contact = $phone !== '' ? $who.' ('.$phone.')' : $who;
        if ($finding->rule_key === 'whatsapp.human_waiting') {
            $when = ! empty($user->human_support_requested_at) ? ' at '.$this->when($user->human_support_requested_at) : '';

            return $contact.' asked to speak with a person'.$when.' and has not received a reply.';
        }
        if ($finding->rule_key === 'whatsapp.unread_inbound') {
            return $contact.' sent a WhatsApp message that nobody has opened yet'.($quote !== '' ? '.' : '.');
        }

        return $contact.': '.$finding->problem;
    }

    private function callWhat(AiManagerFinding $finding, string $who, string $phone, object $call): string
    {
        $contact = $phone !== '' ? ($who !== '' ? $who.' ('.$phone.')' : $phone) : ($who !== '' ? $who : 'an unknown caller');
        $when = ! empty($call->started_at) ? ' at '.$this->when($call->started_at) : '';

        return match ($finding->rule_key) {
            'call.awaiting_callback' => 'Missed call from '.$contact.$when.'. No callback is logged.',
            default => $contact.$when.': '.$finding->problem,
        };
    }

    /**
     * @return list<string>
     */
    private function supportSteps(AiManagerFinding $finding, string $who, string $phone, string $quote, string $openLabel): array
    {
        $contact = $who !== '' ? $who : 'the customer';
        $withPhone = $phone !== '' ? $contact.' on '.$phone : $contact;
        $stored = array_values(array_filter(array_map('strval', $finding->fix_steps ?? [])));

        if ($finding->rule_key === 'whatsapp.human_waiting') {
            return [
                'Open the WhatsApp chat for '.$withPhone.'.',
                $quote !== '' ? 'Read their last message: "'.$quote.'"' : 'Read the latest messages.',
                'Reply to the customer and stay with the chat until it is handed back.',
            ];
        }
        if ($finding->rule_key === 'whatsapp.unread_inbound') {
            return [
                'Open the WhatsApp chat for '.$withPhone.'.',
                $quote !== '' ? 'Read the unread message: "'.$quote.'"' : 'Read the unread message.',
                'Reply if the customer needs help.',
            ];
        }

        $steps = [];
        if ($phone !== '' && ! in_array($finding->entity_type, ['task_ticket', 'provider'], true)) {
            $steps[] = 'Contact '.$withPhone.'.';
        }

        return array_values(array_unique(array_merge($steps, $stored)));
    }

    /**
     * @return list<string>
     */
    private function missingFields(string $problem): array
    {
        if (! preg_match('/Missing(?: details)?:\s*(.+)\.?$/i', $problem, $match)) {
            return [];
        }
        $parts = array_filter(array_map('trim', explode(',', rtrim($match[1], '.'))));
        $labels = [];
        foreach ($parts as $part) {
            $labels[] = self::FIELD_LABELS[strtolower($part)] ?? ucfirst($part);
        }

        return $labels;
    }

    private function stripLeadPrefix(string $problem): string
    {
        return trim((string) preg_replace('/^.*?\(#\d+(?:,[^)]*)?\):\s*/', '', $problem));
    }

    private function when(mixed $value): string
    {
        try {
            return Carbon::parse($value)->timezone(config('app.timezone'))->format('d M Y, g:i A');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function clip(string $value, int $limit): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
        if (mb_strlen($value) <= $limit) {
            return $value;
        }

        return rtrim(mb_substr($value, 0, $limit - 1)).'…';
    }
}
