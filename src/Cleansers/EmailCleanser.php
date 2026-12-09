<?php

namespace WoowUp\Cleansers;

use WoowUp\Cleansers\EmailProviders\EmailProvider;
use WoowUp\Cleansers\EmailProviders\GmailProvider;
use WoowUp\Cleansers\EmailProviders\MicrosoftProvider;
use WoowUp\Cleansers\Formatters\EmailFormatter;
use WoowUp\Cleansers\Tld\TldCorrector;

/**
 * Email sanitizer and validator
 *
 * Process flow:
 * 1. Type validation and normalization
 * 2. Strip a "mailto:" prefix and reject values holding several addresses
 * 3. Clean VTEX platform emails
 * 4. Extract and validate email parts (user and domain)
 * 5. Reject generic filler users (no@, nosesabe@... on any domain; test@, mail@, sin@... on free mail)
 * 6. Correct provider typos (Gmail; Microsoft when enabled) and validate the user with that provider's rules
 * 7. Return sanitized email, false if invalid, or INVALID_EMAIL if unrecoverable
 */
class EmailCleanser
{
    const GENERIC_TLDS    = ["com", "net", "org", "info", "edu", "gov", "mil"];
    const GEOGRAPHIC_TLDS = ["ar", "es", "co", "pe", "bo", "br", "fr", "do", "co.uk"];

    const GMAIL_DOMAINS = [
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
    ];

    const KNOWN_DOMAINS = [
        'hotmail', 'hot', 'outlook', 'yahoo', 'live', 'msn',
        'icloud', 'mac', 'protonmail', 'proton', 'zoho',
    ];

    const INVALID_EMAIL = 'noemail@noemail.com';

    // Marketplace-generated proxy addresses, not a real customer inbox.
    const INVALID_DOMAINS = ['@mail.mercadolibre.com'];

    // Filler users stores type when the customer gives no email ("no@mail.com", "nosesabe@hotmail.com").
    // Matched against the whole user, on any domain: they say "no email" and no real inbox is named
    // like that. Partial matches are GenericEmailValidator's job (Gmail only).
    const GENERIC_USERS = [
        'noemail', 'notiene', 'sincorreo', 'nomail', 'notemail', 'ninguno', 'nosesabe', 'nosabe',
        'noquiere', 'noquieredar', 'sinemail', 'sinmail', 'no', 'null', 'xxx', 'zzz',
        'nousa', 'nousamail', 'notienemail', 'noutiliza',
        'sindatos', 'sindato', 'noaplica',
    ];

    // Filler users that can also be a real mailbox on a company's own domain ("mail@empresa.com.ar",
    // "sin@sinergia.com.ar", "nada@" is a name too): only filler on a free mail provider
    // (FREE_MAIL_ROOTS) or when the domain repeats the user ("a@a.com").
    const GENERIC_FREE_MAIL_USERS = [
        'test', 'example', 'sample', 'dummy', 'fake', 'prueba', 'demo', 'aaa', '000', '111', '123',
        'mail', 'a', 'sin', 'nada',
    ];

    // Free mail providers: the domain's first label ("hotmail" in "@hotmail.com.ar"), followed only by a
    // TLD (FREE_MAIL_TLD_PATTERN), so a company subdomain like "@mail.empresa.com.ar" doesn't count.
    // Gmail typos need no entry: extractEmailParts() already turned them into "@gmail.com".
    const FREE_MAIL_ROOTS = [
        'gmail', 'hotmail', 'outlook', 'live', 'msn', 'yahoo', 'icloud', 'aol', 'protonmail', 'proton',
        'zoho', 'mail', 'hotmial', 'hotmal', 'hotmai', 'homail', 'hotamil', 'hotmil', 'yahooo', 'outlok',
    ];

    // What may follow a free provider's label: "com", "ru", "com.ar", "co.uk".
    const FREE_MAIL_TLD_PATTERN = '/^(com|net|org|[a-z]{2})(\.[a-z]{2,3})?$/';

    const MAILTO_PREFIX = 'mailto:';

    // An "@" followed by something that looks like a domain ("@hotmail.com", "@hotmail,com").
    // Two or more of these mean the value holds several addresses, not one address with a typo.
    const ADDRESS_PATTERN = '/@[^@\s]+[.,][a-z]{2,}/i';

