<?php

namespace Modules\LeadManagement\Support;

class LeadProgressCatalog
{
    public const NEW = 'new';
    public const QUALIFY = 'qualify';
    public const FIND_PROVIDER = 'find_provider';
    public const DISCUSSION = 'provider_discussion';
    public const NEGOTIATION = 'price_negotiation';
    public const CONFIRM = 'confirm_booking';
    public const CLOSED = 'closed';

    public const STEPS = [
        self::NEW => 'New',
        self::QUALIFY => 'Qualify',
        self::FIND_PROVIDER => 'Find provider',
        self::DISCUSSION => 'Provider discussion',
        self::NEGOTIATION => 'Price negotiation',
        self::CONFIRM => 'Confirm booking',
        self::CLOSED => 'Closed',
    ];

    public const NEXT_ACTIONS = [
        'call_customer' => 'Call the customer',
        'collect_details' => 'Collect job details',
        'find_provider' => 'Find a provider',
        'follow_up_provider' => 'Follow up with provider',
        'arrange_discussion' => 'Arrange provider discussion',
        'share_quote' => 'Share quote with customer',
        'follow_up_quote' => 'Follow up on quote',
        'site_visit_quote' => 'Quote after the site visit',
        'second_quote' => 'Get a second quote',
        'collect_advance' => 'Collect booking confirmation amount',
        'create_booking' => 'Create the booking',
        'other' => 'Other',
    ];

    public const DEFAULT_ACTION = [
        self::NEW => 'call_customer',
        self::QUALIFY => 'collect_details',
        self::FIND_PROVIDER => 'find_provider',
        self::DISCUSSION => 'arrange_discussion',
        self::NEGOTIATION => 'follow_up_quote',
        self::CONFIRM => 'collect_advance',
    ];

    public const WAITING_ON = [
        'staff' => 'Staff',
        'customer' => 'Customer',
        'provider' => 'Provider',
    ];

    public const URGENCY = [
        'same_day' => 'Same day',
        'next_day' => 'Next day',
        'this_week' => 'This week',
        'flexible' => 'Flexible',
    ];

    public const PROVIDER_RESPONSES = [
        'available' => 'Available to take the job',
        'busy' => 'Busy with other work',
        'no_answer' => 'Did not pick the call',
        'line_busy' => 'Line was busy',
        'switched_off' => 'Phone was switched off',
        'call_later' => 'Asked us to call later',
        'refused' => 'Refused to take the work',
        'dropped_out' => 'Dropped out after agreeing',
    ];

    public const PROVIDER_RESPONSE_LEGACY = [
        'called' => 'Spoke, waiting for their decision',
    ];

    public const PROVIDER_NEXT_AVAILABLE = [
        'available' => ['required' => true, 'label' => 'When can they provide the service?'],
        'busy' => ['required' => true, 'label' => 'When will they be free?'],
        'no_answer' => ['required' => true, 'label' => 'When should we try again?'],
        'line_busy' => ['required' => true, 'label' => 'When should we try again?'],
        'switched_off' => ['required' => true, 'label' => 'When should we try again?'],
        'call_later' => ['required' => true, 'label' => 'When should we call back?'],
        'called' => ['required' => true, 'label' => 'When should we follow up?'],
    ];

    public const CALL_RESPONSES = [
        'connected' => 'Connected',
        'no_answer' => 'Did not pick',
        'not_connected' => 'Cannot connect',
        'switched_off' => 'Switched off',
        'busy' => 'Busy',
        'disconnected_early' => 'Disconnected early',
    ];

    public const CONTACT_METHODS = [
        'call' => 'Call',
        'other' => 'Other',
        'not_contacted' => 'Did not contact',
    ];

    /** @return array<string, string> */
    public static function huntContactMethods(): array
    {
        return [
            'call' => 'Call',
            'other' => 'Other',
        ];
    }

