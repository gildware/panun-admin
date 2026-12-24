<?php

namespace Tests\Unit;

use App\Support\ProviderPhone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProviderPhoneTest extends TestCase
{
    #[DataProvider('sameNumberFormats')]
    public function test_every_notation_normalises_to_plus91_and_one_key(string $input): void
    {
        $this->assertSame('+919103926948', ProviderPhone::canonical($input));
        $this->assertSame('9103926948', ProviderPhone::last10($input));
        $this->assertTrue(ProviderPhone::isValidMobile($input));
    }

    public static function sameNumberFormats(): array
    {
        return [
            'bare 10 digits' => ['9103926948'],
            'with plus 91' => ['+919103926948'],
            'with 91 no plus' => ['919103926948'],
            'with spaces' => ['+91 91039 26948'],
            'with dashes' => ['+91-91039-26948'],
            'trunk zero' => ['09103926948'],
            'double zero' => ['00919103926948'],
            'padded' => ['  9103926948 '],
        ];
    }

    #[DataProvider('rejectedInputs')]
    public function test_unrecognisable_numbers_are_not_canonicalised(string $input): void
    {
        $this->assertNull(ProviderPhone::canonical($input));
        $this->assertFalse(ProviderPhone::isValidMobile($input));
    }

    public static function rejectedInputs(): array
    {
        return [
            'empty' => [''],
            'too short' => ['91039'],
            'too long' => ['9191039269481'],
            'other country code' => ['+449103926948 1'],
            'letters only' => ['abc'],
        ];
    }

    public function test_mobile_must_start_with_6_to_9(): void
    {
        $this->assertFalse(ProviderPhone::isValidMobile('+915103926948'));
        $this->assertFalse(ProviderPhone::isValidMobile('+910000000000'));
        $this->assertTrue(ProviderPhone::isValidMobile('+916000000000'));
    }

    public function test_is_canonical_only_accepts_the_stored_form(): void
    {
        $this->assertTrue(ProviderPhone::isCanonical('+919103926948'));
        $this->assertFalse(ProviderPhone::isCanonical('9103926948'));
        $this->assertFalse(ProviderPhone::isCanonical('919103926948'));
        $this->assertFalse(ProviderPhone::isCanonical('+91 9103926948'));
        $this->assertFalse(ProviderPhone::isCanonical(null));
    }

    public function test_last10_is_null_when_fewer_than_ten_digits(): void
    {
        $this->assertNull(ProviderPhone::last10('12345'));
        $this->assertNull(ProviderPhone::last10(null));
    }
}