    private $formatter;
    private $emailUser;
    private $emailDomain;
    /** @var TldCorrector|null */
    private $tldCorrector;
    /** @var bool */
    private $tldWasCorrected = false;
    /** @var bool */
    private $validatedByProvider = false;
    /** @var EmailProvider[] */
    private $providers;

    public function __construct(TldCorrector $tldCorrector = null, bool $validateMicrosoft = false)
    {
        $this->formatter         = new EmailFormatter();
        $this->emailDomain       = null;
        $this->emailUser         = null;
        $this->tldCorrector      = $tldCorrector;
        $this->providers         = $validateMicrosoft
            ? [new GmailProvider(), new MicrosoftProvider(self::GMAIL_DOMAINS)]
            : [new GmailProvider()];
    }

    public function wasTldCorrected(): bool
    {
        return $this->tldWasCorrected;
    }

    /**
     * Whether the last sanitize() returned an address checked against its provider's rules (Gmail,
     * Microsoft): only those get email_validated / email_cleaned.
     */
    public function wasValidatedByProvider(): bool
    {
        return $this->validatedByProvider;
    }

    /**
     * Email to send instead of INVALID_EMAIL, which every customer shares: <id>@noemail.com with the
     * first non-empty identifier, in the order given (document, service_uid, telephone). Without one,
     * INVALID_EMAIL itself.
     */
    public static function noemailFor(...$ids): string
    {
        foreach ($ids as $id) {
            if ($id) {
                return $id . '@noemail.com';
            }
        }

        return self::INVALID_EMAIL;
    }

    /**
     * Sanitizes an email: cleans, normalizes and validates.
     */
    public function sanitize($email)
    {
        $this->tldWasCorrected = false;
        $this->validatedByProvider = false;

        if (!$this->isValidInput($email)) {
            return false;
        }

        $email = $this->normalizeInput($email);
        $email = $this->removeMailtoPrefix($email);

        // Checked here, before the Gmail extraction: that one keeps everything before "@gmail" as
        // the user and drops the "@"s, so "maria@hotmail.com / juan@gmail.com" became
        // "mariahotmail.comjuan@gmail.com". hasMixedDomains() can't catch it because it only looks
        // after the last "@". INVALID_EMAIL, not false: on false UserModel/PurchaseModel keep the
        // raw value, so the purchase would still go out with it; INVALID_EMAIL maps both to
        // <document>@noemail.com.
        if ($this->hasSeveralAddresses($email)) {
            return $this->rejectAsInvalid();
        }

        $email = $this->cleanVtexEmail($email);

        if ($email === false) {
            return false;
        }

        $email = $this->removeDniPrefix($email);

        $this->extractEmailParts($email);

        if (!$this->hasValidParts()) {
            return false;
        }

        // INVALID_EMAIL, not false: on false the raw filler address would still be saved and sent
        // with the purchase; INVALID_EMAIL maps it to <document>@noemail.com (see hasSeveralAddresses()).
        if ($this->isGenericUser()) {
            return $this->rejectAsInvalid();
        }

        if ($this->isInvalidDomain()) {
            return false;
        }

        $providerResult = $this->sanitizeWithProvider();
        if ($providerResult !== null) {
            return $providerResult;
        }

        if ($this->tldCorrector !== null) {
            $tldResult = $this->sanitizeWithTldCorrection();
            if ($tldResult !== null) {
                return $tldResult;
            }
        }

        // Pre-TLD-correction behavior returned the raw input; kept as-is when the
        // feature is off so disabling FEATURE_TLD_CORRECTION restores byte-identical
        // legacy output, not just "no TLD correction applied".
        return $this->tldCorrector !== null
            ? $this->prettify($this->emailUser . $this->emailDomain)
            : $this->prettify($email);
    }

    /**
     * Validates if an email has a valid RFC format.
     */
    public function validate($email)
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Normalizes an email: converts to lowercase, trims spaces and encodes UTF-8.
     */
    public function prettify($email)
    {
        return utf8_encode(mb_strtolower(trim($email)));
    }

    /**
     * Cleans emails from VTEX platform.
     */
    protected function cleanVtexEmail($email)
    {
        // Check for VTEX hash email first (xxx@ct.vtex.com.br)
        if ($this->isVtexHashEmail($email)) {
            return false;
        }

        // Check for real email with VTEX suffix (user@domain.com-xxx.ct.vtex.com.br)
        if (stripos($email, '.ct.vtex.com') === false) {
            return $email;
        }

        return $this->removeVtexSuffix($email);
    }

