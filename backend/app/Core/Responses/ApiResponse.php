<?php

namespace App\Core\Responses;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    /**
     * Mengembalikan respons JSON sukses seragam.
     */
    public static function success(
        mixed $data = null,
        string $message = 'Operation successful',
        int $statusCode = 200,
        array $meta = []
    ): JsonResponse {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];

        if (!empty($meta)) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $statusCode);
    }

    /**
     * Mengembalikan respons JSON error seragam.
     */
    public static function error(
        string $message = 'An error occurred',
        mixed $errors = null,
        int $statusCode = 400,
        string $errorCode = 'ERR_BAD_REQUEST'
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
            'error_code' => $errorCode,
        ];

        if (!is_null($errors)) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $statusCode);
    }

    /**
     * Mengembalikan respons pagination terstandardisasi.
     */
    public static function paginated(
        mixed $paginator,
        string $message = 'Data retrieved successfully'
    ): JsonResponse {
        return self::success(
            data: $paginator->items(),
            message: $message,
            statusCode: 200,
            meta: [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ]
        );
    }
}
