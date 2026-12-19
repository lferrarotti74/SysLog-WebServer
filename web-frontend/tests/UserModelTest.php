<?php
use PHPUnit\Framework\TestCase;

final class UserModelTest extends TestCase
{
    private FakeDatabase $database;
    private UserModel $users;

    protected function setUp(): void
    {
        $this->database = new FakeDatabase();
        $this->users = new UserModel($this->database);
    }

    private function account(string $password): array
    {
        return ['id' => 7, 'username' => 'ann', 'role' => 'viewer',
                'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 4])];
    }

    public function testTheRightPasswordSignsInWithoutReturningTheHash(): void
    {
        $this->database->rows = [$this->account('secret-password')];

        $user = $this->users->authenticate('ann', 'secret-password');

        $this->assertSame('ann', $user['username']);
        $this->assertArrayNotHasKey('password_hash', $user);
        $this->assertStringContainsString('is_active = 1', $this->database->statements[0]->sql);
        $this->assertStringContainsString('last_login', $this->database->statements[1]->sql);
    }

    public function testAWrongPasswordOrUnknownUserIsRefused(): void
    {
        $this->database->rows = [$this->account('secret-password'), null];

        $this->assertFalse($this->users->authenticate('ann', 'wrong'));
        $this->assertFalse($this->users->authenticate('nobody', 'secret-password'));
    }

    public function testANewUserIsStoredWithAHashedPassword(): void
    {
        $this->assertTrue($this->users->createUser('bob', 'secret-password'));

        [$username, $email, $hash, , $role] = $this->database->statements[0]->params;
        $this->assertSame('bob', $username);
        $this->assertStringStartsWith('bob@', $email);
        $this->assertTrue(password_verify('secret-password', $hash));
        $this->assertSame('viewer', $role);
    }

    public function testThePasswordChangeNeedsTheCurrentPassword(): void
    {
        $this->database->rows = [$this->account('old-password')];
        $this->assertFalse($this->users->updatePassword(7, 'wrong', 'new-password'));
        $this->assertCount(1, $this->database->statements);

        $this->database->rows = [$this->account('old-password')];
        $this->assertTrue($this->users->updatePassword(7, 'old-password', 'new-password'));
        $this->assertTrue(password_verify('new-password', end($this->database->statements)->params[0]));
    }

    public function testTheAdminAccountCannotBeDeleted(): void
    {
        $this->database->rows = [['username' => 'admin'], null, ['username' => 'bob']];

        $this->assertFalse($this->users->deleteUser(1));
        $this->assertFalse($this->users->deleteUser(2));
        $this->assertTrue($this->users->deleteUser(3));
        $this->assertStringStartsWith('DELETE', end($this->database->statements)->sql);
    }

    public function testASessionExpiresAfterADay(): void
    {
        $this->users->createSession(7, 'abc', '192.0.2.1', 'agent');

        $expires = strtotime($this->database->statements[0]->params[4]);
        $this->assertEqualsWithDelta(time() + 86400, $expires, 5);
    }

    public function testDatabaseFailuresAreRefusals(): void
    {
        $this->database->failPrepare = true;

        $this->assertFalse($this->users->authenticate('ann', 'x'));
        $this->assertFalse($this->users->createSession(1, 'abc'));
        $this->assertFalse($this->users->validateSession('abc'));
        $this->assertFalse($this->users->destroySession('abc'));
        $this->assertFalse($this->users->cleanExpiredSessions());
        $this->assertFalse($this->users->createUser('bob', 'secret-password'));
        $this->assertFalse($this->users->updatePassword(1, 'a', 'b'));
        $this->assertFalse($this->users->deleteUser(1));
    }

    public function testOnlyAnEnvironmentSettingAllowsTheDefaultPassword(): void
    {
        putenv('ALLOW_DEFAULT_PASSWORD');
        $this->assertFalse(Auth::defaultPasswordAllowed());

        putenv('ALLOW_DEFAULT_PASSWORD=1');
        $this->assertTrue(Auth::defaultPasswordAllowed());
        putenv('ALLOW_DEFAULT_PASSWORD');
    }
}
