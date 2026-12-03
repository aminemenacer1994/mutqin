<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'Mutqin' }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px 16px;
            background: #141816;
            color: #17211c;
            font-family: "Iowan Old Style", Palatino, "Palatino Linotype", Georgia, serif;
        }
        a { color: inherit; }
        .beta-card {
            width: min(440px, 100%);
            background: #f7f6f2;
            border-radius: 28px;
            padding: 36px 28px 28px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.28);
        }
        .beta-brand { margin: 0; text-align: center; color: #1f6b45; font-size: 28px; font-weight: 700; letter-spacing: -0.03em; }
        .beta-kicker, .beta-badge { text-align: center; color: #5d675f; }
        .beta-badge {
            display: inline-block;
            margin: 10px auto 0;
            padding: 4px 10px;
            border-radius: 999px;
            background: #eceae4;
            font-size: 13px;
        }
        .beta-icon {
            width: 72px; height: 72px; margin: 22px auto 8px;
            display: grid; place-items: center;
            border-radius: 999px; background: #e5f3ea; color: #1f6b45; font-size: 28px;
        }
        h1 { margin: 12px 0 8px; font-size: 32px; letter-spacing: -0.03em; text-align: center; }
        .lede { margin: 0 0 18px; text-align: center; color: #5c675f; line-height: 1.45; }
        .points { margin: 0 0 18px; padding: 16px 16px 8px; list-style: none; background: #fff; border: 1px solid #e4e1d8; border-radius: 16px; }
        .points li { margin: 0 0 12px; padding-left: 22px; position: relative; }
        .points li:before { content: "✓"; position: absolute; left: 0; color: #1f6b45; }
        .btn {
            display: block; width: 100%; border: 0; border-radius: 12px;
            background: #1f6b45; color: #fff; font: inherit; font-size: 16px;
            padding: 14px 16px; text-align: center; text-decoration: none; cursor: pointer;
        }
        .quiet { display: block; margin-top: 14px; text-align: center; color: #667067; font-size: 14px; }
        label { display: block; margin: 14px 0 6px; font-weight: 650; font-size: 14px; }
        input[type="text"], input[type="email"], input[type="password"], textarea {
            width: 100%; border: 1px solid #d9d5cc; border-radius: 12px; padding: 12px 14px;
            font: inherit; background: #fff;
        }
        input[readonly] { background: #f0eeea; color: #667067; }
        .check { display: flex; gap: 10px; align-items: flex-start; margin: 16px 0; font-size: 14px; }
        .check input { margin-top: 3px; }
        .error { margin: 0 0 12px; color: #8d2b2b; font-size: 14px; }
        .step { display: flex; justify-content: space-between; color: #667067; font-size: 13px; }
        .bar { height: 4px; margin: 8px 0 18px; background: #e4e1d8; border-radius: 999px; overflow: hidden; }
        .bar span { display: block; height: 100%; background: #1f6b45; }
        .feature { display: flex; gap: 12px; align-items: flex-start; margin: 0 0 14px; text-align: left; }
        .feature strong, .feature p { display: block; margin: 0; }
        .feature p { color: #667067; font-size: 14px; }
        .choice { display: block; margin: 0 0 10px; padding: 14px; border: 1px solid #e4e1d8; border-radius: 16px; background: #fff; }
        .choice.is-on { border-color: #1f6b45; background: #f3faf6; }
        .choice small { display: block; color: #1f6b45; }
        .notice { margin: 8px 0 16px; padding: 12px 14px; border-radius: 12px; background: #fbf3df; color: #6d5a28; font-size: 14px; }
        h1.left, .lede.left, .step { text-align: left; }
        h1.left { font-size: 28px; }
    </style>
</head>
<body>
    @yield('content')
</body>
</html>