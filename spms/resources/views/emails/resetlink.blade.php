<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Forgotten Password</title>
</head>
<body>
    <p>Hello {{ $fullName }},</p>

    <p>
        You have requested a password reset for your <strong>SPMS</strong> account.
    </p>

    <p>
        Please click the button below to choose a new password. The link works for {{ config('auth.passwords.users.expire') }} minutes:
    </p>

    <p>
        <a href="{{ $resetUrl }}"
           style="display:inline-block;padding:10px 20px;
           background:#ec7f1a;color:#080c16;text-decoration:none;
           border-radius:5px;">
            Set Password
        </a>
    </p>

    <p>
        If you did not expect this email, please ignore it. Your password stays the same.
    </p>

    <p>Regards,<br>SPMS Team</p>
</body>
</html>
