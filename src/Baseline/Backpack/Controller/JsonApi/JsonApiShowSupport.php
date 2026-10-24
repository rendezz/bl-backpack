<?php

namespace Baseline\Backpack\Controller\JsonApi;

/**
 * JSON:API support for single-resource reads.
 *
 * Entry serialization remains implemented by JsonApiSupport so create and update
 * responses can use the same resource document contract.
 */
trait JsonApiShowSupport
{
    use JsonApiSupport;
}
