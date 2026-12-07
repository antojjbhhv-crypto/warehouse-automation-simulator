<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

final readonly class InventoryQuery
{
    public const DEFAULT_LIMIT = 50;
    public const MAX_LIMIT = 200;
    public const PAGE_SIZES = [25, 50, 100];
    public const MAX_Q_LENGTH = 128;
    public const MAX_ZONE_LENGTH = 32;
    public const STATUSES = ['waiting', 'sorted', 'rejected'];

    public function __construct(
        public ?string $q = null,
        public ?string $status = null,
        public ?string $requestedZone = null,
        public ?string $assignedZone = null,
        public int $limit = self::DEFAULT_LIMIT,
        public int $offset = 0,
    ) {
    }

    public static function fromArray(array $query): self
    {
        $status = self::stringValue($query['status'] ?? null, 16);

        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            $status = null;
        }

        return new self(
            q: self::stringValue($query['q'] ?? null, self::MAX_Q_LENGTH),
            status: $status,
            requestedZone: self::stringValue(
                $query['requested_zone'] ?? null,
                self::MAX_ZONE_LENGTH,
            ),
            assignedZone: self::stringValue(
                $query['assigned_zone'] ?? null,
                self::MAX_ZONE_LENGTH,
            ),
            limit: self::integerValue(
                $query['limit'] ?? null,
                self::DEFAULT_LIMIT,
                1,
                self::MAX_LIMIT,
            ),
            offset: self::integerValue(
                $query['offset'] ?? null,
                0,
                0,
                PHP_INT_MAX,
            ),
        );
    }

    public function filtersToArray(): array
    {
        $filters = [];

        if ($this->q !== null) {
            $filters['q'] = $this->q;
        }
        if ($this->status !== null) {
            $filters['status'] = $this->status;
        }
        if ($this->requestedZone !== null) {
            $filters['requested_zone'] = $this->requestedZone;
        }
        if ($this->assignedZone !== null) {
            $filters['assigned_zone'] = $this->assignedZone;
        }

        return $filters;
    }

    public function toApiQuery(): array
    {
        return $this->filtersToArray() + [
            'limit' => $this->limit,
            'offset' => $this->offset,
        ];
    }

    public function toUrlQuery(): array
    {
        return $this->toApiQuery();
    }

    public function withOffset(int $offset): self
    {
        return new self(
            q: $this->q,
            status: $this->status,
            requestedZone: $this->requestedZone,
            assignedZone: $this->assignedZone,
            limit: $this->limit,
            offset: max(0, $offset),
        );
    }

    public function hasFilters(): bool
    {
        return $this->filtersToArray() !== [];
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
