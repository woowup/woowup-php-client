<?php

namespace WoowUp\Cleansers\EmailProviders;

use WoowUp\Cleansers\EmailCleanser;
use WoowUp\Cleansers\Validators\LeadingLetterValidator;
use WoowUp\Cleansers\Validators\LengthValidator;

/**
 * Hotmail, Outlook, Live and MSN. The country suffix is kept ("hotmial.com.ar" -> "hotmail.com.ar"):
 * unlike Gmail, every brand has one domain per country.
 */
class MicrosoftProvider implements EmailProvider
{
    // live and msn get no typos on purpose: words that short would "fix" real domains.
    const BRAND_VARIANTS = [
        'hotmail' => [
            'hotmail', 'hotmial', 'hotmal', 'hotmai', 'hotmil', 'hotamil',
            'hotmali', 'hotmaill', 'hotmeil', 'hotmsil', 'hotnail', 'hotmaul',
            'hotmaik', 'homail', 'htmail', 'otmail', 'hormail', 'hoymail',
            'hitmail', 'hptmail', 'jotmail', 'hhotmail', 'hotrmail', 'hootmail',
        ],
        'outlook' => [
            'outlook', 'outlok', 'outloo', 'outlool', 'outlokk', 'outllok',
            'oulook', 'otlook', 'outook', 'putlook',
        ],
        'live' => ['live'],
        'msn'  => ['msn'],
    ];

    const TLD_FIXES = [
        ''        => 'com',
        'con'     => 'com',
        'cmo'     => 'com',
        'cpm'     => 'com',
        'vom'     => 'com',
        'comm'    => 'com',
        'coom'    => 'com',
        'cm'      => 'com',
        'om'      => 'com',
        'comcom'  => 'com',
        'com.com' => 'com',
        'con.ar'  => 'com.ar',
        'com.ra'  => 'com.ar',
        'comar'   => 'com.ar',
    ];

    const TLD_PATTERN = '/^[a-z]{2,3}(\.[a-z]{2})?$/';

    const OTHER_PROVIDERS = ['gmail', 'yahoo', 'aol', 'icloud', 'mac', 'protonmail', 'proton', 'zoho'];

    const EXTRA_GENERIC_TERMS = ['hotmail', 'outlook', 'sinhotmail', 'nohotmail'];

    public function canonicalDomain(string $emailDomain): ?string
    {
        $labels = explode('.', trim(mb_strtolower(ltrim($emailDomain, '@')), " \t\n\r\0\x0B."));
        [$brand, $gluedComs] = $this->brandOf($labels[0]);

        if ($brand === null) {
            return null;
        }

        $tld = implode('.', array_merge(array_fill(0, $gluedComs, 'com'), array_slice($labels, 1)));
        $tld = self::TLD_FIXES[$tld] ?? $tld;

        if (!preg_match(self::TLD_PATTERN, $tld)) {
            return null;
        }

        return '@' . $brand . '.' . $tld;
    }

    /**
     * "@hotmial.c" -> "@hotmail.c": only the brand, so the TldCorrector sees a provider it knows and fixes
     * the suffix as one ("hotmail.c" -> "hotmail.com", where a company domain would get ".co").
     */
    public function withBrandFixed(string $emailDomain): string
    {
        $labels = explode('.', ltrim($emailDomain, '@'));
        [$brand, $gluedComs] = $this->brandOf($labels[0]);

        if ($brand === null || $gluedComs > 0) {
            return $emailDomain;
        }

        $labels[0] = $brand;
        return '@' . implode('.', $labels);
    }

    /**
     * A Microsoft brand next to another provider ("hotmail.yahoo.com") or to a second Microsoft brand
     * ("hotmail.outlook.com"): there is no telling which one the customer meant.
     */
    public function hasMixedDomains(string $domainPart): bool
    {
        $otherProviders = array_merge(self::OTHER_PROVIDERS, EmailCleanser::GMAIL_DOMAINS);
        $brands = [];
        $hasOther = false;

        foreach (preg_split('/[.@]/', mb_strtolower($domainPart), -1, PREG_SPLIT_NO_EMPTY) as $label) {
            [$brand] = $this->brandOf($label);
            if ($brand !== null) {
                $brands[$brand] = true;
            } elseif (in_array($label, $otherProviders, true)) {
                $hasOther = true;
            }
        }

        return $brands !== [] && (count($brands) > 1 || $hasOther);
    }

    public function validators(): array
    {
        return array_merge(
            [new LengthValidator(3, 64), new LeadingLetterValidator()],
            EmailUserValidators::common(self::EXTRA_GENERIC_TERMS)
        );
    }

    /**
     * "hotmial" -> ["hotmail", 0]; a brand with "com" glued on ("hotmailcom", "hotmailcomcom") also
     * counts, returning how many.
     *
     * @return array{0: ?string, 1: int}
     */
    private function brandOf(string $label): array
    {
        $gluedComs = 0;

        while (true) {
            foreach (self::BRAND_VARIANTS as $brand => $variants) {
                if (in_array($label, $variants, true)) {
                    return [$brand, $gluedComs];
                }
            }

            if (strlen($label) <= 3 || substr($label, -3) !== 'com') {
                return [null, 0];
            }

            $label = substr($label, 0, -3);
            $gluedComs++;
        }
    }
}
