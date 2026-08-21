<?php

// Hand-written gRPC service stub (equivalent to `protoc --grpc_out` with
// grpc_php_plugin). Thin client for gqldb.QueryService.

declare(strict_types=1);

namespace Gqldb;

/**
 * @method \Grpc\UnaryCall Gql(\Gqldb\GqlRequest $argument, array $metadata = [], array $options = [])
 */
class QueryServiceClient extends \Grpc\BaseStub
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
     * @param \Gqldb\GqlRequest $argument
     * @param array $metadata
     * @param array $options
     * @return \Grpc\UnaryCall
     */
    public function Gql(\Gqldb\GqlRequest $argument, $metadata = [], $options = [])
    {
        return $this->_simpleRequest(
            '/gqldb.QueryService/Gql',
            $argument,
            ['\Gqldb\GqlResponse', 'decode'],
            $metadata,
            $options
        );
    }
}
