<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** What the application does when the database fails, which a healthy stack never shows */
final class FailureTest extends TestCase
{
    private FakeDatabase $database;

    protected function setUp(): void
    {
        $this->database = new FakeDatabase();
    }

    protected function tearDown(): void
    {
        $_GET = $_POST = $_SESSION = [];
    }

    private function broken(): Closure
    {
        return fn() => throw new RuntimeException('gone');
    }

    private function controller(string $class, array $properties): object
    {
        $reflection = new ReflectionClass($class);
        $controller = $reflection->newInstanceWithoutConstructor();
        foreach ($properties as $name => $value) {
            $reflection->getProperty($name)->setValue($controller, $value);
        }
        return $controller;
    }

    public function testStatisticsKeepTheirDefaults(): void
    {
        $this->database->onQuery = $this->broken();
        $logs = new LogModel($this->database);

        $this->assertSame(0, $logs->getDatabaseStats()['total']);
        $this->assertSame([], $logs->getFacilities());
        $this->assertSame([], $logs->getHosts());
        $this->assertSame('❌ Database error during cleanup: gone', $logs->handleDataCleanup('all'));
    }

    public function testAFailedProgramListIsReported(): void
    {
        $this->database->onQuery = fn() => false;

        $this->expectException(LogStorageException::class);
        (new LogModel($this->database))->getDistinctPrograms();
    }

    public function testEntriesThatCannotBeStoredAreCounted(): void
    {
        $logs = new LogModel($this->database);
        $this->assertSame(['success' => 0, 'errors' => 0], $logs->insertLogEntries([]));

        $this->database->executes = false;
        $this->assertSame(['success' => 0, 'errors' => 2], $logs->insertLogEntries([[], []]));

        $this->database->failPrepare = true;
        $this->expectException(LogStorageException::class);
        $logs->insertLogEntries([[]]);
    }

    public function testTheLogPageShowsAnErrorInsteadOfFailing(): void
    {
        $this->database->onQuery = fn() => false;
        $controller = $this->controller(LogController::class, [
            'logModel' => new LogModel($this->database),
            'config' => ['pagination' => ['default_per_page' => 50, 'options' => [50]]],
        ]);

        $data = $controller->index();

        $this->assertSame('An error occurred while fetching the logs', $data['error']);
        $this->assertSame([], $data['logs']);
    }

    public function testRequestsThatAreNotFormsAreRefused(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $controller = $this->controller(LogController::class, ['config' => []]);

        $this->assertSame('Invalid request', $controller->handleUpload()['message']);
        $this->assertSame('Invalid request', $controller->handleCleanup()['message']);
        $this->assertSame(['log', 'txt'], $controller->upload()['allowed_extensions']);
    }

    public static function userCalls(): array
    {
        return [
            ['authenticate', ['a', 'b']],
            ['createSession', [1, 'id']],
            ['validateSession', ['id']],
            ['destroySession', ['id']],
            ['cleanExpiredSessions', []],
            ['updatePassword', [1, 'a', 'b']],
            ['deleteUser', [2]],
            ['createUser', ['bob', 'secret']],
        ];
    }

    #[DataProvider('userCalls')]
    public function testUserCallsFailWithoutAConnection(string $method, array $arguments): void
    {
        $this->assertFalse((new UserModel(null))->$method(...$arguments));
    }

    #[DataProvider('userCalls')]
    public function testUserCallsFailWhenAStatementCannotBePrepared(string $method, array $arguments): void
    {
        $this->database->failPrepare = true;

        $this->assertFalse((new UserModel($this->database))->$method(...$arguments));
    }

    public function testNobodySignsInWithoutAUserModel(): void
    {
        $auth = $this->controller(Auth::class, []);

        $this->assertFalse($auth->login('admin', 'password'));
        $this->assertNull($auth->getCurrentUser());
        $this->assertFalse($auth->changePassword('a', 'b'));
    }

    public static function passwordActions(): array
    {
        return [['showChangePasswordForm'], ['changePassword']];
    }

    #[DataProvider('passwordActions')]
    #[RunInSeparateProcess]
    public function testThePasswordPageExplainsThatTheDatabaseIsMissing(string $action): void
    {
        $controller = $this->controller(PasswordController::class, ['dbAvailable' => false]);

        ob_start();
        $controller->$action();
        $page = ob_get_clean();

        $this->assertStringContainsString('Database connection error', $page);
    }

    public static function staleSessions(): array
    {
        return [
            'timed out' => [['_session_last_activity' => 0]],
            'no activity recorded' => [['_session_ip' => '']],
            'another address' => [['_session_last_activity' => PHP_INT_MAX, '_session_ip' => '10.0.0.9']],
            'another browser' => [['_session_last_activity' => PHP_INT_MAX, '_session_ip' => '',
                                   '_session_user_agent' => 'other']],
            'nothing recorded' => [['_session_last_activity' => PHP_INT_MAX]],
        ];
    }

    #[DataProvider('staleSessions')]
    public function testAStaleSessionIsDiscarded(array $session): void
    {
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']);
        $manager = $this->controller(SessionManager::class, ['config' => [
            'session_timeout' => 60, 'enforce_ip_binding' => true, 'enforce_user_agent_binding' => true,
        ]]);
        session_status() === PHP_SESSION_ACTIVE || @session_start();
        $_SESSION = $session;

        @(new ReflectionMethod($manager, 'validateSession'))->invoke($manager);

        $this->assertSame([], $_SESSION);
    }
}
