<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            width: 1200px; height: 675px; display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #111827 0%, #090d16 100%);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #f9fafb;
            padding: 72px;
        }
        .card { width: 100%; text-align: left; }
        .badge { display: inline-block; font-size: 18px; text-transform: uppercase; letter-spacing: 0.12em; color: #34d399; margin-bottom: 24px; }
        .stat { font-size: 54px; line-height: 1.2; font-weight: 700; }
        .meta { margin-top: 32px; font-size: 22px; color: #9ca3af; }
    </style>
</head>
<body>
    <div class="card">
        <div class="badge">Key Takeaway</div>
        <div class="stat">{{ $headline }}</div>
        <div class="meta">@{{ $handle }} · {{ $platform }}</div>
    </div>
</body>
</html>
