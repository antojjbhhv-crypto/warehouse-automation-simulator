<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

final readonly class InventoryPage
{
    public function __construct(
        public array $items,
        public int $total,
        public int $limit,
        public int $offset,
    ) {
    }

    public static function fromApi(array $payload, InventoryQuery $query): self
    {
        $items = [];
        $rawItems = $payload['items'] ?? [];

        if (is_array($rawItems)) {
            foreach ($rawItems as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }
        }

        return new self(
            items: $items,
            total: self::nonNegativeInt($payload['total'] ?? 0),
            limit: self::positiveInt($payload['limit'] ?? $query->limit, $query->limit),
            offset: self::nonNegativeInt($payload['offset'] ?? $query->offset),
        );
    }

    public function pageNumber(): int
    {
        return intdiv($this->offset, max(1, $this->limit)) + 1;
    }

    public function totalPages(): int
    {
        if ($this->total === 0) {
            return 1;
        }

        return max(1, (int) ceil($this->total / max(1, $this->limit)));
    }

    public function hasPrevious(): bool
    {
        return $this->offset > 0;
    }

    public function hasNext(): bool
    {
        return $this->offset + $this->limit < $this->total;
    }

    public function previousOffset(): int
    {
        return max(0, $this->offset - $this->limit);
    }

    public function nextOffset(): int
    {
        return $this->offset + $this->limit;
    }

    public function rangeStart(): int
    {
        return $this->total === 0 ? 0 : min($this->total, $this->offset + 1);
    }

    public function rangeEnd(): int
    {
        return min($this->total, $this->offset + count($this->items));
    }

    private static function positiveInt(mixed $value, int $fallback): int
    {
        $value = self::integerValue($value);

        return $value !== null && $value >= 1 ? $value : $fallback;
    }

    private static function nonNegativeInt(mixed $value): int
    {
        $value = self::integerValue($value);

        return $value !== null && $value >= 0 ? $value : 0;
    }

    private static function integerValue(mixed $value): ?int
    {
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return is_int($value) ? $value : null;
    }
}
