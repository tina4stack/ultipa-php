<?php

/** gqldb.LoginRequest: credentials + optional default graph. Request-only. */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class LoginRequest
{
    public string $username = '';
    public string $password = '';
    public string $defaultGraph = '';

    /**
     * @param array{username?: string, password?: string, defaultGraph?: string} $data
     */
    public function __construct(array $data = [])
    {
        if (isset($data['username']))     { $this->username     = $data['username']; }
        if (isset($data['password']))     { $this->password     = $data['password']; }
        if (isset($data['defaultGraph'])) { $this->defaultGraph = $data['defaultGraph']; }
    }

    public function serializeToString(): string
    {
        $out = '';
        if ($this->username !== '') {
            $out .= Wire::writeLen(1, $this->username);
        }
        if ($this->password !== '') {
            $out .= Wire::writeLen(2, $this->password);
        }
        if ($this->defaultGraph !== '') {
            $out .= Wire::writeLen(3, $this->defaultGraph);
        }
        return $out;
    }
}
