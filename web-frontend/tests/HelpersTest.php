<?php
use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    public function testATimestampWithoutYearIsNeverFarInTheFuture(): void
    {
        // Five months back and seven months ahead, relative to today
        foreach (['-5 months', '+7 months'] as $offset) {
            $parsed = parseTimestampWithYear(date('M j H:i:s', strtotime($offset)));

            $this->assertLessThan(strtotime('+6 months +1 day'), $parsed);
            $this->assertGreaterThan(strtotime('-18 months'), $parsed);
        }
    }

    public function testATimestampWithYearIsKept(): void
    {
        $this->assertSame(gmmktime(3, 4, 5, 1, 2, 2020), parseTimestampWithYear('2020-01-02 03:04:05'));
    }
}
