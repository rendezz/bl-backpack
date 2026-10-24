<?php

namespace Baseline\Backpack\Controller\JsonApi;

/**
 * JSON:API authorization helper for operations which reveal a sensitive value.
 */
trait JsonApiSecretSupport
{
    use JsonApiSupport;

    protected function jsonApiAllowsSensitive(string $attribute): bool
    {
        return in_array($attribute, static::jsonApiSensitiveAllowlist(), true);
    }
}
