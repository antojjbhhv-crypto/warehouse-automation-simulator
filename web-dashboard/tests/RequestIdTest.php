<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use WarehouseDashboard\Support\RequestId;

final class RequestIdTest extends TestCase
{
    public function testIdHasExactly32Characters(): void
    {
        self::assertSame(32, strlen((new RequestId())->value()));
    }

    public function testIdConsistsOfLowercaseHexadecimal(): void
    {
        self::assertMatchesRegularExpression(
            '/\A[0-9a-f]{32}\z/',
            (new RequestId())->value(),
        );
    }

    public function testIdMatchesPythonPattern(): void
    {
        $id = (new RequestId())->value();

        self::assertMatchesRegularExpression(
            '/\A[0-9A-Za-z-]{1,64}\z/',
            $id,
        );
        self::assertTrue(RequestId::isValid($id));
    }

    public function testEmptyIdIsRejected(): void
    {
        self::assertFalse(RequestId::isValid(''));
    }

    public function testIdWithUnderscoreIsRejected(): void
    {
        self::assertFalse(RequestId::isValid('abc_123'));
    }

    public function testIdLongerThan64CharactersIsRejected(): void
    {
        self::assertTrue(RequestId::isValid(str_repeat('a', 64)));
        self::assertFalse(RequestId::isValid(str_repeat('a', 65)));
    }

    public function testIdsWithInvalidCharactersAreRejected(): void
    {
        self::assertFalse(RequestId::isValid('bad id'));
        self::assertFalse(RequestId::isValid('semi;colon'));
        self::assertFalse(RequestId::isValid("trailing-newline\n"));
        self::assertFalse(RequestId::isValid('кириллица'));
    }

    public function testSameInstanceReturnsStableId(): void
    {
        $requestId = new RequestId();

        self::assertSame($requestId->value(), $requestId->value());
    }

    public function testDifferentInstancesCreateDifferentIds(): void
    {
        self::assertNotSame(
            (new RequestId())->value(),
            (new RequestId())->value(),
        );
    }

    public function testClientRequestIdHeaderIsIgnored(): void
    {
        $previous = $_SERVER['HTTP_X_REQUEST_ID'] ?? null;
        $_SERVER['HTTP_X_REQUEST_ID'] = 'client-id-123';

        try {
            $generated = (new RequestId())->value();
        } finally {
            if ($previous === null) {
                unset($_SERVER['HTTP_X_REQUEST_ID']);
            } else {
                $_SERVER['HTTP_X_REQUEST_ID'] = $previous;
            }
        }

        self::assertNotSame('client-id-123', $generated);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $generated);
    }

    public function testConstructorAcceptsNoClientSuppliedId(): void
    {
        $constructor = (new ReflectionClass(RequestId::class))->getConstructor();

        self::assertNotNull($constructor);
        self::assertSame(0, $constructor->getNumberOfParameters());
    }

    public function testSourceDoesNotAccessHeadersOrUseWeakRandomness(): void
    {
        $source = file_get_contents(__DIR__ . '/../app/Support/RequestId.php');

        self::assertIsString($source);
        self::assertStringContainsString('bin2hex(random_bytes(16))', $source);
        self::assertStringNotContainsString('HTTP_X_REQUEST_ID', $source);
        self::assertStringNotContainsString('getallheaders', $source);
        self::assertStringNotContainsString('$_SERVER', $source);
        self::assertStringNotContainsString('uniqid', $source);
        self::assertStringNotContainsString('mt_rand', $source);
        self::assertStringNotContainsString('$_SESSION', $source);
    }
}
