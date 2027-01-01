<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\PaymentModule\Entities\PaymentLink;
use Modules\PaymentModule\Services\PaymentLinkWhatsAppService;
use Tests\TestCase;

class PaymentLinkWhatsAppRecipientTest extends TestCase
{
    private PaymentLinkWhatsAppService $whatsapp;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('user_type')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type', 32)->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('party_alternate_phones', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 20);
            $table->string('owner_id', 36);
            $table->string('phone_digits', 20)->unique();
            $table->unsignedBigInteger('linked_from_lead_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        DB::table('users')->insert([
            [
                'id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
                'first_name' => 'Amina',
                'last_name' => 'Khan',
                'phone' => '+919876543210',
                'user_type' => 'customer',
            ],
            [
                'id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
                'first_name' => 'Other',
                'last_name' => 'Customer',
                'phone' => '+919811122233',
                'user_type' => 'customer',
            ],
        ]);

        DB::table('party_alternate_phones')->insert([
            'owner_type' => PartyAlternatePhone::OWNER_CUSTOMER,
            'owner_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
            'phone_digits' => '9000011111',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->whatsapp = app(PaymentLinkWhatsAppService::class);
    }

    public function test_recipient_choices_include_saved_other_customer_numbers(): void
    {
        $choices = $this->whatsapp->recipientChoices($this->customerLink());

        $this->assertSame('+919876543210', $choices['default_phone']);
        $this->assertSame(['+919000011111'], $choices['other_phones']);
    }

    public function test_new_other_number_is_saved_on_the_customer(): void
    {
        $link = $this->customerLink();

        $this->whatsapp->assertRecipientPhone($link, '9888877777');
        $this->whatsapp->rememberRecipientPhone($link, '9888877777');

        $this->assertTrue(
            PartyAlternatePhone::query()
                ->where('owner_type', PartyAlternatePhone::OWNER_CUSTOMER)
                ->where('owner_id', 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa')
                ->where('phone_digits', '9888877777')
                ->exists()
        );
        $this->assertContains('+919888877777', $this->whatsapp->recipientChoices($link)['other_phones']);
    }

    public function test_number_owned_by_another_customer_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->whatsapp->assertRecipientPhone($this->customerLink(), '9811122233');
    }

    private function customerLink(): PaymentLink
    {
        $link = new PaymentLink();
        $link->id = 'f29f8a4f-44a9-4f4e-8db6-14501fef38f6';
        $link->purpose = PaymentLink::PURPOSE_BOOKING;
        $link->payer_type = PaymentLink::PAYER_CUSTOMER;
        $link->payer_id = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';
        $link->payer_phone = '+919876543210';
        $link->status = PaymentLink::STATUS_PENDING;

        return $link;
    }
}
