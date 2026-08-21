<?php

/**
 * Driver errors. Writes and bad statements fail LOUD (throw), never a falsy
 * return - the framework's graph layer relies on this.
 */

declare(strict_types=1);

namespace Tina4\Ultipa;

/**
 * A gqldb server or protocol error. `$code` is the gRPC status name/number when known.
 */
class UltipaError extends \RuntimeException
{
    public string $ultipaMessage;
    /** gRPC status name or number when known. */
    public string|int|null $statusCode;

    public function __construct(string $message, string|int|null $code = null, ?\Throwable $cause = null)
    {
        parent::__construct($message, is_int($code) ? $code : 0, $cause);
        $this->ultipaMessage = $message;
        $this->statusCode = $code;
    }
}
