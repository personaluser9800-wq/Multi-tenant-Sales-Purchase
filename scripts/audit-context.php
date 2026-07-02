<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$budgets = [
    'root' => 4000,
    'router' => 2000,
    'detail' => 8000,
    'startup' => 12000,
    'direct' => 8000,
];

function relpath(string $path, string $root): string
{
    $path = str_replace('\\', '/', realpath($path) ?: $path);
    $root = str_replace('\\', '/', realpath($root) ?: $root);

    return ltrim(str_starts_with($path, $root) ? substr($path, strlen($root)) : $path, '/');
}

function chars(string $path): int
{
    return strlen(file_get_contents($path) ?: '');
}

function tokens(int $chars): int
{
    return intdiv($chars + 3, 4);
}

function collectFiles(string $dir, callable $include): array
{
    if (! is_dir($dir)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && $include($file->getPathname())) {
            $files[] = $file->getPathname();
        }
    }

    sort($files);

    return $files;
}

function isExcluded(string $relative): bool
{
    $relative = str_replace('\\', '/', $relative);

    foreach ([
        '.git/',
        'vendor/',
        'node_modules/',
        'storage/',
        'public/build/',
        'graphify-out/',
        'graphify-selected/',
        'docs/archive/',
    ] as $prefix) {
        if (str_starts_with($relative, $prefix)) {
            return true;
        }
    }

    return false;
}

$active = [];
$rootAgent = $root . '/AGENTS.md';
if (is_file($rootAgent)) {
    $active[$rootAgent] = $budgets['root'];
}

$router = $root . '/docs/context/domain-router.md';
if (is_file($router)) {
    $active[$router] = $budgets['router'];
}

$detailFiles = collectFiles($root . '/docs/context/details', fn (string $path): bool => str_ends_with($path, '.md'));
foreach ($detailFiles as $file) {
    $active[$file] = $budgets['detail'];
}

$failures = [];

echo "Context audit\n";
echo "=============\n\n";

echo "Active context files\n";
foreach ($active as $file => $budget) {
    $count = chars($file);
    $ok = $count <= $budget;
    $status = $ok ? 'PASS' : 'FAIL';
    $line = sprintf(
        "%s %6d chars %5d tokens budget %5d  %s\n",
        $status,
        $count,
        tokens($count),
        $budget,
        relpath($file, $root)
    );
    echo $line;

    if (! $ok) {
        $failures[] = 'Oversized active context file: ' . relpath($file, $root);
    }
}

$routerChars = is_file($router) ? chars($router) : 0;
$largestDetail = 0;
$largestDetailPath = null;
foreach ($detailFiles as $file) {
    $count = chars($file);
    if ($count > $largestDetail) {
        $largestDetail = $count;
        $largestDetailPath = $file;
    }
}

$startupChars = (is_file($rootAgent) ? chars($rootAgent) : 0) + $routerChars + $largestDetail;
$startupOk = $startupChars <= $budgets['startup'];

echo "\nWorst routed startup estimate\n";
echo sprintf(
    "%s %6d chars %5d tokens budget %5d",
    $startupOk ? 'PASS' : 'FAIL',
    $startupChars,
    tokens($startupChars),
    $budgets['startup']
);
if ($largestDetailPath) {
    echo '  largest detail: ' . relpath($largestDetailPath, $root);
}
echo "\n";

if (! $startupOk) {
    $failures[] = 'Worst routed startup estimate exceeds budget.';
}

echo "\nBroken routed context paths\n";
$broken = [];
foreach (array_keys($active) as $file) {
    $body = file_get_contents($file) ?: '';
    preg_match_all('/\[[^\]]+\]\(([^)#]+)(?:#[^)]+)?\)/', $body, $matches);

    foreach ($matches[1] as $link) {
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link)) {
            continue;
        }

        $target = realpath(dirname($file) . '/' . rawurldecode($link));
        if ($target === false) {
            $broken[] = relpath($file, $root) . ' -> ' . $link;
        }
    }
}

if ($broken === []) {
    echo "PASS none\n";
} else {
    foreach ($broken as $item) {
        echo "FAIL {$item}\n";
        $failures[] = 'Broken routed context path: ' . $item;
    }
}

echo "\nOversized direct context files\n";
$markdownFiles = collectFiles($root, function (string $path) use ($root): bool {
    $relative = relpath($path, $root);

    return str_ends_with($relative, '.md') && ! isExcluded($relative);
});

$oversizedDirect = [];
foreach ($markdownFiles as $file) {
    $relative = relpath($file, $root);
    $count = chars($file);
    $basename = basename($file);
    $isActive = isset($active[$file]);
    $isDirectName = in_array($basename, ['AGENTS.md', 'CLAUDE.md', 'PROJECT_CONTEXT.md', 'README.md'], true);
    $outsideContext = ! str_starts_with($relative, 'docs/context/');

    if (! $isActive && ($isDirectName || $outsideContext) && $count > $budgets['direct']) {
        $oversizedDirect[] = sprintf('%s %d chars %d tokens', $relative, $count, tokens($count));
    }
}

if ($oversizedDirect === []) {
    echo "PASS none\n";
} else {
    foreach ($oversizedDirect as $item) {
        echo "FAIL {$item}\n";
        $failures[] = 'Oversized direct context file: ' . $item;
    }
}

echo "\nSummary\n";
if ($failures === []) {
    echo "PASS context budgets and routes are clean.\n";
    exit(0);
}

foreach ($failures as $failure) {
    echo "FAIL {$failure}\n";
}

exit(1);
