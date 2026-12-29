<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\ProviderManagement\Entities\Provider;
use Modules\ProviderManagement\Services\ProviderDirectoryExcelExport;
use Tests\TestCase;

class ProviderDirectoryExcelExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Cache::flush();

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('phone')->nullable();
            $table->string('provider_admin_phone_digits')->nullable();
            $table->string('user_type')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('contact_person_phone')->nullable();
            $table->string('contact_phone_digits')->nullable();
            $table->string('district')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('party_alternate_phones', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type');
            $table->string('owner_id');
            $table->string('phone_digits');
            $table->unsignedBigInteger('linked_from_lead_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_provider_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('color', 7)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('whatsapp_provider_group_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('phone', 20);
            $table->string('name', 120)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function test_export_columns_include_district_other_phones_and_whatsapp_groups(): void
    {
        $export = new ProviderDirectoryExcelExport;
        $columns = $export->flatColumns();

        $this->assertArrayHasKey('district', $columns);
        $this->assertArrayHasKey('other_phones', $columns);
        $this->assertArrayHasKey('whatsapp_groups', $columns);
        $this->assertContains('district', $export->defaultKeys());
        $this->assertContains('whatsapp_groups', $export->defaultKeys());
    }

    public function test_value_rows_export_district_other_phones_and_whatsapp_groups(): void
    {
        $providerId = '11111111-1111-1111-1111-111111111111';
        $groupId = '22222222-2222-2222-2222-222222222222';

        DB::table('providers')->insert([
            'id' => $providerId,
            'company_name' => 'Valley Plumbing',
            'company_phone' => '+919800000001',
            'contact_person_phone' => '+919800000001',
            'district' => 'Srinagar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('party_alternate_phones')->insert([
            'owner_type' => PartyAlternatePhone::OWNER_PROVIDER,
            'owner_id' => $providerId,
            'phone_digits' => '9800000099',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_provider_groups')->insert([
            'id' => $groupId,
            'name' => 'Srinagar Providers',
            'color' => '#DBEAFE',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('whatsapp_provider_group_contacts')->insert([
            'id' => '33333333-3333-3333-3333-333333333333',
            'group_id' => $groupId,
            'phone' => '9800000099',
            'name' => 'Valley Plumbing',
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $provider = Provider::query()->findOrFail($providerId);
        $rows = (new ProviderDirectoryExcelExport)->valueRows(
            collect([$provider]),
            ['district', 'other_phones', 'whatsapp_groups']
        );

        $this->assertSame('Srinagar', $rows[0]['district']);
        $this->assertSame('+919800000099', $rows[0]['other_phones']);
        $this->assertSame('Srinagar Providers', $rows[0]['whatsapp_groups']);
    }
}
