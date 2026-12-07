<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

final readonly class InventoryOperationPage
{
    public function __construct(
        public array $operations,
        public int $total,
        public int $limit,
    ) {
    }

    public static function fromApi(array $payload, int $limit): self
    {
        $operations = [];
        $rawOperations = $payload['operations'] ?? [];

        if (is_array($rawOperations)) {
            foreach ($rawOperations as $operation) {
                if (is_array($operation)) {
                    $operations[] = $operation;
                }
            }
        }

        return new self(
            operations: $operations,
            total: self::nonNegativeInt($payload['total'] ?? 0),
            limit: self::positiveInt($payload['limit'] ?? $limit, $limit),
        );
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
