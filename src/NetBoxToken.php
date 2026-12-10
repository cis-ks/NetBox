<?php

namespace Cis\NetBox;

use Cis\NetBox\Exceptions\NetBoxInvalidV2TokenFormatException;
use Cis\NetBox\Exceptions\NetBoxMissingAuthenticationException;

/**
 * Turns a NetBox API token into the value of the authorization header.
 */
final class NetBoxToken
{
    /**
     * Returns "Bearer <token>" for v2 tokens (nbt_...) and "Token <token>" for v1 tokens.
     * Without a token, NETBOX_API_TOKEN from the environment is used. An existing prefix
     * ("Token ..." or "Bearer ...") is replaced.
     *
     * @throws NetBoxMissingAuthenticationException
     * @throws NetBoxInvalidV2TokenFormatException
     */
    public static function toAuthorizationHeader(string|null $apiToken): string
    {
        $apiToken ??= getenv('NETBOX_API_TOKEN', true) ?: null;
        if ($apiToken === null) {
            throw new NetBoxMissingAuthenticationException();
        }

        $token = str_contains($apiToken, ' ') ? explode(' ', $apiToken)[1] : $apiToken;

        if (!str_starts_with($token, 'nbt_')) {
            return "Token $token";
        }

        if (!str_contains($token, '.')) {
            throw new NetBoxInvalidV2TokenFormatException();
        }

        return "Bearer $token";
    }
}
