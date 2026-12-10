<?php

namespace WoowUp\Cleansers\EmailProviders;

use WoowUp\Cleansers\Tld\TldCorrector;
use WoowUp\Cleansers\Validators\LengthValidator;

/**
 * Gmail. Every variant maps to "@gmail.com": unlike Microsoft, there is no domain per country.
 * Its typo extraction and mixed-domain check stay in EmailCleanser: they run before the domain is split.
 */
class GmailProvider implements EmailProvider
{
    const BRAND_VARIANTS = [
        'gmail' => [
            'gmail',
            'gamil', 'gmial', 'gmai', 'gmal', 'gnail', 'gmaul', 'gmaol', 'gmaiol', 'gmaik', 'gmaio',
            'gmeil', 'gmeel', 'gmel',
            'gmaill', 'gmil', 'ggmail', 'gmmail', 'gmailm',
            'gemail', 'gaiml', 'gail', 'gmailcom', 'gmailcomcom',
            'gamail', 'gimail', 'gmasil', 'gmnail', 'gamial', 'gmauil', 'gomail', 'gmsil',
            'gtmail', 'gmaqil', 'gmaail', 'gmiail', 'gmsail', 'gimai', 'gmaoil', 'gnmail',
            'gmayl', 'gmisl', 'gamaoil', 'gimeil', 'gma8il', 'gamcil', 'giimail', 'gimil',
            'gmaeil', 'gamlil', 'gfmail', 'gmia',
            // The only variants with an embedded dot: users who typed an extra "." inside
            // "gmail" (e.g. "g.mail.com"). Matched with strpos(), not a regex, so the dot
            // is literal and needs no escaping.
            'g.mail', 'gm.ail',
        ],
    ];

    const DOMAIN = '@gmail.com';

    /** @var array|null */
    private $validators = null;

    public function canonicalDomain(string $emailDomain): ?string
    {
        return $emailDomain === self::DOMAIN ? self::DOMAIN : null;
    }

    public function hasMixedDomains(string $domainPart): bool
    {
        return false;
    }

    public function withBrandFixed(string $emailDomain): string
    {
        return $emailDomain;
    }

    public function finalizeDomain(string $domain, ?TldCorrector $tldCorrector): ?string
    {
        return $domain;
    }

    public function validators(): array
    {
        return $this->validators ??= array_merge([new LengthValidator(6, 30)], EmailUserValidators::common());
    }
}
