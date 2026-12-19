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
    /** SQL sent without preparing it */
    public array $queries = [];
    public int $affected = 3;

    public function getConnection(): self
    {
        return $this;
    }

    public function query(string $sql): bool
    {
        $this->queries[] = $sql;
        return true;
    }

    public function prepare(string $sql): FakeStatement|false
    {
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

    public function execute(): bool
    {
        return true;
    }

    public function get_result(): object
    {
        // One queued row is the whole result of this SELECT
        $row = array_shift($this->database->rows);
        return new class ($row) {
            public function __construct(private ?array $row)
            {
            }

            public function fetch_assoc(): ?array
            {
                $row = $this->row;
                $this->row = null;
                return $row;
            }
        };
    }

    public function close(): void
    {
    }
}
