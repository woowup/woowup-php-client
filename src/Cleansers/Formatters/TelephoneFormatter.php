<?php

namespace WoowUp\Cleansers\Formatters;

use WoowUp\Cleansers\CharacterCleanser;

/**
 * Telephone-specific formatting and normalization
 *
 * Handles business logic specific to telephone numbers:
 * - Extract first number from multiple numbers
 * - Argentina-specific formatting (remove redundant "15" prefix)
 * - Orchestrate cleaning process using CharacterCleanser
 */
class TelephoneFormatter
{
    /**
     * @var CharacterCleanser
     */
    private $characterCleanser;

    const COUNTRY_CODE = [
        '54', '56', '57', '52', '51', '598', '595', '593', '58', '55', '591'
    ];

    private const LOCAL_FORMAT = [
        'COL' => ['code' => '57',  'local' => '/^(3\d{9}|60\d{8})$/'],
        'ECU' => ['code' => '593', 'local' => '/^0?(9\d{8}|[2-7]\d{7})$/'],
        'PAN' => ['code' => '507', 'local' => '/^(6\d{7}|[2-9]\d{6})$/'],
    ];

    private $countryIso3;

    /** COUNTRY_CODE plus the account's own code, so a code missing from that list is known only for that account. */
    private $countryCodes;

    public function __construct(?string $countryIso3 = null)
    {
        $this->characterCleanser = new CharacterCleanser();
        $this->countryIso3 = $countryIso3;
        $accountCode = self::LOCAL_FORMAT[$countryIso3]['code'] ?? null;
        $this->countryCodes = $accountCode === null ? self::COUNTRY_CODE : array_merge(self::COUNTRY_CODE, [$accountCode]);
    }

    /**
     * Cleans and normalizes a telephone number.
     *
     * Process:
     * 1. Extract the first valid number (handles separators, double numbers, etc.)
     * 2. Remove extensions (x101, ext 34, etc.)
     * 3. Convert "00" prefix to "+" (international dialing format)
     * 4. Remove duplicate country codes (e.g., +5656 → +56)
     * 5. Remove Argentina-specific "15" prefix after area codes
     * 6. Remove country-specific mobile prefixes (Argentina 9, Mexico 1)
     * 7. Keep only digits (and "+" if applicable)
     * 8. Remove the trunk "0" after the country code (e.g., +593 0 98... → +593 98...)
     *
     * @param string $telephone Raw telephone input
     * @return string Normalized telephone (digits only)
     */
    public function clean(string $telephone): string
    {
        if ($telephone === '') {
            return $telephone;
        }

        $telephone = $this->extractFirstValidNumber($telephone);
        $telephone = $this->removeExtension($telephone);
        $telephone = $this->removeDoubleZero($telephone);
        $telephone = $this->removeDuplicateCountryCode($telephone);
        $telephone = $this->removeArgentina15Prefix($telephone);

        return $this->removeTrunkZero($this->normalizeWithInternationalPrefix($telephone));
    }

    /**
     * Extracts the first valid telephone number from a given string.
     *
     * This method handles multiple numbers in a single string, separated
     * by common delimiters such as '/', ',', ';', '|', ' y ', or multiple spaces.
     * If two sequences of digits (8-15 digits each) appear without a clear separator,
     * only the first sequence is returned.
     *
     * @param string $telephone The input string potentially containing one or more phone numbers.
     * @return string The first valid telephone number found in the input.
     */
    private function extractFirstValidNumber(string $telephone): string
    {
        $telephone = trim($telephone);
        $parts = preg_split('/[\/,;|]|(\sy\s)|\s{2,}/', $telephone);
        $first = trim($parts[0] ?? $telephone);

        if (preg_match('/^(\d{8,15})\s+(\d{8,15})$/', $first, $m)) {
            return $m[1];
        }
        return $first;
    }

    /**
     * Removes duplicated country codes from international phone numbers.
     *
     * Examples:
     * +5454... → +54...
     * 5454... → 54...
     * +5656... → +56...
     * 5656... → 56...
     *
     * @param string $telephone Telephone with possible duplicate country code
     * @return string Telephone with duplicate removed
     */
    private function removeDuplicateCountryCode(string $telephone): string
    {
        if (empty($telephone)) return $telephone;

        $hasPlus = $telephone[0] === '+';
        $cleanNumber = $hasPlus ? substr($telephone, 1) : $telephone;

        $local = self::LOCAL_FORMAT[$this->countryIso3]['local'] ?? null;
        $accountCode = self::LOCAL_FORMAT[$this->countryIso3]['code'] ?? null;

        foreach ($this->countryCodes as $code) {
            if (strpos($cleanNumber, $code . $code) === 0) {
                if ($code === $accountCode && preg_match($local, substr($cleanNumber, strlen($code)))) {
                    continue;
                }
                $cleanNumber = substr($cleanNumber, strlen($code));
                return $hasPlus ? '+' . $cleanNumber : $cleanNumber;
            }
        }

        return $telephone;
    }


    /**
     * Remove Argentina-specific "15" prefix and replace with "11"
     *
     * @param string $telephone Original telephone number
     * @return string Telephone with "15" replaced by "11" or removed
     */
    public function removeArgentina15Prefix(string $telephone): string
    {
        return preg_replace('/(\d{2,4})[\s\-\(\)]*15[\s\-\(\)]+/', '$1', $telephone);
    }

