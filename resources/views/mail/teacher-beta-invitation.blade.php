<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Mutqin private beta</title>
</head>
<body style="font-family: sans-serif; color: #1f1a17; line-height: 1.5;">
    <p>Assalamu Alaikum{{ $recipientName !== '' ? ' '.$recipientName : '' }},</p>
    <p>You are invited to the Mutqin private beta for Qur'an teachers.</p>
    <p>Create your teacher account here:</p>
    <p><a href="{{ $inviteUrl }}">{{ $inviteUrl }}</a></p>
    <p>If you were not expecting this, you can ignore the email.</p>
</body>
</html>