    /**
     * Builds a list of popular TLDs by combining generic and geographic ones.
     */
    protected function buildPopularTlds()
    {
        $popularTlds = array_merge(self::GENERIC_TLDS, self::GEOGRAPHIC_TLDS);

        foreach (self::GENERIC_TLDS as $genericTld) {
            foreach (self::GEOGRAPHIC_TLDS as $geoTld) {
                $popularTlds[] = $genericTld . "." . $geoTld;
            }
        }

        return $popularTlds;
    }

    /**
     * Extracts user and domain parts from an email.
     * Handles multiple @ symbols and Gmail typo detection.
     * @return void
     */
    protected function extractEmailParts(string $email)
    {
        $email = trim($email);

        if ($email === '') {
            $this->resetEmailParts();
            return;
        }

        $lowerEmail = mb_strtolower($email);
        $domainPart = $this->getDomainPart($lowerEmail);

        if ($this->hasMixedDomains($domainPart) || $this->hasProviderMixedDomains($domainPart)) {
            $this->resetEmailParts();
            return;
        }

        // First check for Gmail domains (with typo correction)
        if ($this->extractGmailParts($email, $lowerEmail)) {
            return;
        }

        // Standard email processing
        $cleanedEmail = $this->removeExtraAtSymbols($email);
        $this->extractStandardParts($cleanedEmail);
    }

    /** @return string|null */
    public function getEmailUser()
    {
        return $this->emailUser;
    }

    /** @return string|null */
    public function getEmailDomain()
    {
        return $this->emailDomain;
    }

    // Private helper methods

    private function isValidInput($email): bool
    {
        return is_string($email) || is_numeric($email);
    }

    private function normalizeInput($email): string
    {
        return trim((string) $email);
    }

    private function hasValidParts(): bool
    {
        return $this->emailUser !== null && $this->emailDomain !== null;
    }

    private function removeMailtoPrefix(string $email): string
    {
        if (stripos($email, self::MAILTO_PREFIX) === 0) {
            return trim(substr($email, strlen(self::MAILTO_PREFIX)));
        }

        return $email;
    }

    private function hasSeveralAddresses(string $email): bool
    {
        return preg_match_all(self::ADDRESS_PATTERN, $email) >= 2;
    }

    /**
     * The "@noemail.com" placeholders (INVALID_EMAIL and <document>@noemail.com) are left alone:
     * INVALID_EMAIL has to keep coming back as itself so it is mapped to <document>@noemail.com.
     */
    private function isGenericUser(): bool
    {
        $domain = mb_strtolower($this->emailDomain);

        if ($domain === '@noemail.com') {
            return false;
        }

        $user = mb_strtolower(trim($this->emailUser));

        if (in_array($user, self::GENERIC_USERS, true)) {
            return true;
        }

        if (!in_array($user, self::GENERIC_FREE_MAIL_USERS, true)) {
            return false;
        }

        // Before the TLD check: a provider recognizes its domain with a broken suffix too ("hotmail.con").
        if ($this->ownedByProvider($domain)) {
            return true;
        }

        [$root, $tld] = array_pad(explode('.', ltrim($domain, '@'), 2), 2, '');

        if (!preg_match(self::FREE_MAIL_TLD_PATTERN, $tld)) {
            return false;
        }

        // "a@a.com", "test@test.com": the domain repeats the filler user, so it is no company's mailbox
        return $root === $user || in_array($root, self::FREE_MAIL_ROOTS, true);
    }

    private function isInvalidDomain(): bool
    {
        return in_array(mb_strtolower($this->emailDomain), self::INVALID_DOMAINS, true);
    }

    /**
     * @return string|false|null null when no provider owns the current domain
     */
    private function sanitizeWithProvider()
    {
        foreach ($this->providers as $provider) {
            $domain = $provider->canonicalDomain($this->emailDomain);
            if ($domain !== null) {
                return $this->sanitizeProviderEmail($provider, $domain);
            }
        }

        return null;
    }

    /**
     * @return string|false
     */
    private function sanitizeProviderEmail(EmailProvider $provider, string $domain)
    {
        $this->emailUser = mb_strtolower(trim($this->emailUser));
        $cleanedUserEmail = $this->formatter->clean($this->emailUser);

        if ($cleanedUserEmail === self::INVALID_EMAIL) {
            return $cleanedUserEmail;
        }

        foreach ($provider->validators() as $validator) {
            if (!$validator->validate($cleanedUserEmail)) {
                return false;
            }
        }

        $finalDomain = $provider->finalizeDomain($domain, $this->tldCorrector);
        if ($finalDomain === null) {
            return false;
        }
        if ($finalDomain !== $domain) {
            $this->tldWasCorrected = true;
            $domain = $finalDomain;
        }

        $this->emailUser   = $cleanedUserEmail;
        $this->emailDomain = $domain;
        $this->validatedByProvider = true;

        return $cleanedUserEmail . $domain;
    }

