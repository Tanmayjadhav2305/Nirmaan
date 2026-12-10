<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A request that is well-formed but breaks a workflow rule (HTTP 422 by default). */
class BusinessRuleException extends RuntimeException
{
    /** @param  array<string, mixed>  $extra */
    public function __construct(string $message, private readonly array $extra = [], private readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function forbidden(string $message = 'You do not have permission for this action.'): self
    {
        return new self($message, status: 403);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), ...$this->extra], $this->status);
    }
}
