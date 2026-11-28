<?php

declare(strict_types=1);

/*
 * CycloneDX 1.5 SBOM for kariricode/template (Spec V4.3.3 §32).
 *
 * Reads composer.lock when it exists, otherwise vendor/composer/installed.json,
 * and writes the BOM to STDOUT:  php tools/sbom.php > sbom.cdx.json
 * Set SOURCE_DATE_EPOCH for a reproducible timestamp.
 */

$root = dirname(__DIR__);
$composer = json_decode((string) file_get_contents("{$root}/composer.json"), true, flags: JSON_THROW_ON_ERROR);

if (is_file("{$root}/composer.lock")) {
    $lock = json_decode((string) file_get_contents("{$root}/composer.lock"), true, flags: JSON_THROW_ON_ERROR);
    $runtime = $lock['packages'] ?? [];
    $dev = $lock['packages-dev'] ?? [];
    $source = 'composer.lock';
} elseif (is_file("{$root}/vendor/composer/installed.json")) {
    $installed = json_decode((string) file_get_contents("{$root}/vendor/composer/installed.json"), true, flags: JSON_THROW_ON_ERROR);
    $devNames = array_flip($installed['dev-package-names'] ?? []);
    $all = $installed['packages'] ?? [];
    $runtime = array_values(array_filter($all, static fn(array $p): bool => !isset($devNames[$p['name']])));
    $dev = array_values(array_filter($all, static fn(array $p): bool => isset($devNames[$p['name']])));
    $source = 'vendor/composer/installed.json';
} else {
    fwrite(STDERR, "No composer.lock or vendor/composer/installed.json: run composer install first.\n");
    exit(1);
}

$component = static function (array $package, string $scope): array {
    [$group, $name] = explode('/', $package['name'], 2);
    $version = ltrim((string) $package['version'], 'v');
    $purl = "pkg:composer/{$group}/{$name}@{$version}";
    $entry = [
        'type' => 'library',
        'bom-ref' => $purl,
        'group' => $group,
        'name' => $name,
        'version' => $version,
        'scope' => $scope,
        'purl' => $purl,
        'licenses' => array_map(static fn(string $id): array => ['license' => ['id' => $id]], $package['license'] ?? []),
    ];

    if (($package['dist']['shasum'] ?? '') !== '') {
        $entry['hashes'] = [['alg' => 'SHA-1', 'content' => $package['dist']['shasum']]];
    }

    return $entry;
};

// RFC 9562 version-4 UUID: version nibble 0100, variant bits 10.
$bytes = random_bytes(16);
$bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
$bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
$uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

$epoch = getenv('SOURCE_DATE_EPOCH');
$bom = [
    'bomFormat' => 'CycloneDX',
    'specVersion' => '1.5',
    'serialNumber' => "urn:uuid:{$uuid}",
    'version' => 1,
    'metadata' => [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $epoch !== false ? (int) $epoch : time()),
        'tools' => ['components' => [['type' => 'application', 'name' => 'tools/sbom.php', 'description' => "generated from {$source}"]]],
        'component' => [
            'type' => 'library',
            'bom-ref' => 'pkg:composer/' . $composer['name'],
            'name' => $composer['name'],
            'purl' => 'pkg:composer/' . $composer['name'],
            'licenses' => [['license' => ['id' => $composer['license']]]],
        ],
    ],
    'components' => [
        ...array_map(static fn(array $p): array => $component($p, 'required'), $runtime),
        ...array_map(static fn(array $p): array => $component($p, 'optional'), $dev),
    ],
];

echo json_encode($bom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
