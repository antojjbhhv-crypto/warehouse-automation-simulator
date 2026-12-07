<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

final readonly class InventoryResult
{
    public function __construct(
        public bool $success,
        public string $message = '',
        public array $fieldErrors = [],
        public array $values = [],
    ) {
    }

    public static function success(string $message): self
    {
        return new self(true, $message);
    }

    public static function failure(
        string $message,
        array $fieldErrors = [],
        array $values = [],
    ): self {
        return new self(false, $message, $fieldErrors, $values);
    }

    public function withValues(array $values): self
    {
        return new self(
            $this->success,
            $this->message,
            $this->fieldErrors,
            $values,
        );
    }
}