    /**
     * Remove telephone extensions from the number
     *
     * Extensions are commonly written as:
     * - "x101", "x 101", "X101"
     * - "ext 34", "ext. 34", "extension 34"
     * - "#101", "# 101"
     *
     * Examples:
     * - "5712345678x101" → "5712345678"
     * - "5712345678 ext 34" → "5712345678"
     * - "5712345678 extension 101" → "5712345678"
     * - "5712345678#101" → "5712345678"
     * - "5712345678 x 101" → "5712345678"
     *
     * @param string $telephone Telephone with possible extension
     * @return string Telephone without extension
     */
    private function removeExtension(string $telephone): string
    {
        return preg_replace('/[\s\-]*(x|X|ext\.?|extension|#)[\s\-\.]*\d+$/i', '', $telephone);
    }


    /**
     * Removes leading "00" from international numbers if valid.
     *
     * Converts numbers starting with "00" to omit the prefix when
     * there are at least 10 digits, standardizing the format.
     *
     * Examples:
     * - "005491112345678" → "5491112345678"
     * - "00 54 911 1234 5678" → "54 911 1234 5678"
     *
     * @param string $telephone Input number
     * @return string Number without "00" prefix when applicable
     */
    private function removeDoubleZero(string $telephone): string
    {
        $telephone = trim($telephone);

        if (strpos($telephone, '00') !== 0) {
            return $telephone;
        }

        $digitsOnly = preg_replace('/[^0-9]/', '', $telephone);

        if (strlen($digitsOnly) >= 10) {
            return substr($telephone, 2);
        }

        return $telephone;
    }

    /**
     * Normalize telephone keeping international prefix (+)
     *
     * Useful when you need to preserve country codes.
     * Adds "+" prefix if the number starts with a valid country code.
     *
     * @param string $telephone Telephone to normalize
     * @return string Normalized telephone (digits and optional +)
     */
    public function normalizeWithInternationalPrefix(string $telephone): string
    {
        $telephone = trim($telephone);

        $telephone = $this->characterCleanser->removeFormatting($telephone);
        $telephone = $this->characterCleanser->keepDigitsAndPlus($telephone);

        if (strpos($telephone, '+') === 0) {
            return $telephone;
        }

        $withCode = $this->addCodeToLocalNumber($telephone);
        if ($withCode !== null) {
            return $withCode;
        }

        foreach ($this->countryCodes as $countryCode) {
            if (strpos($telephone, $countryCode) === 0) {
                return '+' . $telephone;
            }
        }

        return $telephone;
    }

    /**
     * Runs before the generic country-code check: an Ecuadorian landline "59812345" is not Uruguay's.
     * The shape is matched, not the length, so "5718472905" (Bogotá already with the code) is left alone.
     */
    private function addCodeToLocalNumber(string $telephone): ?string
    {
        $format = self::LOCAL_FORMAT[$this->countryIso3] ?? null;
        if ($format === null || !preg_match($format['local'], $telephone)) {
            return null;
        }

        return '+' . $format['code'] . $telephone;
    }

    /**
     * Removes the trunk "0" that some sources keep after the country code.
     *
     * No national number of the countries in COUNTRY_CODE starts with 0, so a 0 right after the
     * code is always the long-distance prefix:
     * - "+5930983029147" → "+593983029147" (Ecuador)
     * - "+5804121234567" → "+584121234567" (Venezuela)
     *
     * It only applies when at least 8 digits remain, so a short number that merely starts like a
     * country code is left as it was.
     *
     * @param string $telephone Telephone already normalized (digits and optional "+")
     * @return string Telephone without the trunk 0
     */
    private function removeTrunkZero(string $telephone): string
    {
        return preg_replace('/^\+(' . implode('|', $this->countryCodes) . ')0(\d{8,})$/', '+$1$2', $telephone);
    }

    /**
     * Remove country-specific mobile prefixes after country code
     *
     * Some countries add a mobile prefix after the country code that should be removed
     * for proper normalization:
     * - Argentina (+54): Remove the "9" after country code (e.g., +54 9 11... → +54 11...)
     * - Mexico (+52): Remove the "1" after country code (e.g., +52 1 55... → +52 55...)
     *
     * These prefixes are used for mobile numbers when dialing internationally but
     * should be removed when storing normalized numbers.
     *
     * Examples:
     * - "+54 9 11 1234-5678" → "+54 11 1234-5678" (Argentina)
     * - "+549111234567" → "+5411123456" (Argentina without spaces)
     * - "54 9 11 12345678" → "54 11 12345678" (Argentina without +)
     * - "+52 1 55 1234 5678" → "+52 55 1234 5678" (Mexico)
     * - "+521551234567" → "+52551234567" (Mexico without spaces)
     * - "52 1 55 12345678" → "52 55 12345678" (Mexico without +)
     * - "+56 9 1234 5678" → "+56 9 1234 5678" (Chile, no change - 9 is part of number)
     *
     * @param string $telephone Telephone with possible mobile prefix
     * @return string Telephone without mobile prefix
     */
    private function removeCountryMobilePrefixes(string $telephone): string
    {
        // Argentina: remove "9" after country code 54
        // +54 9, +549, 54 9, 549
        $telephone = preg_replace('/^(\+?54)[\s\-\(\)]*9[\s\-\(\)]*/', '$1', $telephone);

        // Mexico: remove "1" after country code 52
        // +52 1, +521, 52 1, 521
        $telephone = preg_replace('/^(\+?52)[\s\-\(\)]*1[\s\-\(\)]*/', '$1', $telephone);

        return $telephone;
    }
}