    /**
     * @return string|false|null null when the address goes on to the generic output with its corrected domain
     */
    private function sanitizeWithTldCorrection()
    {
        $brandFixed = $this->emailDomain;
        foreach ($this->providers as $provider) {
            $brandFixed = $provider->withBrandFixed($brandFixed);
        }

        $brandFixedResult = $this->tldCorrector->correct($brandFixed);

        // "hotmail.c" only becomes a provider's domain here, and still has to pass the filler and user checks.
        if (!$brandFixedResult->isIrrecoverable && $this->ownedByProvider($brandFixedResult->correctedDomain)) {
            $this->emailDomain     = $brandFixedResult->correctedDomain;
            $this->tldWasCorrected = $brandFixedResult->wasCorrected;

            return $this->isGenericUser() ? $this->rejectAsInvalid() : $this->sanitizeWithProvider();
        }

        $result = $brandFixed === $this->emailDomain
            ? $brandFixedResult
            : $this->tldCorrector->correct($this->emailDomain);

        if ($result->isIrrecoverable) {
            return false;
        }
        if ($result->wasCorrected) {
            $this->emailDomain     = $result->correctedDomain;
            $this->tldWasCorrected = true;
        }

        return null;
    }

    private function rejectAsInvalid(): string
    {
        $this->resetEmailParts();
        return self::INVALID_EMAIL;
    }

    private function ownedByProvider(string $emailDomain): bool
    {
        foreach ($this->providers as $provider) {
            if ($provider->canonicalDomain($emailDomain) !== null) {
                return true;
            }
        }

        return false;
    }

    private function hasProviderMixedDomains(string $domainPart): bool
    {
        foreach ($this->providers as $provider) {
            if ($provider->hasMixedDomains($domainPart)) {
                return true;
            }
        }

        return false;
    }

    private function isVtexHashEmail(string $email): bool
    {
        return preg_match('/^[a-f0-9]{20,}@ct\.vtex\.com\.br$/i', $email) === 1;
    }

    private function removeVtexSuffix(string $email): string
    {
        $dashPos = strpos($email, '-');
        return $dashPos !== false ? substr($email, 0, $dashPos) : $email;
    }

    /**
     * Removes a DNI prefix from VTEX-style emails.
     * Pattern: {7-8 digits}-{user}@{domain}-{suffix}
     * Example: "27204905-mariabiblio1979@gmail.com-264200337326b.c" -> "mariabiblio1979@gmail.com-264200337326b.c"
     *
     * Only applies when there is also a suffix after the domain (the VTEX tracking ID),
     * to avoid false positives with legitimate emails like "12345678-user@gmail.com".
     */
    private function removeDniPrefix(string $email): string
    {
        if (preg_match('/^\d{7,8}-(.+@.+\..+-.+)$/', $email, $matches)) {
            return $matches[1];
        }

        return $email;
    }

    /** @return void */
    private function resetEmailParts()
    {
        $this->emailUser = null;
        $this->emailDomain = null;
    }

    /**
     * Removes extra @ symbols keeping only the last valid one for the domain.
     * Example: user@name@domain.com -> username@domain.com
     */
    private function removeExtraAtSymbols(string $email): string
    {
        $lastAtPos = strrpos($email, '@');

        if ($lastAtPos === false) {
            return $email;
        }

        $userPart = substr($email, 0, $lastAtPos);
        $domainPart = substr($email, $lastAtPos);

        // Remove all @ symbols from user part
        $cleanUserPart = str_replace('@', '', $userPart);

        return $cleanUserPart . $domainPart;
    }

    /**
     * Returns the domain part of an email (from @ onwards), or full string if no @.
     * Used for mixed-domain detection so we only match in the domain, not the user part
     * (e.g. "almacentqv@gmail.com" must not match "mac" in "almacen").
     */
    private function getDomainPart(string $lowerEmail): string
    {
        $atPos = strrpos($lowerEmail, '@');
        return $atPos !== false ? substr($lowerEmail, $atPos) : $lowerEmail;
    }

