<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Support\Flash;

final class FlashTest extends TestCase
{
    private Flash $flash;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->flash = new Flash();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testStoresAndPullsFlashOnce(): void
    {
        $this->flash->set('success', 'Förderband gestartet.');

        self::assertSame(
            ['type' => 'success', 'message' => 'Förderband gestartet.'],
            $this->flash->pull(),
        );
        self::assertNull($this->flash->pull());
    }

    public function testRejectsUnknownFlashType(): void
    {
        $_SESSION['warehouse_dashboard_flash'] = [
            'type' => 'warning',
            'message' => 'Unexpected',
        ];

        self::assertNull($this->flash->pull());
    }

    public function testReturnsNullWhenFlashIsMissing(): void
    {
        self::assertNull($this->flash->pull());
    }
}