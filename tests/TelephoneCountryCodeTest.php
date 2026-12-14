<?php

/**
 * TelephoneFormatter with the account's country: the same phone must come out in the same format
 * whether the source sends it local ("3001234567"), with the code ("573001234567") or with "+".
 * Ecuador local numbers carry a trunk 0 that goes away with the code.
 *
 * The Account::country() cases need Guzzle: vendor/autoload.php, or the autoloader passed in
 * GUZZLE_AUTOLOAD; they are skipped otherwise.
 *
 * Run: php tests/TelephoneCountryCodeTest.php
 */

$srcAutoload = function ($class) {
    $prefix = 'WoowUp\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
};
spl_autoload_register($srcAutoload);

use WoowUp\Cleansers\DataCleanser;
use WoowUp\Cleansers\Formatters\TelephoneFormatter;
use WoowUp\Cleansers\TelephoneCleanser;
use WoowUp\Endpoints\Users;

$passed = 0;
$failed = 0;

function check($cond, $msg)
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  OK   $msg\n"; }
    else       { $failed++; echo "  FAIL $msg\n"; }
}

function checkSanitize($country, array $table)
{
    DataCleanser::configureGlobalTelephoneCountry($country);
    $cleanser = new TelephoneCleanser();
    foreach ($table as $raw => $expected) {
        $got = $cleanser->sanitize((string) $raw);
        check($got === $expected, "$country sanitize: '$raw' → " . var_export($expected, true) . " (got " . var_export($got, true) . ")");
    }
    DataCleanser::configureGlobalTelephoneCountry(null);
}

function checkClean(array $table)
{
    $formatter = new TelephoneFormatter();
    foreach ($table as $raw => $expected) {
        $got = $formatter->clean((string) $raw);
        check($got === $expected, "clean: '$raw' → '$expected' (got '$got')");
    }
}

echo "\n-- Colombia --\n";
checkSanitize('COL', [
    '3148672905'        => '+573148672905',
    '+57 314 867 2905'  => '+573148672905',
    '573148672905'      => '+573148672905',
    '0057 3148672905'   => '+573148672905',
    '+5491134857261'    => '+5491134857261',
    '5718472905'        => '+5718472905',
    '57 1 8472905'      => '+5718472905',
    '5730012345'        => '+5730012345',
]);

echo "\n-- Ecuador --\n";
checkSanitize('ECU', [
    '0983029147'       => '+593983029147',
    '983029147'        => '+593983029147',
    '+593983029147'    => '+593983029147',
    '022618397'        => '+59322618397',
    '59812345'         => '+59359812345',
    '033331234'        => '+59333331234',
]);

echo "\n-- Panama --\n";
checkSanitize('PAN', [
    '61234567'         => '+50761234567',
    '50761234567'      => '+50761234567',
    '+507 6123-4567'   => '+50761234567',
    '+50750761234567'  => '+50761234567',
    '+507 0 6123 4567' => '+50761234567',
    '59812345'         => '+59812345',
    '2723456'          => '+5072723456',
    '272-3456'         => '+5072723456',
    '+507 272-3456'    => '+5072723456',
    '5072723456'       => '+5072723456',
    '5071234'          => '+5075071234',
    '+5075071234'      => '+5075071234',
    '5075071234'       => '+5075071234',
    '+507 507-1234'    => '+5075071234',
]);

echo "\n-- a local number that is fake without the code stays rejected --\n";
checkSanitize('COL', ['1234567890' => false, '3001234567' => false]);
checkSanitize('ECU', ['0987654321' => false, '56789012' => false, '54321098' => false]);
checkSanitize('PAN', ['2222222' => false, '723456' => false]);

echo "\n-- no country, through TelephoneFormatter::clean(): as before --\n";
checkClean([
    '3001234567'   => '3001234567',
    '0987452163'   => '0987452163',
    '50761234567'  => '50761234567',
]);

echo "\n-- the country is read on every sanitize(), not when the cleanser is built --\n";
$early = new TelephoneCleanser();
check($early->sanitize('3148672905') === '3148672905', 'no country configured: local number untouched');
DataCleanser::configureGlobalTelephoneCountry('COL');
check($early->sanitize('3148672905') === '+573148672905', 'COL configured after construction: +57 added');
DataCleanser::configureGlobalTelephoneCountry('ECU');
check($early->sanitize('0983029147') === '+593983029147', 'switching to ECU on the same cleanser');
DataCleanser::configureGlobalTelephoneCountry(null);
check($early->sanitize('3148672905') === '3148672905', 'null again: +57 no longer added');
check(DataCleanser::getGlobalTelephoneCountry() === null, 'the global country is cleared');

echo "\n-- Account::country() --\n";
$autoload = getenv('GUZZLE_AUTOLOAD') ?: __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    echo "  SKIP no Guzzle (pass GUZZLE_AUTOLOAD)\n";
} else {
    require_once $autoload;
    spl_autoload_unregister($srcAutoload);
    spl_autoload_register($srcAutoload, true, true);

    $account = function (array $responses) {
        $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler($responses));
        $http  = new \GuzzleHttp\Client(['handler' => $stack, 'http_errors' => false]);

        return new \WoowUp\Endpoints\Account('https://api.woowup.com', 'apikey', $http);
    };
    $ok = function ($payload) {
        return new \GuzzleHttp\Psr7\Response(200, [], json_encode(['payload' => $payload, 'code' => 'ok']));
    };
    $down = new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('GET', '/account'));

    foreach ([
        'country COL → COL'        => [$ok(['country' => 'COL']), 'COL'],
        'no country → null'        => [$ok(['app_id' => 1]), null],
        'lowercase country → null' => [$ok(['country' => 'col']), null],
    ] as $label => $case) {
        check($account([$case[0]])->country() === $case[1], $label);
    }

    $readFails = function ($account) {
        try {
            $account->country();
        } catch (\Throwable $e) {
            return true;
        }

        return false;
    };
    foreach ([
        '500 → throws'           => new \GuzzleHttp\Psr7\Response(500, [], '{}'),
        'network error → throws' => $down,
    ] as $label => $response) {
        check($readFails($account([$response])), $label);
    }

    $reused = $account([$ok(['country' => 'COL'])]);
    $reused->country();
    check($reused->country() === 'COL', 'second call reuses the answer without another GET');

    $retried = $account([$down, $ok(['country' => 'COL'])]);
    $readFails($retried);
    check($retried->country() === 'COL', 'a failure is not kept: the next call reads again');

    $settingsFail = $account([new \GuzzleHttp\Psr7\Response(500, [], '{}')]);
    check($settingsFail->multidentificatorSettings() === null, 'multidentificatorSettings() still returns null when the read fails');
    $settingsDown = $account([$down]);
    check($settingsDown->multidentificatorSettings() === null, 'multidentificatorSettings() still returns null on a network error');

    echo "\n-- through the endpoint: Users::cleanTelephone() --\n";
    $users = new Users('http://127.0.0.1:9', 'apikey');
    $clean = new ReflectionMethod($users, 'cleanTelephone');
    $clean->setAccessible(true);

    $before = $clean->invoke($users, ['telephone' => '3148672905']);
    check($before['telephone'] === '3148672905', 'no country: telephone untouched');
    DataCleanser::configureGlobalTelephoneCountry('COL');
    $after = $clean->invoke($users, ['telephone' => '3148672905']);
    DataCleanser::configureGlobalTelephoneCountry(null);
    check($after['telephone'] === '+573148672905', 'COL read after the client was built: +573148672905');
    check(strpos($after['tags'], 'telephone_cleaned') !== false, 'tagged telephone_cleaned');
}

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
