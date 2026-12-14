<?php
namespace WoowUp\Cleansers;

use WoowUp\Cleansers\Formatters\TelephoneFormatter;
use WoowUp\Cleansers\Validators\GenericPhoneValidator;
use WoowUp\Cleansers\Validators\LengthValidator;
use WoowUp\Cleansers\Validators\NumericValidator;
use WoowUp\Cleansers\Validators\RepeatedValidator;
use WoowUp\Cleansers\Validators\SequenceValidator;

/**
 * Telephone number sanitizer and validator
 *
 * Process flow:
 * 1. Type validation and normalization
 * 2. Format and clean using TelephoneFormatter
 * 3. Validate using all validators
 * 4. Return sanitized number or false if invalid
 */
class TelephoneCleanser
{
    private $formatter;
    private $countrylessFormatter;
    private $formatterCountry = null;
    private $validators;

    /**
     * Initialize formatter and validators
     */
    public function __construct()
    {
        $this->countrylessFormatter = new TelephoneFormatter();
        $this->formatter = $this->countrylessFormatter;
        $this->validators = [
            new NumericValidator(),
            new LengthValidator(8, 15),
            new RepeatedValidator(5, true),
            new SequenceValidator(8, 6, true),
            new GenericPhoneValidator(),
        ];

        return $this;
    }

    /**
     * Sanitize telephone number
     *
     * Steps:
     * 1. Type validation and normalization
     * 2. Format and clean telephone
     * 3. Validate through all validators
     *
     * @param mixed $telephone Raw telephone input
     * @return string|false Returns sanitized telephone (digits only) or false on failure
     */
    public function sanitize($telephone)
    {
        if (!is_string($telephone) && !is_numeric($telephone)) {
            return false;
        }

        $telephone = (string) $telephone;
        $telephone = trim($telephone);

        if ($telephone === '') {
            return false;
        }

        if ($this->hasInvalidArithmeticOperators($telephone)) {
            return false;
        }

        // Cleansers are built with the client, before the caller can read the account country, so it is read on every call.
        $country = DataCleanser::getGlobalTelephoneCountry();
        if ($country !== $this->formatterCountry) {
            $this->formatter = $country === null ? $this->countrylessFormatter : new TelephoneFormatter($country);
            $this->formatterCountry = $country;
        }

        $cleanedTelephone = $this->formatter->clean($telephone);

        if ($cleanedTelephone === '') {
            return false;
        }

        $withoutAccountCode = $this->formatter !== $this->countrylessFormatter ? $this->countrylessFormatter->clean($telephone) : $cleanedTelephone;
        $valid = $withoutAccountCode === $cleanedTelephone
            ? $this->passesValidators($cleanedTelephone)
            : $this->passesValidatorsWithAddedCode(ltrim($withoutAccountCode, '+'), ltrim($cleanedTelephone, '+'));

        return $valid ? $cleanedTelephone : false;
    }

    /**
     * Check if telephone is valid
     *
     * @param mixed $telephone
     * @return bool
     */
    public function isValid($telephone): bool
    {
        return $this->sanitize($telephone) !== false;
    }

    /**
     * Check if telephone contains patterns that the API rejects
     *
     * These patterns cause the API to reject the entire request, so we need
     * to detect them early and skip processing entirely (no tags, no validation).
     *
     * @param mixed $telephone Telephone to check
     * @return bool True if contains API-rejected patterns, false otherwise
     */
    public function hasApiRejectedPatterns($telephone): bool
    {
        if (!is_string($telephone) && !is_numeric($telephone)) {
            return false;
        }

        $telephone = (string) $telephone;
        $telephone = trim($telephone);

        if ($telephone === '') {
            return false;
        }

        return $this->hasInvalidArithmeticOperators($telephone);
    }

    /**
     * Check if telephone contains invalid arithmetic operators
     *
     * @param string $telephone Telephone to check
     * @return bool True if contains invalid operators, false otherwise
     */
    private function hasInvalidArithmeticOperators(string $telephone): bool
    {
        if (preg_match('/\d\+\d/', $telephone)) {
            return true;
        }

        return false;
    }

    /**
     * The validators judge the number without the account's code: the "+" hides it from SequenceValidator and
     * the code can form a run of repeated digits with it. Only the length is the full number's, so a 7-digit
     * Panama landline is valid once it has its code.
     */
    private function passesValidatorsWithAddedCode(string $local, string $withCode): bool
    {
        if (!ctype_digit($local)) {
            return false;
        }

        foreach ($this->validators as $validator) {
            if (!$validator->validate($validator instanceof LengthValidator ? $withCode : $local)) {
                return false;
            }
        }

        return true;
    }

    private function passesValidators(string $telephone): bool
    {
        foreach ($this->validators as $validator) {
            if (!$validator->validate($telephone)) {
                return false;
            }
        }

        return true;
    }
}
