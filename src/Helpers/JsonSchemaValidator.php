<?php

namespace NextDeveloper\IAAS\Helpers;

/**
 * A small JSON Schema (draft-07 subset) validator, so schemas/gateway-config.v1.json can be
 * enforced without adding a composer dependency. It supports only the keywords that file uses:
 * type (single or list), enum, const, required, properties, additionalProperties (false),
 * items, minItems, minLength, maxLength, pattern, minimum, maximum, format
 * (ipv4, ipv4-cidr, mac) and $ref to "#/definitions/...". Unknown keywords are ignored, so a
 * schema using more than this must switch to a full validator instead of extending this one.
 *
 * Data must be decoded as associative arrays (json_decode(..., true)). An empty PHP array is
 * accepted as either an empty object or an empty list, because that is how Laravel casts an
 * empty JSON object.
 */
class JsonSchemaValidator
{
    private array $root;

    public function __construct(array $schema)
    {
        $this->root = $schema;
    }

    public static function fromFile(string $path): self
    {
        return new self(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * @return string[] error messages, each prefixed with the JSON path, empty when valid
     */
    public function validate(mixed $data): array
    {
        $errors = [];

        $this->check($data, $this->root, '$', $errors);

        return $errors;
    }

    private function check(mixed $value, array $schema, string $path, array &$errors): void
    {
        if (isset($schema['$ref'])) {
            $schema = $this->resolve($schema['$ref']);
        }

        if (array_key_exists('const', $schema) && $value !== $schema['const']) {
            $errors[] = "$path must be " . json_encode($schema['const']);
            return;
        }

        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            $errors[] = "$path must be one of " . json_encode($schema['enum']);
            return;
        }

        if (isset($schema['type']) && !$this->matchesType($value, (array) $schema['type'])) {
            $errors[] = "$path must be of type " . implode('|', (array) $schema['type']);
            return;
        }

        if (is_string($value)) {
            $this->checkString($value, $schema, $path, $errors);
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $errors[] = "$path must be >= {$schema['minimum']}";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $errors[] = "$path must be <= {$schema['maximum']}";
            }
        }

        if (is_array($value)) {
            if (array_is_list($value) && !empty($value) || (empty($value) && $this->expects($schema, 'array'))) {
                $this->checkList($value, $schema, $path, $errors);
            } else {
                $this->checkObject($value, $schema, $path, $errors);
            }
        }
    }

    private function checkString(string $value, array $schema, string $path, array &$errors): void
    {
        if (isset($schema['minLength']) && mb_strlen($value) < $schema['minLength']) {
            $errors[] = "$path must be at least {$schema['minLength']} characters";
        }

        if (isset($schema['maxLength']) && mb_strlen($value) > $schema['maxLength']) {
            $errors[] = "$path must be at most {$schema['maxLength']} characters";
        }

        if (isset($schema['pattern']) && !preg_match('/' . str_replace('/', '\/', $schema['pattern']) . '/u', $value)) {
            $errors[] = "$path has an invalid format";
        }

        if (isset($schema['format']) && !$this->matchesFormat($value, $schema['format'])) {
            $errors[] = "$path must be a valid {$schema['format']}";
        }
    }

    private function checkList(array $value, array $schema, string $path, array &$errors): void
    {
        if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
            $errors[] = "$path must have at least {$schema['minItems']} item(s)";
        }

        if (isset($schema['items'])) {
            foreach ($value as $i => $item) {
                $this->check($item, $schema['items'], "{$path}[{$i}]", $errors);
            }
        }
    }

    private function checkObject(array $value, array $schema, string $path, array &$errors): void
    {
        foreach ($schema['required'] ?? [] as $key) {
            if (!array_key_exists($key, $value)) {
                $errors[] = "$path.$key is required";
            }
        }

        $properties = $schema['properties'] ?? [];

        foreach ($value as $key => $item) {
            if (isset($properties[$key])) {
                $this->check($item, $properties[$key], "$path.$key", $errors);
            } elseif (($schema['additionalProperties'] ?? true) === false) {
                $errors[] = "$path.$key is not allowed";
            }
        }
    }

    private function matchesType(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $ok = match ($type) {
                'string'  => is_string($value),
                'integer' => is_int($value),
                'number'  => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null'    => $value === null,
                'array'   => is_array($value) && (empty($value) || array_is_list($value)),
                'object'  => is_array($value) && (empty($value) || !array_is_list($value)),
                default   => true,
            };

            if ($ok) {
                return true;
            }
        }

        return false;
    }

    private function expects(array $schema, string $type): bool
    {
        return in_array($type, (array) ($schema['type'] ?? []), true);
    }

    private function matchesFormat(string $value, string $format): bool
    {
        return match ($format) {
            'ipv4'      => (bool) filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4),
            'ipv4-cidr' => (bool) preg_match('#^([^/]+)/(\d{1,2})$#', $value, $m)
                && filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                && (int) $m[2] <= 32,
            'mac'       => (bool) preg_match('/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/', $value),
            default     => true,
        };
    }

    private function resolve(string $ref): array
    {
        $node = $this->root;

        foreach (explode('/', ltrim($ref, '#/')) as $part) {
            $node = $node[$part] ?? throw new \InvalidArgumentException("Unresolvable schema reference {$ref}");
        }

        return $node;
    }
}
