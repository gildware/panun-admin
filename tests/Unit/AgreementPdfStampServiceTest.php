<?php

namespace Tests\Unit;

use Modules\Auth\Services\AgreementPdfStampService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Fpdi;

class AgreementPdfStampServiceTest extends TestCase
{
    public static function signatureFormats(): array
    {
        return [
            '16-bit RGB' => [16, false],
            '16-bit RGBA' => [16, true],
            '8-bit RGBA' => [8, true],
        ];
    }

    #[DataProvider('signatureFormats')]
    public function test_stamps_png_without_modifying_the_uploaded_signature(int $depth, bool $alpha): void
    {
        $service = new class extends AgreementPdfStampService {
            public function templatePath(): string
            {
                return __DIR__ . '/../../public/assets/admin-module/process-guide/training/PK_Revised_Agreement.pdf';
            }
        };

        $dir = sys_get_temp_dir() . '/agreement_test_' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        $signature = $dir . '/signature.png';
        $output = $dir . '/signed.pdf';
        $png = $this->signaturePng($depth, $alpha);

        try {
            file_put_contents($signature, $png);
            $service->stamp($signature, $output);

            $pdf = new Fpdi();
            $this->assertSame(6, $pdf->setSourceFile($output));
            $this->assertMatchesRegularExpression('~/Subtype /Image\s*/Width 3\s*/Height 1\b~', file_get_contents($output));
            $this->assertSame($png, file_get_contents($signature));
            $this->assertSame(['.', '..', 'signature.png', 'signed.pdf'], scandir($dir));
        } finally {
            foreach (glob($dir . '/*') as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    private function signaturePng(int $depth, bool $alpha): string
    {
        // GD only writes 8-bit PNGs, so build a scanline with a black stroke directly.
        $chunk = static fn (string $type, string $data): string =>
            pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $max = str_repeat("\xff", $depth / 8);
        $white = str_repeat($max, $alpha ? 4 : 3);
        $black = str_repeat("\0", 3 * $depth / 8) . ($alpha ? $max : '');

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', 3, 1, $depth, $alpha ? 6 : 2, 0, 0, 0))
            . $chunk('IDAT', gzcompress("\0" . $white . $black . $white))
            . $chunk('IEND', '');
    }
}
