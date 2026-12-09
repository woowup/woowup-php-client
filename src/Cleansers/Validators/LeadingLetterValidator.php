<?php

namespace WoowUp\Cleansers\Validators;

/**
 * Microsoft only creates accounts whose user starts with a letter.
 */
class LeadingLetterValidator implements ValidatorInterface
{
    public function validate(string $input): bool
    {
        return preg_match('/^[a-z]/i', $input) === 1;
    }
}
