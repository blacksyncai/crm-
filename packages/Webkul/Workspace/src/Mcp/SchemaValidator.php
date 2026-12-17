<?php

namespace Webkul\Workspace\Mcp;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Enforces the JSON Schema subset the tools declare, so every argument is
 * checked against the schema a client was shown. Numeric strings and
 * "true"/"false" are coerced, since some clients send them that way.
 */
class SchemaValidator
{
    protected array $errors = [];

    public function validate(array $schema, array $arguments): array
    {
        $this->errors = [];
        $value = $this->check($schema, $arguments, '');

        if ($this->errors) {
            throw ValidationException::withMessages(['arguments' => $this->errors]);
        }

        return $value;
    }

    protected function check(array $schema, mixed $value, string $path): mixed
    {
        $label = $path === '' ? 'arguments' : $path;
        $types = (array) ($schema['type'] ?? []);

        if ($value === null) {
            if ($types && ! in_array('null', $types, true) && $path !== '') {
                $this->errors[] = "{$label} cannot be null.";
            }

            return null;
        }

        if ($types) {
            $value = $this->coerce($value, $types);
            if (! $this->matches($value, $types)) {
                $this->errors[] = "{$label} must be ".implode(' or ', $types).'.';

                return $value;
            }
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $this->errors[] = "{$label} must be one of: ".implode(', ', $schema['enum']).'.';
        }

        if (is_string($value)) {
            $length = mb_strlen($value);
            if (isset($schema['maxLength']) && $length > $schema['maxLength']) {
                $this->errors[] = "{$label} must be at most {$schema['maxLength']} characters.";
            }
            if (isset($schema['minLength']) && $length < $schema['minLength']) {
                $this->errors[] = "{$label} must be at least {$schema['minLength']} characters.";
            }
            if (isset($schema['pattern']) && ! preg_match('/'.$schema['pattern'].'/u', $value)) {
                $this->errors[] = "{$label} has an invalid format.";
            }
            match ($schema['format'] ?? null) {
                'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ?: $this->errors[] = "{$label} must be a valid email address.",
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && $this->parses($value) ?: $this->errors[] = "{$label} must be a date like 2026-12-31.",
                'date-time' => $this->parses($value) ?: $this->errors[] = "{$label} must be an ISO 8601 date and time.",
                default => null,
            };
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $this->errors[] = "{$label} must be at least {$schema['minimum']}.";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $this->errors[] = "{$label} must be at most {$schema['maximum']}.";
            }
        }

        if (is_array($value) && array_is_list($value) && in_array('array', $types, true)) {
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                $this->errors[] = "{$label} may hold at most {$schema['maxItems']} items.";
            }
            if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
                $this->errors[] = "{$label} needs at least {$schema['minItems']} item(s).";
            }
            foreach ($value as $index => $item) {
                $value[$index] = isset($schema['items']) ? $this->check($schema['items'], $item, "{$label}[{$index}]") : $item;
            }

            return $value;
        }

        if (is_array($value) && in_array('object', $types, true)) {
            $properties = (array) ($schema['properties'] ?? []);
            foreach ($schema['required'] ?? [] as $key) {
                if (! array_key_exists($key, $value) || $value[$key] === null || $value[$key] === '') {
                    $this->errors[] = ($path === '' ? $key : "{$path}.{$key}").' is required.';
                }
            }
            foreach ($value as $key => $item) {
                $child = $path === '' ? (string) $key : "{$path}.{$key}";
                if (isset($properties[$key])) {
                    $value[$key] = $this->check((array) $properties[$key], $item, $child);
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $this->errors[] = "Unknown argument {$child}. Allowed: ".(implode(', ', array_keys($properties)) ?: 'none').'.';
                } elseif (is_array($schema['additionalProperties'] ?? null)) {
                    $value[$key] = $this->check($schema['additionalProperties'], $item, $child);
                }
            }
        }

        return $value;
    }

    protected function coerce(mixed $value, array $types): mixed
    {
        if (is_string($value) && (in_array('integer', $types, true) || in_array('number', $types, true)) && ! in_array('string', $types, true) && is_numeric($value)) {
            return in_array('integer', $types, true) && ctype_digit(ltrim($value, '-')) ? (int) $value : (float) $value;
        }
        if (is_string($value) && in_array('boolean', $types, true) && ! in_array('string', $types, true) && in_array(strtolower($value), ['true', 'false'], true)) {
            return strtolower($value) === 'true';
        }
        if (is_float($value) && in_array('integer', $types, true) && floor($value) === $value) {
            return (int) $value;
        }
        if ($value === [] && in_array('object', $types, true)) {
            return [];
        }

        return $value;
    }

    protected function matches(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $ok = match ($type) {
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'array' => is_array($value) && array_is_list($value),
                'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
                'null' => $value === null,
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    protected function parses(string $value): bool
    {
        try {
            Carbon::parse($value);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
