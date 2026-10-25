<?php

namespace Baseline\Backpack\Responses\JsonApi;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\JsonResponse;

class JsonApiResponse
{
    public static function document(array $document, int $status = 200, array $headers = []): JsonResponse
    {
        $document['jsonapi'] = ['version' => '1.0'];
        return new JsonResponse($document, $status, $headers + ['Content-Type' => JsonApiRequestHelper::MEDIA_TYPE]);
    }

    public static function success($data): JsonResponse
    {
        return self::document(['data' => $data]);
    }

    public static function noContent(): JsonResponse
    {
        return new JsonResponse(null, 204, ['Content-Type' => JsonApiRequestHelper::MEDIA_TYPE]);
    }

    public static function error(int $status, string $title, ?string $detail = null, ?string $pointer = null): JsonResponse
    {
        $error = ['status' => (string)$status, 'title' => $title];
        if ($detail !== null) $error['detail'] = $detail;
        if ($pointer !== null) $error['source'] = ['pointer' => $pointer];
        return self::document(['errors' => [$error]], $status);
    }

    public static function validationError(Validator $validator): JsonResponse
    {
        $errors = [];
        foreach ($validator->errors()->toArray() as $field => $messages) {
            foreach ($messages as $message) {
                $errors[] = [
                    'status' => '422',
                    'title' => 'Validation Error',
                    'detail' => $message,
                    'source' => ['pointer' => '/data/attributes/' . str_replace('.', '/', $field)],
                ];
            }
        }
        return self::document(['errors' => $errors], 422);
    }
}
