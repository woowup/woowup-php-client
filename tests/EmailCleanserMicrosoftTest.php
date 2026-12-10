<?php

/**
 * EmailCleanser: Hotmail / Outlook / Live / MSN validation (validateMicrosoft = true).
 *
 * Run: php tests/EmailCleanserMicrosoftTest.php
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

use WoowUp\Cleansers\EmailCleanser;
use WoowUp\Cleansers\Tld\IanaTldProvider;
use WoowUp\Cleansers\Tld\TldCorrector;

$passed = 0;
$failed = 0;

function check($cond, $msg)
{
    global $passed, $failed;
    if ($cond) { $passed++; echo "  OK   $msg\n"; }
    else       { $failed++; echo "  FAIL $msg\n"; }
}

function runTable(EmailCleanser $cleanser, array $cases)
{
    foreach ($cases as [$input, $expected]) {
        $out = $cleanser->sanitize($input);
        check($out === $expected, "$input -> " . var_export($out, true) . ' (expected ' . var_export($expected, true) . ')');
    }
}

class OfflineIanaTldProvider extends IanaTldProvider
{
    public function getAll(): array
    {
        return self::FALLBACK_TLDS;
    }
}

$invalid = EmailCleanser::INVALID_EMAIL;

echo "\n--- Microsoft on, no TLD corrector ---\n";
$on = new EmailCleanser(null, true);
runTable($on, [
    ['maria.lopez@hotmail.com', 'maria.lopez@hotmail.com'],
    ['maria@hotmial.com.ar',     'maria@hotmail.com.ar'],
    ['maria@outlook.con',        'maria@outlook.com'],
    ['ana@hotmail.com',            'ana@hotmail.com'],
    ['juan@hotmail.co',            'juan@hotmail.co'],
    ['juan@hotmailcom',            'juan@hotmail.com'],
    ['juan@hotmail',               'juan@hotmail.com'],
    ['juan@hotmail.comcom',        'juan@hotmail.com'],
    ['juan@hotmail.com.ra',        'juan@hotmail.com.ar'],
    ['juan@hotmail.con.ar',        'juan@hotmail.com.ar'],
    ['juan@hotmail.comar',         'juan@hotmail.com.ar'],
    ['juan@putlook.es',            'juan@outlook.es'],
    ['juan@hotmeil.com',           'juan@hotmail.com'],
    ['test@hotmeil.com',           $invalid],
    ['prueba@putlook.com.ar',      $invalid],
    ['aaa@hotmail.con',            $invalid],
    ['mail@hotmailcom',            $invalid],
    ['sin@hotmail.cpm.ar',         $invalid],
    ['juan@hotmail.xom',           'juan@hotmail.xom'],
    ['juan@msn.com',               'juan@msn.com'],
    ['juan@lve.com',               'juan@lve.com'],
    ['juan@mail.hotmail.com',      'juan@mail.hotmail.com'],
    ['juan@hotmail.empresa.com.ar', 'juan@hotmail.empresa.com.ar'],
    ['juan@hotmail.co.uk',         'juan@hotmail.co.uk'],
    ['juan@hotmail.cpm.ar',        'juan@hotmail.com.ar'],
    ['juan@live.con.mx',           'juan@live.com.mx'],
    ['juan@hotmail.xyz.ar',        'juan@hotmail.xyz.ar'],
    ['juan@livecom.ar',            'juan@live.com.ar'],
    ['_juan@hotmail.com',          'juan@hotmail.com'],
    ['juan..perez@hotmail.com',    'juan.perez@hotmail.com'],
    ['juan+promo@outlook.com',     'juan+promo@outlook.com'],
    ['jp@hotmail.com',             false],
    ['123juan@hotmail.com',        false],
    ['abc1234567@live.com',        false],
    ['aaaaaa@hotmail.com',         false],
    ['qwerty.user@hotmail.com',    false],
    ['sincorreo@outlook.es',       $invalid],
    ['TEST@HOTMAIL.COM',           $invalid],
    ['hotmail@hotmail.com',        false],
    ['hotmail123@outlook.com',     false],
    ['juan@hotmail.outlook.com',   false],
    ['juan@outlook.yahoo.com',     false],
    ['juan@hotmail.gmail.com',     false],
    ['peña@hotmail.com',           $invalid],
    [str_repeat('a', 2) . str_repeat('bc', 31) . '@hotmail.com', str_repeat('a', 2) . str_repeat('bc', 31) . '@hotmail.com'],
    [str_repeat('a', 3) . str_repeat('bc', 31) . '@hotmail.com', false],
]);

echo "\n--- wasValidatedByProvider() ---\n";
foreach (['ana@hotmail.com', 'maria@hotmial.com.ar', 'juliana15@gmail.com'] as $email) {
    $on->sanitize($email);
    check($on->wasValidatedByProvider() === true, "$email validated by a provider");
}
foreach (['juan@empresa.com.ar', '123juan@hotmail.com', 'juan@mail.hotmail.com', 'juan@hotmail.xyz.ar', 'juan@hotmail.xom', 'juan@live.net'] as $email) {
    $on->sanitize($email);
    check($on->wasValidatedByProvider() === false, "$email not validated by a provider");
}

echo "\n--- Microsoft off: today's output ---\n";
$off = new EmailCleanser();
runTable($off, [
    ['123juan@hotmail.com',      '123juan@hotmail.com'],
    ['juan@hotmial.com.ar',      'juan@hotmial.com.ar'],
    ['hotmail@hotmail.com',      'hotmail@hotmail.com'],
    ['test@hotmeil.com',         'test@hotmeil.com'],
    ['jp@hotmail.com',           'jp@hotmail.com'],
    ['juan@hotmail.outlook.com', 'juan@hotmail.outlook.com'],
]);
$off->sanitize('ana@hotmail.com');
check($off->wasValidatedByProvider() === false, 'ana@hotmail.com not validated by a provider when Microsoft is off');

echo "\n--- Microsoft on + TLD corrector ---\n";
$withTld = new EmailCleanser(new TldCorrector(new OfflineIanaTldProvider()), true);
runTable($withTld, [
    ['juan@hotmail.co',   'juan@hotmail.co'],
    ['juan@hotmail.cim',  'juan@hotmail.com'],
    ['juan@hotmial.con',  'juan@hotmail.com'],
    ['juan@hotmailcom',   'juan@hotmail.com'],
    ['juan@outlook.es',   'juan@outlook.es'],
    ['juan@hotmail..con', 'juan@hotmail.com'],
    ['juan@hotmail.c',    'juan@hotmail.com'],
    ['1juan@hotmail.c',   false],
    ['jo@hotmail.coma',   false],
    ['hotmail@hotmail.c', false],
    ['juan@hotmial.c',    'juan@hotmail.com'],
    ['juan@hotmial.cp',   'juan@hotmail.com'],
    ['juan@hotmial.coma', 'juan@hotmail.com'],
    ['juan@hotmial.co',   'juan@hotmail.co'],
    ['juan@hotmail.xom',  'juan@hotmail.com'],
    ['aaa@hotmail',       $invalid],
    ['aaa@hotmail.xom',   $invalid],
    ['mail@hotmail.cim',  $invalid],
    ['juan@hotmial.net',  'juan@hotmial.net'],
]);
$withTld->sanitize('juan@hotmail.net');
check($withTld->wasValidatedByProvider() === false, 'juan@hotmail.net is not a Microsoft domain');
$withTld->sanitize('juan@hotmail.c');
check($withTld->wasValidatedByProvider() && $withTld->wasTldCorrected(), 'juan@hotmail.c fixed by the corrector still goes through the Microsoft rules');

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
