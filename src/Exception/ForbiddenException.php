<?php

declare(strict_types=1);

namespace Callstorm\Exception;

/**
 * 403 FORBIDDEN: the key lacks the scope the endpoint requires.
 */
class ForbiddenException extends ApiException
{
    /**
     * Scope the endpoint needs (for example `campaign:launch`), when the error carries it.
     */
    public function requiredScope(): ?string
    {
        $details = $this->details();
        foreach (['requiredScope', 'scope', 'required_scope'] as $key) {
            if (isset($details[$key]) && is_string($details[$key]) && $details[$key] !== '') {
                return $details[$key];
            }
        }

        return null;
    }
}
