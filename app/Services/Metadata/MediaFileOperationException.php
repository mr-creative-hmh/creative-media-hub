<?php

namespace App\Services\Metadata;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A rename / relocate of a library file that could not be carried out. Renders as the
 * `{success: false, message}` JSON body the metadata studio expects.
 */
class MediaFileOperationException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $this->getMessage()], $this->status);
    }
}
