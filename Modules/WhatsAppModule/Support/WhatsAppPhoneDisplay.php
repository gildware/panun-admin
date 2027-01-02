<?php

namespace Modules\WhatsAppModule\Support;

/**
 * WhatsApp inbox phone labels: clip only Indian mobiles; show full international
 * numbers for every other country.
 */
final class WhatsAppPhoneDisplay
{
    /**
     * Dial code => ISO2. Longest codes first so 971 wins over 97/9.
     *
     * @var array<string, string>
     */
    private const DIAL_ISO = [
        '211' => 'ss',
        '212' => 'ma',
        '213' => 'dz',
        '216' => 'tn',
        '218' => 'ly',
        '220' => 'gm',
        '221' => 'sn',
        '222' => 'mr',
        '223' => 'ml',
        '224' => 'gn',
        '225' => 'ci',
        '226' => 'bf',
        '227' => 'ne',
        '228' => 'tg',
        '229' => 'bj',
        '230' => 'mu',
        '231' => 'lr',
        '232' => 'sl',
        '233' => 'gh',
        '234' => 'ng',
        '235' => 'td',
        '236' => 'cf',
        '237' => 'cm',
        '238' => 'cv',
        '239' => 'st',
        '240' => 'gq',
        '241' => 'ga',
        '242' => 'cg',
        '243' => 'cd',
        '244' => 'ao',
        '245' => 'gw',
        '246' => 'io',
        '247' => 'ac',
        '248' => 'sc',
        '249' => 'sd',
        '250' => 'rw',
        '251' => 'et',
        '252' => 'so',
        '253' => 'dj',
        '254' => 'ke',
        '255' => 'tz',
        '256' => 'ug',
        '257' => 'bi',
        '258' => 'mz',
        '260' => 'zm',
        '261' => 'mg',
        '262' => 're',
        '263' => 'zw',
        '264' => 'na',
        '265' => 'mw',
        '266' => 'ls',
        '267' => 'bw',
        '268' => 'sz',
        '269' => 'km',
        '290' => 'sh',
        '291' => 'er',
        '297' => 'aw',
        '298' => 'fo',
        '299' => 'gl',
        '350' => 'gi',
        '351' => 'pt',
        '352' => 'lu',
        '353' => 'ie',
        '354' => 'is',
        '355' => 'al',
        '356' => 'mt',
        '357' => 'cy',
        '358' => 'fi',
        '359' => 'bg',
        '370' => 'lt',
        '371' => 'lv',
        '372' => 'ee',
        '373' => 'md',
        '374' => 'am',
        '375' => 'by',
        '376' => 'ad',
        '377' => 'mc',
        '378' => 'sm',
        '380' => 'ua',
        '381' => 'rs',
        '382' => 'me',
        '383' => 'xk',
        '385' => 'hr',
        '386' => 'si',
        '387' => 'ba',
        '389' => 'mk',
        '420' => 'cz',
        '421' => 'sk',
        '423' => 'li',
        '500' => 'fk',
        '501' => 'bz',
        '502' => 'gt',
        '503' => 'sv',
        '504' => 'hn',
        '505' => 'ni',
        '506' => 'cr',
        '507' => 'pa',
        '508' => 'pm',
        '509' => 'ht',
        '590' => 'gp',
        '591' => 'bo',
        '592' => 'gy',
        '593' => 'ec',
        '594' => 'gf',
        '595' => 'py',
        '596' => 'mq',
        '597' => 'sr',
        '598' => 'uy',
        '599' => 'cw',
        '670' => 'tl',
        '672' => 'nf',
        '673' => 'bn',
        '674' => 'nr',
        '675' => 'pg',
        '676' => 'to',
        '677' => 'sb',
        '678' => 'vu',
        '679' => 'fj',
        '680' => 'pw',
        '681' => 'wf',
        '682' => 'ck',
        '683' => 'nu',
        '685' => 'ws',
        '686' => 'ki',
        '687' => 'nc',
        '688' => 'tv',
        '689' => 'pf',
        '690' => 'tk',
        '691' => 'fm',
        '692' => 'mh',
        '850' => 'kp',
        '852' => 'hk',
        '853' => 'mo',
        '855' => 'kh',
        '856' => 'la',
        '880' => 'bd',
        '886' => 'tw',
        '960' => 'mv',
        '961' => 'lb',
        '962' => 'jo',
        '963' => 'sy',
        '964' => 'iq',
        '965' => 'kw',
        '966' => 'sa',
        '967' => 'ye',
        '968' => 'om',
        '970' => 'ps',
        '971' => 'ae',
        '972' => 'il',
        '973' => 'bh',
        '974' => 'qa',
        '975' => 'bt',
        '976' => 'mn',
        '977' => 'np',
        '992' => 'tj',
        '993' => 'tm',
        '994' => 'az',
        '995' => 'ge',
        '996' => 'kg',
        '998' => 'uz',
        '20' => 'eg',
        '27' => 'za',
        '30' => 'gr',
        '31' => 'nl',
        '32' => 'be',
        '33' => 'fr',
        '34' => 'es',
        '36' => 'hu',
        '39' => 'it',
        '40' => 'ro',
        '41' => 'ch',
        '43' => 'at',
        '44' => 'gb',
        '45' => 'dk',
        '46' => 'se',
        '47' => 'no',
        '48' => 'pl',
        '49' => 'de',
        '51' => 'pe',
        '52' => 'mx',
        '53' => 'cu',
        '54' => 'ar',
        '55' => 'br',
        '56' => 'cl',
        '57' => 'co',
        '58' => 've',
        '60' => 'my',
        '61' => 'au',
        '62' => 'id',
        '63' => 'ph',
        '64' => 'nz',
        '65' => 'sg',
        '66' => 'th',
        '81' => 'jp',
        '82' => 'kr',
        '84' => 'vn',
        '86' => 'cn',
        '90' => 'tr',
        '91' => 'in',
        '92' => 'pk',
        '93' => 'af',
        '94' => 'lk',
        '95' => 'mm',
        '98' => 'ir',
        '1' => 'us',
        '7' => 'ru'
    ];

