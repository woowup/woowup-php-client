<?php

namespace WoowUp\Cleansers\EmailProviders;

use WoowUp\Cleansers\Validators\LengthValidator;

class GmailProvider implements EmailProvider
{
    const DOMAIN = '@gmail.com';

    public function canonicalDomain(string $emailDomain): ?string
    {
        return $emailDomain === self::DOMAIN ? self::DOMAIN : null;
    }

    public function validators(): array
    {
        return array_merge([new LengthValidator(6, 30)], EmailUserValidators::common());
    }
}
