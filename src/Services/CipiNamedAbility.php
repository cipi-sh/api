<?php

namespace CipiApi\Services;

/**
 * The abilities a token has only when it names them (config
 * cipi.token_abilities_by_name). Sanctum's `*` answers yes to every ability,
 * the ones a later release adds included: right for a new page of the panel,
 * not for something the tokens already out there were never made for. A whole
 * database leaving the server (`dbs-download`) is the first of them.
 *
 * So these are never checked with tokenCan() or the `ability:` middleware,
 * which a `*` passes: only here.
 */
final class CipiNamedAbility
{
    /** @return list<string> */
    public static function all(): array
    {
        return array_values((array) config('cipi.token_abilities_by_name', []));
    }

    /** Whether the token of the request's user names the ability. */
    public static function held(mixed $user, string $ability): bool
    {
        return is_object($user) && method_exists($user, 'currentAccessToken')
            && self::on($user->currentAccessToken(), $ability);
    }

    /** Whether the token names the ability. False for no token, and for a session's (it has no list). */
    public static function on(mixed $token, string $ability): bool
    {
        $abilities = is_object($token) ? ($token->abilities ?? null) : null;

        return is_array($abilities) && in_array($ability, $abilities, true);
    }
}
