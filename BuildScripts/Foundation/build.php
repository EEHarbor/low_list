<?php

/**
 * Rebuild this add-on using the established Foundation source/stub packaging.
 *
 * Run with explicit PHP and -d phar.readonly=0 from the repository root.
 *
 * @see https://github.com/packettide/tools/blob/11a2ebabc92280b424d7aac76e78ac689eb29df7/foundation/phar.php
 */
$source = __DIR__ . '/source';
$target = dirname(__DIR__, 2) . '/low_list/low_list.phar';
$temporary = $target . '.build.phar';
$metadata = json_decode(file_get_contents(__DIR__ . '/provenance.json'), true);
if (file_exists($temporary)) {
    throw new RuntimeException('An unfinished Foundation build already exists.');
}
$stub = file_get_contents(__DIR__ . '/stub.php');
preg_match('/const LEN = ([0-9]+);/', $stub, $length);
if ((int) $length[1] !== strlen($stub) || $metadata['signature']['hash_type'] !== 'SHA-1') {
    throw new RuntimeException('Unexpected extraction offset or baseline signature.');
}
try {
    $archive = new Phar($temporary, 0, $metadata['alias']);
    $archive->startBuffering();
    $archive->buildFromDirectory($source);
    $members = array();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        $name = substr($file->getPathname(), strlen($source) + 1);
        $members[] = $name;
        $archive[$name]->chmod(isset($metadata['members'][$name]) ? $metadata['members'][$name]['permissions'] : 0755);
    }
    $archive->setStub($stub);
    $archive->setSignatureAlgorithm(Phar::SHA1);
    $archive->stopBuffering();
    if (count($archive) !== count($members)) {
        throw new RuntimeException('Unexpected built archive member count.');
    }
    foreach ($members as $name) {
        if (hash('sha256', $archive[$name]->getContent()) !== hash_file('sha256', $source . '/' . $name)) {
            throw new RuntimeException('Built member differs from source: ' . $name);
        }
    }
    unset($archive);
    if (!rename($temporary, $target)) {
        throw new RuntimeException('Could not replace the distributed archive.');
    }
} finally {
    if (is_file($temporary)) {
        unlink($temporary);
    }
}
