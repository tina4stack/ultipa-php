<?php

/**
 * gqldb.SessionService gRPC stub. Hand-written; no protoc, no google/protobuf.
 *
 * `Grpc\BaseStub::_simpleRequest` posts the argument to gRPC's UnaryCall, which
 * calls `$argument->serializeToString()` for the payload and — for the response
 * — does `new $responseClass()` + `$obj->mergeFromString($bytes)`. Our LoginRequest
 * and LoginResponse in the Pb namespace provide exactly those methods.
 */

declare(strict_types=1);

namespace Tina4\Ultipa\Rpc;

use Tina4\Ultipa\Pb\LoginRequest;
use Tina4\Ultipa\Pb\LoginResponse;

class SessionServiceStub extends \Grpc\BaseStub
{
    /**
     * @param string $hostname
     * @param array<string, mixed> $opts
     * @param \Grpc\Channel|null $channel
     */
    public function __construct($hostname, $opts, $channel = null)
    {
        parent::__construct($hostname, $opts, $channel);
    }

    /**
     * @param array<string, array<int, string>> $metadata
     * @param array<string, mixed> $options
     */
    public function Login(LoginRequest $argument, array $metadata = [], array $options = []): \Grpc\UnaryCall
    {
        return $this->_simpleRequest(
            '/gqldb.SessionService/Login',
            $argument,
            [LoginResponse::class, 'decode'],
            $metadata,
            $options
        );
    }
}
