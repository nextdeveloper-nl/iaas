<?php

namespace NextDeveloper\IAAS\Services;

use InvalidArgumentException;
use OutOfBoundsException;

/**
 * Pure array operations behind the per-section gateway configuration endpoints
 * (GET/POST/PUT/PATCH/DELETE /iaas/gateways/{ref}/config/{path}). No database, no validation of
 * values - the caller saves the result and the GatewaysObserver validates the whole document.
 *
 * A path is a slash-separated walk through gateway.json, e.g.
 *
 *   dhcp/servers                              the list of DHCP servers
 *   dhcp/servers/dh-0001                      one server, picked by its id
 *   dhcp/servers/dh-0001/static_mappings/sm-0002
 *   system/admin_access/ssh                   a plain object
 *
 * Where a segment names a list entry (rather than a key) is read from schemas/gateway-config.v1.json,
 * not guessed from the data, so an empty list is never mistaken for an empty object. List entries are
 * picked by "uuid" (by "id" for "interfaces"). Lists of plain values (dns_servers, ...) have no ids;
 * replace them as a whole with put().
 *
 * @throws OutOfBoundsException      path unknown to the schema, or entity/key not present
 * @throws InvalidArgumentException  operation does not make sense for the node at the path
 */
class GatewayConfigurationEditor
{
    private const SCHEMA_PATH = __DIR__ . '/../../schemas/gateway-config.v1.json';

    /** Document-level keys that are identity/versioning, not configuration. */
    private const RESERVED = ['schema_version', 'gateway'];

    private static ?array $schema = null;

    public static function get(array $data, string $path): mixed
    {
        $segments = self::segments($path);

        return self::walk($data, $segments, self::root());
    }

    /** Replaces the node at $path (creating the entity or key when it does not exist yet). */
    public static function put(array $data, string $path, mixed $value): array
    {
        return self::write($data, $path, fn ($node, $idKey, $id) => self::withId($value, $idKey, $id), true);
    }

    /** Merges $values into the object or entity at $path. A null value removes that key. */
    public static function patch(array $data, string $path, array $values): array
    {
        return self::write($data, $path, function ($node, $idKey, $id) use ($values) {
            if (!is_array($node) || (!empty($node) && array_is_list($node))) {
                throw new InvalidArgumentException('Only an object or an entity can be patched; use put to replace a list.');
            }

            return self::withId(self::merge($node, $values), $idKey, $id);
        }, false);
    }

    /** Appends an entity to the list at $path. A missing id is generated. */
    public static function add(array $data, string $path, array $entity): array
    {
        $segments = self::segments($path);
        $list     = self::schemaAt($segments);

        if (($list['type'] ?? null) !== 'array' || self::idKey($list) === null) {
            throw new InvalidArgumentException("'{$path}' is not a list of entities; use put to set it.");
        }

        $idKey = self::idKey($list);

        if (empty($entity[$idKey])) {
            $entity[$idKey] = (string) \Illuminate\Support\Str::uuid();
        }

        $existing = self::getOrNull($data, $segments) ?? [];

        foreach ($existing as $item) {
            if (($item[$idKey] ?? null) === $entity[$idKey]) {
                throw new InvalidArgumentException("'{$entity[$idKey]}' already exists in '{$path}'.");
            }
        }

        $existing[] = $entity;

        return self::set($data, $segments, array_values($existing));
    }

    /** Removes the entity (by id) or the object key at $path. */
    public static function remove(array $data, string $path): array
    {
        $segments = self::segments($path);

        //  Existence check first, so deleting something that is not there is a 404, not a no-op.
        self::walk($data, $segments, self::root());

        return self::set($data, $segments, null, true);
    }

    // -- internals ----------------------------------------------------------------------

