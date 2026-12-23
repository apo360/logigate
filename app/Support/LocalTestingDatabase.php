<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LocalTestingDatabase
{
    public static function assertConnected(): void
    {
        $sandbox = getenv('V1_TEST_DATABASE');
        $usesSandbox = $sandbox !== false && $sandbox !== '';
        $expected = $usesSandbox ? $sandbox : 'logigate_testing';
        if (($usesSandbox && ! preg_match('/^logigate_testing_v1_[a-f0-9]{10}$/', $sandbox))
            || ! app()->environment('testing')
            || DB::connection()->getDriverName() !== 'mysql'
            || ! in_array(DB::connection()->getConfig('host'), ['127.0.0.1', 'localhost'], true)
            || DB::connection()->getDatabaseName() !== $expected
            || DB::selectOne('SELECT DATABASE() AS selected_database')->selected_database !== $expected) {
            throw new RuntimeException('A local, explicitly selected testing database is required.');
        }
    }
}