    public static function quoteWaitCopy(?string $discussionMode): array
    {
        return match ($discussionMode) {
            'site_visit' => [
                'choice' => 'Not yet',
                'help' => 'Quote after the site visit',
                'save' => 'No price yet. Save this, then enter the amount after the provider checks the site.',
            ],
            'not_needed' => [
                'choice' => 'Not yet',
                'help' => 'Quote later if they need a price',
                'save' => 'No price yet. Save this if a quote is still coming.',
            ],
            default => [
                'choice' => 'Not yet',
                'help' => 'Provider has not quoted yet',
                'save' => 'No price yet. Save this, then enter the amount when the provider quotes.',
            ],
        };
    }

    public const DISCUSSION_MODES = [
        'relayed' => 'Relayed by staff',
        'conference' => 'Conference call',
        'direct_call' => 'Direct call',
        'site_visit' => 'Site visit',
        'not_needed' => 'Customer will book without talking',
    ];

    public const DISCUSSION_TALKED_MODES = [
        'relayed' => 'Relayed by staff',
        'conference' => 'Conference call',
        'direct_call' => 'Direct call',
        'site_visit' => 'Site visit',
    ];

    public const DISCUSSION_CHOICES = [
        'yes' => 'Yes, they talked',
        'not_yet' => 'Not yet',
        'book_direct' => 'Customer will book without talking',
    ];

    public const PRICE_COMPONENTS = [
        'total' => 'Total job',
        'visit_fee' => 'Visit / inspection fee',
        'daily' => 'Per day',
        'per_unit' => 'Per unit',
        'parts' => 'Parts',
    ];

    public const ADVANCE = [
        'not_asked' => 'Not asked',
        'pay_now' => 'Ready to pay now',
        'pay_on_site' => 'Pay on site visit',
        'qr_sent' => 'QR sent',
        'requested' => 'Payment link',
        'paid' => 'Payment received',
        'refused' => 'Does not want to pay',
        'waiver_requested' => 'Waiver requested',
        'waived' => 'Waived',
    ];

    /** @return list<string> */
    public static function confirmationSettledStatuses(): array
    {
        return ['paid', 'waived', 'pay_on_site'];
    }

    public const PROOF_CHANNELS = [
        'superfone' => 'Superfone',
        'official_whatsapp' => 'Official WhatsApp',
        'whatsapp_call' => 'WhatsApp Call',
        'company_whatsapp' => 'Secondary company WhatsApp',
        'whatsapp' => 'Other WhatsApp number',
        'direct' => 'Direct / SIM Call',
        'sim_call' => 'Direct / SIM Call',
        'walk_in' => 'Walk-in',
        'other' => 'Other',
    ];

    public const QUOTED_BY = [
        'staff' => 'PK staff (standard rate)',
        'provider_call' => 'Provider on call',
        'provider_visit' => 'Provider after site visit or on site',
    ];

    public const FEE_TYPES = [
        'advance' => 'Booking confirmation amount',
        'visit' => 'Visit / inspection fee',
    ];

    public const WEAK_REMARKS = ['cnp', 'price issue', 'pricing issue', 'cancelled', 'cancel', 'na', 'n/a', 'none', 'nil'];

    public const OFFICIAL_PHONE = '+91-8899881555';

    public const OUTCOMES = [
        'booked' => 'Booked',
        'cancelled' => 'Cancelled',
        'non_responsive' => 'Non-responsive',
        'future_customer' => 'Future customer',
        'invalid' => 'Invalid',
        'other' => 'Closed',
    ];

    public const FOLLOWUP_LABEL = 'Which of these happened?';

    public const OPTION_CHEAPER_LOCAL = ['The customer found a cheaper local price', 'Found a cheaper local price', 'Cheaper local price'];

    public const OPTION_AFTER_QUOTE = ['The customer stopped answering after hearing the quote', 'After hearing the quote', 'After hearing quote'];

