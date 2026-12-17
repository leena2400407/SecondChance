<?php
use PHPUnit\Framework\TestCase;
require_once dirname(__DIR__, 2) . '/SecondChance/includes/auth.php';

final class AuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
    }

    public function testGuestIsNotLoggedIn(): void
    {
        $this->assertFalse(isLoggedIn());
        $this->assertFalse(isAdmin());
        $this->assertNull(currentUser());
    }

    public function testNormalUserIsLoggedInButNotAdmin(): void
    {
        $_SESSION['user_id'] = 12;
        $_SESSION['role'] = 'user';
        $_SESSION['fname'] = 'Test';
        $_SESSION['full_name'] = 'Test User';

        $this->assertTrue(isLoggedIn());
        $this->assertFalse(isAdmin());
        $this->assertSame(12, currentUser()['id']);
        $this->assertSame('user', currentUser()['role']);
    }

    public function testAdminRoleIsRecognized(): void
    {
        $_SESSION['user_id'] = 1;
        $_SESSION['role'] = 'admin';
        $this->assertTrue(isAdmin());
    }

    public function testCsrfTokenMustMatchAndBeString(): void
    {
        $_SESSION['csrf_token'] = 'known-token';
        $_POST['csrf_token'] = 'known-token';
        $this->assertTrue(validToken());
        $_POST['csrf_token'] = 'wrong-token';
        $this->assertFalse(validToken());
        $_POST['csrf_token'] = ['known-token'];
        $this->assertFalse(validToken());
        unset($_POST['csrf_token']);
        $this->assertFalse(validToken());
    }

    public function testInputHelpersRejectArrayValues(): void
    {
        $_POST['name'] = ['bad'];
        $_POST['password'] = ['bad'];
        $this->assertSame('', formText('name'));
        $this->assertSame('', formPassword('password'));
    }

    public function testPersonNameBoundariesAndInvalidCharacters(): void
    {
        $this->assertTrue(validPersonName('Leena Mohamed'));
        $this->assertTrue(validPersonName('أحمد علي'));
        $this->assertFalse(validPersonName('A'));
        $this->assertFalse(validPersonName(str_repeat('A', 51)));
        $this->assertFalse(validPersonName('User123'));
    }

    public function testPhoneNumberValidation(): void
    {
        $this->assertTrue(validPhoneNumber('+201001234567'));
        $this->assertTrue(validPhoneNumber('01012345678'));
        $this->assertFalse(validPhoneNumber('123'));
        $this->assertFalse(validPhoneNumber('01012abc678'));
    }

    public function testPasswordValidationBoundaries(): void
    {
        $this->assertTrue(validNewPassword('abc12345'));
        $this->assertFalse(validNewPassword('abc1234'));
        $this->assertFalse(validNewPassword(str_repeat('a', 73) . '1'));
        $this->assertFalse(validNewPassword('onlyletters'));
        $this->assertFalse(validNewPassword('12345678'));
    }
}
