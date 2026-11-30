<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            width: 1200px; height: 675px; display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #f8fafc;
            padding: 72px;
        }
        .card { width: 100%; border-left: 8px solid #38bdf8; padding-left: 44px; }
        .quote { font-size: 44px; line-height: 1.3; font-weight: 600; letter-spacing: -0.02em; }
        .meta { margin-top: 36px; font-size: 24px; color: #94a3b8; font-weight: 500; }
    </style>
</head>
<body>
    <div class="card">
        <div class="quote">“{{ $headline }}”</div>
        <div class="meta">@{{ $handle }} · {{ $platform }}</div>
    </div>
</body>
</html>
