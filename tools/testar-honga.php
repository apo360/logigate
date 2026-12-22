<?php

// Run only the integration's transaction-based tests with local, untracked credentials.
$projectDir = dirname(__DIR__);
chdir($projectDir);
require $projectDir.'/vendor/autoload.php';
Dotenv\Dotenv::createUnsafeMutable($projectDir, '.env.testing')->load();
if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'logigate_testing'
    || ! in_array(getenv('DB_HOST'), ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('Estes testes requerem a base local logigate_testing.');
}
$_SERVER['argv'] = ['phpunit', 'tests/Feature/Honga', '--no-progress'];
$_SERVER['argc'] = count($_SERVER['argv']);
require $projectDir.'/vendor/phpunit/phpunit/phpunit';