    public const OPTION_AFTER_FEE_LINK = ['The customer stopped answering after the booking confirmation link', 'After the booking confirmation link', 'After booking confirmation link'];

    public const OPTION_AFTER_DISCUSSION = ['The customer stopped answering after talking with the provider', 'After talking with the provider', 'After provider discussion'];

    public const OPTION_COMPETITOR = ['The customer used another company', 'Used another company', 'Competitor company'];

    public const OPTION_WHO = [
        'The customer found someone who could come sooner',
        'Found someone faster',
        'The customer found a cheaper local price',
        'Found a cheaper local price',
        'Cheaper local price',
        'The customer used a known or regular worker',
        'Used a known or regular worker',
        'Known or regular worker',
        'The customer used another company',
        'Used another company',
        'Competitor company',
    ];

    public const OPTION_TIMING = [
        'The customer needed the job the same day',
        'Needed it the same day',
        'The slot we offered was later than the customer wanted',
        'The slot we offered was too late',
        'The customer found someone who could come sooner',
        'Found someone faster',
        'The customer needed the job sooner than we could do it',
        'Needed it sooner',
        'No provider could take a same-day slot',
        'Same-day slot was not available',
        'Same-day slot unavailable',
    ];

    public const OPTION_PARTS = [
        'The required parts were not available',
        'Parts were not available',
        'Parts unavailable',
    ];

    public const OPTION_DONE = [
        'The job was already done',
        'Job was already done',
        'Customer fixed it themselves',
    ];

    public const OPTION_BUYING = [
        'The customer is buying a new item instead',
        'Buying a new item instead',
        'Buying new instead',
    ];

    public const OPTION_TROUBLESHOOT = [
        'The problem was solved after troubleshooting',
        'Solved after troubleshooting',
        'Solved by troubleshooting',
    ];

    public const OPTION_AREA = [
        'No provider covers this area',
        'No provider in this area',
    ];

    public const OPTION_WRONG_FEE = [
        'The wrong amount was quoted',
        'Wrong amount was quoted',
    ];

    public const OPTION_NOSHOW = [
        'The provider did not show up',
        'Provider did not show up',
        'No-show',
    ];

    public const OPTION_MISQUOTE = [
        'The provider misquoted or behaved poorly',
        'Provider misquoted or behaved poorly',
        'Misquoted or poor behaviour',
    ];

    public const OPTION_PROVIDER_SILENT = [
        'The provider stopped responding',
        'Provider stopped responding',
        'Stopped responding',
    ];

    public const OPTION_DECIDING = [
        'The customer stopped answering while deciding',
        'Stopped answering while deciding',
    ];

    public const OPTION_OTHER_SLOT = [
        'The customer found someone who could come sooner',
        'Found someone faster',
        'The customer needed the job sooner than we could do it',
        'Needed it sooner',
    ];

    public const OPTION_DIRECT = [
        'The customer may have gone direct with the provider',
        'Customer may have gone direct with the provider',
        'Suspected direct bypass',
    ];

    public const DONE_BY = [
        'customer' => 'The customer did it themselves',
        'someone_else' => 'Someone else did it',
        'already_fixed' => 'It was already fixed when we called',
    ];

    public const SOLVED_BY = [
        'customer' => 'The customer',
        'family' => 'A family member or neighbour',
        'with_us' => 'We solved it on the call',
        'other' => 'Someone else',
    ];

    public const OPTION_CALL_BACK = ['Said they would call back'];

    public const OPTION_NOT_OFFERED = ['Service we do not offer'];

