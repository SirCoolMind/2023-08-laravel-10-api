<?php

namespace HafizRuslan\Feedbacks\Support;

use Illuminate\Http\Request;
use Laravel\Passport\Token;

/**
 * Who is calling: the owner (SPA login or any other token) or Claude Code
 * (the personal access token minted by feedbacks:fixer-token).
 */
class Actor
{
    public const OWNER = 'owner';

    public const CLAUDE = 'claude';

    public const FIXER_TOKEN_PREFIX = 'claude-feedback-fixer';

    public static function of(Request $request): string
    {
        $tokenId = $request->user()?->token()?->oauth_access_token_id ?? null;

        if (!$tokenId) {
            return self::OWNER;
        }

        $name = Token::query()->whereKey($tokenId)->value('name');

        return is_string($name) && str_starts_with($name, self::FIXER_TOKEN_PREFIX) ? self::CLAUDE : self::OWNER;
    }
}
