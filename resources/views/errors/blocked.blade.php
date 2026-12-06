<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Access blocked - {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f8fafc; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; color: #0f172a; }
        main { max-width: 440px; margin: 24px; padding: 32px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; text-align: center; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08); }
        .badge { width: 56px; height: 56px; margin: 0 auto 16px; border-radius: 50%; background: #fee2e2; color: #dc2626; display: flex; align-items: center; justify-content: center; }
        h1 { margin: 0 0 8px; font-size: 1.25rem; }
        p { margin: 0; color: #475569; line-height: 1.5; }
        @media (prefers-color-scheme: dark) { body { background: #0b1120; color: #e2e8f0; } main { background: #111827; border-color: #1f2937; } p { color: #94a3b8; } .badge { background: rgba(220, 38, 38, .2); color: #f87171; } }
    </style>
</head>
<body>
    <main role="alert">
        <div class="badge" aria-hidden="true">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/></svg>
        </div>
        <h1>Access blocked</h1>
        <p>{{ $message }}</p>
    </main>
</body>
</html>
