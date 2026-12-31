<?php

namespace Tests\Unit;

use Modules\LeadManagement\Support\LeadProgressCatalog as C;
use PHPUnit\Framework\TestCase;

class LeadProgressCatalogTest extends TestCase
{
    public function test_remark_error_requires_twenty_characters_and_rejects_weak_notes(): void
    {
        $this->assertNotNull(C::remarkError('too short'));
        $this->assertNotNull(C::remarkError('cnp'));
        $this->assertNotNull(C::remarkError('price issue'));
        $this->assertNull(C::remarkError('Customer said the total job price was too high after the quote.'));
    }

    public function test_price_reasons_need_quote_and_budget(): void
    {
        $this->assertTrue(C::needsPrice('price', 'The total job price was too high'));
        $this->assertTrue(C::needsPrice('price', 'Total job price'));
        $this->assertTrue(C::needsPrice('went_local', 'The customer found a cheaper local price'));
        $this->assertTrue(C::needsPrice('went_local', 'Found a cheaper local price'));
        $this->assertTrue(C::needsPrice('went_local', 'Cheaper local price'));
        $this->assertTrue(C::needsPrice('went_silent', 'The customer stopped answering after hearing the quote'));
        $this->assertTrue(C::needsPrice('went_silent', 'After hearing the quote'));
        $this->assertTrue(C::needsPrice('went_silent', 'After hearing quote'));
        $this->assertFalse(C::needsPrice('provider_unavailable', 'Every provider we tried was busy'));
    }

    public function test_staff_reasons_do_not_ask_them_to_admit_delay(): void
    {
        $this->assertArrayNotHasKey('our_delay', C::REASONS);
        $this->assertArrayHasKey('could_not_wait', C::REASONS);
        $this->assertArrayHasKey('our_delay', C::RETIRED_REASONS);
        $this->assertNotContains('Said they would call back', C::REASONS['went_silent']['options']);
        $this->assertNotContains('Service we do not offer', C::REASONS['unserviceable']['options']);
        $this->assertArrayHasKey('not_offered', C::REASONS);
        $this->assertSame('We do not provide this service', C::REASONS['not_offered']['name']);
    }

    public function test_cancel_followups_depend_on_the_reason(): void
    {
        $resolved = C::cancelNeeds('unserviceable', 'The customer is buying a new item instead');
        $this->assertFalse($resolved['discussion']);
        $this->assertFalse($resolved['second_provider']);
        $this->assertFalse($resolved['price']);

        $parts = C::cancelNeeds('unserviceable', 'The required parts were not available');
        $this->assertTrue($parts['parts']);

        $notOffered = C::cancelNeeds('not_offered');
        $this->assertTrue($notOffered['service']);
        $this->assertFalse($notOffered['parts']);

        $waitEarly = C::cancelNeeds('could_not_wait', 'The customer needed the job the same day', 0, C::FIND_PROVIDER);
        $this->assertFalse($waitEarly['discussion']);
        $this->assertTrue($waitEarly['timing']);

        $waitLate = C::cancelNeeds('could_not_wait', 'The slot we offered was later than the customer wanted', 0, C::FIND_PROVIDER);
        $this->assertTrue($waitLate['timing']);

        $waitFaster = C::cancelNeeds('could_not_wait', 'The customer found someone who could come sooner');
        $this->assertTrue($waitFaster['timing']);
        $this->assertTrue($waitFaster['who']);

        $price = C::cancelNeeds('price', 'The total job price was too high', 1, C::NEGOTIATION);
        $this->assertTrue($price['discussion']);
        $this->assertTrue($price['second_provider']);
        $this->assertTrue($price['price']);

        $priceEarly = C::cancelNeeds('price', 'The total job price was too high', 0, C::NEW);
        $this->assertFalse($priceEarly['discussion']);
        $this->assertFalse($priceEarly['second_provider']);
        $this->assertFalse($priceEarly['price']);

        $unavailable = C::cancelNeeds('provider_unavailable', 'Every provider we tried was busy');
        $this->assertFalse($unavailable['discussion']);
        $this->assertFalse($unavailable['min_providers']);
        $this->assertTrue($unavailable['providers']);

        $area = C::cancelNeeds('provider_unavailable', 'No provider covers this area');
        $this->assertTrue($area['area']);
        $this->assertTrue($area['providers']);
        $this->assertFalse($area['min_providers']);

        $buying = C::cancelNeeds('unserviceable', 'The customer is buying a new item instead');
        $this->assertTrue($buying['buying']);

        $done = C::cancelNeeds('unserviceable', 'The job was already done');
        $this->assertTrue($done['done_by']);

        $solved = C::cancelNeeds('unserviceable', 'The problem was solved after troubleshooting');
        $this->assertTrue($solved['solved']);

        $wrongFee = C::cancelNeeds('advance', 'The wrong amount was quoted');
        $this->assertTrue($wrongFee['fee']);
        $this->assertTrue($wrongFee['correct_fee']);

        $afterFee = C::cancelNeeds('went_silent', 'The customer stopped answering after the booking confirmation link');
        $this->assertTrue($afterFee['fee']);
        $this->assertTrue($afterFee['attempts']);

        $noShow = C::cancelNeeds('provider_failed', 'The provider did not show up');
        $this->assertTrue($noShow['providers']);
        $this->assertTrue($noShow['provider_due']);

        $deciding = C::cancelNeeds('went_silent', 'The customer stopped answering while deciding');
        $this->assertTrue($deciding['last_customer']);

        $localEarly = C::cancelNeeds('went_local', 'The customer needed the job sooner than we could do it', 0, C::FIND_PROVIDER);
        $this->assertFalse($localEarly['discussion']);
        $this->assertTrue($localEarly['timing']);
        $this->assertTrue($localEarly['who']);
        $this->assertTrue($localEarly['other_slot']);

        $localAfterProvider = C::cancelNeeds('went_local', 'The customer needed the job sooner than we could do it', 1, C::FIND_PROVIDER);
        $this->assertTrue($localAfterProvider['discussion']);
        $this->assertTrue($localAfterProvider['second_provider']);
    }

