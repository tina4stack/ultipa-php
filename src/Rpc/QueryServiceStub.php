<?php

/**
 * gqldb.QueryService gRPC stub. Hand-written; no protoc, no google/protobuf.
 *
 * See SessionServiceStub for the serialize/deserialize contract that
 * `Grpc\BaseStub` requires from the message classes.
 */

declare(strict_types=1);

namespace Tina4\Ultipa\Rpc;

use Tina4\Ultipa\Pb\GqlRequest;
use Tina4\Ultipa\Pb\GqlResponse;

class QueryServiceStub extends \Grpc\BaseStub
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
    public function Gql(GqlRequest $argument, array $metadata = [], array $options = []): \Grpc\UnaryCall
    {
        return $this->_simpleRequest(
            '/gqldb.QueryService/Gql',
            $argument,
            [GqlResponse::class, 'decode'],
            $metadata,
            $options
        );
    }

    /**
     * Server-streaming form of Gql: the same GqlRequest, answered by one
     * GqlResponse per server batch (100 rows by default), the last with
     * has_more = false. gqldb 6.3 sends results too big for one response here.
     *
     * @param array<string, array<int, string>> $metadata
     * @param array<string, mixed> $options
     */
    public function GqlStream(GqlRequest $argument, array $metadata = [], array $options = []): \Grpc\ServerStreamingCall
    {
        return $this->_serverStreamRequest(
            '/gqldb.QueryService/GqlStream',
            $argument,
            [GqlResponse::class, 'decode'],
            $metadata,
            $options
        );
    }
}
