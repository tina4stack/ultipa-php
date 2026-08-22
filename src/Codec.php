<?php

/**
 * Encode/decode gqldb TypedValue <-> PHP values.
 *
 * Grounded against the official gqldb-nodejs SDK decoder and the Python reference
 * driver (`tina4_ultipa/_codec.py`), verified live against gqldb-grpc CE. All
 * multi-byte integers are little-endian; strings/text are UTF-8; bool is one byte.
 *
 * Inside composites (node/edge/map/list/table props) each value is a
 * **TypedValueEntry**: `type:u8 · isNull:u8 · dataLen:u32 · data` — a 1-byte type
 * plus a 1-byte is-null flag (NOT a u16 type); a set is-null yields null regardless
 * of the data bytes. A property block is `count:u16 · (keyLen:u16 · key · TVE)…`.
 */

declare(strict_types=1);

namespace Tina4\Ultipa;

use Tina4\Ultipa\Pb\TypedValue;

final class Codec
{
    // PropertyType enum numbers (mirror proto/gqldb.proto).
    public const T_UNSET          = 0;
    public const T_INT32          = 1;
    public const T_UINT32         = 2;
    public const T_INT64          = 3;
    public const T_UINT64         = 4;
    public const T_FLOAT          = 5;
    public const T_DOUBLE         = 6;
    public const T_STRING         = 7;
    public const T_DATETIME       = 8;
    public const T_TIMESTAMP      = 9;
    public const T_TEXT           = 10;
    public const T_BLOB           = 11;
    public const T_POINT          = 12;
    public const T_DECIMAL        = 13;
    public const T_LIST           = 14;
    public const T_SET            = 15;
    public const T_MAP            = 16;
    public const T_NULL           = 17;
    public const T_BOOL           = 18;
    public const T_LOCAL_DATETIME = 19;
    public const T_ZONED_DATETIME = 20;
    public const T_DATE           = 21;
    public const T_ZONED_TIME     = 22;
    public const T_LOCAL_TIME     = 23;
    public const T_YEAR_TO_MONTH  = 24;
    public const T_DAY_TO_SECOND  = 25;
    public const T_RECORD         = 26;
    public const T_POINT3D        = 27;
    public const T_VECTOR         = 28;
    public const T_TABLE          = 29;
    public const T_PATH           = 30;
    public const T_ERROR          = 31;
    public const T_NODE           = 32;
    public const T_EDGE           = 33;

    /**
     * gqldb.TypedValue -> a PHP value (null for null; associative array for
     * node/edge/map/table/point/... ; PHP list for list/set/vector).
     *
     * @return mixed
     */
    public static function decode(TypedValue $tv)
    {
        $type = $tv->type;
        if ($tv->isNull || $type === self::T_NULL || $type === self::T_UNSET) {
            return null;
        }
        return self::scalar($type, $tv->data);
    }

