<?php

// Optional external autoloader allows read-only reuse of installed dependencies.
$root = dirname(__DIR__, 2);
$loader = require getenv('REPORT_TEST_AUTOLOAD') ?: $root.'/vendor/autoload.php';
$loader->setPsr4('App\\', $root.'/app');
$loader->setPsr4('Tests\\', $root.'/tests');
// Optimised Composer classmaps can still point to the original checkout.
$classMap = [];
foreach (['App' => 'app', 'Tests' => 'tests'] as $namespace => $directory) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory)) as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $relative = substr($file->getPathname(), strlen($root.'/'.$directory) + 1, -4);
            $classMap[$namespace.'\\'.str_replace(['/', '\\'], '\\', $relative)] = $file->getPathname();
        }
    }
}
$loader->addClassMap($classMap);
