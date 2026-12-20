<?php
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class LoggerTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/logger-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("$this->folder/*"));
        is_dir($this->folder) && rmdir($this->folder);
    }

    private function logger(array $config = []): Logger
    {
        $reflection = new ReflectionClass(Logger::class);
        $logger = $reflection->newInstanceWithoutConstructor();
        $reflection->getConstructor()->invoke($logger, $config + [
            'log_file' => "$this->folder/app.log", 'log_to_error_log' => false, 'log_to_console' => false,
        ]);
        return $logger;
    }

    public function testEveryLevelIsWrittenWithItsContext(): void
    {
        $logger = $this->logger(['log_to_error_log' => true]);
        $logger->debug('one');
        $logger->info('two', ['path' => 'a/b']);
        $logger->warning('three');
        $logger->error('four');

        $log = file_get_contents("$this->folder/app.log");
        $this->assertStringContainsString('[DEBUG] [Logger::debug] one', $log);
        $this->assertStringContainsString('two {"path":"a/b"}', $log);
        $this->assertStringContainsString('[WARNING]', $log);
        $this->assertStringContainsString('[ERROR]', $log);
    }

    public function testMessagesBelowTheMinimumLevelAreSkipped(): void
    {
        $this->assertTrue($this->logger(['min_level' => Logger::ERROR])->info('quiet'));
        $this->assertFileDoesNotExist("$this->folder/app.log");
    }

    public function testAFullLogIsRotated(): void
    {
        $logger = $this->logger(['max_file_size' => 10, 'max_files' => 3]);
        foreach (['first', 'second', 'third', 'fourth'] as $message) {
            clearstatcache();
            $logger->info($message);
        }

        $this->assertStringContainsString('fourth', file_get_contents("$this->folder/app.log"));
        $this->assertStringContainsString('third', file_get_contents("$this->folder/app.log.1"));
        $this->assertFileExists("$this->folder/app.log.2");
        $this->assertFileDoesNotExist("$this->folder/app.log.4");
    }

    public function testTheBrowserOutputIsEscaped(): void
    {
        $logger = $this->logger(['log_to_console' => true]);

        ob_start();
        // The test runner has printed already, so the method is called past that check
        (new ReflectionMethod($logger, 'outputToConsole'))->invoke($logger, 'ERROR', '<b>', ['k' => '<i>']);
        $html = ob_get_clean();

        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringContainsString('&lt;i&gt;', $html);
    }

    #[RunInSeparateProcess]
    public function testMessagesReachTheBrowserConsoleWhenAsked(): void
    {
        ob_start();
        $this->logger(['log_to_console' => true])->error('seen');

        $this->assertStringContainsString('seen', ob_get_clean());
    }
}
