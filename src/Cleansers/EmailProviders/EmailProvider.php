<?php

namespace WoowUp\Cleansers\EmailProviders;

use WoowUp\Cleansers\Validators\ValidatorInterface;

interface EmailProvider
{
    /**
     * The provider's canonical "@domain" for an "@domain" it owns, typos fixed; null when it isn't its domain.
     */
    public function canonicalDomain(string $emailDomain): ?string;

    /**
     * @return ValidatorInterface[] run against the cleaned user (the part before "@")
     */
    public function validators(): array;
}
