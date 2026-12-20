<?php
/**
 * Stands in for the Database class and its mysqli connection. It records every statement and
 * answers SELECTs from a queue of rows.
 */
class FakeDatabase
{
    public string $error = 'fake error';
    /** @var FakeStatement[] */
    public array $statements = [];
    /** Rows returned by the next SELECTs, one entry each (null: nothing found) */
    public array $rows = [];
    public bool $failPrepare = false;
    public bool $throwOnPrepare = false;
    public bool $throwOnExecute = false;
    /** SQL sent without preparing it */
    public array $queries = [];
    public int $affected = 3;
    /** Answers query() when set: gets the SQL, returns rows, a boolean or throws */
    public ?Closure $onQuery = null;
    public bool $executes = true;
    public array $transaction = [];

    public function autocommit(bool $mode): bool
    {
        $this->transaction[] = $mode ? 'autocommit on' : 'autocommit off';
        return true;
    }

    public function commit(): bool
    {
        $this->transaction[] = 'commit';
        return true;
    }

    public function rollback(): bool
    {
        $this->transaction[] = 'rollback';
        return true;
    }

    public function getConnection(): self
    {
        return $this;
    }

    public function query(string $sql): object|bool
    {
        $this->queries[] = $sql;
        $answer = $this->onQuery ? ($this->onQuery)($sql) : true;
        return is_array($answer) ? new FakeResult($answer) : $answer;
    }

    public function prepare(string $sql): FakeStatement|false
    {
        if ($this->throwOnPrepare) {
            throw new RuntimeException('gone');
        }
        if ($this->failPrepare) {
            return false;
        }
        return $this->statements[] = new FakeStatement($this, $sql);
    }
}

class FakeStatement
{
    public array $params = [];
    public int $affected_rows;

    public function __construct(private FakeDatabase $database, public string $sql)
    {
        $this->affected_rows = $database->affected;
    }

    public function bind_param(string $types, mixed ...$params): bool
    {
        $this->params = $params;
        return true;
    }

    public string $error = 'fake statement error';

    public function execute(): bool
    {
        if ($this->database->throwOnExecute) {
            throw new RuntimeException('gone');
        }
        return $this->database->executes;
    }

    public function get_result(): object
    {
        // One queued row is the whole result of this SELECT
        $row = array_shift($this->database->rows);
        return new FakeResult($row === null ? [] : [$row]);
    }

    public function close(): void
    {
    }
}

class FakeResult
{
    public function __construct(private array $rows)
    {
    }

    public function fetch_assoc(): ?array
    {
        return array_shift($this->rows);
    }

    public function fetch_row(): ?array
    {
        $row = array_shift($this->rows);
        return $row === null ? null : array_values($row);
    }

    public function free(): void
    {
    }
}
