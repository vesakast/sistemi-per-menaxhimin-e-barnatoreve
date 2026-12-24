<?php
declare(strict_types=1);
function app_url(string $path): string { return $path; }
require dirname(__DIR__) . '/web/_design.php';
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$defaults = hb_design_defaults();
check($defaults['effects']['snow'] === true, 'Default snow must be enabled');
$old = $defaults;
unset($old['effects']);
check(hb_design_validate($old)['effects']['snow'] === true, 'Existing designs must retain snow');
foreach (['0' => false, '1' => true] as $input => $expected) {
    $config = $defaults;
    $config['effects']['snow'] = (string) $input;
    $validated = hb_design_validate($config);
    check($validated['effects']['snow'] === $expected, 'Snow setting was not retained');
    check(hb_design_validate(json_decode(json_encode($validated, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR))['effects']['snow'] === $expected, 'Round trip failed');
}
echo "Snow design validation passed.\n";
