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

    /**
     * 422 errors for failed validation. Query parameters (GET/HEAD) use source.parameter, body fields use source.pointer,
     * mapped to /data/relationships/<name> for relationship input.
     */
    public static function validationError(Validator $validator): JsonResponse
    {
        $request = request();
        $isQuery = in_array($request->getMethod(), ['GET', 'HEAD'], true);
        $pointers = JsonApiRequestHelper::inputPointers();
        $errors = [];
        foreach ($validator->errors()->toArray() as $field => $messages) {
            $source = $isQuery
                ? ['parameter' => $field]
                : ['pointer' => self::validationPointer((string)$field, $pointers)];
            foreach ($messages as $message) {
                $errors[] = [
                    'status' => '422',
                    'title' => 'Validation Error',
                    'detail' => $message,
                    'source' => $source,
                ];
            }
        }
        return self::document(['errors' => $errors], 422);
    }

    private static function validationPointer(string $field, array $pointers): string
    {
        $path = str_replace('.', '/', $field);
        if (isset($pointers[$field])) {
            return $pointers[$field];
        }
        $root = explode('.', $field, 2)[0];
        if (isset($pointers[$root])) {
            $rest = substr($field, strlen($root));
            return $pointers[$root] . str_replace('.', '/', $rest);
        }
        return '/data/attributes/' . $path;
    }
}
