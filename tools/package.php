<?php

declare(strict_types=1);

// Build the WordPress upload directly from a checkout without installing Composer.
if (PHP_SAPI !== 'cli') {
    exit;
}
if (!class_exists(ZipArchive::class)) {
    throw new RuntimeException('Enable the PHP zip extension to package AgentReady.');
}

$root = dirname(__DIR__);
$header = file_get_contents($root . '/agentready.php');
$readme = file_get_contents($root . '/readme.txt');
if (!preg_match('/^\s*\* Version:\s+(\d+\.\d+\.\d+)\s*$/m', $header, $matches)) {
    throw new RuntimeException('Missing plugin version in agentready.php.');
}
$version = $matches[1];
if (!preg_match('/^Stable tag:\s+(\S+)/m', $readme, $matches) || $matches[1] !== $version) {
    throw new RuntimeException('The WordPress stable tag must match the plugin version.');
}

$paths = ['agentready.php', 'LICENSE', 'readme.txt'];
$source = new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS);
foreach (new RecursiveIteratorIterator($source) as $file) {
    if ($file->isLink()) {
        throw new RuntimeException('Refusing to package a symlink in src/.');
    }
    if ($file->isFile() && $file->getExtension() === 'php') {
        $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    }
}
sort($paths, SORT_STRING);

$dist = $root . '/dist';
if (!is_dir($dist) && !mkdir($dist, 0755)) {
    throw new RuntimeException('Cannot create dist/.');
}
$name = "agentready-wp-$version.zip";
$output = "$dist/$name";
$archive = new ZipArchive();
if ($archive->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    throw new RuntimeException("Cannot open $name for writing.");
}
foreach ($paths as $path) {
    $entry = "agentready-wp/$path";
    $bytes = file_get_contents("$root/$path");
    // Normalize text, permissions and modification times across checkouts.
    if ($bytes === false || !$archive->addFromString($entry, str_replace("\r\n", "\n", $bytes))
        || !$archive->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, 0100644 << 16)
        || !$archive->setMtimeName($entry, 946684800)) {
        throw new RuntimeException("Could not package $path.");
    }
}
if (!$archive->close()) {
    throw new RuntimeException("Could not finish $name.");
}
$hash = hash_file('sha256', $output);
if ($hash === false || file_put_contents("$output.sha256", "$hash  $name\n") === false) {
    throw new RuntimeException("Could not write the checksum for $name.");
}
echo "Built dist/$name with " . count($paths) . " files.\nSHA-256 $hash\n";
