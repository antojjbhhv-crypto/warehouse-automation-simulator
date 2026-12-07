<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Support\FormState;

final class FormStateTest extends TestCase
{
    private FormState $state;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->state = new FormState();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testStoresAndPullsFormOnce(): void
    {
        $this->state->set(
            [
                'item_id' => 'ITEM-001',
                'barcode' => 'SKU-!!!!',
                'destination_zone' => 'A',
            ],
            ['barcode' => 'Barcode ungültig.'],
            'Bitte prüfen Sie die Eingaben.',
        );

        self::assertSame(
            [
                'values' => [
                    'item_id' => 'ITEM-001',
                    'barcode' => 'SKU-!!!!',
                    'destination_zone' => 'A',
                ],
                'errors' => ['barcode' => 'Barcode ungültig.'],
                'generalError' => 'Bitte prüfen Sie die Eingaben.',
            ],
            $this->state->pull(),
        );
        self::assertNull($this->state->pull());
    }

    public function testDropsUnknownAndNonStringValues(): void
    {
        $this->state->set(
            [
                'item_id' => ['invalid'],
                'barcode' => 'SKU-1234',
                'destination_zone' => 'A',
                'unknown' => 'ignored',
            ],
            ['unknown' => 'ignored', 'barcode' => 123],
        );

        self::assertSame(
            [
                'values' => [
                    'item_id' => '',
                    'barcode' => 'SKU-1234',
                    'destination_zone' => 'A',
                ],
                'errors' => [],
                'generalError' => '',
            ],
            $this->state->pull(),
        );
    }

    public function testReturnsNullWhenNoStateExists(): void
    {
        self::assertNull($this->state->pull());
    }
}
