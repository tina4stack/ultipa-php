<?php

// Hand-written gRPC service stub (equivalent to `protoc --grpc_out` with
// grpc_php_plugin). Thin client for gqldb.SessionService.

declare(strict_types=1);

namespace Gqldb;

/**
 * @method \Grpc\UnaryCall Login(\Gqldb\LoginRequest $argument, array $metadata = [], array $options = [])
 */
class SessionServiceClient extends \Grpc\BaseStub
{
    /**
     * @param string $hostname
     * @param array  $opts
     * @param \Grpc\Channel|null $channel
     */
    public function __construct($hostname, $opts, $channel = null)
    {
        parent::__construct($hostname, $opts, $channel);
    }

    /**
     * @param \Gqldb\LoginRequest $argument
     * @param array $metadata
     * @param array $options
     * @return \Grpc\UnaryCall
     */
    public function Login(\Gqldb\LoginRequest $argument, $metadata = [], $options = [])
    {
        return $this->_simpleRequest(
            '/gqldb.SessionService/Login',
            $argument,
            ['\Gqldb\LoginResponse', 'decode'],
            $metadata,
            $options
        );
    }
}
