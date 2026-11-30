<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            width: 1200px; height: 675px; display: flex; align-items: center; justify-content: center;
            background: #f8fafc;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a;
            padding: 64px;
        }
        .card {
            width: 100%; background: #ffffff; border: 2px solid #e2e8f0; border-radius: 24px;
            padding: 56px; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.08);
        }
        .title { font-size: 42px; line-height: 1.25; font-weight: 700; }
        .meta { margin-top: 28px; font-size: 22px; color: #64748b; }
    </style>
</head>
<body>
    <div class="card">
        <div class="title">{{ $headline }}</div>
        <div class="meta">@{{ $handle }} · {{ $platform }}</div>
    </div>
</body>
</html>
