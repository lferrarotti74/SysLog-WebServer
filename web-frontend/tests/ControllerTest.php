<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Controllers, with their database models and redirects replaced */
final class ControllerTest extends TestCase
{
    protected function tearDown(): void
    {
        $_GET = $_POST = $_SESSION = [];
    }

    private function controller(string $class, array $properties = []): object
    {
        $reflection = new ReflectionClass($class);
        $controller = $reflection->newInstanceWithoutConstructor();
        foreach ($properties as $name => $value) {
            $reflection->getProperty($name)->setValue($controller, $value);
        }
        return $controller;
    }

    private function invoke(object $object, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($object, $method))->invoke($object, ...$arguments);
    }

    public static function newUsers(): array
    {
        $valid = ['csrf_token' => 't', 'username' => 'bob', 'password' => 'secret', 'confirm_password' => 'secret'];
        return [
            'no token' => [['csrf_token' => 'x'] + $valid, 'Invalid security token. Please try again.'],
            'no name' => [['username' => ' '] + $valid, 'Username and password are required.'],
            'bad email' => [['email' => 'nope'] + $valid, 'Invalid email format.'],
            'mismatch' => [['confirm_password' => 'other'] + $valid, 'Passwords do not match.'],
        ];
    }

    #[DataProvider('newUsers')]
    public function testAUserIsNotCreatedFromABadForm(array $form, string $error): void
    {
        $users = $this->createMock(UserModel::class);
        $users->expects($this->never())->method('createUser');
        $_POST = $form;
        $_SESSION = ['csrf_token' => 't'];
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $this->controller(UserController::class, ['userModel' => $users, 'auth' => $this->createStub(Auth::class)])
            ->createUser();

        $this->assertSame($error, $_SESSION['user_error']);
    }

    public function testANewUserGetsOnlyAKnownRole(): void
    {
        $users = $this->createMock(UserModel::class);
        $users->expects($this->exactly(2))->method('createUser')
            ->with('bob', 'secret', '', '', 'viewer')->willReturn(true, false);
        $_POST = ['csrf_token' => 't', 'username' => 'bob', 'password' => 'secret', 'confirm_password' => 'secret',
                  'role' => 'root'];
        $_SESSION = ['csrf_token' => 't'];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $controller = $this->controller(UserController::class,
            ['userModel' => $users, 'auth' => $this->createStub(Auth::class)]);

        $controller->createUser();
        $this->assertSame("User 'bob' created successfully.", $_SESSION['user_message']);

        $controller->createUser();
        $this->assertStringContainsString('already be in use', $_SESSION['user_error']);
    }

    public static function deletions(): array
    {
        return [
            'not a form' => ['GET', [], null],
            'no token' => ['POST', ['csrf_token' => 'x', 'user_id' => '2'], 'Invalid security token. Please try again.'],
            'no user' => ['POST', ['csrf_token' => 't'], 'Invalid user ID.'],
            'refused' => ['POST', ['csrf_token' => 't', 'user_id' => '1'],
                          'Failed to delete user. The user may not exist or cannot be deleted.'],
        ];
    }

    #[DataProvider('deletions')]
    public function testAUserIsNotDeleted(string $method, array $form, ?string $error): void
    {
        $users = $this->createStub(UserModel::class);
        $users->method('deleteUser')->willReturn(false);
        $_SERVER['REQUEST_METHOD'] = $method;
        $_POST = $form;
        $_SESSION = ['csrf_token' => 't'];

        $this->controller(UserController::class, ['userModel' => $users, 'auth' => $this->createStub(Auth::class)])
            ->deleteUser();

        $this->assertSame($error, $_SESSION['user_error'] ?? null);
    }

    public function testTheUserListIsEmptyWithoutADatabase(): void
    {
        $users = $this->createStub(UserModel::class);
        $users->method('getDb')->willReturn(null);
        $database = new FakeDatabase();
        $database->onQuery = fn() => false;
        $controller = $this->controller(UserController::class, ['userModel' => $users]);

        $this->assertSame([], $controller->index()['users']);

        $users = $this->createStub(UserModel::class);
        $users->method('getDb')->willReturn($database);
        $this->assertSame([], $this->controller(UserController::class, ['userModel' => $users])->index()['users']);
    }

    public static function passwords(): array
    {
        return [
            'empty' => ['', 'a', 'a', 'All fields are required'],
            'mismatch' => ['old-password', 'new-password', 'other', 'New passwords do not match'],
            'short' => ['old-password', 'short', 'short', 'New password must be at least 8 characters long'],
            'unchanged' => ['old-password', 'old-password', 'old-password', 'Choose a new password, different from the current and the default one'],
            'default' => ['old-password', 'admin123', 'admin123', 'Choose a new password, different from the current and the default one'],
            'good' => ['old-password', 'new-password', 'new-password', ''],
        ];
    }

    #[DataProvider('passwords')]
    public function testPasswordRules(string $current, string $new, string $confirm, string $problem): void
    {
        $controller = $this->controller(PasswordController::class);

        $this->assertSame($problem, $this->invoke($controller, 'passwordProblem', $current, $new, $confirm));
    }

    private function logController(LogModel $logs): LogController
    {
        return $this->controller(LogController::class, ['logModel' => $logs]);
    }

    public function testAFileIsImportedInBatches(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        file_put_contents($file, str_repeat("2026-03-01 10:00:00 host message\n", 150));
        $logs = $this->createMock(LogModel::class);
        $logs->expects($this->exactly(2))->method('insertLogEntries')
            ->willReturnCallback(fn(array $entries) => ['success' => count($entries), 'errors' => 0]);

        $result = $this->invoke($this->logController($logs), 'importFile', ['name' => 'a.log', 'tmp_name' => $file]);
        unlink($file);

        $this->assertSame('Successfully processed 150 log entries. Skipped: 0 entries from 151 total lines.', $result['message']);
    }

    public function testAFailedImportIsRolledBack(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        file_put_contents($file, "one line\n");
        $logs = $this->createMock(LogModel::class);
        $logs->method('insertLogEntries')->willThrowException(new RuntimeException('broken'));
        $logs->expects($this->once())->method('rollback');

        $result = $this->invoke($this->logController($logs), 'importFile', ['name' => 'a.log', 'tmp_name' => $file]);
        unlink($file);

        $this->assertFalse($result['success']);
        $this->assertSame('Error processing log file: broken', $result['message']);
    }

    public function testUploadLimits(): void
    {
        $controller = $this->logController($this->createStub(LogModel::class));
        $config = ['max_size' => 1048576, 'allowed_extensions' => ['txt', 'log']];
        $check = fn(string $name, int $size) => $this->invoke($controller, 'uploadProblem',
            ['name' => $name, 'size' => $size], $config);

        $this->assertSame('', $check('a.LOG', 10));
        $this->assertSame('File is too large. Maximum size is 1MB', $check('a.log', 2000000));
        $this->assertSame('Invalid file extension. Allowed extensions are: txt, log', $check('a.php', 10));
    }

    public function testImportedEntriesKeepTheOriginalTimeOnlyWhenAsked(): void
    {
        $controller = $this->logController($this->createStub(LogModel::class));
        $parsed = parseSyslogLine('2026-03-01 10:00:00 host message');

        $entry = $this->invoke($controller, 'toEntry', $parsed, 'raw');
        $this->assertNotSame('2026-03-01 10:00:00', $entry['ReceivedAt']);

        $_POST['keep_original_times'] = '1';
        $entry = $this->invoke($controller, 'toEntry', $parsed, 'raw');
        $this->assertSame('2026-03-01 10:00:00', $entry['ReceivedAt']);
        $this->assertSame('host', $entry['FromHost']);
    }

    public function testExportedRows(): void
    {
        $controller = $this->logController($this->createStub(LogModel::class));
        $row = ['ReceivedAt' => '2026-03-01 10:00:05', 'DeviceReportedTime' => '2026-03-01 10:00:00',
                'Facility' => 1, 'Priority' => 6, 'FacilityName' => 'user', 'SeverityName' => 'info',
                'FromHost' => 'my host', 'ProgramName' => 'app', 'SysLogTag' => 'app:', 'Message' => "=1+1\nnext"];

        $this->assertSame("'=1+1\nnext", $this->invoke($controller, 'csvCells', $row)[6]);
        $this->assertSame(
            "<14>1 2026-03-01T10:00:00+00:00 my_host app - 2026-03-01T10:00:05+00:00 - =1+1 next\n",
            $this->invoke($controller, 'syslogLine', $row)
        );
    }

    public function testASessionIsOnlyValidWithADatabaseRecord(): void
    {
        $users = $this->createStub(UserModel::class);
        $users->method('validateSession')->willReturn(['username' => 'bob'], false);
        $auth = $this->controller(Auth::class, ['userModel' => $users]);

        $this->assertFalse($auth->isLoggedIn());

        $_SESSION['syslog_session'] = 'id';
        $this->assertTrue($auth->isLoggedIn());
        $this->assertSame('bob', $_SESSION['user_data']['username']);

        $this->assertFalse($auth->isLoggedIn());
        $this->assertSame([], $_SESSION);
    }
}
