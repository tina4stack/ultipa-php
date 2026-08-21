<?php

declare(strict_types=1);

namespace Tina4\Ultipa;

/**
 * Could not connect within the timeout. Names host, port and elapsed seconds.
 */
class ConnectError extends UltipaError
{
    public string $host;
    public int $port;
    public float $elapsed;

    public function __construct(string $host, int $port, float $elapsed, ?\Throwable $cause = null)
    {
        parent::__construct(
            sprintf('could not connect to ultipa at %s:%d within %.2fs', $host, $port, $elapsed),
            'UNAVAILABLE',
            $cause
        );
        $this->host = $host;
        $this->port = $port;
        $this->elapsed = $elapsed;
    }
}
