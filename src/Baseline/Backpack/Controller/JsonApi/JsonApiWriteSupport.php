<?php

namespace Baseline\Backpack\Controller\JsonApi;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;

/**
 * JSON:API write support shared by create and update operations.
 *
 * The common trait supplies API gates, attributes, transformers, and resource responses;
 * this trait supplies request normalization and validation-specific behavior.
 */
trait JsonApiWriteSupport
{
    use JsonApiSupport;

    protected function prepareJsonApiInput(bool $updating, ?array &$rules = null, ?array &$serverManagedFields = null)
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        $rules ??= $this->jsonApiWriteRules($updating);
        $serverManagedFields ??= $this->jsonApiServerManagedFields($updating);
        $error = JsonApiRequestHelper::mergeInput(
            $this->basename,
            $updating,
            $updating ? $this->getId() : null,
            $rules,
            $serverManagedFields,
            $this->jsonApiInputFormat()
        );
        if ($error) {
            return JsonApiResponse::error($error['status'], 'Invalid Request', $error['detail'], $error['pointer']);
        }
        return null;
    }

    /** The input format of the form request the operation validates with, 'json' when it has none */
    protected function jsonApiInputFormat(): string
    {
        $formRequestClass = $this->crud->getFormRequest();
        return $formRequestClass
            ? JsonApiRequestHelper::inputFormatOf(new $formRequestClass)
            : 'json';
    }

    protected function jsonApiWriteRules(bool $updating): array
    {
        $rules = (array)$this->crud->getOperationSetting('validationRules');
        if ($formRequestClass = $this->crud->getFormRequest()) {
            $formRequest = (new $formRequestClass)->createFrom(request());
            $operationMethod = $updating ? 'getUpdateRules' : 'getCreateRules';
            $formRules = method_exists($formRequest, $operationMethod)
                ? $formRequest->$operationMethod()
                : $formRequest->rules();
            $rules = array_merge_recursive($formRules, $rules);
        }
        return $rules;
    }

    protected function jsonApiServerManagedFields(bool $updating): array
    {
        if ($updating || $this->basename == config('tenant.relation')) {
            return [];
        }
        return array_keys($this->parentInput());
    }

    protected function withJsonApiStrippedRequest(
        string $operation,
        array $rules,
        \Closure $callback,
        array $serverManagedFields = []
    ): mixed
    {
        $previous = $this->crud->getOperationSetting('strippedRequest', $operation);
        $keyName = $this->crud->model->getKeyName();
        $this->crud->setOperationSetting('strippedRequest', function ($request) use ($rules, $keyName, $serverManagedFields) {
            $allInput = $request->json()->all();
            $input = JsonApiRequestHelper::filterInputByRules($allInput, $rules, false);
            foreach ($serverManagedFields as $field) {
                if (array_key_exists($field, $allInput)) {
                    $input[$field] = $allInput[$field];
                }
            }
            unset($input[$keyName]);
            return $input;
        }, $operation);

        try {
            return $callback();
        } finally {
            $this->crud->setOperationSetting('strippedRequest', $previous, $operation);
        }
    }
}
