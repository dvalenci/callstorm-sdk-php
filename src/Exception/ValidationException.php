<?php

declare(strict_types=1);

namespace Callstorm\Exception;

/**
 * 400 VALIDATION_ERROR.
 */
class ValidationException extends ApiException
{
    /**
     * @return array<int, array<string, mixed>> List of `{path, message}` issues reported by the API.
     */
    public function issues(): array
    {
        $issues = $this->details()['issues'] ?? [];

        return is_array($issues) ? array_values($issues) : [];
    }
}
