<?php


namespace Baseline\Backpack\Requests;


use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Baseline\Backpack\Responses\ValidationErrorResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;

class ApiRequest extends \Illuminate\Foundation\Http\FormRequest
{
    use JsonInputFormat;

    protected function failedValidation(Validator $validator) {
        if (JsonApiRequestHelper::isJsonApi($this)) {
            throw new HttpResponseException(JsonApiResponse::validationError($validator));
        }
        throw new HttpResponseException(response()->json(new ValidationErrorResponse($validator), 400));
    }
}
