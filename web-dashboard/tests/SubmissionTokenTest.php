<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Support\SubmissionToken;

final class SubmissionTokenTest extends TestCase
{
    private SubmissionToken $tokens;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->tokens = new SubmissionToken();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testIssuesStableToken(): void
    {
        $token = $this->tokens->issue();

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        self::assertSame($token, $this->tokens->issue());
    }

    public function testConsumesTokenOnlyOnce(): void
    {
        $token = $this->tokens->issue();

        self::assertTrue($this->tokens->consume($token));
        self::assertFalse($this->tokens->consume($token));
        self::assertNotSame($token, $this->tokens->issue());
    }

    public function testRejectsMissingAndWrongTokensWithoutConsuming(): void
    {
        $token = $this->tokens->issue();

        self::assertFalse($this->tokens->consume(null));
        self::assertFalse($this->tokens->consume(''));
        self::assertFalse($this->tokens->consume($token . 'x'));
        self::assertTrue($this->tokens->consume($token));
    }
}