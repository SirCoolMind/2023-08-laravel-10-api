<?php

namespace HafizRuslan\Feedbacks\Http\Middleware;

use Closure;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicFeedbackCors
{
    public const PATH = 'api/feedbacks/v1/public/*';

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->is(self::PATH)) {
            return $next($request);
        }

        $origin = $request->header('Origin');
        $allowed = $origin && $this->websiteAllows($request->segment(5), $origin);

        $response = $request->isMethod('OPTIONS') ? response()->noContent() : $next($request);

        $response->headers->remove('Access-Control-Allow-Origin');
        $response->headers->set('Vary', 'Origin', false);

        if ($allowed) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Accept');
            $response->headers->set('Access-Control-Max-Age', '86400');
        }

        return $response;
    }

    private function websiteAllows(?string $key, string $origin): bool
    {
        $website = $key ? FeedbackWebsite::activeKey($key)->first() : null;

        return $website?->allowsOrigin($origin) ?? false;
    }
}
