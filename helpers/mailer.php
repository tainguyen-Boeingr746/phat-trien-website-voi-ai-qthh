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

function isDeliverableCustomerEmail(string $email): bool {
    $clean = strtolower(trim($email));
    if ($clean === '' || !filter_var($clean, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $skipDomains = ['@fastfood.vn', '@fastfood.local', '@zalo.me', '@zalo.local', '@example.com', '@test.local'];
    foreach ($skipDomains as $dom) {
        if (str_ends_with($clean, $dom)) {
            return false;
        }
    }
    return true;
}

/**
 * Gửi nhiều email cá nhân hóa qua CÙNG 1 kết nối SMTP TLS đã xác thực (nhanh gấp 5-10 lần).
 * $recipients: [['email' => '...', 'name' => '...'], ...]
 */
function sendSmtpBatchMail(array $recipients, string $subject, callable $htmlBuilder): array {
    $valid = [];
    $seen = [];
    foreach ($recipients as $r) {
        $em = strtolower(trim((string)($r['email'] ?? '')));
        if ($em === '' || isset($seen[$em]) || !isDeliverableCustomerEmail($em)) {
            continue;
        }
        $seen[$em] = true;
        $valid[] = [
            'email' => $em,
            'name'  => trim((string)($r['name'] ?? $r['full_name'] ?? 'Quý khách')),
        ];
    }

    if (empty($valid)) {
        return [
            'success' => false,
            'sent'    => 0,
            'failed'  => 0,
            'total'   => 0,
            'error'   => 'Không có địa chỉ email hợp lệ nào để gửi.',
        ];
    }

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
            'sent'    => 0,
            'failed'  => count($valid),
            'total'   => count($valid),
            'error'   => 'Chưa cấu hình máy chủ gửi email (SMTP_HOST, SMTP_USER, SMTP_PASS trong tệp .env).',
        ];
    }

    @set_time_limit(120);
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
        return [
            'success' => false,
            'sent'    => 0,
            'failed'  => count($valid),
            'total'   => count($valid),
            'error'   => "Không thể kết nối SMTP ($host:$port): $errstr",
        ];
    }
    stream_set_timeout($fp, 15);

    $sent = 0;
    $failed = 0;
    $firstError = '';

    try {
        $greet = smtpReadResponse($fp);
        if ($greet['code'] !== 220) {
            return ['success' => false, 'sent' => 0, 'failed' => count($valid), 'total' => count($valid), 'error' => "SMTP không phản hồi 220: {$greet['text']}"];
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $r = smtpSendCommand($fp, "EHLO $ehloHost", [250]);
        if (!$r['ok']) return ['success' => false, 'sent' => 0, 'failed' => count($valid), 'total' => count($valid), 'error' => $r['error']];

        if ($secure === 'tls') {
            $r = smtpSendCommand($fp, 'STARTTLS', [220]);
            if (!$r['ok']) return ['success' => false, 'sent' => 0, 'failed' => count($valid), 'total' => count($valid), 'error' => $r['error']];
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                return ['success' => false, 'sent' => 0, 'failed' => count($valid), 'total' => count($valid), 'error' => 'Không thể thiết lập STARTTLS với máy chủ SMTP.'];
            }
            $r = smtpSendCommand($fp, "EHLO $ehloHost", [250]);
            if (!$r['ok']) return ['success' => false, 'sent' => 0, 'failed' => count($valid), 'total' => count($valid), 'error' => $r['error']];
        }

        $r = smtpSendCommand($fp, 'AUTH LOGIN', [334]);
        if (!$r['ok']) return ['success' => false, 'sent' => 0, 'failed' => count($valid), 'total' => count($valid), 'error' => $r['error']];
        $r = smtpSendCommand($fp, base64_encode($user), [334]);
        if (!$r['ok']) return ['success' => false, 'sent' => 0, 'failed' => count($valid), 'total' => count($valid), 'error' => $r['error']];
        $r = smtpSendCommand($fp, base64_encode($pass), [235]);
        if (!$r['ok']) return ['success' => false, 'sent' => 0, 'failed' => count($valid), 'total' => count($valid), 'error' => 'Sai tài khoản hoặc App Password SMTP (' . $r['error'] . ')'];

        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $encodedSubject  = '=?UTF-8?B?' . base64_encode($subject) . '?=';

        foreach ($valid as $idx => $rec) {
            if ($idx > 0) {
                smtpSendCommand($fp, 'RSET', [250]);
            }
            $toEmail = $rec['email'];
            $toName  = $rec['name'];

            $r1 = smtpSendCommand($fp, "MAIL FROM:<$fromEmail>", [250]);
            if (!$r1['ok']) {
                $failed++;
                if ($firstError === '') $firstError = $r1['error'];
                continue;
            }
            $r2 = smtpSendCommand($fp, "RCPT TO:<$toEmail>", [250, 251]);
            if (!$r2['ok']) {
                $failed++;
                if ($firstError === '') $firstError = $r2['error'];
                continue;
            }
            $r3 = smtpSendCommand($fp, 'DATA', [354]);
            if (!$r3['ok']) {
                $failed++;
                if ($firstError === '') $firstError = $r3['error'];
                continue;
            }

            $htmlBody = (string)$htmlBuilder($rec);
            $encodedToName = '=?UTF-8?B?' . base64_encode($toName ?: $toEmail) . '?=';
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
            if ($dataRes['code'] === 250) {
                $sent++;
            } else {
                $failed++;
                if ($firstError === '') $firstError = $dataRes['text'];
            }
        }

        @fwrite($fp, "QUIT\r\n");
        return [
            'success' => $sent > 0,
            'sent'    => $sent,
            'failed'  => $failed,
            'total'   => count($valid),
            'error'   => $firstError,
        ];
    } finally {
        @fclose($fp);
    }
}

