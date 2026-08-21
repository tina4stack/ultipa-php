<?php

/**
 * Thin gRPC client for the Ultipa `ultipa-gqldb` server.
 *
 * Auth: SessionService.Login(username, password[, default_graph]) -> session_id,
 * then that id rides every call as the gRPC metadata header `session-id`.
 * Query: QueryService.Gql(GqlRequest) -> GqlResponse. This is the whole surface the
 * Tina4 graph adapter needs; node/edge/traverse are built in GQL on top of query().
 */

declare(strict_types=1);

namespace Tina4\Ultipa;

use Gqldb\GqlRequest;
use Gqldb\LoginRequest;
use Gqldb\Parameter;
use Gqldb\QueryServiceClient;
use Gqldb\SessionServiceClient;

class Client
{
    public const DEFAULT_PORT = 60061;

    public string $host;
    public int $port;
    public ?string $username;
    public ?string $password;
    public string $graph;
    public float $connectTimeout;
    public bool $useTls;
    public ?string $serverVersion = null;

    private ?SessionServiceClient $sessionStub = null;
    private ?QueryServiceClient $queryStub = null;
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

        $this->sessionStub = new SessionServiceClient($target, $opts);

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
        $this->queryStub = new QueryServiceClient($target, $opts);

        $loginReq = (new LoginRequest())
            ->setUsername($this->username ?? '')
            ->setPassword($this->password ?? '')
            ->setDefaultGraph($this->graph);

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
        $this->sessionId = $resp->getSessionId();
        $this->serverVersion = $resp->getServerVersion();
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

        $req = (new GqlRequest())
            ->setGql($gql)
            ->setGraphName($graph ?? $this->graph)
            ->setSessionId($this->sessionId ?? 0)
            ->setReadOnly($readOnly)
            ->setTimeout($timeout ?? 0);

        if (!empty($params)) {
            $parameters = [];
            foreach ($params as $name => $value) {
                $parameters[] = (new Parameter())
                    ->setName((string) $name)
                    ->setValue(Codec::encode($value));
            }
            $req->setParameters($parameters);
        }

        [$resp, $status] = $this->queryStub->Gql($req, $this->metadata())->wait();

        if ($status->code !== \Grpc\STATUS_OK) {
            throw self::wrap($status, 'gql failed');
        }
        return new Result($resp);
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
