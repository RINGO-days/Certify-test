{{--
    管理者お知らせのメール本文(HTML 版)。
    構成: 宛名 → タイトル → 本文全文 → 通知詳細ページへのリンク → 署名。
    本文はプレーンテキストとして自動エスケープし、改行を保持する(white-space: pre-wrap)。
--}}
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin: 0; padding: 24px; font-family: sans-serif; font-size: 14px; line-height: 1.7; color: #1f2937;">
    <div style="max-width: 570px; margin: 0 auto;">
        <p>{{ $recipientName }} さん</p>
        <h1 style="font-size: 18px; color: #111827;">{{ $title }}</h1>
        <div style="white-space: pre-wrap; word-break: break-word;">{{ $body }}</div>
        <p style="margin-top: 24px;"><a href="{{ $url }}">画面を開く</a></p>
        <p style="margin-top: 24px; font-size: 12px; color: #6b7280;">このメールは Certify LMS からのお知らせです。<br>Certify LMS 運営チーム</p>
    </div>
</body>
</html>
