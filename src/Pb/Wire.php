<?php

/**
 * Proto3 wire-format codec.
 *
 * The whole point: we speak gqldb's protobuf on the wire without depending on
 * the `google/protobuf` runtime package. That package pins a runtime version
 * (the tail catches CVEs quickly and Composer conflicts pile up in downstream
 * apps), and this driver consumes only a handful of messages — small enough
 * that a hand-rolled codec is smaller than the maintenance overhead of the dep.
 *
 * Proto3 rules honoured:
 *   - default scalar values are NOT written to the wire
 *   - unknown fields on read are skipped (proto3 forward-compat)
 *   - repeated string/bytes/message are NOT packed (one tag per element)
 *   - repeated numeric scalars would be packed, but this schema has none
 *
 * NOT implemented (gqldb.proto does not use any of them):
 *   oneof, map<>, Any, packed scalars, groups, edition-2023 features.
 *
 * Ported from the Python reference in tina4stack/ultipa-python
 * (`src/tina4_ultipa/_pb.py`), verified against the live gqldb server.
 */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class Wire
{
    /**
     * Emit an unsigned int as a proto3 varint. Negatives are reinterpreted as
     * their two's-complement uint64 bit pattern — always exactly 10 bytes.
     */
    public static function varint(int $n): string
    {
        if ($n < 0) {
            // Split the negative int's uint64 bit pattern into two 32-bit halves
            // and emit the 10 bytes by hand; PHP's `>>` is arithmetic and would
            // sign-extend the top of a negative int, giving the wrong varint.
            $bytes = pack('P', $n); // little-endian uint64
            $lo = unpack('V', substr($bytes, 0, 4))[1];
            $hi = unpack('V', substr($bytes, 4, 4))[1];
            $b = [
                ($lo & 0x7F) | 0x80,
                (($lo >> 7) & 0x7F) | 0x80,
                (($lo >> 14) & 0x7F) | 0x80,
                (($lo >> 21) & 0x7F) | 0x80,
                ((($lo >> 28) | ($hi << 4)) & 0x7F) | 0x80,
                (($hi >> 3) & 0x7F) | 0x80,
                (($hi >> 10) & 0x7F) | 0x80,
                (($hi >> 17) & 0x7F) | 0x80,
                (($hi >> 24) & 0x7F) | 0x80,
                ($hi >> 31) & 0x01,
            ];
            return pack('C*', ...$b);
        }
        $out = '';
        while ($n >= 0x80) {
            $out .= chr(($n & 0x7F) | 0x80);
            $n >>= 7;
        }
        return $out . chr($n & 0x7F);
    }

    /** Emit a (field-number, wire-type) tag varint. */
    public static function tag(int $fieldNo, int $wireType): string
    {
        return self::varint(($fieldNo << 3) | $wireType);
    }

    /** Emit a length-delimited field (wire type 2). */
    public static function writeLen(int $fieldNo, string $payload): string
    {
        return self::tag($fieldNo, 2) . self::varint(strlen($payload)) . $payload;
    }

    /**
     * Read a varint from $b starting at $p (advanced in place). Returns the
     * value as a signed int64 (matching PHP's native int on 64-bit systems),
     * so a uint64 above 2^63 comes back as the negative int with the same
     * 64-bit bit pattern; `sprintf('%u', ...)` recovers the unsigned decimal.
     */
    public static function readVarint(string $b, int &$p): int
    {
        $r = 0;
        $sh = 0;
        while (true) {
            $byte = ord($b[$p]);
            $p++;
            // PHP's `<<` is defined to wrap in the 64-bit int, so `1 << 63` gives
            // INT_MIN — exactly what we need for the sign bit at $sh=63.
            $r |= ($byte & 0x7F) << $sh;
            if (($byte & 0x80) === 0) {
                return $r;
            }
            $sh += 7;
            if ($sh > 63) {
                throw new \RuntimeException('varint too long');
            }
        }
    }

    /** Read a length-delimited slice at $p (advanced in place). */
    public static function readLen(string $b, int &$p): string
    {
        $n = self::readVarint($b, $p);
        $out = substr($b, $p, $n);
        $p += $n;
        return $out;
    }

    /** Read a length-delimited UTF-8 string. */
    public static function readString(string $b, int &$p): string
    {
        return self::readLen($b, $p);
    }

    /**
     * Skip an unknown field of the given wire type at $p (advanced in place).
     * Proto3 forward-compat: any tag we don't recognise, we just walk past.
     */
    public static function skip(string $b, int &$p, int $wireType): void
    {
        if ($wireType === 0) {
            self::readVarint($b, $p);
        } elseif ($wireType === 2) {
            $n = self::readVarint($b, $p);
            $p += $n;
        } elseif ($wireType === 5) {
            $p += 4;
        } elseif ($wireType === 1) {
            $p += 8;
        } else {
            throw new \RuntimeException("unknown wire type {$wireType}");
        }
    }
}
