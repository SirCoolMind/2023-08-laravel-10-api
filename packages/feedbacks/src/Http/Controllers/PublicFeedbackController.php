<?php

namespace HafizRuslan\Feedbacks\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;
use HafizRuslan\Feedbacks\Support\VisitorIdentifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PublicFeedbackController extends Controller
{
    public function widget()
    {
        return response()->file(public_path('js/trackify-feedback.js'), [
            'Content-Type'                 => 'application/javascript; charset=utf-8',
            'Cache-Control'                => 'public, max-age=300',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'X-Content-Type-Options'       => 'nosniff',
        ]);
    }

    public function config(string $key)
    {
        $website = FeedbackWebsite::activeKey($key)->first();

        if (!$website) {
            return $this->notFound(__('This feedback form is not available.'));
        }

        return response()->json(['data' => ['name' => $website->name, ...$website->widgetSettings()]]);
    }

    public function store(Request $request, string $key)
    {
        $website = FeedbackWebsite::activeKey($key)->first();

        if (!$website) {
            return $this->notFound(__('This feedback form is not available.'));
        }

        $origin = $request->header('Origin') ?: $this->originOf($request->header('Referer'));

        if ($origin && !$website->allowsOrigin($origin)) {
            return response()->json(['message' => __('This website is not allowed to send feedback here.')], 403);
        }

        if (filled($request->input('_hp'))) {
            return $this->accepted($request, $website);
        }

        $validator = Validator::make($request->all(), [
            'name'    => ['nullable', 'string', 'max:120'],
            'email'   => [$website->widgetSettings()['require_email'] ? 'required' : 'nullable', 'email', 'max:190'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return $request->expectsJson()
                ? $this->validationFailed($validator, __('Please check the form and try again.'))
                : $this->backToSite($request, $website, 'error');
        }

        $website->feedbacks()->create([
            ...$validator->validated(),
            'user_identifier' => VisitorIdentifier::fromRequest($request),
        ]);

        return $this->accepted($request, $website);
    }

    private function accepted(Request $request, FeedbackWebsite $website)
    {
        if (!$request->expectsJson()) {
            return $this->backToSite($request, $website, 'sent');
        }

        return response()->json(['message' => $website->widgetSettings()['success_message']], 201);
    }

    private function backToSite(Request $request, FeedbackWebsite $website, string $status)
    {
        $target = $request->input('_redirect') ?: $request->header('Referer');

        if (!$this->isSafeRedirect($request, $website, $target)) {
            return response()->json(
                ['message' => $status === 'sent' ? __('Feedback sent.') : __('Please check the form and try again.')],
                $status === 'sent' ? 201 : 422,
            );
        }

        $separator = str_contains($target, '?') ? '&' : '?';

        return redirect()->away(preg_replace('/#.*$/', '', $target).$separator.'feedback='.$status, 303);
    }

    private function isSafeRedirect(Request $request, FeedbackWebsite $website, ?string $target): bool
    {
        if (!$target || !filter_var($target, FILTER_VALIDATE_URL) || !in_array(parse_url($target, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return false;
        }

        $targetOrigin = $this->originOf($target);

        if (filled($website->allowed_origins)) {
            return $website->allowsOrigin($targetOrigin);
        }

        $trusted = array_filter([
            $request->header('Origin'),
            $this->originOf($request->header('Referer')),
            $this->originOf($website->url),
        ]);

        return in_array($targetOrigin, $trusted, true);
    }

    private function originOf(?string $url): ?string
    {
        if (!$url || !($parts = parse_url($url)) || empty($parts['host'])) {
            return null;
        }

        return ($parts['scheme'] ?? 'https').'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
