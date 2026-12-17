<?php

/**
 * Thin gRPC client for the Ultipa `ultipa-gqldb` server.
 *
 * Auth: SessionService.Login(username, password[, default_graph]) -> session_id,
 * then that id rides every call as the gRPC metadata header `session-id`.
 * Query: QueryService.Gql(GqlRequest) -> GqlResponse, or QueryService.GqlStream for
 * results too large for one response (the server refuses those on Gql with "result
 * set too large"). This is the whole surface the Tina4 graph adapter needs;
 * node/edge/traverse are built in GQL on top of query().
 *
 * We use grpc/grpc's PHP extension for HTTP/2 + gRPC framing, and our own
 * hand-rolled proto3 codec in `Tina4\Ultipa\Pb` for the message payloads —
 * no runtime dependency on the `google/protobuf` PHP package.
 */

declare(strict_types=1);

namespace Tina4\Ultipa;

use Tina4\Ultipa\Pb\GqlRequest;
use Tina4\Ultipa\Pb\GqlResponse;
use Tina4\Ultipa\Pb\LoginRequest;
use Tina4\Ultipa\Pb\Parameter;
use Tina4\Ultipa\Rpc\QueryServiceStub;
use Tina4\Ultipa\Rpc\SessionServiceStub;

class Client
{
    public const DEFAULT_PORT = 60061;

    /** What the server says on Gql when a result is too big for one response. */
    public const TOO_LARGE = 'result set too large';

    public string $host;
    public int $port;
    public ?string $username;
    public ?string $password;
    public string $graph;
    public float $connectTimeout;
    public bool $useTls;
    public ?string $serverVersion = null;

    private ?SessionServiceStub $sessionStub = null;
    private ?QueryServiceStub $queryStub = null;
    private ?int $sessionId = null;

    public function __construct(
        string $host,
        int $port = self::DEFAULT_PORT,
        ?string $username = null,
        ?string $password = null,
        ?string $graph = null,
        float $connectTimeout = 10.0,
        bool $useTls = false
    ) {
        $this->host = $host;
        $this->port = $port;
        $this->username = $username;
        $this->password = $password;
        $this->graph = $graph ?? '';
        $this->connectTimeout = $connectTimeout;
        $this->useTls = $useTls;
    }

    /**
     * Build a client from a URL: ultipa://user:pass@host:port/graph?connect_timeout=5&tls=1
     */
    public static function fromUrl(string $url, array $overrides = []): self
    {
        $u = parse_url($url);
        if ($u === false || !isset($u['host'])) {
            throw new UltipaError("invalid ultipa url: {$url}");
        }
        parse_str($u['query'] ?? '', $q);
        $one = static fn(string $k, $d = null) => $q[$k] ?? $d;

        $scheme = $u['scheme'] ?? 'ultipa';
        $graph = isset($u['path']) ? ltrim($u['path'], '/') : '';

        $tls = in_array((string) $one('tls', ''), ['1', 'true'], true)
            || $scheme === 'ultipas'
            || (bool) ($overrides['useTls'] ?? false);

        return new self(
            host: $u['host'],
            port: (int) ($u['port'] ?? self::DEFAULT_PORT),
            username: isset($u['user']) ? rawurldecode($u['user']) : ($one('user') ?? ($overrides['username'] ?? null)),
            password: isset($u['pass']) ? rawurldecode($u['pass']) : ($one('password') ?? ($overrides['password'] ?? null)),
            graph: $graph !== '' ? $graph : (string) ($overrides['graph'] ?? ''),
            connectTimeout: (float) ($one('connect_timeout') ?? ($overrides['connectTimeout'] ?? 10.0)),
            useTls: $tls,
        );
    }

    // -- connection ---------------------------------------------------------

    public function connect(): self
    {
        if ($this->sessionId !== null) {
            return $this;
        }
        $target = $this->host . ':' . $this->port;
        $creds = $this->useTls
            ? \Grpc\ChannelCredentials::createSsl()
            : \Grpc\ChannelCredentials::createInsecure();
        $opts = ['credentials' => $creds];

        $this->sessionStub = new SessionServiceStub($target, $opts);

        $started = microtime(true);
        $timeoutMicros = (int) ($this->connectTimeout * 1_000_000);
        $ready = $this->sessionStub->waitForReady($timeoutMicros);
        if (!$ready) {
            $elapsed = microtime(true) - $started;
            $this->close();
            throw new ConnectError($this->host, $this->port, $elapsed);
        }

        // grpc persists channels keyed by target + args, so the query stub reuses
        // the connection the session stub just made ready.
        $this->queryStub = new QueryServiceStub($target, $opts);

        $loginReq = new LoginRequest([
            'username'     => $this->username ?? '',
            'password'     => $this->password ?? '',
            'defaultGraph' => $this->graph,
        ]);

        [$resp, $status] = $this->sessionStub
            ->Login($loginReq, [], ['timeout' => $timeoutMicros])
            ->wait();

        if ($status->code !== \Grpc\STATUS_OK) {
            $this->close();
            throw self::wrap($status, 'login failed');
        }

        // session_id is a proto uint64; PHP surfaces it as a signed int64. Keep the
        // raw int so the GqlRequest.session_id bit pattern is preserved, and format
        // it unsigned for the `session-id` metadata header (see metadata()).
        $this->sessionId = $resp->sessionId;
        $this->serverVersion = $resp->serverVersion;
        return $this;
    }

