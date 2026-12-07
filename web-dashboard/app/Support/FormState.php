<?php

declare(strict_types=1);

namespace WarehouseDashboard\Support;

final class FormState
{
    private const SESSION_KEY = 'warehouse_inventory_form';
    private const FIELDS = ['item_id', 'barcode', 'destination_zone'];

    public function set(array $values, array $errors, string $generalError = ''): void
    {
        $cleanValues = [];

        foreach (self::FIELDS as $field) {
            $value = $values[$field] ?? '';
            $cleanValues[$field] = is_string($value) ? $value : '';
        }

        $cleanErrors = [];

        foreach (self::FIELDS as $field) {
            $error = $errors[$field] ?? null;

            if (is_string($error) && $error !== '') {
                $cleanErrors[$field] = $error;
            }
        }

        $_SESSION[self::SESSION_KEY] = [
            'values' => $cleanValues,
            'errors' => $cleanErrors,
            'generalError' => trim($generalError),
        ];
    }

    public function pull(): ?array
    {
        $state = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        if (!is_array($state)) {
            return null;
        }

        $values = [];
        $errors = [];

        foreach (self::FIELDS as $field) {
            $value = is_array($state['values'] ?? null)
                ? ($state['values'][$field] ?? '')
                : '';
            $values[$field] = is_string($value) ? $value : '';

            $error = is_array($state['errors'] ?? null)
                ? ($state['errors'][$field] ?? null)
                : null;

            if (is_string($error) && $error !== '') {
                $errors[$field] = $error;
            }
        }

        $generalError = $state['generalError'] ?? '';

        return [
            'values' => $values,
            'errors' => $errors,
            'generalError' => is_string($generalError) ? $generalError : '',
        ];
    }
}
