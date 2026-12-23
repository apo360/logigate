<?php

namespace Tests\Feature;

use App\Support\LocalTestingDatabase;
use RuntimeException;
use Tests\TestCase;

class LocalTestingDatabaseTest extends TestCase
{
    public function test_accepts_the_explicitly_selected_local_sandbox(): void
    {
        self::assertNotFalse(getenv('V1_TEST_DATABASE'));
        LocalTestingDatabase::assertConnected();
        $this->addToAssertionCount(1);
    }

    public function test_rejects_invalid_names_and_a_different_connected_database(): void
    {
        $original = getenv('V1_TEST_DATABASE');
        try {
            foreach (['0', 'logigate', 'logigate_testing', 'logigate_testing_v1_invalid', 'logigate_testing_v1_0000000000'] as $name) {
                putenv('V1_TEST_DATABASE='.$name);
                try {
                    LocalTestingDatabase::assertConnected();
                    self::fail('Unsafe or mismatched database accepted.');
                } catch (RuntimeException) {
                    $this->addToAssertionCount(1);
                }
            }
        } finally {
            putenv('V1_TEST_DATABASE='.$original);
        }
    }
}