    public const REASONS = [
        'unserviceable' => [
            'name' => 'Customer no longer needs the service',
            'description' => 'The customer no longer wants this job done.',
            'options' => [
                'The job was already done',
                'The customer is buying a new item instead',
                'The required parts were not available',
                'The problem was solved after troubleshooting',
            ],
            'aliases' => [
                'The job was already done' => ['Job was already done', 'Customer fixed it themselves'],
                'The customer is buying a new item instead' => ['Buying a new item instead', 'Buying new instead'],
                'The required parts were not available' => ['Parts were not available', 'Parts unavailable'],
                'The problem was solved after troubleshooting' => ['Solved after troubleshooting', 'Solved by troubleshooting'],
            ],
        ],
        'not_offered' => [
            'name' => 'We do not provide this service',
            'description' => 'The customer asked for a service we do not provide.',
            'options' => [],
            'aliases' => [],
        ],
        'could_not_wait' => [
            'name' => 'Customer could not wait for our slot',
            'description' => 'The customer needed the job sooner than the time we could offer.',
            'options' => [
                'The customer needed the job the same day',
                'The slot we offered was later than the customer wanted',
                'The customer found someone who could come sooner',
            ],
            'aliases' => [
                'The customer needed the job the same day' => ['Needed it the same day'],
                'The slot we offered was later than the customer wanted' => ['The slot we offered was too late'],
                'The customer found someone who could come sooner' => ['Found someone faster'],
            ],
        ],
        'price' => [
            'name' => 'Customer found the price too high',
            'description' => 'The customer said the price we offered was too expensive.',
            'options' => [
                'The total job price was too high',
                'The visit or inspection fee was too high',
                'The daily or per-unit rate was too high',
                'The parts cost was too high',
            ],
            'aliases' => [
                'The total job price was too high' => ['Total job price'],
                'The visit or inspection fee was too high' => ['Visit or inspection fee', 'Visit / inspection fee'],
                'The daily or per-unit rate was too high' => ['Daily or per-unit rate'],
                'The parts cost was too high' => ['Parts cost'],
            ],
        ],
        'advance' => [
            'name' => 'Customer refused the booking amount or visit fee',
            'description' => 'The customer would not pay the booking confirmation amount or a visit fee.',
            'options' => [
                'The customer does not want to pay in advance',
                'The customer wants to pay on site',
                'The customer expected a free visit',
                'The wrong amount was quoted',
            ],
            'aliases' => [
                'The customer does not want to pay in advance' => ['Does not want to pay in advance', 'Trust issue'],
                'The customer wants to pay on site' => ['Wants to pay on site'],
                'The customer expected a free visit' => ['Expected a free visit'],
                'The wrong amount was quoted' => ['Wrong amount was quoted'],
            ],
        ],
        'provider_unavailable' => [
            'name' => 'No provider could take the job',
            'description' => 'We could not find a provider who could do this job.',
            'options' => [
                'No provider covers this area',
                'Every provider we tried was busy',
                'No provider could take a same-day slot',
                'Providers refused this job',
                'The job was too small for the providers',
            ],
            'aliases' => [
                'No provider covers this area' => ['No provider in this area'],
                'Every provider we tried was busy' => ['All providers busy'],
                'No provider could take a same-day slot' => ['Same-day slot was not available', 'Same-day slot unavailable'],
                'Providers refused this job' => ['Providers refused the job'],
                'The job was too small for the providers' => ['Job was too small for providers'],
            ],
        ],
        'provider_failed' => [
            'name' => 'Provider problem after discussion',
            'description' => 'A provider was already involved and then caused the customer to leave.',
            'options' => [
                'The provider backed out',
                'The provider did not show up',
                'The provider stopped responding',
                'The provider misquoted or behaved poorly',
                'The customer may have gone direct with the provider',
            ],
            'aliases' => [
                'The provider backed out' => ['Provider backed out', 'Backed out'],
                'The provider did not show up' => ['Provider did not show up', 'No-show'],
                'The provider stopped responding' => ['Provider stopped responding', 'Stopped responding'],
                'The provider misquoted or behaved poorly' => ['Provider misquoted or behaved poorly', 'Misquoted or poor behaviour'],
                'The customer may have gone direct with the provider' => ['Customer may have gone direct with the provider', 'Suspected direct bypass'],
            ],
        ],
        'went_local' => [
            'name' => 'Customer got the work done by someone else',
            'description' => 'The customer hired a local worker or another company instead of us.',
            'options' => [
                'The customer found a cheaper local price',
                'The customer needed the job sooner than we could do it',
                'The customer used a known or regular worker',
                'The customer used another company',
            ],
            'aliases' => [
                'The customer found a cheaper local price' => ['Found a cheaper local price', 'Cheaper local price'],
                'The customer needed the job sooner than we could do it' => ['Needed it sooner'],
                'The customer used a known or regular worker' => ['Used a known or regular worker', 'Known or regular worker'],
                'The customer used another company' => ['Used another company', 'Competitor company'],
            ],
        ],
        'went_silent' => [
            'name' => 'Customer stopped responding',
            'description' => 'The customer talked with us, then stopped answering.',
            'options' => [
                'The customer stopped answering after hearing the quote',
                'The customer stopped answering after the booking confirmation link',
                'The customer stopped answering after talking with the provider',
                'The customer stopped answering while deciding',
            ],
            'aliases' => [
                'The customer stopped answering after hearing the quote' => ['After hearing the quote', 'After hearing quote'],
                'The customer stopped answering after the booking confirmation link' => ['After the booking confirmation link', 'After booking confirmation link'],
                'The customer stopped answering after talking with the provider' => ['After talking with the provider', 'After provider discussion'],
                'The customer stopped answering while deciding' => ['Stopped answering while deciding'],
            ],
        ],
    ];

