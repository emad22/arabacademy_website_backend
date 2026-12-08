<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$docs = json_decode(file_get_contents(__DIR__.'/../frondend/scratch/convert-test/converted-docs.json'), true);
$page = json_decode(file_get_contents(__DIR__.'/../frondend/scratch/convert-test/page.json'), true);

$tree = $page['tree'];
$conv = [$docs['hero'][0], $docs['courses'][0]];
$out = [];
$ci = 0;
foreach ($tree as $n) {
    if (($n['type'] ?? '') === 'custom-html') {
        $out[] = $conv[$ci++] ?? $n;
    } else {
        $out[] = $n;
    }
}

$doc = [
    'schemaVersion' => 4,
    'tree' => $out,
    'page' => [
        'css' => $page['page']['page_code']['css'] ?? '',
        'js' => '',
        'head' => $page['page']['page_code']['head'] ?? '',
        'bodyClass' => $page['page']['page_code']['bodyClass'] ?? '',
    ],
    'settings' => [
        'dir' => $page['page']['settings']['dir'] ?? 'ltr',
        'lang' => $page['page']['settings']['lang'] ?? 'en',
        'fontFamily' => $page['page']['settings']['fontFamily'] ?? '',
        'customCss' => $page['page']['settings']['customCss'] ?? '',
    ],
];

echo 'doc JSON bytes: '.strlen(json_encode($doc)).PHP_EOL;

$v = new App\Services\Builder\TreeValidator();
$errors = $v->validate($doc);
echo 'validator errors: '.(empty($errors) ? 'NONE' : implode(' | ', $errors)).PHP_EOL;

$s = new App\Services\Builder\TreeSanitizer();
try {
    $san = $s->sanitizeTree($doc['tree'], true);
    echo 'sanitize: OK, roots='.count($san).', bytes='.strlen(json_encode($san)).PHP_EOL;
    // Inspect custom-html props retention
    $walk = function ($nodes, $depth = 0) use (&$walk) {
        foreach ($nodes as $n) {
            if (($n['type'] ?? '') === 'custom-html') {
                $p = $n['props'] ?? $n['p'] ?? [];
                echo "  custom-html node {$n['id']}: html=".strlen($p['html'] ?? '').", css=".strlen($p['css'] ?? '').", globalCss=".strlen($p['globalCss'] ?? '').PHP_EOL;
            }
            $kids = $n['children'] ?? $n['ch'] ?? [];
            if ($kids) $walk($kids, $depth + 1);
        }
    };
    $walk($san);
} catch (Throwable $e) {
    echo 'SANITIZE THREW: '.get_class($e).': '.$e->getMessage().PHP_EOL;
}
