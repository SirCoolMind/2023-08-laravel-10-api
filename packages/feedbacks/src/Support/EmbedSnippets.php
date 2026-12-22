<?php

namespace HafizRuslan\Feedbacks\Support;

use HafizRuslan\Feedbacks\Models\FeedbackWebsite;

class EmbedSnippets
{
    public static function for(FeedbackWebsite $website): array
    {
        $key = $website->public_key;
        $s = $website->widgetSettings();
        $script = route('feedbacks.v1.widget');
        $endpoint = route('feedbacks.v1.public.store', $key);
        $hosted = route('feedbacks.hosted', $key);
        $site = $website->url ?: 'https://your-website.com/thank-you';
        $emailRequired = $s['require_email'] ? ' required' : '';

        $settingsAttributes = self::attributes([
            'data-title'         => $s['title'],
            'data-greeting'      => $s['greeting'],
            'data-button-label'  => $s['button_label'],
            'data-color'         => $s['color'],
            'data-position'      => $s['position'],
            'data-require-email' => $s['require_email'] ? 'true' : 'false',
            'data-success'       => $s['success_message'],
        ]);

        $scriptTag = fn (string $mode) => "<script src=\"{$script}\"\n  data-key=\"{$key}\"\n  data-mode=\"{$mode}\"\n{$settingsAttributes}\n  async></script>";

        return [
            [
                'key'         => 'bubble',
                'title'       => 'Floating chat bubble',
                'recommended' => true,
                'description' => 'A feedback button in the corner of every page. It opens a small chat-style panel. Your settings are already in the snippet.',
                'steps'       => ['Copy the snippet.', 'Paste it just before </body> on every page, or in your layout or footer template.', 'Reload your site. The button appears in the bottom corner.'],
                'snippets'    => [['label' => 'HTML', 'language' => 'html', 'code' => $scriptTag('bubble')]],
            ],
            [
                'key'         => 'inline',
                'title'       => 'Inline form on a page',
                'description' => 'Shows the form inside your page, for a Contact or Feedback page.',
                'steps'       => ['Put the <div> where the form should appear.', 'Add the script once, anywhere after it.'],
                'snippets'    => [['label' => 'HTML', 'language' => 'html', 'code' => "<div data-trackify-feedback></div>\n\n".$scriptTag('inline')]],
            ],
            [
                'key'         => 'modal',
                'title'       => 'Your own button, popup window',
                'description' => 'Keep your design. Your button opens the form as a popup in the middle of the page, and there is no floating button.',
                'steps'       => ['Add data-trackify-feedback-open to any button or link.', 'Add the script once per page. For a dark popup, add data-theme="dark" to it.', 'From your own JavaScript, call TrackifyFeedback.open().'],
                'snippets'    => [['label' => 'HTML', 'language' => 'html', 'code' => "<button type=\"button\" data-trackify-feedback-open>Feedback</button>\n\n".$scriptTag('modal')]],
            ],
            [
                'key'         => 'trigger',
                'title'       => 'Your own button or link',
                'description' => 'Keep your design. Any element with data-trackify-feedback-open opens the feedback panel, and there is no floating button.',
                'steps'       => ['Add data-trackify-feedback-open to any button or link.', 'Add the script once per page.', 'From your own JavaScript, call TrackifyFeedback.open().'],
                'snippets'    => [
                    ['label' => 'HTML', 'language' => 'html', 'code' => "<a href=\"#\" data-trackify-feedback-open>Give feedback</a>\n\n".$scriptTag('trigger')],
                    ['label' => 'JavaScript', 'language' => 'js', 'code' => "document.querySelector('#help-menu-feedback')\n  .addEventListener('click', () => window.TrackifyFeedback.open())"],
                ],
            ],
            [
                'key'         => 'hosted',
                'title'       => 'Hosted feedback page',
                'description' => 'A ready-made page Trackify serves for you. Link to it from emails, footers or app stores, or print it as a QR code.',
                'steps'       => ['Share the link, or put it behind any button.'],
                'snippets'    => [
                    ['label' => 'Link', 'language' => 'text', 'code' => $hosted],
                    ['label' => 'HTML', 'language' => 'html', 'code' => "<a href=\"{$hosted}\" target=\"_blank\" rel=\"noopener\">Send feedback</a>"],
                ],
            ],
            [
                'key'         => 'iframe',
                'title'       => 'Iframe embed',
                'description' => 'For site builders that allow iframes but not scripts, such as Notion, Google Sites or some CMS blocks.',
                'steps'       => ['Paste the iframe where the form should appear.'],
                'snippets'    => [['label' => 'HTML', 'language' => 'html', 'code' => "<iframe src=\"{$hosted}?embed=1\"\n  title=\"Feedback\" loading=\"lazy\"\n  style=\"width:100%;max-width:440px;height:480px;border:0\"></iframe>"]],
            ],
            [
                'key'         => 'html-form',
                'title'       => 'Plain HTML form (no JavaScript)',
                'description' => 'Style it any way you like. After sending, the visitor comes back to your page with ?feedback=sent (or ?feedback=error).',
                'steps'       => ['Paste the form and style it.', 'Change _redirect to the page the visitor should return to. It must be on your website.', 'Leave the hidden _hp field empty. It traps spam bots.'],
                'snippets'    => [['label' => 'HTML', 'language' => 'html', 'code' => <<<HTML
<form action="{$endpoint}" method="POST">
  <input name="name" placeholder="Name">
  <input name="email" type="email" placeholder="Email"{$emailRequired}>
  <textarea name="message" placeholder="Your feedback" required></textarea>
  <input type="hidden" name="_redirect" value="{$site}">
  <input name="_hp" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px">
  <button type="submit">Send</button>
</form>
HTML]],
            ],
            [
                'key'         => 'api',
                'title'       => 'REST API',
                'description' => 'Build your own form in React, Vue, a mobile app or a backend. Send JSON. The optional context object adds visitor details to user_identifier.',
                'steps'       => ['POST JSON to the endpoint with a message, plus an optional name, email and context.', 'A 201 response means it was saved. A 422 response returns field errors under errors.'],
                'snippets'    => [
                    ['label' => 'JavaScript', 'language' => 'js', 'code' => <<<JS
await fetch('{$endpoint}', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
  body: JSON.stringify({
    name: 'Aisyah',
    email: 'aisyah@example.com',
    message: 'Love the new dashboard!',
    context: {
      page_url: location.href,
      timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
      screen: `\${screen.width}x\${screen.height}`,
    },
  }),
})
JS],
                    ['label' => 'cURL', 'language' => 'bash', 'code' => "curl -X POST '{$endpoint}' \\\n  -H 'Content-Type: application/json' -H 'Accept: application/json' \\\n  -d '{\"name\":\"Aisyah\",\"email\":\"aisyah@example.com\",\"message\":\"Love the new dashboard!\"}'"],
                    ['label' => 'PHP (Laravel)', 'language' => 'php', 'code' => "Http::acceptJson()->post('{$endpoint}', [\n    'name'    => \$request->name,\n    'email'   => \$request->email,\n    'message' => \$request->message,\n    'context' => ['page_url' => url()->previous()],\n]);"],
                ],
            ],
            [
                'key'         => 'gtm',
                'title'       => 'Google Tag Manager',
                'description' => 'Add the widget without touching your site code, if the site already uses Google Tag Manager.',
                'steps'       => ['In GTM, create a tag of type Custom HTML.', 'Paste the snippet and set the trigger to All Pages.', 'Submit and publish the container.'],
                'snippets'    => [['label' => 'Custom HTML tag', 'language' => 'html', 'code' => $scriptTag('bubble')]],
            ],
        ];
    }

    private static function attributes(array $attributes): string
    {
        return collect($attributes)
            ->map(fn ($value, $name) => '  '.$name.'="'.e($value).'"')
            ->implode("\n");
    }
}
