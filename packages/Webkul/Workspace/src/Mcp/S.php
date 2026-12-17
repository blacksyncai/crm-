<?php

namespace Webkul\Workspace\Mcp;

/**
 * JSON Schema fragments for tool inputs. Every tool's input schema is built from
 * these, and the same schema is enforced by SchemaValidator before the tool runs.
 */
class S
{
    public static function string(string $description, int $max = 255, ?int $min = null): array
    {
        return array_filter(['type' => 'string', 'description' => $description, 'maxLength' => $max, 'minLength' => $min], fn ($v) => $v !== null);
    }

    public static function text(string $description, int $max = 40000): array
    {
        return self::string($description, $max);
    }

    public static function integer(string $description, ?int $min = null, ?int $max = null): array
    {
        return array_filter(['type' => 'integer', 'description' => $description, 'minimum' => $min, 'maximum' => $max], fn ($v) => $v !== null);
    }

    public static function id(string $description): array
    {
        return self::integer($description, 1);
    }

    public static function number(string $description, ?float $min = null, ?float $max = null): array
    {
        return array_filter(['type' => 'number', 'description' => $description, 'minimum' => $min, 'maximum' => $max], fn ($v) => $v !== null);
    }

    public static function boolean(string $description): array
    {
        return ['type' => 'boolean', 'description' => $description];
    }

    public static function enum(string $description, array $values): array
    {
        return ['type' => 'string', 'description' => $description, 'enum' => array_values($values)];
    }

    public static function date(string $description): array
    {
        return ['type' => 'string', 'format' => 'date', 'description' => $description.' (YYYY-MM-DD).'];
    }

    public static function datetime(string $description): array
    {
        return ['type' => 'string', 'format' => 'date-time', 'description' => $description.' (ISO 8601, e.g. 2026-12-18T15:00:00-06:00).'];
    }

    public static function email(string $description): array
    {
        return ['type' => 'string', 'format' => 'email', 'maxLength' => 255, 'description' => $description];
    }

    public static function ids(string $description, int $max = 100): array
    {
        return ['type' => 'array', 'description' => $description, 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'maxItems' => $max];
    }

    public static function strings(string $description, int $max = 50, int $length = 100): array
    {
        return ['type' => 'array', 'description' => $description, 'items' => ['type' => 'string', 'maxLength' => $length], 'maxItems' => $max];
    }

    public static function arrayOf(string $description, array $item, int $max = 100, int $min = 0): array
    {
        return ['type' => 'array', 'description' => $description, 'items' => $item, 'minItems' => $min, 'maxItems' => $max];
    }

    public static function object(string $description, array $properties, array $required = []): array
    {
        return ['type' => 'object', 'description' => $description, 'properties' => (object) $properties, 'required' => $required, 'additionalProperties' => false];
    }

    /** A free-form map of custom field codes to values. */
    public static function fields(string $description): array
    {
        return ['type' => 'object', 'description' => $description, 'additionalProperties' => ['type' => ['string', 'number', 'boolean', 'null']]];
    }

    /** Shared paging and sorting arguments for list tools. */
    public static function paging(array $sorts): array
    {
        return [
            'page' => self::integer('Page number, starting at 1.', 1, 10000),
            'per_page' => self::integer('Results per page (default 25, max 100).', 1, 100),
            'sort' => self::enum('Sort field.', $sorts),
            'direction' => self::enum('Sort direction (default desc).', ['asc', 'desc']),
        ];
    }
}
