<?php

declare(strict_types=1);

namespace ReelZy\Services;

final class DownloadException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'PROVIDER_ERROR',
        public readonly int $httpStatus = 422,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }
}
