<?php

declare(strict_types=1);

chdir(dirname(__DIR__));
$released = isset($argv[1]);
if ($released) {
    require $argv[1];
}
$errors = 0;
function problem(string $path, string $message): void
{
    global $errors;
    ++$errors;
    fwrite(STDERR, "{$path}: {$message}\n");
}

function prose(string $markdown): string
{
    return preg_replace('/^ *```[^\n]*\n.*?^ *``` *$/ms', '', $markdown);
}

function hasHeading(string $path, string $anchor): bool
{
    static $headings = [];
    if (!isset($headings[$path])) {
        preg_match_all('/^#+ (.+)$/m', prose(file_get_contents($path)), $matches);
        $headings[$path] = [];
        foreach ($matches[1] as $title) {
            $title = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $title);
            $slug = str_replace(' ', '-', preg_replace('/[^\p{L}\p{N}_ -]/u', '', strtolower(trim($title))));
            $id = $slug;
            for ($i = 1; isset($headings[$path][$id]); ++$i) {
                $id = "{$slug}-{$i}";
            }
            $headings[$path][$id] = true;
        }
    }

    return isset($headings[$path][$anchor]);
}

function checkPhp(string $path, string $code): void
{
    // A guide may show a complete file, statements, a method or just its attributes.
    if (!str_starts_with(ltrim($code), '<?php')) {
        if (preg_match('/^(?:public|protected|private) (?:static )?function /m', $code)) {
            $code = "class Example {\n{$code}\n}";
        } elseif (str_starts_with(ltrim($code), '#[') && str_ends_with(rtrim($code), ']')) {
            $code .= "\nfunction example() {}";
        }
        $code = "<?php " . $code;
    }
    try {
        token_get_all($code, TOKEN_PARSE);
    } catch (ParseError $e) {
        problem($path, $e->getMessage() . ' at PHP line ' . $e->getLine());
    }
}

// Check imports and explicit static calls against the clean release installation.
// Instance calls, payloads and responses are exercised by the runnable projects.
function checkImports(string $path, string $block): void
{
    preg_match_all('/^use (Restate\\\\[\w\\\\]+)(?: as (\w+))?;/m', $block, $uses, PREG_SET_ORDER);
    foreach ($uses as $use) {
        $type = $use[1];
        if ($type === 'Restate\\Attributes') {
            continue; // Namespace alias.
        }
        if (!class_exists($type) && !interface_exists($type) && !trait_exists($type)) {
            problem($path, "unreleased import: {$type}");
            continue;
        }
        $name = $use[2] ?? substr(strrchr($type, '\\'), 1);
        preg_match_all('/\b' . preg_quote($name, '/') . '::(\w+)\(/', $block, $calls);
        foreach ($calls[1] as $method) {
            if (!method_exists($type, $method)) {
                problem($path, "unreleased method: {$type}::{$method}");
            }
        }
    }
}

function checkCoverage(array $inventory): void
{
    $coverage = require __DIR__ . '/../tests/Examples/coverage.php';
    foreach (array_diff_key($inventory, $coverage) as $path => $_) {
        problem($path, 'missing from tests/Examples/coverage.php');
    }
    foreach ($coverage as $path => $targets) {
        if (!isset($inventory[$path])) {
            problem($path, 'stale coverage entry');
            continue;
        }
        $count = is_int($targets[0] ?? null) ? array_shift($targets) : 0;
        if ($count !== $inventory[$path]) {
            problem($path, "coverage declares {$count} PHP snippets, found {$inventory[$path]}");
        }
        if ($targets === []) {
            problem($path, 'expected a test or a manual verification reason');
        }
        foreach ($targets as $target) {
            if (preg_match('/^manual: \S.*\S$/', $target)) {
                continue;
            }
            [$file, $method] = array_pad(explode('::', $target, 2), 2, null);
            if (is_file($file) && str_starts_with($file, 'tests/') && str_ends_with($file, '.sh') && $method === null) {
                continue;
            }
            if (!is_file($file) || !str_ends_with($file, 'Test.php') || !preg_match('/^test\w+$/', $method ?? '')
                || !preg_match('/^    public function ' . $method . '\(/m', file_get_contents($file))) {
                problem($path, "invalid coverage target: {$target}");
            }
        }
    }
    echo count($inventory) . " coverage entries checked.\n";
}

$inventory = [];
$paths = [...glob('*.md'), ...glob('packages/*/README.md'), 'extension/README.md', 'docker/README.md'];
foreach (['docs', 'examples'] as $dir) {
    $files = new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        static fn (SplFileInfo $file): bool => !in_array($file->getFilename(), ['vendor', 'var', '.git'], true),
    );
    foreach (new RecursiveIteratorIterator($files) as $file) {
        $path = $file->getPathname();
        if ($dir === 'examples' && $path !== 'examples/README.md'
            && (in_array($file->getExtension(), ['php', 'sh', 'md'], true) || in_array($file->getFilename(), ['composer.json', 'console'], true))) {
            $inventory[$path] = 0;
        }
        if ($file->getExtension() === 'php') {
            checkPhp($file->getPathname(), file_get_contents($file->getPathname()));
        } elseif ($file->getExtension() === 'md') {
            $paths[] = $file->getPathname();
        }
    }
}
$links = 0;
$snippets = 0;
foreach ($paths as $path) {
    $text = file_get_contents($path);
    preg_match_all('/^ *```php\h*\n(.*?)^ *``` *$/ms', $text, $blocks, PREG_OFFSET_CAPTURE);
    if (isset($inventory[$path]) || (preg_match('~^docs/(tutorials|how-to)/~', $path) && !in_array($path, ['docs/tutorials/README.md', 'docs/how-to/README.md'], true))) {
        $inventory[$path] = count($blocks[1]);
    }
    foreach ($blocks[1] as [$block, $offset]) {
        ++$snippets;
        $location = $path . ':' . (substr_count($text, "\n", 0, $offset) + 1);
        checkPhp($location, $block);
        if ($released && !str_contains($text, '**Preview on main.**') && !str_starts_with($path, 'docs/decisions/')) {
            checkImports($location, $block);
        }
    }
    preg_match_all('/\]\(([^ )\n]+)\)/', prose($text), $matches);
    foreach ($matches[1] as $link) {
        // Package READMEs use absolute links so they work in the split repositories too.
        if (preg_match('~^https://github.com/restate-php/restate/(?:blob|tree)/main/(.+)$~', $link, $repo)) {
            $base = '.';
            $link = $repo[1];
        } elseif (preg_match('~^[a-z]+:~i', $link)) {
            continue;
        } else {
            $base = dirname($path);
        }
        ++$links;
        [$target, $anchor] = array_pad(explode('#', rawurldecode($link), 2), 2, '');
        $full = realpath($target === '' ? $path : $base . '/' . $target);
        if ($full === false || ($anchor !== '' && str_ends_with($full, '.md') && !hasHeading($full, $anchor))) {
            problem($path, "broken link: {$link}");
        }
    }
}
checkCoverage($inventory);
echo count($paths) . " Markdown files, {$links} local links, {$snippets} PHP snippets, {$errors} errors.\n";
exit($errors === 0 ? 0 : 1);