function buildPromoVoucherEmailHtml(string $recipientName, array $payload): string {
    $safeName    = htmlspecialchars($recipientName ?: 'Quý khách', ENT_QUOTES, 'UTF-8');
    $badge       = htmlspecialchars((string)($payload['badge'] ?? 'ƯU ĐÃI TỪ FASTFOOD'), ENT_QUOTES, 'UTF-8');
    $headline    = htmlspecialchars((string)($payload['title'] ?? 'Ưu đãi đặc biệt dành cho bạn!'), ENT_QUOTES, 'UTF-8');
    $messageRaw  = trim((string)($payload['message'] ?? ''));
    $safeMessage = nl2br(htmlspecialchars($messageRaw, ENT_QUOTES, 'UTF-8'));

    $voucherCode = trim((string)($payload['voucher_code'] ?? ''));
    $discountTxt = trim((string)($payload['discount_text'] ?? ''));
    $condTxt     = trim((string)($payload['condition_text'] ?? ''));
    $expiryTxt   = trim((string)($payload['expiry_text'] ?? ''));

    $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : 'http://127.0.0.1:5000';
    $ctaPath = ltrim((string)($payload['cta_path'] ?? ($voucherCode !== '' ? 'vouchers.php#tab-wallet' : 'foods.php')), '/');
    $ctaUrl  = htmlspecialchars($baseUrl . '/' . $ctaPath, ENT_QUOTES, 'UTF-8');
    $ctaText = htmlspecialchars((string)($payload['cta_label'] ?? ($voucherCode !== '' ? 'Mở Ví Voucher & Đặt Món Ngay →' : 'Khám Phá Thực Đơn Ưu Đãi →')), ENT_QUOTES, 'UTF-8');

    $voucherBlock = '';
    if ($voucherCode !== '') {
        $safeCode = htmlspecialchars($voucherCode, ENT_QUOTES, 'UTF-8');
        $safeDisc = $discountTxt !== '' ? '<div style="margin-top:6px;font-size:15px;font-weight:700;color:#9a3412;">' . htmlspecialchars($discountTxt, ENT_QUOTES, 'UTF-8') . '</div>' : '';
        $metaLines = [];
        if ($condTxt !== '') $metaLines[] = htmlspecialchars($condTxt, ENT_QUOTES, 'UTF-8');
        if ($expiryTxt !== '') $metaLines[] = 'HSD: ' . htmlspecialchars($expiryTxt, ENT_QUOTES, 'UTF-8');
        $safeMeta = !empty($metaLines) ? '<div style="margin-top:6px;font-size:12.5px;color:#64748b;">' . implode(' &nbsp;•&nbsp; ', $metaLines) . '</div>' : '';

        $voucherBlock = <<<VHTML
      <div style="margin:22px 0;padding:18px 20px;background:#fff7ed;border:2px dashed #fb923c;border-radius:14px;text-align:center;">
        <div style="font-size:11.5px;font-weight:800;letter-spacing:1px;color:#c2410c;text-transform:uppercase;margin-bottom:6px;">MÃ VOUCHER ƯU ĐÃI CỦA BẠN</div>
        <div style="display:inline-block;padding:8px 18px;background:#ffffff;border:1px solid #fed7aa;border-radius:10px;font-family:Consolas,Monaco,monospace;font-size:24px;font-weight:800;letter-spacing:2px;color:#ea580c;">{$safeCode}</div>
        {$safeDisc}
        {$safeMeta}
      </div>
VHTML;
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="vi">
<body style="margin:0;padding:24px 12px;background:#f8fafc;font-family:'Segoe UI',Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:18px;border:1px solid #fed7aa;overflow:hidden;box-shadow:0 10px 28px rgba(15,23,42,0.06);">
    <div style="background:linear-gradient(135deg,#f28a24 0%,#ea580c 100%);padding:22px 26px;color:#ffffff;">
      <div style="display:inline-block;padding:4px 10px;border-radius:999px;background:rgba(255,255,255,0.22);font-size:11px;font-weight:800;letter-spacing:0.8px;text-transform:uppercase;margin-bottom:8px;">{$badge}</div>
      <h2 style="margin:0;font-size:21px;line-height:1.35;">{$headline}</h2>
    </div>
    <div style="padding:24px 26px;">
      <p style="margin:0 0 14px;font-size:15px;">Xin chào <strong>{$safeName}</strong>,</p>
      <div style="margin:0 0 18px;font-size:14.5px;line-height:1.65;color:#334155;">{$safeMessage}</div>
      {$voucherBlock}
      <div style="text-align:center;margin:24px 0 10px;">
        <a href="{$ctaUrl}" style="display:inline-block;padding:13px 26px;background:#ea580c;color:#ffffff;text-decoration:none;font-size:14.5px;font-weight:800;border-radius:999px;">{$ctaText}</a>
      </div>
      <hr style="border:0;border-top:1px solid #f1f5f9;margin:22px 0 14px;">
      <p style="margin:0;font-size:12px;color:#94a3b8;text-align:center;">
        Email thông báo ưu đãi chính thức từ hệ thống đặt đồ ăn trực tuyến <strong>FASTFOOD</strong>.
      </p>
    </div>
  </div>
</body>
</html>
HTML;
}

function sendPromoOrVoucherEmails(array $recipients, array $payload): array {
    $subject = trim((string)($payload['subject'] ?? ''));
    if ($subject === '') {
        $code = trim((string)($payload['voucher_code'] ?? ''));
        $title = trim((string)($payload['title'] ?? 'Ưu đãi mới dành cho bạn'));
        $subject = $code !== '' ? "[FASTFOOD] Tặng bạn mã Voucher {$code} - {$title}" : "[FASTFOOD] {$title}";
    }
    return sendSmtpBatchMail($recipients, $subject, function (array $rec) use ($payload) {
        return buildPromoVoucherEmailHtml($rec['name'] ?? 'Quý khách', $payload);
    });
}
