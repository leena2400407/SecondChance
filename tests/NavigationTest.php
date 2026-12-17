<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/models/navigation.php';

final class NavigationTest extends TestCase
{
    /** @dataProvider menuVisibilityCases */
    public function testMenuVisibility(string $visibility, bool $signedIn, bool $admin, bool $expected): void
    {
        $this->assertSame($expected, canShowMenuItem($visibility, $signedIn, $admin));
    }

    public function menuVisibilityCases(): array
    {
        return [
            'public for guest' => ['public', false, false, true],
            'authenticated hidden from guest' => ['authenticated', false, false, false],
            'authenticated shown to member' => ['authenticated', true, false, true],
            'admin hidden from member' => ['admin', true, false, false],
            'admin shown to admin' => ['admin', true, true, true],
            'unknown visibility hidden' => ['invalid', true, true, false],
        ];
    }
}
