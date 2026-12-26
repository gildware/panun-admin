<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\ProviderManagement\Services\ProviderOtherPhoneService;
use Tests\TestCase;

class ProviderOtherPhoneServiceTest extends TestCase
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

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('contact_person_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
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
            'id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
            'first_name' => 'Suhail',
            'last_name' => 'Dar',
            'phone' => '+916006263763',
            'user_type' => 'provider-admin',
            'provider_id' => '11111111-1111-1111-1111-111111111111',
        ]);

        DB::table('providers')->insert([
            'id' => '11111111-1111-1111-1111-111111111111',
            'user_id' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
            'company_name' => 'Suhail Ah Dar',
            'contact_person_name' => 'Suhail Ah Dar',
            'company_phone' => '+916006263763',
            'contact_person_phone' => '+916006263763',
        ]);
    }

    public function test_add_other_phone_links_matching_lead_and_resolves_owner(): void
    {
        DB::table('leads')->insert([
            'id' => 4178,
            'name' => 'Unknown',
            'phone_number' => '+919156336066',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(ProviderOtherPhoneService::class);
        $service->add('11111111-1111-1111-1111-111111111111', '9156336066');

        $display = $service->displayForProvider('11111111-1111-1111-1111-111111111111');
        $this->assertCount(1, $display);
        $this->assertSame('9156336066', $display[0]['phone_digits']);
        $this->assertSame(4178, $display[0]['linked_from_lead_id']);

        $owner = app(PartyPhoneDirectory::class)->findOwner('9156336066');
        $this->assertNotNull($owner);
        $this->assertSame(PartyAlternatePhone::OWNER_PROVIDER, $owner['owner_type']);
        $this->assertSame('11111111-1111-1111-1111-111111111111', $owner['owner_id']);
        $this->assertSame(['11111111-1111-1111-1111-111111111111'], $service->providerIdsMatchingSearch('9156336066'));
    }

    public function test_rejects_main_phone_and_numbers_owned_by_someone_else(): void
    {
        $service = app(ProviderOtherPhoneService::class);

        try {
            $service->add('11111111-1111-1111-1111-111111111111', '6006263763');
            $this->fail('Main phone should be rejected');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        DB::table('users')->insert([
            'id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            'first_name' => 'Other',
            'last_name' => 'Customer',
            'phone' => '+919000000001',
            'user_type' => 'customer',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $service->add('11111111-1111-1111-1111-111111111111', '9000000001');
    }

    public function test_remove_only_deletes_this_providers_other_phone(): void
    {
        $service = app(ProviderOtherPhoneService::class);
        $service->add('11111111-1111-1111-1111-111111111111', '9156336066');
        $service->remove('11111111-1111-1111-1111-111111111111', '9156336066');

        $this->assertSame([], $service->displayForProvider('11111111-1111-1111-1111-111111111111'));
        $this->assertNull(app(PartyPhoneDirectory::class)->findOwner('9156336066'));
    }
}
