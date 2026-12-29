<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\CustomerModule\Services\CustomerOtherPhoneService;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Tests\TestCase;

class CustomerOtherPhoneServiceTest extends TestCase
{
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
            $table->uuid('provider_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('contact_person_name')->nullable();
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
            'id' => 'cccccccc-cccc-cccc-cccc-cccccccccccc',
            'first_name' => 'Amina',
            'last_name' => 'Khan',
            'phone' => '+919876543210',
            'user_type' => 'customer',
        ]);
    }

    public function test_add_other_phone_saves_on_customer_and_resolves_owner(): void
    {
        $service = app(CustomerOtherPhoneService::class);
        $service->add('cccccccc-cccc-cccc-cccc-cccccccccccc', '9123456780');

        $display = $service->displayForCustomer('cccccccc-cccc-cccc-cccc-cccccccccccc');
        $this->assertCount(1, $display);
        $this->assertSame('9123456780', $display[0]['phone_digits']);

        $owner = app(PartyPhoneDirectory::class)->findOwner('9123456780');
        $this->assertNotNull($owner);
        $this->assertSame(PartyAlternatePhone::OWNER_CUSTOMER, $owner['owner_type']);
        $this->assertSame('cccccccc-cccc-cccc-cccc-cccccccccccc', $owner['owner_id']);
        $this->assertSame(['cccccccc-cccc-cccc-cccc-cccccccccccc'], $service->customerIdsMatchingSearch('9123456780'));
    }

    public function test_rejects_main_phone_and_numbers_owned_by_someone_else(): void
    {
        $service = app(CustomerOtherPhoneService::class);

        try {
            $service->add('cccccccc-cccc-cccc-cccc-cccccccccccc', '9876543210');
            $this->fail('Main phone should be rejected');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        DB::table('users')->insert([
            'id' => 'dddddddd-dddd-dddd-dddd-dddddddddddd',
            'first_name' => 'Other',
            'last_name' => 'Customer',
            'phone' => '+919000000001',
            'user_type' => 'customer',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $service->add('cccccccc-cccc-cccc-cccc-cccccccccccc', '9000000001');
    }

    public function test_ensure_saved_is_idempotent_for_existing_other_phone(): void
    {
        $service = app(CustomerOtherPhoneService::class);
        $service->add('cccccccc-cccc-cccc-cccc-cccccccccccc', '9123456780');
        $service->ensureSaved(
            PartyAlternatePhone::OWNER_CUSTOMER,
            'cccccccc-cccc-cccc-cccc-cccccccccccc',
            '9123456780'
        );

        $this->assertCount(1, $service->displayForCustomer('cccccccc-cccc-cccc-cccc-cccccccccccc'));
    }
}