    public const RETIRED_REASONS = [
        'our_delay' => [
            'name' => 'Delay From Our Side',
            'description' => 'Our response or handover was too slow.',
        ],
    ];

    public static function openSteps(): array
    {
        return array_diff_key(self::STEPS, [self::CLOSED => true]);
    }

    public static function stepIndex(?string $step): int
    {
        $i = array_search($step, array_keys(self::STEPS), true);

        return $i === false ? 0 : (int) $i;
    }

    public static function stepLabel(?string $step): string
    {
        return self::STEPS[$step] ?? '—';
    }

    public static function confirmationMoney(): string
    {
        $amount = function_exists('booking_confirmation_amount_per_service')
            ? (float) booking_confirmation_amount_per_service()
            : 100.0;
        $decimals = abs($amount - round($amount)) < 0.001 ? 0 : 2;

        return '₹'.number_format($amount, $decimals);
    }

    public static function label(array $map, ?string $key): string
    {
        if ($key === null || $key === '') {
            return '—';
        }

        return $map[$key] ?? $key;
    }

    public static function callResponseLabel(?string $status): string
    {
        return self::label(self::CALL_RESPONSES, $status);
    }

    /**
     * @return array<string, string>
     */
    public static function providerResponseChoices(?string $current = null): array
    {
        $choices = self::PROVIDER_RESPONSES;
        if ($current && isset(self::PROVIDER_RESPONSE_LEGACY[$current])) {
            $choices = [$current => self::PROVIDER_RESPONSE_LEGACY[$current]] + $choices;
        }

        return $choices;
    }

    /**
     * @return list<string>
     */
    public static function providerResponseKeys(?string $current = null): array
    {
        return array_keys(self::providerResponseChoices($current));
    }

    public static function providerResponseLabel(?string $key): string
    {
        if ($key === null || $key === '') {
            return '—';
        }

        return self::PROVIDER_RESPONSES[$key]
            ?? self::PROVIDER_RESPONSE_LEGACY[$key]
            ?? $key;
    }

    /**
     * @return array{required: bool, label: string}|null
     */
    public static function providerNextAvailable(?string $response): ?array
    {
        if ($response === null || $response === '') {
            return null;
        }

        return self::PROVIDER_NEXT_AVAILABLE[$response] ?? null;
    }

    public static function providerAsksNextAvailable(?string $response): bool
    {
        return self::providerNextAvailable($response) !== null;
    }

