<?php

namespace WoowUp\Cleansers\EmailProviders;

use WoowUp\Cleansers\Tld\TldCorrector;
use WoowUp\Cleansers\Validators\LengthValidator;

/**
 * Gmail's typo extraction and mixed-domain check stay in EmailCleanser: they run before the domain is split.
 */
class GmailProvider implements EmailProvider
{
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
