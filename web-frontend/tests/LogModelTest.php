<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LogModelTest extends TestCase
{
    private FakeDatabase $database;
    private LogModel $logs;

    protected function setUp(): void
    {
        $this->database = new FakeDatabase();
        $this->logs = new LogModel($this->database);
    }

    public static function cleanups(): array
    {
        return [
            ['older_7d', 'INTERVAL 1 WEEK', '✅ Deleted 3 records older than 1 week'],
            ['1week', 'INTERVAL 1 WEEK', '✅ Deleted 3 records older than 1 week'],
            ['2weeks', 'INTERVAL 2 WEEK', '✅ Deleted 3 records older than 2 weeks'],
            ['older_30d', 'INTERVAL 1 MONTH', '✅ Deleted 3 records older than 1 month'],
            ['3months', 'INTERVAL 3 MONTH', '✅ Deleted 3 records older than 3 months'],
            ['older_180d', 'INTERVAL 6 MONTH', '✅ Deleted 3 records older than 6 months'],
            ['debug', 'Priority = 7', '✅ Deleted 3 debug-level records'],
            ['duplicates', 'copy > 1', '✅ Deleted 3 duplicate records'],
        ];
    }

    #[DataProvider('cleanups')]
    public function testCleanup(string $action, string $condition, string $message): void
    {
        $this->assertSame($message, $this->logs->handleDataCleanup($action));
        $this->assertStringContainsString($condition, $this->database->statements[0]->sql);
        $this->assertSame(['OPTIMIZE TABLE SystemEvents'], $this->database->queries);
    }

    public function testDeletingEverythingAndUnknownChoices(): void
    {
        $this->assertSame('✅ All syslog data has been deleted', $this->logs->handleDataCleanup('all'));
        $this->assertSame(['TRUNCATE TABLE SystemEvents'], $this->database->queries);

        $this->assertSame('❌ Unknown cleanup action: x', $this->logs->handleDataCleanup('x'));
        $this->assertSame([], $this->database->statements);
    }

    public function testAFailedCleanupSaysSo(): void
    {
        $this->database->failPrepare = true;

        $this->assertSame('❌ Failed to delete debug records', $this->logs->handleDataCleanup('severity_debug'));
        $this->assertSame('❌ Failed to delete duplicate records', $this->logs->handleDataCleanup('duplicates'));
        $this->assertSame([], $this->database->queries);
    }

    public function testAPageOfEntries(): void
    {
        $this->database->rows = [['total' => 120], ['ID' => 1]];

        $result = $this->logs->getFilteredLogs(['level' => 0, 'duplicates' => 1, 'sort_field' => 'ReceivedAt'], 3, 50, 'asc');

        $this->assertSame([['ID' => 1]], $result['logs']);
        $this->assertSame(120, $result['total']);
        $this->assertEquals(3, $result['totalPages']);
        [$count, $select] = $this->database->statements;
        $this->assertSame([0], $count->params);
        $this->assertStringContainsString('ORDER BY ReceivedAt ASC, FromHost', $select->sql);
        $this->assertSame([0, 100, 50], $select->params);
    }

    public function testAFailedQueryGivesAnEmptyPage(): void
    {
        $this->database->failPrepare = true;

        $result = $this->logs->getFilteredLogs();

        $this->assertSame([], $result['logs']);
        $this->assertSame(0, $result['total']);
    }
}