    public static function providerNextAvailableRequired(?string $response): bool
    {
        return (bool) (self::providerNextAvailable($response)['required'] ?? false);
    }

    /**
     * @return list<string>
     */
    public static function providerUnavailableResponses(): array
    {
        return ['busy', 'refused', 'no_answer', 'line_busy', 'switched_off', 'call_later'];
    }

    /**
     * @return list<string>
     */
    public static function providerOpenResponses(): array
    {
        return ['no_answer', 'busy', 'line_busy', 'switched_off', 'call_later', 'called'];
    }

    public static function optionIs(?string $option, array $names): bool
    {
        return $option !== null && $option !== '' && in_array($option, $names, true);
    }

    public static function needsPrice(?string $code, ?string $option): bool
    {
        return $code === 'price'
            || self::optionIs($option, self::OPTION_CHEAPER_LOCAL)
            || self::optionIs($option, self::OPTION_AFTER_QUOTE);
    }

    /**
     * Follow-up questions for cancelling a lead, based on the chosen reason.
     *
     * @return array<string, bool>
     */
    public static function cancelNeeds(?string $code, ?string $option = null, int $providersTried = 0, ?string $step = null): array
    {
        $reachedProvider = $providersTried > 0 || self::stepIndex($step) >= self::stepIndex(self::DISCUSSION);
        $reachedTalk = $step === null
            ? true
            : (self::stepIndex($step) >= self::stepIndex(self::DISCUSSION) || $providersTried > 0);
        $reachedPrice = $step === null
            ? true
            : self::stepIndex($step) >= self::stepIndex(self::NEGOTIATION);
        $cheaperLocal = self::optionIs($option, self::OPTION_CHEAPER_LOCAL);
        $afterQuote = self::optionIs($option, self::OPTION_AFTER_QUOTE);
        $afterDiscussion = self::optionIs($option, self::OPTION_AFTER_DISCUSSION);
        $afterFeeLink = self::optionIs($option, self::OPTION_AFTER_FEE_LINK);

        $discussion = match ($code) {
            'price', 'advance' => $reachedTalk,
            'provider_failed' => true,
            'went_local' => $cheaperLocal || $reachedProvider,
            'went_silent' => $afterQuote || $afterDiscussion || $afterFeeLink,
            'could_not_wait' => $reachedProvider,
            default => false,
        };

        $secondProvider = match ($code) {
            'price', 'advance' => $reachedTalk,
            'provider_failed' => true,
            'went_local' => $cheaperLocal || $reachedProvider,
            'went_silent' => $afterQuote || $afterDiscussion,
            'could_not_wait' => $reachedProvider,
            default => false,
        };

        $who = self::optionIs($option, self::OPTION_WHO)
            || self::optionIs($option, ['The customer needed the job sooner than we could do it', 'Needed it sooner']);
        $providers = in_array($code, ['provider_unavailable', 'provider_failed'], true);

        return [
            'discussion' => $discussion,
            'provider' => $discussion || $code === 'provider_failed',
            'second_provider' => $secondProvider,
            'price' => self::needsPrice($code, $option) && ($reachedPrice || $code !== 'price' || $step === null),
            'fee' => $code === 'advance' || $afterFeeLink,
            'competitor' => self::optionIs($option, self::OPTION_COMPETITOR),
            'who' => $who,
            'timing' => self::optionIs($option, self::OPTION_TIMING),
            'parts' => self::optionIs($option, self::OPTION_PARTS),
            'attempts' => $code === 'went_silent',
            'min_providers' => false,
            'providers' => $providers,
            'done_by' => self::optionIs($option, self::OPTION_DONE),
            'buying' => self::optionIs($option, self::OPTION_BUYING),
            'solved' => self::optionIs($option, self::OPTION_TROUBLESHOOT),
            'area' => self::optionIs($option, self::OPTION_AREA),
            'correct_fee' => self::optionIs($option, self::OPTION_WRONG_FEE),
            'provider_due' => self::optionIs($option, self::OPTION_NOSHOW),
            'last_provider' => self::optionIs($option, self::OPTION_PROVIDER_SILENT),
            'correct_quote' => self::optionIs($option, self::OPTION_MISQUOTE),
            'last_customer' => self::optionIs($option, self::OPTION_DECIDING),
            'other_slot' => self::optionIs($option, self::OPTION_OTHER_SLOT),
            'direct_detail' => self::optionIs($option, self::OPTION_DIRECT),
            'service' => $code === 'not_offered' || self::optionIs($option, self::OPTION_NOT_OFFERED),
        ];
    }

