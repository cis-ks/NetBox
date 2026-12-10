<?php

namespace Cis\NetBox;

use BackedEnum;

/**
 * Builds URLs and query strings for requests to the NetBox REST API.
 */
final class NetBoxUrl
{
    /**
     * Builds the API path of an endpoint. The parameters "id" and "submodule" become part of
     * the path and are removed from $parameters.
     */
    public static function forEndpoint(string $endpoint, array &$parameters = []): string
    {
        $id = $parameters['id'] ?? '';
        $submodule = array_key_exists('id', $parameters) ? ($parameters['submodule'] ?? '') : '';
        unset($parameters['id'], $parameters['submodule']);

        return rtrim(sprintf('api/%s/%s/%s', trim($endpoint, '/'), $id, $submodule), '/') . '/';
    }

    /**
     * Builds the query string in the format NetBox expects: arrays are sent as repeated keys
     * (role=a&role=b instead of role[0]=a&role[1]=b).
     */
    public static function buildQuery(array $parameters): string
    {
        $query = [];

        foreach ($parameters as $key => $value) {
            $values = is_array($value) ? $value : [$value];
            array_walk_recursive($values, function (mixed $item) use ($key, &$query): void {
                if ($item === null) {
                    return;
                }

                $query[] = rawurlencode((string) $key) . '=' . rawurlencode(match (true) {
                    is_bool($item) => $item ? 'true' : 'false',
                    $item instanceof BackedEnum => (string) $item->value,
                    default => (string) $item,
                });
            });
        }

        return implode('&', $query);
    }

    /**
     * Reduces an absolute URL returned by NetBox (e.g. "next") to path and query, so that scheme
     * and host of the configured base URL are used (e.g. behind a reverse proxy).
     */
    public static function toRelative(string $url): string
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['path'])) {
            return $url;
        }

        return $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