    /**
     * Decode a raw property/value payload of a given PropertyType.
     *
     * The lab and Windows hosts are little-endian x86_64. Fixed-width integers use
     * the explicit little-endian unpack codes ('v'/'V'/'P'), 64-bit signed uses 'q'
     * (machine order, correct on LE x86_64), and floats/doubles use 'g'/'e'.
     *
     * @return mixed
     */
    private static function scalar(int $type, string $data)
    {
        switch ($type) {
            case self::T_INT32:
                return strlen($data) >= 4 ? self::i32($data, 0) : null;
            case self::T_UINT32:
                return strlen($data) >= 4 ? unpack('V', substr($data, 0, 4))[1] : null;
            case self::T_INT64:
                return strlen($data) >= 8 ? unpack('q', substr($data, 0, 8))[1] : null;
            case self::T_UINT64:
                return strlen($data) >= 8 ? unpack('P', substr($data, 0, 8))[1] : null;
            case self::T_FLOAT:
                return strlen($data) >= 4 ? unpack('g', substr($data, 0, 4))[1] : null;
            case self::T_DOUBLE:
                return strlen($data) >= 8 ? unpack('e', substr($data, 0, 8))[1] : null;
            case self::T_STRING:
            case self::T_TEXT:
                return $data;
            case self::T_BOOL:
                return strlen($data) > 0 && ord($data[0]) !== 0;
            case self::T_BLOB:
                // Raw bytes: a PHP string is a byte string, returned verbatim.
                return $data;
            case self::T_DECIMAL:
                // DECIMAL is a precision-preserving UTF-8 string; return it as-is.
                return $data;

            // -- temporal ------------------------------------------------------
            case self::T_DATE:
                return self::date($data);
            case self::T_LOCAL_TIME:
                return self::localTime($data);
            case self::T_ZONED_TIME:
                return self::zonedTime($data);
            case self::T_DATETIME:
            case self::T_LOCAL_DATETIME:
                return self::localDatetime($data);
            case self::T_ZONED_DATETIME:
                return self::zonedDatetime($data);
            case self::T_TIMESTAMP:
                return self::timestamp($data);
            case self::T_YEAR_TO_MONTH:
                return ['months' => strlen($data) >= 4 ? self::i32($data, 0) : 0];
            case self::T_DAY_TO_SECOND:
                if (strlen($data) >= 12) {
                    return [
                        'seconds' => unpack('q', substr($data, 0, 8))[1],
                        'nanoseconds' => unpack('V', substr($data, 8, 4))[1],
                    ];
                }
                return ['seconds' => 0, 'nanoseconds' => 0];

            // -- spatial / vector ---------------------------------------------
            case self::T_POINT:
                return self::point($data);
            case self::T_POINT3D:
                return self::point3d($data);
            case self::T_VECTOR:
                return self::vector($data);

            // -- composites ----------------------------------------------------
            case self::T_LIST:
            case self::T_SET:
                return self::readList($data);
            case self::T_MAP:
            case self::T_RECORD:
                // Wire-identical to a node/edge property block.
                $p = 0;
                return self::readProps($data, $p);
            case self::T_TABLE:
                return self::table($data);
            case self::T_NODE:
                return self::node($data);
            case self::T_EDGE:
                return self::edge($data);
            case self::T_PATH:
                return self::path($data);
            case self::T_ERROR:
                return self::error($data);

            default:
                // Unknown/future type: hand back the raw bytes rather than guess.
                return $data;
        }
    }

    // -- little-endian scalar readers (offset-based) ------------------------

    /** Signed 16-bit little-endian at $off. */
    private static function i16(string $data, int $off): int
    {
        $v = unpack('v', substr($data, $off, 2))[1];
        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }

    /** Signed 32-bit little-endian at $off. */
    private static function i32(string $data, int $off): int
    {
        $v = unpack('V', substr($data, $off, 4))[1];
        return $v >= 0x80000000 ? $v - 0x100000000 : $v;
    }

    // -- temporal / spatial helpers -----------------------------------------

    /** DATE(21): int16 year, u8 month, u8 day -> 'YYYY-MM-DD'. */
    private static function date(string $data): ?string
    {
        if (strlen($data) < 4) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', self::i16($data, 0), ord($data[2]), ord($data[3]));
    }

    /** Fractional-second suffix ('.<nanos>' with trailing zeros trimmed), or ''. */
    private static function frac(int $nanos): string
    {
        return $nanos ? rtrim(sprintf('.%09d', $nanos), '0') : '';
    }

    private static function timeStr(int $h, int $mi, int $s, int $nanos): string
    {
        return sprintf('%02d:%02d:%02d', $h, $mi, $s) . self::frac($nanos);
    }

    /** '+HH:MM' / '-HH:MM' from a signed minute offset. */
    private static function offset(int $minutes): string
    {
        $sign = $minutes >= 0 ? '+' : '-';
        $m = abs($minutes);
        return sprintf('%s%02d:%02d', $sign, intdiv($m, 60), $m % 60);
    }

    /** LOCAL_TIME(23): u8 h,m,s, u32 nanos@4 -> 'HH:MM:SS[.frac]'. */
    private static function localTime(string $data): ?string
    {
        if (strlen($data) < 8) {
            return null;
        }
        $nanos = unpack('V', substr($data, 4, 4))[1];
        return self::timeStr(ord($data[0]), ord($data[1]), ord($data[2]), $nanos);
    }

