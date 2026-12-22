<?php

namespace HafizRuslan\Feedbacks\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class VisitorIdentifier
{
    private const CLIENT_FIELDS = [
        'app'             => 'string', // which app sent it, e.g. web or mobile
        'page_url'        => 'string',
        'page_title'      => 'string',
        'referrer'        => 'string',
        'language'        => 'string',
        'languages'       => 'list',
        'timezone'        => 'string',
        'screen'          => 'string',
        'viewport'        => 'string',
        'pixel_ratio'     => 'number',
        'color_scheme'    => 'string',
        'platform'        => 'string',
        'touch'           => 'bool',
        'cookies_enabled' => 'bool',
        'do_not_track'    => 'bool',
        'connection'      => 'string',
        'visitor_id'      => 'string',
    ];

    private const MAX_STRING = 500;

    public static function fromRequest(Request $request): array
    {
        $userAgent = (string) $request->userAgent();

        $server = array_filter([
            'ip'            => $request->ip(),
            'forwarded_for' => $request->header('X-Forwarded-For'),
            'user_agent'    => Str::limit($userAgent, self::MAX_STRING, ''),
            ...UserAgent::parse($userAgent),
            'accept_language' => Str::limit((string) $request->header('Accept-Language'), 200, ''),
            'origin'          => $request->header('Origin'),
            'referer'         => Str::limit((string) $request->header('Referer'), self::MAX_STRING, ''),
            'country'         => $request->header('CF-IPCountry'),
            'submitted_via'   => $request->expectsJson() ? 'api' : 'html_form',
        ], fn ($value) => $value !== null && $value !== '');

        return [...self::clientContext($request->input('context')), ...$server];
    }

    private static function clientContext(mixed $context): array
    {
        if (is_string($context)) {
            $context = json_decode($context, true);
        }

        if (!is_array($context)) {
            return [];
        }

        $clean = [];

        foreach (self::CLIENT_FIELDS as $field => $type) {
            if (!array_key_exists($field, $context) || $context[$field] === null) {
                continue;
            }

            $value = $context[$field];

            $clean[$field] = match ($type) {
                'string' => is_scalar($value) ? Str::limit((string) $value, self::MAX_STRING, '') : null,
                'number' => is_numeric($value) ? $value + 0 : null,
                'bool'   => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
                'list'   => is_array($value) ? array_slice(array_map(fn ($v) => Str::limit((string) $v, 40, ''), array_filter($value, 'is_scalar')), 0, 10) : null,
            };
        }

        return array_filter($clean, fn ($value) => $value !== null);
    }
}
