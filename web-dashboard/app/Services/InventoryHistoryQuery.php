<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

use DateTimeImmutable;
use DateTimeZone;

final readonly class InventoryHistoryQuery
{
    public const DEFAULT_LIMIT = 50;
    public const PAGE_SIZES = [25, 50, 100];
    public const RESULTS = ['sorted', 'rejected'];
    public const MAX_ITEM_ID_LENGTH = 64;
    public const MAX_BARCODE_LENGTH = 128;
    public const MAX_ZONE_LENGTH = 32;

    public function __construct(
        public ?string $itemId = null,
        public ?string $barcode = null,
        public ?string $result = null,
        public ?string $requestedZone = null,
        public ?string $assignedZone = null,
        public ?string $processedFrom = null,
        public ?string $processedTo = null,
        public int $limit = self::DEFAULT_LIMIT,
        public int $offset = 0,
    ) {
    }

    public static function fromArray(array $query): self
    {
        $result = self::stringValue($query['history_result'] ?? null, 16);

        if ($result !== null && !in_array($result, self::RESULTS, true)) {
            $result = null;
        }

        return new self(
            itemId: self::stringValue(
                $query['history_item_id'] ?? null,
                self::MAX_ITEM_ID_LENGTH,
            ),
            barcode: self::stringValue(
                $query['history_barcode'] ?? null,
                self::MAX_BARCODE_LENGTH,
            ),
            result: $result,
            requestedZone: self::stringValue(
                $query['history_requested_zone'] ?? null,
                self::MAX_ZONE_LENGTH,
            ),
            assignedZone: self::stringValue(
                $query['history_assigned_zone'] ?? null,
                self::MAX_ZONE_LENGTH,
            ),
            processedFrom: self::dateValue(
                $query['history_processed_from'] ?? null,
            ),
            processedTo: self::dateValue(
                $query['history_processed_to'] ?? null,
            ),
            limit: self::limitValue($query['history_limit'] ?? null),
            offset: self::integerValue(
                $query['history_offset'] ?? null,
                0,
                0,
                PHP_INT_MAX,
            ),
        );
    }

    public function toApiQuery(): array
    {
        $query = $this->filtersToArray();

        if ($this->processedFrom !== null) {
            $from = self::timestamp($this->processedFrom, false);

            if ($from !== null) {
                $query['processed_from'] = $from;
            }
        }
        if ($this->processedTo !== null) {
            $to = self::timestamp($this->processedTo, true);

            if ($to !== null) {
                $query['processed_to'] = $to;
            }
        }

        $query['limit'] = $this->limit;
        $query['offset'] = $this->offset;

        return $query;
    }

    public function toUrlQuery(): array
    {
        $query = [];

        if ($this->itemId !== null) {
            $query['history_item_id'] = $this->itemId;
        }
        if ($this->barcode !== null) {
            $query['history_barcode'] = $this->barcode;
        }
        if ($this->result !== null) {
            $query['history_result'] = $this->result;
        }
        if ($this->requestedZone !== null) {
            $query['history_requested_zone'] = $this->requestedZone;
        }
        if ($this->assignedZone !== null) {
            $query['history_assigned_zone'] = $this->assignedZone;
        }
        if ($this->processedFrom !== null) {
            $query['history_processed_from'] = $this->processedFrom;
        }
        if ($this->processedTo !== null) {
            $query['history_processed_to'] = $this->processedTo;
        }

        $query['history_limit'] = $this->limit;
        $query['history_offset'] = $this->offset;

        return $query;
    }

    public function withOffset(int $offset): self
    {
        return new self(
            itemId: $this->itemId,
            barcode: $this->barcode,
            result: $this->result,
            requestedZone: $this->requestedZone,
            assignedZone: $this->assignedZone,
            processedFrom: $this->processedFrom,
            processedTo: $this->processedTo,
            limit: $this->limit,
            offset: max(0, $offset),
        );
    }

    public function hasFilters(): bool
    {
        return $this->itemId !== null
            || $this->barcode !== null
            || $this->result !== null
            || $this->requestedZone !== null
            || $this->assignedZone !== null
            || $this->processedFrom !== null
            || $this->processedTo !== null;
    }

    private function filtersToArray(): array
    {
        $filters = [];

        if ($this->itemId !== null) {
            $filters['item_id'] = $this->itemId;
        }
        if ($this->barcode !== null) {
            $filters['barcode'] = $this->barcode;
        }
        if ($this->result !== null) {
            $filters['result'] = $this->result;
        }
        if ($this->requestedZone !== null) {
            $filters['requested_zone'] = $this->requestedZone;
        }
        if ($this->assignedZone !== null) {
            $filters['assigned_zone'] = $this->assignedZone;
        }

        return $filters;
    }

    private static function timestamp(string $date, bool $endOfDay): ?string
    {
        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date,
            new DateTimeZone('UTC'),
        );

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        if ($endOfDay) {
            $parsed = $parsed->modify('+1 day');
        }

        return $parsed->format('Y-m-d\TH:i:sP');
    }

    private static function dateValue(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value,
            new DateTimeZone('UTC'),
        );

        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            return null;
        }

        return $value;
    }

    private static function limitValue(mixed $value): int
    {
        $limit = self::integerValue($value, self::DEFAULT_LIMIT, 1, 200);

        return in_array($limit, self::PAGE_SIZES, true)
            ? $limit
            : self::DEFAULT_LIMIT;
    }

    private static function stringValue(mixed $value, int $maxLength): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }

    private static function integerValue(
        mixed $value,
        int $default,
        int $min,
        int $max,
    ): int {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        if (!is_int($value) || $value < $min || $value > $max) {
            return $default;
        }

        return $value;
    }
}
