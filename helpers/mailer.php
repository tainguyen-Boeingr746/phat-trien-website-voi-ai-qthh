<?php
/**
 * FASTFOOD - Native SMTP Mailer (Zero-dependency)
 * Hỗ trợ gửi email thật qua SMTP (Gmail App Password, Brevo, Zoho, cPanel...)
 * Dùng STARTTLS (port 587) hoặc SSL (port 465).
 */

function mailerGetEnv(string $key, string $default = ''): string {
    $val = getenv($key);
    if ($val !== false && trim((string)$val) !== '') {
        return trim((string)$val);
    }
    if (isset($_ENV[$key]) && trim((string)$_ENV[$key]) !== '') {
        return trim((string)$_ENV[$key]);
    }
    if (isset($_SERVER[$key]) && trim((string)$_SERVER[$key]) !== '') {
        return trim((string)$_SERVER[$key]);
    }
    return $default;
}

function isSmtpConfigured(): bool {
    $host = mailerGetEnv('SMTP_HOST');
    $user = mailerGetEnv('SMTP_USER');
    $pass = mailerGetEnv('SMTP_PASS');
    return $host !== '' && $user !== '' && $pass !== '';
}

function smtpReadResponse($fp): array {
    $lines = '';
    $code = 0;
    while (!feof($fp)) {
        $line = fgets($fp, 1024);
        if ($line === false) {
            break;
        }
        $lines .= $line;
        if (preg_match('/^(\d{3})\s/', $line, $m)) {
            $code = (int)$m[1];
            break;
        }
    }
    return ['code' => $code, 'text' => trim($lines)];
}

function smtpSendCommand($fp, string $cmd, array $expectedCodes): array {
    fwrite($fp, $cmd . "\r\n");
    $res = smtpReadResponse($fp);
    if (!in_array($res['code'], $expectedCodes, true)) {
        return ['ok' => false, 'error' => "SMTP error ({$res['code']}): {$res['text']}"];
    }
    return ['ok' => true, 'response' => $res];
}

function sendSmtpMail(string $toEmail, string $toName, string $subject, string $htmlBody): array {
    $host      = mailerGetEnv('SMTP_HOST', 'smtp.gmail.com');
    $port      = (int)(mailerGetEnv('SMTP_PORT', '587'));
    $user      = mailerGetEnv('SMTP_USER');
    $pass      = mailerGetEnv('SMTP_PASS');
    $secure    = strtolower(mailerGetEnv('SMTP_SECURE', $port === 465 ? 'ssl' : 'tls'));
    $fromEmail = mailerGetEnv('SMTP_FROM_EMAIL', $user);
    $fromName  = mailerGetEnv('SMTP_FROM_NAME', 'FASTFOOD');

    if ($host === '' || $user === '' || $pass === '') {
        return [
            'success' => false,
            'error'   => 'Chưa cấu hình máy chủ gửi email (SMTP_HOST, SMTP_USER, SMTP_PASS trong tệp .env).'
        ];
    }

    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ]);

    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return ['success' => false, 'error' => "Không thể kết nối SMTP ($host:$port): $errstr"];
    }
    stream_set_timeout($fp, 15);

    try {
        $greet = smtpReadResponse($fp);
        if ($greet['code'] !== 220) {
            return ['success' => false, 'error' => "SMTP không phản hồi 220: {$greet['text']}"];
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $r = smtpSendCommand($fp, "EHLO $ehloHost", [250]);
        if (!$r['ok']) return ['success' => false, 'error' => $r['error']];

        if ($secure === 'tls') {
            $r = smtpSendCommand($fp, 'STARTTLS', [220]);
            if (!$r['ok']) return ['success' => false, 'error' => $r['error']];
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                return ['success' => false, 'error' => 'Không thể thiết lập kết nối mã hóa STARTTLS với máy chủ SMTP.'];
            }
            $r = smtpSendCommand($fp, "EHLO $ehloHost", [250]);
            if (!$r['ok']) return ['success' => false, 'error' => $r['error']];
        }

        $r = smtpSendCommand($fp, 'AUTH LOGIN', [334]);
        if (!$r['ok']) return ['success' => false, 'error' => $r['error']];
        $r = smtpSendCommand($fp, base64_encode($user), [334]);
        if (!$r['ok']) return ['success' => false, 'error' => $r['error']];
        $r = smtpSendCommand($fp, base64_encode($pass), [235]);
        if (!$r['ok']) return ['success' => false, 'error' => 'Sai tài khoản hoặc App Password SMTP (' . $r['error'] . ')'];

        $r = smtpSendCommand($fp, "MAIL FROM:<$fromEmail>", [250]);
        if (!$r['ok']) return ['success' => false, 'error' => $r['error']];
        $r = smtpSendCommand($fp, "RCPT TO:<$toEmail>", [250, 251]);
        if (!$r['ok']) return ['success' => false, 'error' => $r['error']];
        $r = smtpSendCommand($fp, 'DATA', [354]);
        if (!$r['ok']) return ['success' => false, 'error' => $r['error']];

        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $encodedToName   = '=?UTF-8?B?' . base64_encode($toName ?: $toEmail) . '?=';
        $encodedSubject  = '=?UTF-8?B?' . base64_encode($subject) . '?=';

        $headers = [
            "Date: " . date('r'),
            "From: $encodedFromName <$fromEmail>",
            "To: $encodedToName <$toEmail>",
            "Subject: $encodedSubject",
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: base64",
        ];

        $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.";
        fwrite($fp, $message . "\r\n");
        $dataRes = smtpReadResponse($fp);
        if ($dataRes['code'] !== 250) {
            return ['success' => false, 'error' => "Gửi email thất bại: {$dataRes['text']}"];
        }

        @fwrite($fp, "QUIT\r\n");
        return ['success' => true];
    } finally {
        @fclose($fp);
    }
}

function sendPasswordResetOtpEmail(string $toEmail, string $fullName, string $otpCode): array {
    $safeName = htmlspecialchars($fullName ?: 'Quý khách', ENT_QUOTES, 'UTF-8');
    $safeOtp  = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');
    $subject  = "[FASTFOOD] Mã xác thực OTP đặt lại mật khẩu: $otpCode";

    $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="vi">
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;border:1px solid #e2e8f0;overflow:hidden;">
    <div style="background:linear-gradient(135deg,#f97316,#ea580c);padding:20px 24px;color:#ffffff;">
      <h2 style="margin:0;font-size:20px;">FASTFOOD - Đặt lại mật khẩu</h2>
    </div>
    <div style="padding:24px;">
      <p style="margin:0 0 12px;font-size:15px;">Xin chào <strong>{$safeName}</strong>,</p>
      <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#475569;">
        Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản FASTFOOD của bạn. Vui lòng nhập mã OTP 6 chữ số dưới đây để xác thực:
      </p>
      <div style="text-align:center;margin:22px 0;padding:18px;background:#fff7ed;border:1px dashed #fb923c;border-radius:12px;">
        <span style="font-size:32px;font-weight:800;letter-spacing:8px;color:#ea580c;">{$safeOtp}</span>
      </div>
      <p style="margin:0 0 8px;font-size:13px;color:#64748b;">
        • Mã OTP có hiệu lực trong vòng <strong>15 phút</strong> và chỉ sử dụng 1 lần.
      </p>
      <p style="margin:0;font-size:13px;color:#64748b;">
        • Nếu bạn không yêu cầu đổi mật khẩu, vui lòng bỏ qua email này.
      </p>
    </div>
  </div>
</body>
</html>
HTML;

    return sendSmtpMail($toEmail, $fullName, $subject, $htmlBody);
}
