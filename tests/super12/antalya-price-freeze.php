<?php
declare(strict_types=1);
define('ABSPATH', '/');
$dir = $argv[1] ?? __DIR__ . '/../../wp-content/plugins/madagaskar-super12';
require $dir . '/includes/class-ms12-rules.php';
require $dir . '/includes/class-ms12-checkout.php';

function get_woocommerce_currency() { return 'TRY'; }
function wc_get_price_decimals() { return 2; }
function wc_tax_enabled() { return false; }
function wc_get_product($id) {
    return new class {
        public function is_type($type) { return $type === 'variation'; }
        public function is_virtual() { return true; }
    };
}
$n = 0;
function check($value, $message) {
    global $n;
    $n++;
    if (!$value) { throw new RuntimeException($message); }
}
function rejects(callable $call, string $message) {
    $rejected = false;
    try { $call(); } catch (Throwable $e) { $rejected = true; }
    check($rejected, $message);
}
foreach ([319, 320] as $sid) {
    check(MS12_Rules::price_cents('490.00', true, 63, $sid) === 250000, 'Antalya fixed price');
    foreach ([1, 2] as $count) {
        $bundle = MS12_Rules::expand('490.00', $count, ['adult'=>15899, 'child'=>15898], true, 63, $sid);
        check($bundle['total_cents'] === 250000 * $count, 'Bundle total');
        check(count($bundle['tickets']) === 12 * $count, 'Ticket count');
        check(count(array_filter($bundle['tickets'], fn($t) => $t['kind'] === 'adult')) === 4 * $count, 'Adult count');
        check(count(array_filter($bundle['tickets'], fn($t) => $t['kind'] === 'child')) === 8 * $count, 'Child count');
        check(array_sum(array_column($bundle['tickets'], 'unit_cents')) === 250000 * $count, 'Exact money allocation');
        foreach (['adult', 'child'] as $role) {
            $units = array_column(array_filter($bundle['tickets'], fn($t) => $t['kind'] === $role), 'unit_cents');
            check(count(array_unique($units)) === 1, 'Same-role unit prices remain equal');
        }
    }
}
check(MS12_Rules::price_cents('490.00', true, 52, 283) === 225000, 'Other city preserved');
check(MS12_Rules::price_cents('490.00', true, 52, 319) === 225000, 'Wrong event does not freeze');
check(MS12_Rules::price_cents('490.00', true, 63, 321) === 225000, 'Wrong session does not freeze');
check(MS12_Rules::price_cents('490.00', true) === 225000, 'Legacy caller preserved');
check(MS12_Rules::price_cents('580.00', true) === 250000, 'Higher tariff preserved');
rejects(fn() => MS12_Rules::price_cents('489.00', true, 63, 319), 'Invalid tariff rejected before override');
rejects(fn() => MS12_Rules::price_cents('490.00', false, 63, 319), 'Approval guard preserved');

$quote = new ReflectionProperty(MS12_Checkout::class, 'quote');
if (PHP_VERSION_ID < 80100) { $quote->setAccessible(true); }
$offerPrice = 250000;
$quote->setValue(null, function ($event, $session) use (&$offerPrice) {
    return [
        'priceCents'=>$offerPrice, 'adultPrice'=>'490.00', 'adultCode'=>'ADULT',
        'childCode'=>'CHILD', 'adultVariationId'=>15899, 'childVariationId'=>15898,
        'approvedAltTariff'=>true, 'maxBundles'=>2,
    ];
});
$quoted = new ReflectionMethod(MS12_Checkout::class, 'quoted');
if (PHP_VERSION_ID < 80100) { $quoted->setAccessible(true); }
foreach ([319, 320] as $sid) {
    $group = $quoted->invoke(null, 63, $sid, 1);
    check($group['total'] === 250000, 'Checkout agrees with displayed fixed price');
    check($group['unit']['adult'] * 4 + $group['unit']['child'] * 8 === 250000, 'Checkout line totals');
}
$offerPrice = 225000;
rejects(fn() => $quoted->invoke(null, 63, 319, 1), 'Stale lower quote rejected');
echo "PASS: $n pricing and checkout assertions\n";
