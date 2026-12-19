<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** From the query string of the log page to the SQL conditions */
final class LogFilterTest extends TestCase
{
    protected function tearDown(): void
    {
        $_GET = [];
    }

    private function filters(array $query): array
    {
        $_GET = $query;
        $class = new ReflectionClass(LogController::class);
        return $class->getMethod('getValidatedFilters')->invoke($class->newInstanceWithoutConstructor());
    }

    private function where(array $query): array
    {
        $method = new ReflectionMethod(LogModel::class, 'buildWhere');
        return $method->invoke(new LogModel(new FakeDatabase()), $this->filters($query));
    }

    public function testNoFilters(): void
    {
        $this->assertSame(['', []], $this->where([]));
    }

    public function testTheValuesTheFormSendsForAllFilterNothing(): void
    {
        $all = ['search' => '', 'facility' => '', 'level' => '-1', 'program' => '', 'host' => '',
                'date_from' => '', 'date_to' => ''];

        $this->assertSame(['', []], $this->where($all));
    }

    public static function zeroValues(): array
    {
        return ['kern facility' => ['facility', ' AND Facility = ?'], 'emergency severity' => ['level', ' AND Priority = ?']];
    }

    #[DataProvider('zeroValues')]
    public function testZeroIsAFilterValue(string $name, string $condition): void
    {
        $this->assertSame([$condition, [0]], $this->where([$name => '0']));
    }

    public function testOutOfRangeAndNonNumericValuesAreIgnored(): void
    {
        $this->assertSame(['', []], $this->where(['facility' => '24', 'level' => '8']));
        $this->assertSame(['', []], $this->where(['facility' => 'kern', 'level' => 'x']));
    }

    public function testValuesAreBoundAsParameters(): void
    {
        [$where, $params] = $this->where([
            'search' => " it's ", 'facility' => '4', 'level' => '3', 'program' => 'sshd', 'host' => 'router',
            'date_from' => '2026-01-01', 'date_to' => '2026-01-31',
        ]);

        $this->assertStringNotContainsString("it's", $where);
        $this->assertSame(substr_count($where, '?'), count($params));
        $this->assertSame(
            ["%it's%", "%it's%", "%it's%", 4, 3, 'sshd%', '%router%', '2026-01-01 00:00:00', '2026-01-31 23:59:59'],
            $params
        );
    }

    public function testOnlyKnownSortColumnsAndDirections(): void
    {
        $filters = $this->filters(['sort_field' => 'ID; DROP TABLE users', 'sort' => 'sideways']);

        $this->assertSame('DeviceReportedTime', $filters['sort_field']);
        $this->assertSame('desc', $filters['sort']);
    }
}