    public static function digits(?string $phone): string
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return '';
        }
        if (str_starts_with($raw, 'FB_') || str_starts_with($raw, 'IG_')) {
            return preg_replace('/\D+/', '', substr($raw, 3)) ?? '';
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    public static function isSocialId(?string $phone): bool
    {
        $raw = trim((string) $phone);

        return str_starts_with($raw, 'FB_') || str_starts_with($raw, 'IG_');
    }

    public static function indianNational(?string $phone): ?string
    {
        if (self::isSocialId($phone)) {
            return null;
        }

        $digits = self::digits($phone);
        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 14 && str_starts_with($digits, '0091')) {
            $digits = substr($digits, 4);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 10 && preg_match('/^[6-9]\d{9}$/', $digits) === 1) {
            return $digits;
        }

        return null;
    }

    public static function isIndian(?string $phone): bool
    {
        return self::indianNational($phone) !== null;
    }

    public static function countryIso(?string $phone): ?string
    {
        if (self::isSocialId($phone)) {
            return null;
        }
        if (self::isIndian($phone)) {
            return 'in';
        }

        $digits = self::digits($phone);
        // Country flags need a full international number. Bare 10-digit values are
        // either Indian mobiles (handled above) or incomplete, so skip guessing.
        if ($digits === '' || strlen($digits) <= 10) {
            return null;
        }

        foreach (self::DIAL_ISO as $dial => $iso) {
            if (str_starts_with($digits, (string) $dial) && strlen($digits) > strlen((string) $dial)) {
                return $iso;
            }
        }

        return null;
    }

    public static function format(?string $phone): string
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return '—';
        }

        if (self::isSocialId($raw)) {
            $digits = self::digits($raw);

            return $digits !== '' ? $digits : '—';
        }

        $indian = self::indianNational($raw);
        if ($indian !== null) {
            return $indian;
        }

        $digits = self::digits($raw);
        if ($digits === '') {
            return '—';
        }

        if (strlen($digits) <= 10) {
            return $digits;
        }

        $iso = self::countryIso($raw);
        $dial = $iso !== null ? self::dialForIso($iso, $digits) : null;
        if ($dial === null) {
            return '+'.$digits;
        }

        $national = substr($digits, strlen($dial));

        return '+'.$dial.' '.self::groupNational($national);
    }

    public static function flagHtml(?string $phone): string
    {
        $iso = self::countryIso($phone);
        if ($iso === null || $iso === '') {
            return '';
        }

        return '<span class="wa-phone-flag iti__flag iti__'.e($iso).'" aria-hidden="true" title="'.e(strtoupper($iso)).'"></span>';
    }

    public static function html(?string $phone, ?string $text = null): string
    {
        $label = $text !== null && trim($text) !== '' ? $text : self::format($phone);

        return self::flagHtml($phone).'<span class="wa-phone-label">'.e($label).'</span>';
    }

    /**
     * Chat list/header title: keep the phone number fully visible and ellipsize the name.
     */
    public static function chatTitleHtml(?string $phone, ?string $displayLine = null): string
    {
        $number = self::format($phone);
        $line = trim((string) $displayLine);
        $name = '';
        $suffix = ' ('.$number.')';
        if ($line !== '' && $line !== $number) {
            $name = str_ends_with($line, $suffix) ? substr($line, 0, -strlen($suffix)) : $line;
        }

        $html = self::flagHtml($phone);
        if ($name !== '') {
            $html .= '<span class="wa-phone-name">'.e($name).'</span>';
            $html .= '<span class="wa-phone-number">('.e($number).')</span>';
        } else {
            $html .= '<span class="wa-phone-number">'.e($number).'</span>';
        }

        return $html;
    }

    private static function dialForIso(string $iso, string $digits): ?string
    {
        foreach (self::DIAL_ISO as $dial => $mapped) {
            if ($mapped === $iso && str_starts_with($digits, (string) $dial)) {
                return (string) $dial;
            }
        }

        foreach (self::DIAL_ISO as $dial => $mapped) {
            if (str_starts_with($digits, (string) $dial) && strlen($digits) > strlen((string) $dial)) {
                return (string) $dial;
            }
        }

        return null;
    }

    private static function groupNational(string $national): string
    {
        $len = strlen($national);
        if ($len === 9) {
            return substr($national, 0, 2).' '.substr($national, 2, 3).' '.substr($national, 5);
        }
        if ($len === 10) {
            return substr($national, 0, 3).' '.substr($national, 3, 3).' '.substr($national, 6);
        }
        if ($len === 8) {
            return substr($national, 0, 4).' '.substr($national, 4);
        }

        return $national;
    }
}