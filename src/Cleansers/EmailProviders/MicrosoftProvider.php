<?php

namespace WoowUp\Cleansers\EmailProviders;

use WoowUp\Cleansers\Tld\TldCorrector;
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

    // Typos of "com", bare ("hotmail.con") or before a country suffix ("hotmail.cpm.ar").
    const COM_TYPOS = ['', 'con', 'cmo', 'cpm', 'vom', 'comm', 'coom', 'cm', 'om', 'comcom'];

    const TLD_FIXES = [
        'com.com' => 'com',
        'com.ra'  => 'com.ar',
        'comar'   => 'com.ar',
    ];

    // Stricter than EmailCleanser::FREE_MAIL_TLD_PATTERN: Microsoft's only generic suffix is "com", and only
    // "com" or "co" go before a country, so anything else ("hotmail.net", "cim.ar") is no Microsoft domain.
    const TLD_PATTERN = '/^(com|[a-z]{2}|(com|co)\.[a-z]{2})$/';

    // Matched against whole labels, so unlike EmailCleanser::KNOWN_DOMAINS (a substring search) it can hold "aol".
    const OTHER_PROVIDERS = ['gmail', 'yahoo', 'aol', 'icloud', 'mac', 'protonmail', 'proton', 'zoho'];

    const EXTRA_GENERIC_TERMS = ['hotmail', 'outlook', 'sinhotmail', 'nohotmail'];

    private const GLUED_COM = 'com';

    /** @var array<string, string> */
    private $brandByVariant = [];
    /** @var array<string, true> */
    private $otherProviders;
    /** @var array|null */
    private $validators = null;

    /**
     * @param string[] $gmailVariants Gmail and its typos, so a Microsoft domain mixed with any of them is rejected
     */
    public function __construct(array $gmailVariants)
    {
        foreach (self::BRAND_VARIANTS as $brand => $variants) {
            foreach ($variants as $variant) {
                $this->brandByVariant[$variant] = $brand;
            }
        }

        $this->otherProviders = array_fill_keys(array_merge(self::OTHER_PROVIDERS, $gmailVariants), true);
    }

    public function canonicalDomain(string $emailDomain): ?string
    {
        [$brand, $gluedComs, $rest] = $this->parse($emailDomain);

        if ($brand === null) {
            return null;
        }

        $labels = array_merge(array_fill(0, $gluedComs, self::GLUED_COM), $rest) ?: [''];
        $tld = implode('.', $labels);

        if (isset(self::TLD_FIXES[$tld])) {
            $tld = self::TLD_FIXES[$tld];
        } elseif (count($labels) <= 2 && in_array($labels[0], self::COM_TYPOS, true)) {
            $labels[0] = self::GLUED_COM;
            $tld = implode('.', $labels);
        }

        if (!preg_match(self::TLD_PATTERN, $tld)) {
            return null;
        }

        return '@' . $brand . '.' . $tld;
    }

    /**
     * "@hotmial.c" -> "@hotmail.c", so the TldCorrector fixes the suffix as a provider's ("hotmail.com")
     * instead of as a company domain's ("hotmial.co").
     */
    public function withBrandFixed(string $emailDomain): string
    {
        [$brand, $gluedComs, $rest] = $this->parse($emailDomain);

        if ($brand === null || $gluedComs > 0) {
            return $emailDomain;
        }

        return '@' . implode('.', array_merge([$brand], $rest));
    }

    /**
     * A real country suffix is left alone: the TldCorrector's denylist would turn "hotmail.co" (Colombia)
     * into "hotmail.com".
     */
    public function finalizeDomain(string $domain, ?TldCorrector $tldCorrector): ?string
    {
        $suffix = substr($domain, strrpos($domain, '.') + 1);

        if ($tldCorrector === null || (strlen($suffix) === 2 && $tldCorrector->isRecognized($suffix))) {
            return $domain;
        }

        $result = $tldCorrector->correct($domain);

        return $result->isIrrecoverable ? null : $result->correctedDomain;
    }

    /**
     * A Microsoft brand next to another provider ("hotmail.yahoo.com") or to a second Microsoft brand
     * ("hotmail.outlook.com"): there is no telling which one the customer meant.
     */
    public function hasMixedDomains(string $domainPart): bool
    {
        $brands = [];
        $hasOther = false;

        foreach (preg_split('/[.@]/', mb_strtolower($domainPart), -1, PREG_SPLIT_NO_EMPTY) as $label) {
            [$brand] = $this->brandOf($label);
            if ($brand !== null) {
                $brands[$brand] = true;
            } elseif (isset($this->otherProviders[$label])) {
                $hasOther = true;
            }
        }

        return $brands !== [] && (count($brands) > 1 || $hasOther);
    }

    public function validators(): array
    {
        return $this->validators ??= array_merge(
            [new LengthValidator(3, 64), new LeadingLetterValidator()],
            EmailUserValidators::common(self::EXTRA_GENERIC_TERMS)
        );
    }

    /**
     * @return array{0: ?string, 1: int, 2: string[]} brand, "com"s glued to it, labels after it
     */
    private function parse(string $emailDomain): array
    {
        $labels = explode('.', trim(mb_strtolower(ltrim($emailDomain, '@')), " \t\n\r\0\x0B."));
        [$brand, $gluedComs] = $this->brandOf($labels[0]);

        return [$brand, $gluedComs, array_slice($labels, 1)];
    }

    /**
     * @return array{0: ?string, 1: int} brand ("hotmial" -> "hotmail") and how many "com"s were glued to it
     *                                   ("hotmailcomcom" -> 2)
     */
    private function brandOf(string $label): array
    {
        $gluedComs = 0;

        while (!isset($this->brandByVariant[$label])) {
            if (strlen($label) <= strlen(self::GLUED_COM) || substr($label, -strlen(self::GLUED_COM)) !== self::GLUED_COM) {
                return [null, 0];
            }

            $label = substr($label, 0, -strlen(self::GLUED_COM));
            $gluedComs++;
        }

        return [$this->brandByVariant[$label], $gluedComs];
    }
}
