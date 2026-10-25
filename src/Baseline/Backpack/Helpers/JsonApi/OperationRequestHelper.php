<?php

namespace Baseline\Backpack\Helpers\JsonApi;

use Baseline\Backpack\Requests\CreateUpdateRequest;
use Illuminate\Foundation\Http\FormRequest;

/** The form request an operation registered with registerApiRequest(): its rules, shared by the api spec and the runtime validation */
class OperationRequestHelper
{
    /** Operations whose validation is the controller's $this->crud->setValidation() */
    public const CRUD_OPERATIONS = ['create', 'update'];

    /** The rules the request applies to an operation: a CreateUpdateRequest answers by create/update, any other one by rules() */
    public static function rules(FormRequest $request, string $operation): array
    {
        if ($request instanceof CreateUpdateRequest && in_array($operation, self::CRUD_OPERATIONS)) {
            return $operation == 'create' ? $request->getCreateRules() : $request->getUpdateRules();
        }
        return $request->rules();
    }
}
