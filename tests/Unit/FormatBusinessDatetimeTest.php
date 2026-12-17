<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Tests\TestCase;

class FormatBusinessDatetimeTest extends TestCase
{
    public function test_formats_null_as_em_dash(): void
    {
        $this->assertSame('—', format_business_datetime(null));
    }

    public function test_formats_in_business_timezone(): void
    {
        config(['timezone' => 'Asia/Kolkata', 'app.timezone' => 'Asia/Kolkata']);

        // UTC instant 14:42 → 8:12pm IST
        $at = Carbon::parse('2026-12-01 14:42:38', 'UTC');

        $this->assertSame('01-Dec-2026 08:12pm', format_business_datetime($at, 'd-M-Y h:ia'));
    }

    public function test_falls_back_to_app_timezone_when_business_timezone_missing(): void
    {
        config(['timezone' => null, 'app.timezone' => 'Asia/Kolkata']);

        $at = Carbon::parse('2026-12-01 14:42:38', 'UTC');

        $this->assertSame('01-Dec-2026 08:12pm', format_business_datetime($at, 'd-M-Y h:ia'));
    }
}