    public function test_staff_cancel_labels_name_who_did_what(): void
    {
        $this->assertContains('The customer found someone who could come sooner', C::REASONS['could_not_wait']['options']);
        $this->assertNotContains('Found someone faster', C::REASONS['could_not_wait']['options']);
        $this->assertSame('Which of these happened?', C::FOLLOWUP_LABEL);
    }

    public function test_provider_responses_are_specific_and_ask_next_available_time(): void
    {
        $this->assertSame('Busy with other work', C::PROVIDER_RESPONSES['busy']);
        $this->assertSame('Did not pick the call', C::PROVIDER_RESPONSES['no_answer']);
        $this->assertSame('Refused to take the work', C::PROVIDER_RESPONSES['refused']);
        $this->assertArrayNotHasKey('called', C::PROVIDER_RESPONSES);
        $this->assertSame('Spoke, waiting for their decision', C::providerResponseLabel('called'));
        $this->assertContains('called', C::providerResponseKeys('called'));
        $this->assertNotContains('called', C::providerResponseKeys());

        $this->assertTrue(C::providerNextAvailableRequired('busy'));
        $this->assertSame('When will they be free?', C::providerNextAvailable('busy')['label']);
        $this->assertTrue(C::providerNextAvailableRequired('no_answer'));
        $this->assertSame('When should we try again?', C::providerNextAvailable('no_answer')['label']);
        $this->assertTrue(C::providerNextAvailableRequired('available'));
        $this->assertSame('When can they provide the service?', C::providerNextAvailable('available')['label']);
        $this->assertTrue(C::providerNextAvailableRequired('call_later'));
        $this->assertFalse(C::providerAsksNextAvailable('refused'));
        $this->assertFalse(C::providerAsksNextAvailable('dropped_out'));
    }

    public function test_hold_followups_depend_on_the_reason(): void
    {
        $later = C::holdNeeds('customer_later', 'The customer asked us to call tomorrow');
        $this->assertTrue($later['said']);
        $this->assertTrue($later['followup']);
        $this->assertFalse($later['who_deciding']);
        $this->assertTrue($later['connected_required']);

        $away = C::holdNeeds('customer_later', 'The customer is travelling or away');
        $this->assertTrue($away['away_until']);

        $family = C::holdNeeds('waiting_decision', 'The customer is discussing with family');
        $this->assertTrue($family['who_deciding']);
        $this->assertTrue($family['waiting_on']);

        $quotes = C::holdNeeds('waiting_decision', 'The customer is comparing other quotes');
        $this->assertTrue($quotes['who_deciding']);

        $afterQuote = C::holdNeeds('waiting_decision', 'The customer needs time after hearing the quote');
        $this->assertTrue($afterQuote['price']);

        $provider = C::holdNeeds('waiting_provider', 'Waiting for the provider\'s quote');
        $this->assertTrue($provider['provider']);
        $this->assertTrue($provider['provider_said']);
        $this->assertTrue($provider['provider_reply_at']);

        $job = C::holdNeeds('job_not_ready', 'The site is not ready');
        $this->assertTrue($job['blocker']);
        $this->assertTrue($job['ready_at']);

        $pay = C::holdNeeds('waiting_payment', 'The customer asked for time to pay the booking amount');
        $this->assertTrue($pay['payment']);
        $this->assertTrue($pay['pay_at']);

        $missed = C::holdNeeds('not_reached', 'The customer did not pick the call');
        $this->assertTrue($missed['last_spoke']);
        $this->assertTrue($missed['attempts']);
        $this->assertFalse($missed['connected_required']);

        $providerBusy = C::providerHoldNeeds('provider_busy', 'Busy until a later date');
        $this->assertTrue($providerBusy['busy_until']);
        $this->assertTrue($providerBusy['said']);

        $docs = C::providerHoldNeeds('waiting_docs', 'Waiting for ID or documents');
        $this->assertTrue($docs['docs_needed']);
    }

    public function test_confirmation_flow_labels_cover_pay_now_and_pay_on_site(): void
    {
        $this->assertSame('Ready to pay now', C::ADVANCE['pay_now']);
        $this->assertSame('Pay on site visit', C::ADVANCE['pay_on_site']);
        $this->assertSame('QR sent', C::ADVANCE['qr_sent']);
        $this->assertContains('pay_on_site', C::confirmationSettledStatuses());
        $this->assertNotContains('pay_now', C::confirmationSettledStatuses());
        $this->assertNotContains('qr_sent', C::confirmationSettledStatuses());
    }
}
