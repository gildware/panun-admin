<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LeadManagement\Entities\Lead;
use Modules\WhatsAppModule\Services\WhatsAppLeadLifecycleService;
use Modules\WhatsAppModule\Support\LeadPhoneDisplay;
use Modules\WhatsAppModule\Support\WhatsAppPhoneDisplay;
use Tests\TestCase;

class LeadPhoneDisplayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('lead_type')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_users', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->nullable();
            $table->string('channel')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->nullable();
            $table->string('channel')->nullable();
            $table->timestamps();
        });

        LeadPhoneDisplay::resetCache();
    }

    public function test_stored_lead_phone_keeps_foreign_country_code_and_clips_indian(): void
    {
        $lifecycle = app(WhatsAppLeadLifecycleService::class);

        $this->assertSame('971585788217', $lifecycle->storedLeadPhone('971585788217'));
        $this->assertSame('8899181555', $lifecycle->storedLeadPhone('918899181555'));
        $this->assertSame('1585788217', $lifecycle->normalizeLeadPhone('971585788217'));
    }

    public function test_clipped_uae_lead_phone_recovers_full_number_and_flag(): void
    {
        DB::table('whatsapp_users')->insert([
            'phone' => '971585788217',
            'channel' => 'whatsapp',
            'name' => 'Sheikh Adnan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        LeadPhoneDisplay::warmup(['1585788217']);
        $this->assertSame('971585788217', LeadPhoneDisplay::resolve('1585788217'));
        $this->assertSame('+971 58 578 8217', LeadPhoneDisplay::format('1585788217'));
        $this->assertStringContainsString('iti__ae', LeadPhoneDisplay::html('1585788217'));
        $this->assertSame('+971585788217', LeadPhoneDisplay::copyValue('1585788217'));
    }

    public function test_indian_lead_phone_keeps_ten_digits_and_india_flag(): void
    {
        DB::table('whatsapp_users')->insert([
            'phone' => '918899181555',
            'channel' => 'whatsapp',
            'name' => 'Indian Customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame('8899181555', LeadPhoneDisplay::format('8899181555'));
        $this->assertSame('in', WhatsAppPhoneDisplay::countryIso(LeadPhoneDisplay::resolve('8899181555')));
        $this->assertStringContainsString('iti__in', LeadPhoneDisplay::html('8899181555'));
    }

    public function test_restore_writes_full_international_number_onto_clipped_lead(): void
    {
        DB::table('whatsapp_users')->insert([
            'phone' => '971585788217',
            'channel' => 'whatsapp',
            'name' => 'Sheikh Adnan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $lead = Lead::query()->create([
            'name' => 'Sheikh Adnan',
            'phone_number' => '1585788217',
            'lead_type' => 'customer',
        ]);

        $this->assertSame(1, LeadPhoneDisplay::restoreStoredInternationalPhones());
        $this->assertSame('971585788217', $lead->fresh()->phone_number);
    }
}
