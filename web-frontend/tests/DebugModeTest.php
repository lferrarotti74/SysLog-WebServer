<?php
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** What only happens in development. Constants cannot be undone, so each test has its own process */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DebugModeTest extends TestCase
{
    private function debugging(): void
    {
        define('DEBUG_MODE', true);
        define('DB_DEBUG', true);
    }

    public function testTheConfigurationLoadsTheDebugHelper(): void
    {
        $helper = dirname(__DIR__) . '/web/debug_helper.php';
        // Developers have their own, which is used as it is
        $temporary = !file_exists($helper);
        if ($temporary) {
            file_put_contents($helper, "<?php define('DEBUG_MODE', true);\n");
        }
        try {
            require dirname(__DIR__) . '/web/config.php';
        } finally {
            $temporary && unlink($helper);
        }

        $this->assertTrue(DEBUG_MODE);
    }

    public function testParsedLinesAreCollectedUpToALimit(): void
    {
        $this->debugging();
        for ($line = 0; $line < 205; $line++) {
            parseSyslogLine("line $line");
        }

        $this->assertCount(200, debug_log('more'));
    }

    public function testLogSearchesAreTraced(): void
    {
        $this->debugging();
        (new LogModel(new FakeDatabase()))->getFilteredLogs([], 1, 10);

        $this->assertStringContainsString('LogModel::getFilteredLogs', json_encode(debug_log('last')));
    }

    public function testTheQueryLogKeepsTheLatestEntries(): void
    {
        $this->debugging();
        $database = (new ReflectionClass(Database::class))->newInstanceWithoutConstructor();
        (new ReflectionMethod($database, 'logConnection'))->invoke($database, ['database' => 'd', 'host' => 'h']);
        $this->assertSame('Connected to database: d on h', Database::getQueryLog()[0]['message']);

        for ($query = 0; $query < 105; $query++) {
            Database::addQueryToLog(['query' => "SELECT $query", 'error' => 'broken']);
        }

        $log = Database::getQueryLog();
        $this->assertCount(101, $log);
        $this->assertSame('SELECT 104', end($log)['query']);
    }
}
