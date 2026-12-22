<?php

namespace HafizRuslan\Feedbacks\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;

class HostedFormController extends Controller
{
    public function __invoke(string $key)
    {
        $website = FeedbackWebsite::activeKey($key)->firstOrFail();

        return view('feedbacks::hosted', [
            'website'  => $website,
            'settings' => $website->widgetSettings(),
            'embedded' => request()->boolean('embed'),
            'apiBase'  => url('/'),
        ]);
    }
}
