<?php

namespace Baseline\Backpack\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An api attribute list for registerApiAttributes(), as an alternative to the array format.
 *  - exposedAttributes() returns only the attribute names, for documentation and to limit what is exposed. No values.
 *  - exposedType() returns the JSON:API resource type exposed by this resource.
 *  - toArray() (from JsonResource, with the entry as $this->resource) returns the attributes of one entry, keyed by
 *    name, with computed values. It is only called when values are needed, e.g. ShowUserAttributes::make($user)->toArray().
 */
abstract class ApiAttributesResource extends JsonResource
{
    /** The resource is optional, so an instance can be registered as the list of attribute names */
    public function __construct($resource = null)
    {
        parent::__construct($resource);
    }

    /** @return string[] the names of the exposed attributes, e.g. ['name', 'email'] */
    abstract public function exposedAttributes(): array;

    /** The JSON:API type this resource exposes, e.g. 'user' */
    abstract public function exposedType(): string;
}
