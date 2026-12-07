<?php
if (http_response_code() < 500) {
    http_response_code(500);
}
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>500 Server Error</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #F4F6F9;
            color: #0F172A;
        }
        .err-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            max-width: 460px;
            width: 100%;
            padding: 36px 28px;
            text-align: center;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.06);
        }
        .err-code {
            font-size: 56px;
            font-weight: 800;
            line-height: 1;
            color: #F95B2B;
            margin-bottom: 10px;
        }
        h1 { font-size: 20px; margin: 0 0 10px; }
        p { font-size: 14px; color: #64748B; line-height: 1.6; margin: 0 0 22px; }
        .btn {
            display: inline-block;
            padding: 10px 20px;
            border-radius: 8px;
            background: #F95B2B;
            color: #FFFFFF;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
        }
        .btn:hover { background: #E34819; }
    </style>
</head>
<body>
    <div class="err-card">
        <div class="err-code">500</div>
        <h1>Something Went Wrong</h1>
        <p>We are experiencing a temporary server or database issue. Please refresh in a moment or return to the homepage.</p>
        <a href="/" class="btn">Back to Homepage</a>
    </div>
</body>
</html>
