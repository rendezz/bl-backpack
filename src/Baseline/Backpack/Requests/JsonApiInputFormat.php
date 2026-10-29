<?php

namespace Baseline\Backpack\Requests;

/**
 * The format of the body of an api request. Only requests using this trait declare one, see
 * JsonApiRequestHelper::inputFormatOf(), which is the only place callers read it from.
 *
 * 'json' (the default): the body is straight key value pairs.
 * 'jsonapi': the body is a JSON:API resource document, flattened by JsonApiRequestHelper::mergeInput().
 */
trait JsonApiInputFormat
{
    public function inputFormatType(): string
    {
        return 'jsonapi';
    }
}

