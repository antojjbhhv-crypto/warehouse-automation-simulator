<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Support\CsrfToken;

final class CsrfTokenTest extends TestCase
{
    private CsrfToken $csrf;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->csrf = new CsrfToken();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testGeneratesStableTokenAndValidatesIt(): void
    {
        $token = $this->csrf->get();

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        self::assertSame($token, $this->csrf->get());
        self::assertTrue($this->csrf->isValid($token));
    }

    public function testRejectsMissingWrongAndEmptyTokens(): void
    {
        $token = $this->csrf->get();

        self::assertFalse($this->csrf->isValid(null));
        self::assertFalse($this->csrf->isValid(''));
        self::assertFalse($this->csrf->isValid($token . 'x'));
    }

    public function testUsesExistingSessionToken(): void
    {
        $_SESSION['warehouse_dashboard_csrf'] = 'existing-token';

        self::assertSame('existing-token', $this->csrf->get());
        self::assertTrue($this->csrf->isValid('existing-token'));
    }
}