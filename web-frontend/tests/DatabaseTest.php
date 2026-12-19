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

    public function testTheQueryLogStaysEmptyOutsideDebugging(): void
    {
        Database::addQueryToLog(['query' => 'SELECT 1']);

        $this->assertSame([], Database::getQueryLog());
    }
}