    public static function cancelAnswer(?array $answers, string $key): string
    {
        $value = $answers[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    public static function remarkError(?string $remarks, int $min = 20): ?string
    {
        $text = trim((string) $remarks);
        if (mb_strlen($text) < $min) {
            return 'Write a short note of at least '.$min.' characters explaining what happened.';
        }
        if (in_array(mb_strtolower($text), self::WEAK_REMARKS, true)) {
            return 'Write what actually happened. Short notes like "cnp" or "price issue" are not enough.';
        }

        return null;
    }

    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }
        $m = intdiv(max(0, $seconds), 60);
        if ($m < 1) {
            return '<1m';
        }
        if ($m < 60) {
            return $m.'m';
        }
        $h = intdiv($m, 60);
        if ($h < 24) {
            return $h.'h '.($m % 60).'m';
        }

        return intdiv($h, 24).'d '.($h % 24).'h';
    }

    public const HOLD_FOLLOWUP_LABEL = 'Which of these happened?';

    public const HOLD_OPTION_FAMILY = ['The customer is discussing with family'];

    public const HOLD_OPTION_QUOTES = ['The customer is comparing other quotes'];

    public const HOLD_OPTION_AFTER_QUOTE = ['The customer needs time after hearing the quote'];

    public const HOLD_OPTION_AWAY = ['The customer is travelling or away'];

    public const HOLD_OPTION_SPECIFIC_DATE = ['The customer asked us to call on a later date'];

    public const HOLD_PAYMENT_TYPES = [
        'advance' => 'Booking confirmation amount',
        'visit' => 'Visit / inspection fee',
    ];

    public const HOLD_REASONS = [
        'customer_later' => [
            'name' => 'Customer asked us to wait',
            'description' => 'The customer asked us to pause and contact them later.',
            'options' => [
                'The customer asked us to call later today',
                'The customer asked us to call tomorrow',
                'The customer asked us to call on a later date',
                'The customer is travelling or away',
            ],
        ],
        'waiting_decision' => [
            'name' => 'Waiting for the customer to decide',
            'description' => 'The customer has not decided yet and asked for time.',
            'options' => [
                'The customer is comparing other quotes',
                'The customer is discussing with family',
                'The customer is waiting for budget or salary',
                'The customer needs time after hearing the quote',
            ],
        ],
        'waiting_provider' => [
            'name' => 'Waiting for a provider',
            'description' => 'A provider is involved and we are waiting on them.',
            'options' => [
                'Waiting for the provider to confirm they can take the job',
                'Waiting for the provider\'s quote',
                'Waiting for the provider site visit',
                'The provider asked us to wait',
            ],
        ],
        'job_not_ready' => [
            'name' => 'The job is not ready yet',
            'description' => 'The work cannot start until something else is ready.',
            'options' => [
                'The site is not ready',
                'The customer needs to buy parts first',
                'Waiting for permission or approval',
                'The job depends on other work finishing first',
            ],
        ],
        'waiting_payment' => [
            'name' => 'Waiting for a payment',
            'description' => 'The customer asked for time to pay, or payment is still being confirmed.',
            'options' => [
                'The customer asked for time to pay the booking amount',
                'The customer asked for time to pay the visit fee',
                'Waiting for payment to be confirmed',
            ],
        ],
        'not_reached' => [
            'name' => 'Could not reach the customer this time',
            'description' => 'We spoke with the customer before, and this follow-up did not connect.',
            'options' => [
                'The customer did not pick the call',
                'The customer has not replied on WhatsApp',
                'Someone else asked us to call later',
            ],
        ],
    ];