    /**
     * Checks if the domain part contains mixed domains (Gmail + another provider).
     *
     * With TLD correction enabled, a known domain only counts if found outside the
     * matched Gmail-variant substring — otherwise a plain Gmail typo like "gmaol.com"
     * would false-positive on "aol" (a substring of "gmaol") and get rejected instead
     * of corrected to "@gmail.com". Kept behind the flag so disabling
     * FEATURE_TLD_CORRECTION restores the exact legacy detection.
     */
    private function hasMixedDomains(string $domainPart): bool
    {
        if ($this->tldCorrector === null) {
            return $this->containsGmailDomain($domainPart) && $this->containsOtherKnownDomain($domainPart);
        }

        $dp = mb_strtolower($domainPart);

        foreach (self::GMAIL_DOMAINS as $gmailDomain) {
            $pos = strpos($dp, $gmailDomain);
            if ($pos === false) {
                continue;
            }

            $rest = substr($dp, 0, $pos) . substr($dp, $pos + strlen($gmailDomain));
            if ($this->containsOtherKnownDomain($rest)) {
                return true;
            }
        }

        return false;
    }

    private function containsGmailDomain(string $domainPart): bool
    {
        foreach (self::GMAIL_DOMAINS as $gmailDomain) {
            if (strpos($domainPart, $gmailDomain) !== false) {
                return true;
            }
        }
        return false;
    }

    private function containsOtherKnownDomain(string $domainPart): bool
    {
        foreach (self::KNOWN_DOMAINS as $knownDomain) {
            if (strpos($domainPart, $knownDomain) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Extracts Gmail email parts with typo correction.
     * Removes extra @ symbols from user part.
     * Returns true if Gmail domain was found and extracted.
     *
     * Only searches for Gmail variants in the domain part (after @) to avoid
     * false positives like "gmelano@imagine.com.ar" being detected as Gmail.
     */
    private function extractGmailParts(string $email, string $lowerEmail): bool
    {
        foreach (self::GMAIL_DOMAINS as $gmailVariant) {
            // Primero buscar con @ (ej: @gmail, @gmel)
            $pattern = '@' . $gmailVariant;
            $pos = strpos($lowerEmail, $pattern);

            if ($pos !== false) {
                $userPart = substr($email, 0, $pos);
                $this->emailUser = str_replace('@', '', $userPart);
                $this->emailDomain = '@gmail.com';
                return true;
            }

            // Si no hay @, buscar el dominio directamente (ej: gmail.com, gmel.com)
            $patternNoAt = $gmailVariant . '.com';
            $pos = strpos($lowerEmail, $patternNoAt);

            if ($pos !== false) {
                $this->emailUser = substr($email, 0, $pos);
                $this->emailDomain = '@gmail.com';
                return true;
            }
        }

        return false;
    }

    /**
     * Extracts standard email parts (non-Gmail).
     * @return void
     */
    private function extractStandardParts(string $email)
    {
        $atPos = strpos($email, '@');

        if ($atPos === false) {
            $this->resetEmailParts();
            return;
        }

        $this->emailUser = substr($email, 0, $atPos);

        // Legacy behavior: no domain normalization, kept so disabling
        // FEATURE_TLD_CORRECTION restores the exact pre-TLD-correction extraction.
        if ($this->tldCorrector === null) {
            $this->emailDomain = substr($email, $atPos);
            return;
        }

        // Lowercased so provider detection (single/multi-region) and TLD
        // comparisons are case-insensitive — otherwise "YAHOO.CON" never
        // matches "yahoo" or gets its edit distance to "com" computed right.
        $domain = mb_strtolower(substr($email, $atPos));
        // Comma or whitespace standing in for the dot separator (e.g.
        // "gmail,com", "copaair, com") is never valid inside a real domain,
        // unlike a hyphen — which legitimately appears in real domains
        // ("mi-empresa.com.ar") and is deliberately left untouched here, since
        // blindly dotting it could turn one real domain into a different one.
        $domain = preg_replace('/[,\s]+/', '.', $domain);
        // Consecutive dots (e.g. "hotmail..con") are collapsed to one, and a
        // trailing dot (e.g. "hotmail.com.") is trimmed — otherwise either
        // leaves an empty label, and a trailing one leaves an empty TLD after
        // splitting at the last dot, making the address irrecoverable.
        $domain = preg_replace('/\.{2,}/', '.', $domain);
        $this->emailDomain = rtrim($domain, '.');
    }
}