<?php

/** gqldb.GqlRequest: one GQL statement + its parameters + session context. */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class GqlRequest
{
    public string $gql = '';
    public string $graphName = '';
    /** @var Parameter[] */
    public array $parameters = [];
    public int $sessionId = 0;
    public int $transactionId = 0;
    public int $timeout = 0;
    public bool $readOnly = false;
    public int $maxPathResults = 0;

    /**
     * @param array{
     *     gql?: string, graphName?: string, parameters?: Parameter[],
     *     sessionId?: int, transactionId?: int, timeout?: int,
     *     readOnly?: bool, maxPathResults?: int
     * } $data
     */
    public function __construct(array $data = [])
    {
        if (isset($data['gql']))            { $this->gql            = $data['gql']; }
        if (isset($data['graphName']))      { $this->graphName      = $data['graphName']; }
        if (isset($data['parameters']))     { $this->parameters     = $data['parameters']; }
        if (isset($data['sessionId']))      { $this->sessionId      = $data['sessionId']; }
        if (isset($data['transactionId']))  { $this->transactionId  = $data['transactionId']; }
        if (isset($data['timeout']))        { $this->timeout        = $data['timeout']; }
        if (isset($data['readOnly']))       { $this->readOnly       = $data['readOnly']; }
        if (isset($data['maxPathResults'])) { $this->maxPathResults = $data['maxPathResults']; }
    }

    public function serializeToString(): string
    {
        $out = '';
        if ($this->gql !== '') {
            $out .= Wire::writeLen(1, $this->gql);
        }
        if ($this->graphName !== '') {
            $out .= Wire::writeLen(2, $this->graphName);
        }
        foreach ($this->parameters as $p) {
            $out .= Wire::writeLen(3, $p->serializeToString());
        }
        if ($this->sessionId !== 0) {
            $out .= Wire::tag(4, 0) . Wire::varint($this->sessionId);
        }
        if ($this->transactionId !== 0) {
            $out .= Wire::tag(5, 0) . Wire::varint($this->transactionId);
        }
        if ($this->timeout !== 0) {
            $out .= Wire::tag(6, 0) . Wire::varint($this->timeout);
        }
        if ($this->readOnly) {
            $out .= Wire::tag(7, 0) . Wire::varint(1);
        }
        if ($this->maxPathResults !== 0) {
            $out .= Wire::tag(8, 0) . Wire::varint($this->maxPathResults);
        }
        return $out;
    }
}
