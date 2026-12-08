<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class EmailOrPasswordIncorrectException extends HttpException
{
    public function __construct(?string $message = null, ?Throwable $previous = null, int $code = 0)
    {
        parent::__construct(401, $message ?: 'Email/Password is incorrect', $previous, [], 10001);
    }
}
