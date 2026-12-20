<?php
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** Each test needs its own process: PHP sessions and the singleton are global */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SessionManagerTest extends TestCase
{
    private function manager(array $config = []): SessionManager
    {
        // Nothing has been printed yet in this process, so the session can still start
        return SessionManager::getInstance($config);
    }

    /** Data left by an earlier request */
    private function storedSession(array $data): void
    {
        session_start();
        $_SESSION = $data;
        session_write_close();
    }

    public function testCsrfTokens(): void
    {
        $manager = $this->manager();
        $token = $manager->getCSRFToken();

        $this->assertSame(64, strlen($token));
        $this->assertTrue($manager->validateCSRFToken($token));
        $this->assertFalse($manager->validateCSRFToken('other'));
        $this->assertFalse($manager->validateCSRFToken(null));

        $this->assertNotSame($token, $manager->regenerateCSRFToken());
        $this->assertFalse($manager->validateCSRFToken($token));
    }

    public function testTheSessionCookieIsProtected(): void
    {
        $this->manager();
        $cookie = session_get_cookie_params();

        $this->assertTrue($cookie['httponly']);
        $this->assertSame('Lax', $cookie['samesite']);
        $this->assertFalse($cookie['secure']);
    }

    public function testTheCookieIsSecureOverHttps(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $this->manager();

        $this->assertTrue(session_get_cookie_params()['secure']);
    }

    public function testAnIdleSessionIsCleared(): void
    {
        $this->storedSession(['_session_started_at' => 0, '_session_last_activity' => time() - 7200, 'syslog_session' => 'x']);
        $this->manager();

        $this->assertArrayNotHasKey('syslog_session', $_SESSION);
    }

    public function testAValidSessionIsKept(): void
    {
        $this->storedSession(['_session_started_at' => time(), '_session_last_activity' => time(),
                              '_session_ip' => '192.0.2.1', '_session_user_agent' => '', 'syslog_session' => 'x']);
        $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
        $this->manager();

        $this->assertSame('x', $_SESSION['syslog_session']);
    }

    public function testASessionUsedFromAnotherAddressIsCleared(): void
    {
        $this->storedSession(['_session_started_at' => time(), '_session_last_activity' => time(),
                              '_session_ip' => '192.0.2.1', '_session_user_agent' => '', 'syslog_session' => 'x']);
        $_SERVER['REMOTE_ADDR'] = '192.0.2.2';
        $this->manager();

        $this->assertArrayNotHasKey('syslog_session', $_SESSION);
    }

    public function testAnOldSessionIdIsReplaced(): void
    {
        $this->storedSession(['_session_started_at' => time(), '_session_last_activity' => time(),
                              '_session_ip' => '', '_session_user_agent' => '', 'syslog_session' => 'x',
                              '_session_last_regenerated' => time() - 3600]);
        $before = session_id();
        @$this->manager();

        $this->assertNotSame($before, session_id());
        $this->assertSame('x', $_SESSION['syslog_session']);
        $this->assertEqualsWithDelta(time(), $_SESSION['_session_last_regenerated'], 5);
    }

    public function testAMissingTokenIsCreatedWhenAskedFor(): void
    {
        $manager = $this->manager();
        unset($_SESSION['csrf_token']);

        $this->assertSame(64, strlen($manager->getCSRFToken()));
    }
}
