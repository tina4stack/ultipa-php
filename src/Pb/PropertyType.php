<?php

/**
 * The gqldb PropertyType enum as int constants. Values are frozen by wire
 * contract; adding one requires the server-side schema to add it first.
 *
 * Mirror of proto/gqldb.proto — do not renumber.
 */

declare(strict_types=1);

namespace Tina4\Ultipa\Pb;

final class PropertyType
{
    public const PROPERTY_TYPE_UNSET          = 0;
    public const PROPERTY_TYPE_INT32          = 1;
    public const PROPERTY_TYPE_UINT32         = 2;
    public const PROPERTY_TYPE_INT64          = 3;
    public const PROPERTY_TYPE_UINT64         = 4;
    public const PROPERTY_TYPE_FLOAT          = 5;
    public const PROPERTY_TYPE_DOUBLE         = 6;
    public const PROPERTY_TYPE_STRING         = 7;
    public const PROPERTY_TYPE_DATETIME       = 8;
    public const PROPERTY_TYPE_TIMESTAMP      = 9;
    public const PROPERTY_TYPE_TEXT           = 10;
    public const PROPERTY_TYPE_BLOB           = 11;
    public const PROPERTY_TYPE_POINT          = 12;
    public const PROPERTY_TYPE_DECIMAL        = 13;
    public const PROPERTY_TYPE_LIST           = 14;
    public const PROPERTY_TYPE_SET            = 15;
    public const PROPERTY_TYPE_MAP            = 16;
    public const PROPERTY_TYPE_NULL           = 17;
    public const PROPERTY_TYPE_BOOL           = 18;
    public const PROPERTY_TYPE_LOCAL_DATETIME = 19;
    public const PROPERTY_TYPE_ZONED_DATETIME = 20;
    public const PROPERTY_TYPE_DATE           = 21;
    public const PROPERTY_TYPE_ZONED_TIME     = 22;
    public const PROPERTY_TYPE_LOCAL_TIME     = 23;
    public const PROPERTY_TYPE_YEAR_TO_MONTH  = 24;
    public const PROPERTY_TYPE_DAY_TO_SECOND  = 25;
    public const PROPERTY_TYPE_RECORD         = 26;
    public const PROPERTY_TYPE_POINT3D        = 27;
    public const PROPERTY_TYPE_VECTOR         = 28;
    public const PROPERTY_TYPE_TABLE          = 29;
    public const PROPERTY_TYPE_PATH           = 30;
    public const PROPERTY_TYPE_ERROR          = 31;
    public const PROPERTY_TYPE_NODE           = 32;
    public const PROPERTY_TYPE_EDGE           = 33;

    private function __construct()
    {
    }
}
