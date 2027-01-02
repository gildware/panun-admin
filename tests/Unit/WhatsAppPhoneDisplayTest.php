<?php

namespace Tests\Unit;

use Modules\WhatsAppModule\Support\WhatsAppPhoneDisplay;
use PHPUnit\Framework\TestCase;

class WhatsAppPhoneDisplayTest extends TestCase
{
    public function test_indian_numbers_are_clipped_to_ten_digits(): void
    {
        $this->assertSame('8899181555', WhatsAppPhoneDisplay::format('918899181555'));
        $this->assertSame('8899181555', WhatsAppPhoneDisplay::format('+91 88991 81555'));
        $this->assertSame('8899181555', WhatsAppPhoneDisplay::format('8899181555'));
        $this->assertTrue(WhatsAppPhoneDisplay::isIndian('918899181555'));
        $this->assertSame('in', WhatsAppPhoneDisplay::countryIso('918899181555'));
    }

    public function test_uae_number_keeps_country_code_and_flag(): void
    {
        $this->assertFalse(WhatsAppPhoneDisplay::isIndian('971585788217'));
        $this->assertSame('ae', WhatsAppPhoneDisplay::countryIso('971585788217'));
        $this->assertSame('+971 58 578 8217', WhatsAppPhoneDisplay::format('971585788217'));
        $this->assertStringContainsString('iti__ae', WhatsAppPhoneDisplay::flagHtml('971585788217'));
        $this->assertStringNotContainsString('1585788217', WhatsAppPhoneDisplay::format('971585788217'));
        $title = WhatsAppPhoneDisplay::chatTitleHtml('971585788217', 'Sheikh Adnan (+971 58 578 8217)');
        $this->assertStringContainsString('wa-phone-name', $title);
        $this->assertStringContainsString('+971 58 578 8217', $title);
    }

    public function test_other_foreign_numbers_are_not_clipped(): void
    {
        $this->assertSame('+966 54 861 3184', WhatsAppPhoneDisplay::format('966548613184'));
        $this->assertSame('sa', WhatsAppPhoneDisplay::countryIso('966548613184'));
        $this->assertSame('+1 585 788 2177', WhatsAppPhoneDisplay::format('15857882177'));
        $this->assertSame('us', WhatsAppPhoneDisplay::countryIso('15857882177'));
    }

    public function test_truncated_non_indian_ten_digits_are_not_treated_as_india(): void
    {
        $this->assertFalse(WhatsAppPhoneDisplay::isIndian('1585788217'));
        $this->assertSame('1585788217', WhatsAppPhoneDisplay::format('1585788217'));
        $this->assertNull(WhatsAppPhoneDisplay::countryIso('1585788217'));
    }
}
