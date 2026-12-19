<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The parsers used when a log file is imported */
final class SyslogParserTest extends TestCase
{
    protected function setUp(): void
    {
        $_POST = [];
    }

    public function testRfc3164Line(): void
    {
        $parsed = parseSyslogLine('<165>Aug 24 05:14:15 router1 sshd[42]: Accepted password');

        $this->assertSame(20, $parsed['facility']);
        $this->assertSame(5, $parsed['priority']);
        $this->assertSame('router1', $parsed['hostname']);
        $this->assertSame('sshd[42]', $parsed['tag']);
        $this->assertSame('Accepted password', $parsed['message']);
        $this->assertStringEndsWith('-08-24 05:14:15', $parsed['timestamp']);
    }

    public function testRfc5424LineKeepsTheOriginalReceivedTime(): void
    {
        $parsed = parseSyslogLine('<14>1 2026-03-01T10:00:00+00:00 host1 app - 2026-03-01T10:00:05+00:00 - hello world');

        $this->assertSame(1, $parsed['facility']);
        $this->assertSame(6, $parsed['priority']);
        $this->assertSame('2026-03-01 10:00:00', $parsed['timestamp']);
        $this->assertSame('2026-03-01 10:00:05', $parsed['received']);
        $this->assertSame('app', $parsed['tag']);
        $this->assertSame('hello world', $parsed['message']);
    }

    public function testRfc5424LineWithAnOtherMessageId(): void
    {
        $parsed = parseSyslogLine('<14>1 2026-03-01T10:00:00Z host1 app 12 ID47 - hello');

        $this->assertNull($parsed['received']);
    }

    public function testIsoLine(): void
    {
        $parsed = parseSyslogLine('2026-03-01 10:00:00 host1 something happened');

        $this->assertSame(
            ['facility' => 1, 'priority' => 6, 'timestamp' => '2026-03-01 10:00:00',
             'hostname' => 'host1', 'tag' => 'imported', 'message' => 'something happened'],
            $parsed
        );
    }

    public function testLineWithoutPriority(): void
    {
        $parsed = parseSyslogLine('Aug  4 05:14:15 host1 something happened');

        $this->assertSame('host1', $parsed['hostname']);
        $this->assertSame('something happened', $parsed['message']);
    }

    public function testUnknownFormatBecomesTheMessage(): void
    {
        $parsed = parseSyslogLine('  just some text  ');

        $this->assertSame('unknown', $parsed['hostname']);
        $this->assertSame('just some text', $parsed['message']);
    }

    public function testEmptyLineIsSkipped(): void
    {
        $this->assertFalse(parseSyslogLine("  \n"));
        $this->assertFalse(parseFacilitySeverityFormat(''));
    }

    public function testLongFieldsAreCut(): void
    {
        $line = '<14>Aug 24 05:14:15 ' . str_repeat('h', 300) . ' ' . str_repeat('t', 200) . ': ' . str_repeat('m', 2000);
        $parsed = parseSyslogLine($line);

        $this->assertSame(255, strlen($parsed['hostname']));
        $this->assertSame(100, strlen($parsed['tag']));
        $this->assertSame(1000, strlen($parsed['message']));
    }

    public static function facilitySeverityLines(): array
    {
        return [
            'with program' => ['May 30 18:34:25 auth.err sshd: failed', 4, 3, 'sshd', 'failed'],
            'alias' => ['May 30 18:34:25 kern.warn kernel: hot', 0, 4, 'kernel', 'hot'],
            'without program' => ['May 30 18:34:25 local7.debug hello', 23, 7, 'imported', 'hello'],
            'ISO time' => ['2026-05-30 18:34:25 mail.info postfix: sent', 2, 6, 'postfix', 'sent'],
            'unknown names' => ['May 30 18:34:25 nope.nope app: x', 1, 6, 'app', 'x'],
        ];
    }

    #[DataProvider('facilitySeverityLines')]
    public function testFacilitySeverityFormat(string $line, int $facility, int $priority, string $tag, string $message): void
    {
        $_POST['use_facility_severity_format'] = '1';
        $parsed = parseSyslogLine($line);

        $this->assertSame($facility, $parsed['facility']);
        $this->assertSame($priority, $parsed['priority']);
        $this->assertSame($tag, $parsed['tag']);
        $this->assertSame($message, $parsed['message']);
    }
}
