<?php

declare(strict_types=1);

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;

// Wrap each PHP process in timeout 20s; see docs/wire.md.
require dirname(__DIR__) . '/vendor/autoload.php';

$parser = new JsonDocumentParser(Standard::Jwks);
$context = new ParseContext(new DateTimeImmutable(), 'benchmark', 1);
printf("PHP=%s jit=%s memory=%s int=%d OS=%s\n", PHP_VERSION, ini_get('pcre.jit'), ini_get('memory_limit'), PHP_INT_SIZE, PHP_OS);
$inputs = [];
foreach ([1, 3, 10, 249] as $count) {
    $inputs['base58-' . $count] = ['keys' => [], 'extension' => array_fill(0, $count, [
        'publicKeyMultibase' => 'z' . str_repeat('z', 1023),
    ])];
}
foreach ([65536, 131072, 262100] as $size) {
    $inputs['pem-name-' . $size] = ['keys' => [], str_repeat('-----BEGIN ', intdiv($size - 60, 11)) => 'safe'];
    $inputs['pem-name-marker-' . $size] = ['keys' => [], str_repeat('x', $size - 100) . 'PrIvAtE KeY-----' => 'safe'];
    $inputs['pem-' . $size] = ['keys' => [], 'pem' => str_repeat('-----BEGIN ', intdiv($size - 30, 11))];
}
foreach ([0x120b => 800, 0x120c => 1184, 0x120d => 1568, 0x120e => 1216,
    0x1210 => 1312, 0x1211 => 1952, 0x1212 => 2592] as $codec => $size) {
    $text = syntheticPublic($codec, $size);
    $inputs['public-' . dechex($codec)] = ['keys' => [], 'publicKeyMultibase' => $text];
}
$inputs['largest-twice'] = ['keys' => [], 'extra' => array_fill(0, 2, [
    'publicKeyMultibase' => syntheticPublic(0x1212, 2592),
])];
$inputs['maximum-text-70'] = ['keys' => [], 'extra' => array_fill(0, 70, [
    'publicKeyMultibase' => 'z' . str_repeat('z', 3543),
])];
foreach ($inputs as $name => $input) {
    $bytes = json_encode($input, JSON_THROW_ON_ERROR);
    $start = hrtime(true);
    $result = $parser->parse($bytes, $context);
    printf("%s bytes=%d ms=%.3f outcome=%s\n", $name, strlen($bytes), (hrtime(true) - $start) / 1e6, $result->outcome->value);
}

/** Synthetic public wire bytes; no key generation or assertion of usability. */
function syntheticPublic(int $codec, int $size): string
{
    $raw = chr(($codec & 127) | 128) . chr($codec >> 7) . str_repeat("\xff", $size);
    $digits = [];
    foreach (str_split($raw) as $byte) {
        $carry = ord($byte);
        foreach ($digits as &$digit) {
            $carry += 256 * $digit;
            $digit = $carry % 58;
            $carry = intdiv($carry, 58);
        }
        unset($digit);
        while ($carry > 0) {
            $digits[] = $carry % 58;
            $carry = intdiv($carry, 58);
        }
    }
    $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    return 'z' . implode('', array_map(static fn(int $d): string => $alphabet[$d], array_reverse($digits)));
}
