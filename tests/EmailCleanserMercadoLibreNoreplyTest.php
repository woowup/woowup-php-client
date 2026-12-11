<?php

/**
 * MercadoLibre's noreply address is no customer's inbox: sanitize() rejects any email ending in
 * noreply@mercadolibre.com, in any case, so Users and Multiusers keep it with mailing disabled.
 * Every other @mercadolibre.com address goes through the usual validation.
 *
 * Run: php tests/EmailCleanserMercadoLibreNoreplyTest.php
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
use WoowUp\Cleansers\EmailCleanser;
use WoowUp\Endpoints\Multiusers;
use WoowUp\Endpoints\Users;

$passed = 0;
$failed = 0;

function check($cond, $msg)
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  OK   $msg\n"; }
    else       { $failed++; echo "  FAIL $msg\n"; }
}

// Built without its constructor: cleanEmail() needs only the cleanser, not an HTTP client.
function cleanEmail(string $endpointClass, array $data): array
{
    $endpoint = (new ReflectionClass($endpointClass))->newInstanceWithoutConstructor();
    $cleanser = new ReflectionProperty($endpointClass, 'cleanser');
    $cleanser->setAccessible(true);
    $cleanser->setValue($endpoint, new DataCleanser());
    $method = new ReflectionMethod($endpointClass, 'cleanEmail');
    $method->setAccessible(true);

    return $method->invoke($endpoint, $data);
}

$cleanser = new EmailCleanser();

$expected = [
    'noreply@mercadolibre.com'          => false,
    'NoReply@MercadoLibre.COM'          => false,
    'ventas.noreply@mercadolibre.com'   => false,
    'abc123@Mail.MercadoLibre.com'      => false,
    'juan@mercadolibre.com'             => 'juan@mercadolibre.com',
    'noreply.ventas@mercadolibre.com'   => 'noreply.ventas@mercadolibre.com',
    'noreply@mercadolibre.com.ar'       => 'noreply@mercadolibre.com.ar',
    'no@mercadolibre.com'               => EmailCleanser::INVALID_EMAIL,
];

foreach ($expected as $email => $want) {
    $got = $cleanser->sanitize($email);
    check($got === $want, var_export($email, true) . ' -> ' . var_export($got, true));
}

foreach ([Users::class, Multiusers::class] as $endpointClass) {
    $data = cleanEmail($endpointClass, ['email' => 'NoReply@MercadoLibre.com']);
    check($data['email'] === 'NoReply@MercadoLibre.com', "$endpointClass keeps the email ({$data['email']})");
    check(($data['mailing_enabled'] ?? null) === 'disabled', "and disables its mailing (" . var_export($data['mailing_enabled'] ?? null, true) . ')');
}

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