    /** ZONED_TIME(22): LOCAL_TIME + int16 offsetMin@8 -> 'HH:MM:SS[.frac]+HH:MM'. */
    private static function zonedTime(string $data): ?string
    {
        if (strlen($data) < 10) {
            return null;
        }
        $nanos = unpack('V', substr($data, 4, 4))[1];
        return self::timeStr(ord($data[0]), ord($data[1]), ord($data[2]), $nanos)
            . self::offset(self::i16($data, 8));
    }

    /**
     * LOCAL_DATETIME(19)/DATETIME(8): int16 year, u8 m,d,h,mi,s, u32 nanos@7
     * -> 'YYYY-MM-DD HH:MM:SS[.frac]'; the legacy 8-byte form falls back to unix.
     */
    private static function localDatetime(string $data)
    {
        if (strlen($data) >= 11) {
            $s = sprintf(
                '%04d-%02d-%02d %02d:%02d:%02d',
                self::i16($data, 0),
                ord($data[2]),
                ord($data[3]),
                ord($data[4]),
                ord($data[5]),
                ord($data[6])
            );
            return $s . self::frac(unpack('V', substr($data, 7, 4))[1]);
        }
        return self::unix($data);
    }

    /** ZONED_DATETIME(20): LOCAL_DATETIME + int16 offset@11 -> '...+HH:MM'. */
    private static function zonedDatetime(string $data)
    {
        if (strlen($data) >= 13) {
            $s = sprintf(
                '%04d-%02d-%02d %02d:%02d:%02d',
                self::i16($data, 0),
                ord($data[2]),
                ord($data[3]),
                ord($data[4]),
                ord($data[5]),
                ord($data[6])
            );
            return $s . self::frac(unpack('V', substr($data, 7, 4))[1]) . self::offset(self::i16($data, 11));
        }
        return self::unix($data);
    }

    /**
     * TIMESTAMP(9): int64 secs@0 + u32 nanos@8 -> gmdate UTC 'YYYY-MM-DD HH:MM:SS';
     * the legacy 8-byte form falls back to unix auto-unit detection.
     */
    private static function timestamp(string $data)
    {
        if (strlen($data) >= 12) {
            $secs = unpack('q', substr($data, 0, 8))[1];
            $nanos = unpack('V', substr($data, 8, 4))[1];
            return gmdate('Y-m-d H:i:s', $secs) . self::frac($nanos);
        }
        return self::unix($data);
    }

    /**
     * Legacy 8-byte unix time (seconds/ms/us) -> 'YYYY-MM-DD HH:MM:SS' (UTC).
     *
     * @return string|int|null
     */
    private static function unix(string $data)
    {
        if (strlen($data) < 8) {
            return null;
        }
        $v = unpack('P', substr($data, 0, 8))[1];
        if ($v > 1e14) {
            $secs = $v / 1e6;      // microseconds
        } elseif ($v > 1e11) {
            $secs = $v / 1e3;      // milliseconds
        } else {
            $secs = $v;            // seconds
        }
        return gmdate('Y-m-d H:i:s', (int) $secs);
    }

    /** POINT(12): double x@0, double y@8, u32 srid@16 (default 7203). */
    private static function point(string $data): ?array
    {
        if (strlen($data) < 16) {
            return null;
        }
        return [
            '_kind' => 'point',
            'x' => unpack('e', substr($data, 0, 8))[1],
            'y' => unpack('e', substr($data, 8, 8))[1],
            'srid' => strlen($data) >= 20 ? unpack('V', substr($data, 16, 4))[1] : 7203,
        ];
    }

    /** POINT3D(27): double x@0, y@8, z@16, u32 srid@24 (default 9757). */
    private static function point3d(string $data): ?array
    {
        if (strlen($data) < 24) {
            return null;
        }
        return [
            '_kind' => 'point3d',
            'x' => unpack('e', substr($data, 0, 8))[1],
            'y' => unpack('e', substr($data, 8, 8))[1],
            'z' => unpack('e', substr($data, 16, 8))[1],
            'srid' => strlen($data) >= 28 ? unpack('V', substr($data, 24, 4))[1] : 9757,
        ];
    }

