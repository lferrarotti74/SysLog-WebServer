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

    public function getConnection(): self
    {
        return $this;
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

    public function __construct(private FakeDatabase $database, public string $sql)
    {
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
        $row = array_shift($this->database->rows);
        return new class ($row) {
            public function __construct(private ?array $row)
            {
            }

            public function fetch_assoc(): ?array
            {
                return $this->row;
            }
        };
    }
}