    public const PROVIDER_HOLD_REASONS = [
        'provider_later' => [
            'name' => 'Provider asked us to wait',
            'description' => 'The provider asked us to pause and contact them later.',
            'options' => [
                'The provider asked us to call later today',
                'The provider asked us to call tomorrow',
                'The provider asked us to call on a later date',
            ],
        ],
        'provider_busy' => [
            'name' => 'Provider is busy until later',
            'description' => 'The provider cannot continue until they are free.',
            'options' => [
                'Busy with other work today',
                'Busy until a later date',
                'Out of station until later',
            ],
        ],
        'waiting_docs' => [
            'name' => 'Waiting for documents or verification',
            'description' => 'We are waiting for papers, photos, or a verification step.',
            'options' => [
                'Waiting for ID or documents',
                'Waiting for photos of previous work',
                'Waiting for a verification callback',
            ],
        ],
        'not_reached' => [
            'name' => 'Could not reach the provider this time',
            'description' => 'We reached the provider before, and this follow-up did not connect.',
            'options' => [
                'The provider did not pick the call',
                'The provider has not replied on WhatsApp',
                'Someone else asked us to call later',
            ],
        ],
        'waiting_callback' => [
            'name' => 'Waiting for the provider to call back',
            'description' => 'The provider said they would call us back.',
            'options' => [
                'The provider said they would call later today',
                'The provider said they would call tomorrow',
                'The provider said they would call on a later date',
            ],
        ],
    ];

    /**
     * Follow-up questions for putting a customer lead on hold.
     *
     * @return array<string, bool>
     */
    public static function holdNeeds(?string $code, ?string $option = null): array
    {
        $family = self::optionIs($option, self::HOLD_OPTION_FAMILY);
        $quotes = self::optionIs($option, self::HOLD_OPTION_QUOTES);
        $afterQuote = self::optionIs($option, self::HOLD_OPTION_AFTER_QUOTE);
        $away = self::optionIs($option, self::HOLD_OPTION_AWAY);

        return [
            'said' => true,
            'followup' => true,
            'who_deciding' => $family || $quotes,
            'waiting_on' => $code === 'waiting_decision',
            'price' => $afterQuote,
            'provider' => $code === 'waiting_provider',
            'provider_said' => $code === 'waiting_provider',
            'provider_reply_at' => $code === 'waiting_provider',
            'blocker' => $code === 'job_not_ready',
            'ready_at' => $code === 'job_not_ready',
            'payment' => $code === 'waiting_payment',
            'pay_at' => $code === 'waiting_payment',
            'away_until' => $away,
            'last_spoke' => $code === 'not_reached',
            'connected_required' => $code !== 'not_reached',
            'attempts' => $code === 'not_reached',
        ];
    }

    /**
     * Follow-up questions for putting a provider lead on hold.
     *
     * @return array<string, bool>
     */
    public static function providerHoldNeeds(?string $code, ?string $option = null): array
    {
        return [
            'said' => true,
            'followup' => true,
            'busy_until' => $code === 'provider_busy',
            'docs_needed' => $code === 'waiting_docs',
            'last_spoke' => $code === 'not_reached',
            'callback_at' => $code === 'waiting_callback' || $code === 'provider_later',
        ];
    }

    public static function holdAnswer(?array $answers, string $key): string
    {
        return self::cancelAnswer($answers, $key);
    }

    public static function isHoldStatusName(?string $name): bool
    {
        return $name !== null && $name !== '' && str_contains(strtolower($name), 'hold');
    }
}
