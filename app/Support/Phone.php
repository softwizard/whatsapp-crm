<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/** Normalises any user-typed phone number to E.164 (+923001234567) for WhatsApp. */
class Phone
{
    /** @return array{e164: string, region: ?string}|null */
    public static function parse(?string $input, ?string $defaultRegion = null): ?array
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        // WhatsApp ids arrive without "+"; "00" is the international prefix in most countries.
        if (preg_match('/^\d{8,15}$/', $input) && $defaultRegion === null) {
            $input = '+'.$input;
        } elseif (str_starts_with($input, '00')) {
            $input = '+'.substr($input, 2);
        }

        $util = PhoneNumberUtil::getInstance();
        try {
            $number = $util->parse($input, $defaultRegion ? strtoupper($defaultRegion) : null);
        } catch (NumberParseException) {
            return null;
        }
        if (! $util->isPossibleNumber($number)) {
            return null;
        }

        return [
            'e164' => $util->format($number, PhoneNumberFormat::E164),
            // Fall back to the country code's main region for numbers outside known ranges.
            'region' => $util->getRegionCodeForNumber($number) ?? self::mainRegion($util, $number->getCountryCode()),
        ];
    }

    private static function mainRegion(PhoneNumberUtil $util, int $countryCode): ?string
    {
        $region = $util->getRegionCodeForCountryCode($countryCode);

        return $region === 'ZZ' ? null : $region;
    }
}
