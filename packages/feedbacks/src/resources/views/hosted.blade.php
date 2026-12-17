<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $settings['title'] }} · {{ $website->name }}</title>
    <style>
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #2f2b3d; }
        body.page { min-height: 100vh; display: flex; align-items: center; justify-content: center; background: linear-gradient(160deg, {{ $settings['color'] }}22, #f8f7fa 55%); padding: 24px; box-sizing: border-box; }
        body.embed { background: transparent; }
        main { width: 100%; max-width: 440px; }
        .site { text-align: center; margin: 0 0 16px; font-size: 14px; color: #6d6b77; }
        .site strong { color: #2f2b3d; }
        .powered { text-align: center; margin-top: 14px; font-size: 11px; color: #a5a3ae; }
    </style>
</head>
<body class="{{ $embedded ? 'embed' : 'page' }}">
<main>
    @unless($embedded)
        <p class="site">Feedback for <strong>{{ $website->name }}</strong></p>
    @endunless
    <div data-trackify-feedback="{{ $website->public_key }}"></div>
    @unless($embedded)
        <p class="powered">Powered by Trackify</p>
    @endunless
</main>
<script src="{{ $apiBase }}/js/trackify-feedback.js" data-api="{{ $apiBase }}" data-mode="inline" async></script>
</body>
</html>