    /** VECTOR(28): u32 dim@0 + dim float32 -> list of floats. */
    private static function vector(string $data): array
    {
        if (strlen($data) < 4) {
            return [];
        }
        $dim = unpack('V', substr($data, 0, 4))[1];
        if (strlen($data) < 4 + $dim * 4) {
            return [];
        }
        $out = [];
        for ($i = 0; $i < $dim; $i++) {
            $out[] = unpack('g', substr($data, 4 + $i * 4, 4))[1];
        }
        return $out;
    }

    // -- composite readers (offset by reference) ----------------------------

    /** Read a u16 length-prefixed UTF-8 string at $p (advanced in place). */
    private static function readStr(string $data, int &$p): string
    {
        $n = unpack('v', substr($data, $p, 2))[1];
        $p += 2;
        $s = substr($data, $p, $n);
        $p += $n;
        return $s;
    }

    /**
     * Read a TypedValueEntry at $p (advanced in place): type u8, isNull u8,
     * dataLen u32, data -> decoded value (null when the is-null flag is set).
     *
     * @return mixed
     */
    private static function readTve(string $data, int &$p)
    {
        $type = ord($data[$p]);
        $isNull = ord($data[$p + 1]);
        $p += 2;
        $n = unpack('V', substr($data, $p, 4))[1];
        $p += 4;
        $slice = substr($data, $p, $n);
        $p += $n;
        return $isNull ? null : self::scalar($type, $slice);
    }

    /**
     * Read a property block at $p (advanced in place): u16 count, then
     * (u16 keyLen · key · TVE)…. Used for node/edge properties and MAP/RECORD.
     *
     * @return array<string, mixed>
     */
    private static function readProps(string $data, int &$p): array
    {
        $out = [];
        $count = unpack('v', substr($data, $p, 2))[1];
        $p += 2;
        for ($i = 0; $i < $count; $i++) {
            $key = self::readStr($data, $p);
            $out[$key] = self::readTve($data, $p);
        }
        return $out;
    }