    /** @return array<string, array<int, string>> */
    private function metadata(): array
    {
        // The server matches this header as the unsigned decimal of the uint64
        // session id; sprintf('%u') reinterprets PHP's signed int64 as unsigned.
        return ['session-id' => [sprintf('%u', $this->sessionId ?? 0)]];
    }

    // -- queries ------------------------------------------------------------

    /**
     * Run a GQL statement and return a Result. Throws UltipaError on error.
     *
     * A read whose result the server will not return in one response ("result set
     * too large") is run again through GqlStream and its batches joined, so a
     * whole-graph read just works. A write is never run twice.
     *
     * @param array<string, mixed>|null $params
     */
    public function query(
        string $gql,
        ?array $params = null,
        ?string $graph = null,
        bool $readOnly = true,
        ?int $timeout = null
    ): Result {
        $this->connect();
        $req = $this->request($gql, $params, $graph, $readOnly, $timeout);

        [$resp, $status] = $this->queryStub->Gql($req, $this->metadata())->wait();

        if ($status->code !== \Grpc\STATUS_OK) {
            if ($readOnly && str_contains((string) ($status->details ?? ''), self::TOO_LARGE)) {
                return $this->collect($req);
            }
            throw self::wrap($status, 'gql failed');
        }
        return new Result($resp);
    }

    /**
     * Run a GQL statement through GqlStream and yield its rows as associative
     * arrays keyed by column, a server batch at a time - for results too big to
     * hold at once. Throws UltipaError on error.
     *
     * @param array<string, mixed>|null $params
     * @return \Generator<int, array<string, mixed>>
     */
    public function stream(
        string $gql,
        ?array $params = null,
        ?string $graph = null,
        bool $readOnly = true,
        ?int $timeout = null
    ): \Generator {
        $this->connect();
        $req = $this->request($gql, $params, $graph, $readOnly, $timeout);
        foreach ($this->batches($req) as $resp) {
            yield from (new Result($resp))->dicts();
        }
    }

    /** @param array<string, mixed>|null $params */
    private function request(
        string $gql,
        ?array $params,
        ?string $graph,
        bool $readOnly,
        ?int $timeout
    ): GqlRequest {
        $parameters = [];
        if (!empty($params)) {
            foreach ($params as $name => $value) {
                $parameters[] = new Parameter([
                    'name'  => (string) $name,
                    'value' => Codec::encode($value),
                ]);
            }
        }

        return new GqlRequest([
            'gql'        => $gql,
            'graphName'  => $graph ?? $this->graph,
            'parameters' => $parameters,
            'sessionId'  => $this->sessionId ?? 0,
            'readOnly'   => $readOnly,
            'timeout'    => $timeout ?? 0,
        ]);
    }

    /**
     * The GqlResponse batches of a GqlStream call, in order.
     *
     * @return \Generator<int, GqlResponse>
     */
    private function batches(GqlRequest $req): \Generator
    {
        $call = $this->queryStub->GqlStream($req, $this->metadata());
        foreach ($call->responses() as $resp) {
            yield $resp;
        }
        $status = $call->getStatus();
        if ($status->code !== \Grpc\STATUS_OK) {
            throw self::wrap($status, 'gql stream failed');
        }
    }

    /** Read a whole streamed result into one Result. */
    private function collect(GqlRequest $req): Result
    {
        $result = null;
        foreach ($this->batches($req) as $resp) {
            $result = $result === null ? new Result($resp) : $result->extend($resp);
        }
        return $result ?? new Result(new GqlResponse());
    }

    /**
     * Run a writing GQL statement (readOnly = false).
     *
     * @param array<string, mixed>|null $params
     */
    public function execute(
        string $gql,
        ?array $params = null,
        ?string $graph = null,
        ?int $timeout = null
    ): Result {
        return $this->query($gql, $params, $graph, false, $timeout);
    }

    public function close(): void
    {
        if ($this->sessionStub !== null) {
            $this->sessionStub->close();
        }
        $this->sessionStub = null;
        $this->queryStub = null;
        $this->sessionId = null;
    }

    private static function wrap(object $status, string $prefix): UltipaError
    {
        $detail = $status->details ?? '';
        if ($detail === '') {
            $detail = 'gRPC status ' . ($status->code ?? '?');
        }
        return new UltipaError("{$prefix}: {$detail}", $status->code ?? null);
    }
}
