<?php

namespace Baseline\Backpack\Controller;

/**
 * JSON:API authorization helper for operations which reveal a sensitive value.
 */
trait JsonApiSecretSupport
{
    use JsonApiSupport;

    protected function jsonApiAllowsSensitive(string $attribute): bool
    {
        return in_array($attribute, (array)$this->jsonApiProperty('json_api_allow_sensitive', []), true);
    }
}
