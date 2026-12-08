<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class ResourceException extends HttpException
{
    public function __construct(?string $message = null, ?Throwable $previous = null, int $code = 0)
    {
        parent::__construct(400, $message ?? '', $previous, [], 400);
    }
}