    /** @return string[] */
    private static function segments(string $path): array
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), fn ($s) => $s !== ''));

        if (empty($segments) || in_array($segments[0], self::RESERVED, true)) {
            throw new OutOfBoundsException("Unknown configuration path '{$path}'.");
        }

        return $segments;
    }

    private static function write(array $data, string $path, \Closure $newValue, bool $create): array
    {
        $segments = self::segments($path);
        self::schemaAt($segments); // 404 for a path the schema does not know

        $parentIsList = self::parentIsList($segments);
        $idKey        = $parentIsList ? self::idKey(self::schemaAt(array_slice($segments, 0, -1))) : null;
        $id           = $parentIsList ? end($segments) : null;

        $current = self::getOrNull($data, $segments);

        if ($current === null && !$create) {
            throw new OutOfBoundsException("Nothing at '{$path}'.");
        }

        $value = $newValue($current, $idKey, $id);

        return self::set($data, $segments, $value);
    }

    private static function withId(mixed $value, ?string $idKey, ?string $id): mixed
    {
        if ($idKey !== null && is_array($value)) {
            $value[$idKey] = $id;
        }

        return $value;
    }

    /** True when the last segment picks an entry out of a list (so is an id, not a key). */
    private static function parentIsList(array $segments): bool
    {
        if (count($segments) < 2) {
            return false;
        }

        return (self::schemaAt(array_slice($segments, 0, -1))['type'] ?? null) === 'array';
    }

    /** Recursively merges objects; lists and scalars are replaced; null removes. */
    private static function merge(array $base, array $values): array
    {
        foreach ($values as $key => $value) {
            if ($value === null) {
                unset($base[$key]);
            } elseif (is_array($value) && !array_is_list($value) && isset($base[$key]) && is_array($base[$key]) && !array_is_list($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    private static function getOrNull(array $data, array $segments): mixed
    {
        try {
            return self::walk($data, $segments, self::root());
        } catch (OutOfBoundsException) {
            return null;
        }
    }

    /**
     * Reads the node at $segments, following the schema in step with the data.
     */
    private static function walk(mixed $node, array $segments, array $schema): mixed
    {
        if (empty($segments)) {
            return $node;
        }

        $head   = array_shift($segments);
        $schema = self::deref($schema);

        if (($schema['type'] ?? null) === 'array') {
            $idKey = self::idKey($schema);

            if ($idKey === null) {
                throw new OutOfBoundsException("Entries of this list have no id; address the list itself.");
            }

            foreach ((array) $node as $item) {
                if (($item[$idKey] ?? null) === $head) {
                    return self::walk($item, $segments, $schema['items']);
                }
            }

            throw new OutOfBoundsException("No entry '{$head}'.");
        }

        $properties = $schema['properties'] ?? [];

        if (!isset($properties[$head])) {
            throw new OutOfBoundsException("Unknown configuration key '{$head}'.");
        }

        if (!is_array($node) || !array_key_exists($head, $node)) {
            throw new OutOfBoundsException("'{$head}' is not set.");
        }

        return self::walk($node[$head], $segments, $properties[$head]);
    }

    /**
     * Writes $value at $segments (or removes it when $remove), creating missing containers.
     */
    private static function set(mixed $node, array $segments, mixed $value, bool $remove = false, ?array $schema = null): mixed
    {
        $schema ??= self::root();
        $schema   = self::deref($schema);
        $head     = array_shift($segments);

        if (($schema['type'] ?? null) === 'array') {
            $idKey = self::idKey($schema);
            $list  = array_values((array) $node);

            foreach ($list as $i => $item) {
                if (($item[$idKey] ?? null) === $head) {
                    if (empty($segments)) {
                        if ($remove) {
                            unset($list[$i]);
                        } else {
                            $list[$i] = $value;
                        }
                    } else {
                        $list[$i] = self::set($item, $segments, $value, $remove, $schema['items']);
                    }

                    return array_values($list);
                }
            }

            if ($remove || !empty($segments)) {
                throw new OutOfBoundsException("No entry '{$head}'.");
            }

            $list[] = $value;

            return $list;
        }

        $properties = $schema['properties'] ?? [];

        if (!isset($properties[$head])) {
            throw new OutOfBoundsException("Unknown configuration key '{$head}'.");
        }

        $node = is_array($node) ? $node : [];

        if (empty($segments)) {
            if ($remove) {
                unset($node[$head]);
            } else {
                $node[$head] = $value;
            }

            return $node;
        }

        $node[$head] = self::set($node[$head] ?? null, $segments, $value, $remove, $properties[$head]);

        return $node;
    }

    private static function schemaAt(array $segments): array
    {
        $schema = self::root();

        foreach ($segments as $segment) {
            $schema = self::deref($schema);

            if (($schema['type'] ?? null) === 'array') {
                if (self::idKey($schema) === null) {
                    throw new OutOfBoundsException('Entries of this list have no id; address the list itself.');
                }

                $schema = $schema['items'];
                continue;
            }

            if (!isset($schema['properties'][$segment])) {
                throw new OutOfBoundsException("Unknown configuration key '{$segment}'.");
            }

            $schema = $schema['properties'][$segment];
        }

        return self::deref($schema);
    }

    /** "uuid" for most lists, "id" for interfaces, null for lists of plain values. */
    private static function idKey(array $listSchema): ?string
    {
        $items = self::deref($listSchema['items'] ?? []);

        foreach (['uuid', 'id'] as $key) {
            if (isset($items['properties'][$key])) {
                return $key;
            }
        }

        return null;
    }

    private static function root(): array
    {
        return self::$schema ??= json_decode((string) file_get_contents(self::SCHEMA_PATH), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function deref(array $schema): array
    {
        while (isset($schema['$ref'])) {
            $node = self::root();

            foreach (explode('/', ltrim($schema['$ref'], '#/')) as $part) {
                $node = $node[$part];
            }

            $schema = $node;
        }

        return $schema;
    }
}
