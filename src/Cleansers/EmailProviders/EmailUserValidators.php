<?php

namespace WoowUp\Cleansers\EmailProviders;

use WoowUp\Cleansers\Validators\GenericEmailValidator;
use WoowUp\Cleansers\Validators\RepeatedValidator;
use WoowUp\Cleansers\Validators\SequenceValidator;
use WoowUp\Cleansers\Validators\ValidatorInterface;

class EmailUserValidators
{
    /**
     * @param string[] $extraGenericTerms
     * @return ValidatorInterface[]
     */
    public static function common(array $extraGenericTerms = []): array
    {
        return [
            new RepeatedValidator(6, false),
            new SequenceValidator(7, 6, false),
            new GenericEmailValidator($extraGenericTerms),
        ];
    }
}