    /**
     * Read a LIST/SET blob: u16 count · TVE… -> PHP list.
     *
     * @return array<int, mixed>
     */
    private static function readList(string $data): array
    {
        $p = 0;
        $count = unpack('v', substr($data, $p, 2))[1];
        $p += 2;
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = self::readTve($data, $p);
        }
        return $out;
    }

    /**
     * TABLE(29): u16 colCount · cols · u16 rowCount · (u16 cellCount · TVE…)….
     *
     * @return array{_kind: string, columns: string[], rows: array<int, array<int, mixed>>}
     */
    private static function table(string $data): array
    {
        $p = 0;
        $colCount = unpack('v', substr($data, $p, 2))[1];
        $p += 2;
        $cols = [];
        for ($i = 0; $i < $colCount; $i++) {
            $cols[] = self::readStr($data, $p);
        }
        $rowCount = unpack('v', substr($data, $p, 2))[1];
        $p += 2;
        $rows = [];
        for ($i = 0; $i < $rowCount; $i++) {
            $cellCount = unpack('v', substr($data, $p, 2))[1];
            $p += 2;
            $row = [];
            for ($j = 0; $j < $cellCount; $j++) {
                $row[] = self::readTve($data, $p);
            }
            $rows[] = $row;
        }
        return ['_kind' => 'table', 'columns' => $cols, 'rows' => $rows];
    }

    /**
     * Optional 8-byte little-endian uint64 internal-id trailer, as an unsigned
     * decimal string (gqldb 6.1.147+), or '' when absent.
     */
    private static function trailer(string $data, int $p): string
    {
        if ($p + 8 <= strlen($data)) {
            return sprintf('%u', unpack('P', substr($data, $p, 8))[1]);
        }
        return '';
    }

    /**
     * NODE(32): idStr · u16 labelCount · labels · propblock · optional trailer.
     *
     * @return array<string, mixed>
     */
    private static function node(string $data): array
    {
        $p = 0;
        $id = self::readStr($data, $p);
        $labelCount = unpack('v', substr($data, $p, 2))[1];
        $p += 2;
        $labels = [];
        for ($i = 0; $i < $labelCount; $i++) {
            $labels[] = self::readStr($data, $p);
        }
        $props = self::readProps($data, $p);
        return [
            '_kind' => 'node',
            'id' => $id,
            'labels' => $labels,
            'properties' => $props,
            'uuid' => self::trailer($data, $p),
        ];
    }

    /**
     * EDGE(33): idStr · type · from · to · propblock · optional trailer.
     *
     * @return array<string, mixed>
     */
    private static function edge(string $data): array
    {
        $p = 0;
        $id = self::readStr($data, $p);
        $etype = self::readStr($data, $p);
        $src = self::readStr($data, $p);
        $dst = self::readStr($data, $p);
        $props = self::readProps($data, $p);
        return [
            '_kind' => 'edge',
            'id' => $id,
            'type' => $etype,
            'from' => $src,
            'to' => $dst,
            'properties' => $props,
            'uuid' => self::trailer($data, $p),
        ];
    }

    /**
     * PATH(30): u16 nodeCount · (u32 len · nodeData)… · u16 edgeCount ·
     * (u32 len · edgeData)….
     *
     * @return array{_kind: string, nodes: array<int, mixed>, edges: array<int, mixed>}
     */
    private static function path(string $data): array
    {
        $p = 0;
        $nodeCount = unpack('v', substr($data, $p, 2))[1];
        $p += 2;
        $nodes = [];
        for ($i = 0; $i < $nodeCount; $i++) {
            $n = unpack('V', substr($data, $p, 4))[1];
            $p += 4;
            $nodes[] = self::node(substr($data, $p, $n));
            $p += $n;
        }
        $edgeCount = unpack('v', substr($data, $p, 2))[1];
        $p += 2;
        $edges = [];
        for ($i = 0; $i < $edgeCount; $i++) {
            $n = unpack('V', substr($data, $p, 4))[1];
            $p += 4;
            $edges[] = self::edge(substr($data, $p, $n));
            $p += $n;
        }
        return ['_kind' => 'path', 'nodes' => $nodes, 'edges' => $edges];
    }

    /**
     * ERROR(31): UTF-8 JSON -> ['_kind'=>'error','code'=>int,'message'=>string].
     *
     * @return array{_kind: string, code: mixed, message: string}
     */
    private static function error(string $data): array
    {
        $obj = json_decode($data, true);
        if (is_array($obj)) {
            return [
                '_kind' => 'error',
                'code' => $obj['code'] ?? 0,
                'message' => $obj['message'] ?? '',
            ];
        }
        return ['_kind' => 'error', 'code' => 0, 'message' => $data];
    }

    /**
     * A PHP value -> gqldb.TypedValue, for query parameters. An already-built
     * TypedValue passes through unchanged, so callers can supply typed params
     * (e.g. Codec::blob() for binary data) directly.
     *
     * @param mixed $value
     */
    public static function encode($value): TypedValue
    {
        if ($value instanceof TypedValue) {
            return $value;
        }
        if ($value === null) {
            return new TypedValue(['type' => self::T_NULL, 'isNull' => true]);
        }
        if (is_bool($value)) {
            return new TypedValue(['type' => self::T_BOOL, 'data' => $value ? "\x01" : "\x00"]);
        }
        if (is_int($value)) {
            return new TypedValue(['type' => self::T_INT64, 'data' => pack('q', $value)]);
        }
        if (is_float($value)) {
            return new TypedValue(['type' => self::T_DOUBLE, 'data' => pack('e', $value)]);
        }
        // string and anything else -> UTF-8 string.
        return new TypedValue(['type' => self::T_STRING, 'data' => (string) $value]);
    }

    /** Build a BLOB TypedValue from raw bytes, for binary query parameters. */
    public static function blob(string $bytes): TypedValue
    {
        return new TypedValue(['type' => self::T_BLOB, 'data' => $bytes]);
    }
}
