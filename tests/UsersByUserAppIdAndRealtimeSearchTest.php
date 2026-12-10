<?php

/**
 * Users::findByUserAppId and Users::realtimeSearch: the request each one sends and what each
 * returns, through Guzzle's MockHandler. No network.
 *
 * Run: php tests/UsersByUserAppIdAndRealtimeSearchTest.php
 */

require __DIR__ . '/../vendor/autoload.php';

// Registered after composer and in front of it: the installed autoloader maps WoowUp\ to the
// repo's main checkout, and this test has to exercise the src/ next to it.
spl_autoload_register(function ($class) {
    $prefix = 'WoowUp\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
}, true, true);

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use WoowUp\Endpoints\Users;

$passed = 0;
$failed = 0;

function check($cond, $msg)
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  OK   $msg\n"; }
    else       { $failed++; echo "  FAIL $msg\n"; }
}

const HOST = 'https://api.woowup.com/apiv3';

function users(array $queue, &$history)
{
    $history = [];
    $stack   = HandlerStack::create(new MockHandler($queue));
    $stack->push(Middleware::history($history));

    return new Users(HOST, 'apikey', new Client(['handler' => $stack]));
}

function query($transaction)
{
    parse_str($transaction['request']->getUri()->getQuery(), $query);

    return $query;
}

function refusedWithoutRequest(callable $call, $label)
{
    try {
        $call(users([], $history));
        check(false, "$label is refused");
    } catch (\InvalidArgumentException $e) {
        check($history === [], "$label is refused without a request");
    }
}

echo "findByUserAppId\n";

$found = users([new Response(200, [], '{"code":"ok","payload":{"userapp_id":123,"email":"ana@x.com"}}')], $history)->findByUserAppId(123);
check((string) $history[0]['request']->getUri() === HOST . '/users/123', 'sends GET /users/{userapp_id} without base64');
check(isset($found->userapp_id) && $found->userapp_id === 123, 'returns the payload');

try {
    users([new Response(404, [], '{"code":"not_found"}')], $history)->findByUserAppId(123);
    check(false, 'a 404 is thrown, like in find()');
} catch (RequestException $e) {
    check($e->getResponse()->getStatusCode() === 404, 'a 404 is thrown, like in find()');
}

foreach ([0, 'abc', -5, '12abc'] as $invalid) {
    refusedWithoutRequest(function ($users) use ($invalid) { return $users->findByUserAppId($invalid); }, 'an id that is not a positive integer (' . var_export($invalid, true) . ')');
}

echo "realtimeSearch\n";

$payload = '{"code":"ok","payload":[{"userapp_id":1,"email":"ana@x.com"},{"userapp_id":2,"email":"ana@x.com.ar"}]}';
$result  = users([new Response(200, [], $payload)], $history)->realtimeSearch('ana@x.com', 100);

check($history[0]['request']->getUri()->getPath() === '/apiv3/users/realtime-search', 'sends GET /users/realtime-search');
check(query($history[0]) === ['search' => 'ana@x.com', 'limit' => '100'], 'sends search and limit');
check(is_array($result) && count($result) === 2 && $result[1]->userapp_id === 2, 'returns the list as is, prefix matches included');

users([new Response(200, [], '{"code":"ok","payload":[]}')], $history)->realtimeSearch('ana@x.com');
check(query($history[0])['limit'] === '25', 'asks for 25 by default, like the API');

// A capped page would be taken as the whole answer.
foreach ([0, 101] as $limit) {
    refusedWithoutRequest(function ($users) use ($limit) { return $users->realtimeSearch('ana@x.com', $limit); }, "a limit outside 1-100 ($limit)");
}
// The API skips '' and '0' with an empty page that would read as no match; blanks find nobody useful.
foreach (['', '   ', null, '0'] as $search) {
    refusedWithoutRequest(function ($users) use ($search) { return $users->realtimeSearch($search); }, 'a blank or falsy search (' . var_export($search, true) . ')');
}

echo "\n---\nPassed: $passed\nFailed: $failed\n";
exit($failed > 0 ? 1 : 0);
