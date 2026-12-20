<?php
use PHPUnit\Framework\TestCase;

/** The Database wrapper when there is no usable server */
final class DatabaseTest extends TestCase
{
    private function database(array $config): Database
    {
        $reflection = new ReflectionClass(Database::class);
        $database = $reflection->newInstanceWithoutConstructor();
        $reflection->getConstructor()->invoke($database, $config);
        return $database;
    }

    public function testWithoutSettingsThereIsNoConnection(): void
    {
        $database = $this->database([]);

        $this->assertNull($database->getConnection());
        $database->close();
    }

    public function testAnUnreachableServerGivesNoConnection(): void
    {
        $database = $this->database(['database' =>
            ['host' => '127.0.0.1', 'user' => 'u', 'password' => 'p', 'database' => 'd']]);

        $this->assertNull($database->getConnection());
    }

    public function testALostConnectionIsNotHandedOut(): void
    {
        $lost = new class extends mysqli {
            public function __construct()
            {
            }

            public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): mysqli_result|bool
            {
                throw new mysqli_sql_exception('server has gone away');
            }

            public function close(): true
            {
                return true;
            }
        };
        $database = $this->database(['database' =>
            ['host' => '127.0.0.1', 'user' => 'u', 'password' => 'p', 'database' => 'd']]);
        (new ReflectionProperty($database, 'connection'))->setValue($database, $lost);

        $this->assertNull($database->getConnection());

        (new ReflectionProperty($database, 'connection'))->setValue($database, $lost);
        $database->close();
    }

    public function testThereIsOnlyOneInstance(): void
    {
        $instance = new ReflectionProperty(Database::class, 'instance');
        $instance->setValue(null, null);
        try {
            $this->assertSame(Database::getInstance([]), Database::getInstance([]));
        } finally {
            $instance->setValue(null, null);
        }
    }

    public function testTheQueryLogStaysEmptyOutsideDebugging(): void
    {
        Database::addQueryToLog(['query' => 'SELECT 1']);

        $this->assertSame([], Database::getQueryLog());
    }
}
