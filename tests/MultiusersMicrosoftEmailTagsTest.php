<?php

/**
 * Multiusers::cleanEmail tags Microsoft addresses like Gmail ones when
 * DataCleanser::configureGlobalMicrosoftValidation(true) is set.
 *
 * Run: php tests/MultiusersMicrosoftEmailTagsTest.php
 */

spl_autoload_register(function ($class) {
    $prefix = 'WoowUp\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use WoowUp\Cleansers\DataCleanser;
use WoowUp\Endpoints\Multiusers;

$passed = 0;
$failed = 0;

function check($cond, $msg)
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  OK   $msg\n"; }
    else       { $failed++; echo "  FAIL $msg\n"; }
}

// Built without its constructor: cleanEmail() needs only the cleanser, not an HTTP client.
function cleanEmail(array $data): array
{
    $endpoint = (new ReflectionClass(Multiusers::class))->newInstanceWithoutConstructor();
    $cleanser = new ReflectionProperty(Multiusers::class, 'cleanser');
    $cleanser->setAccessible(true);
    $cleanser->setValue($endpoint, new DataCleanser());

    $method = new ReflectionMethod(Multiusers::class, 'cleanEmail');
    $method->setAccessible(true);

    return $method->invoke($endpoint, $data);
}

function tags(array $data): array
{
    return array_values(array_filter(explode(',', $data['tags'] ?? '')));
}

$emailTags = ['email_validated', 'email_cleaned', 'email_rejected'];

echo "\n--- Microsoft on ---\n";
DataCleanser::configureGlobalMicrosoftValidation(true);
check(DataCleanser::isGlobalMicrosoftValidationEnabled() === true, 'flag reads back as enabled');

$data = cleanEmail(['email' => 'ana@hotmail.com']);
check(tags($data) === ['email_validated'], 'ana@hotmail.com is validated (' . ($data['tags'] ?? '') . ')');

$data = cleanEmail(['email' => 'julieta@hotmial.com.ar']);
check($data['email'] === 'julieta@hotmail.com.ar', 'hotmial.com.ar is fixed (' . $data['email'] . ')');
check(tags($data) === ['email_cleaned'], 'and tagged cleaned (' . ($data['tags'] ?? '') . ')');

$data = cleanEmail(['email' => '123juan@hotmail.com']);
check(tags($data) === ['email_rejected'], '123juan@hotmail.com is rejected (' . ($data['tags'] ?? '') . ')');
check(($data['mailing_enabled'] ?? null) === 'disabled', 'and its mailing disabled');

echo "\n--- Microsoft off ---\n";
DataCleanser::configureGlobalMicrosoftValidation(false);
$data = cleanEmail(['email' => 'ana@hotmail.com']);
check(array_intersect(tags($data), $emailTags) === [], 'ana@hotmail.com gets no email tag');
$data = cleanEmail(['email' => '123juan@hotmail.com']);
check($data['email'] === '123juan@hotmail.com' && !isset($data['mailing_enabled']), '123juan@hotmail.com passes untouched');

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
