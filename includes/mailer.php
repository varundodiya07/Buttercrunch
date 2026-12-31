<?php
/**
 * ButterCrunch Real Mail Delivery Helper
 * Dispatches emails ONLY when an actual mail transport (SMTP or enabled sendmail) is configured.
 * Never simulates sent emails.
 */

if (!function_exists('bc_mail_config')) {
    function bc_mail_config(): array {
        $smtpHost = trim((string)(getenv('SMTP_HOST') ?: getenv('BC_SMTP_HOST') ?: ''));
        $smtpPort = (int)(getenv('SMTP_PORT') ?: getenv('BC_SMTP_PORT') ?: 587);
        $smtpUser = trim((string)(getenv('SMTP_USER') ?: getenv('BC_SMTP_USER') ?: ''));
        $smtpPass = (string)(getenv('SMTP_PASS') ?: getenv('BC_SMTP_PASS') ?: '');
        $smtpEnc  = strtolower(trim((string)(getenv('SMTP_ENCRYPTION') ?: ($smtpPort === 465 ? 'ssl' : 'tls'))));
        $fromAddr = trim((string)(getenv('MAIL_FROM') ?: getenv('BC_MAIL_FROM') ?: $smtpUser));
        $fromName = trim((string)(getenv('MAIL_FROM_NAME') ?: 'ButterCrunch Bakery'));
        $sendmailFlag = getenv('BC_RESET_EMAIL') === '1' && trim((string)ini_get('sendmail_path')) !== '';

        $smtpReady = $smtpHost !== '' && $smtpPort > 0 && filter_var($fromAddr, FILTER_VALIDATE_EMAIL);
        $sendmailReady = !$smtpReady && $sendmailFlag && filter_var($fromAddr ?: ('no-reply@' . ($_SERVER['SERVER_NAME'] ?? 'buttercrunch.com')), FILTER_VALIDATE_EMAIL);

        return [
            'configured' => $smtpReady || $sendmailReady,
            'driver' => $smtpReady ? 'smtp' : ($sendmailReady ? 'sendmail' : 'none'),
            'host' => $smtpHost,
            'port' => $smtpPort,
            'user' => $smtpUser,
            'pass' => $smtpPass,
            'encryption' => $smtpEnc,
            'from_email' => $fromAddr ?: 'no-reply@buttercrunch.com',
            'from_name' => $fromName,
        ];
    }
}

if (!function_exists('bc_smtp_read')) {
    function bc_smtp_read($sock): array {
        $lines = '';
        $code = 0;
        while (($line = fgets($sock, 515)) !== false) {
            $lines .= $line;
            if (preg_match('/^(\d{3})([\s-])/', $line, $m)) {
                $code = (int)$m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return [$code, trim($lines)];
    }
}

if (!function_exists('bc_smtp_cmd')) {
    function bc_smtp_cmd($sock, string $cmd, array $expectedCodes): array {
        fwrite($sock, $cmd . "\r\n");
        [$code, $resp] = bc_smtp_read($sock);
        return [in_array($code, $expectedCodes, true), $code, $resp];
    }
}

if (!function_exists('bc_send_mail')) {
    function bc_send_mail(string $toEmail, string $subject, string $textBody, string $htmlBody = ''): array {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'error' => 'Invalid recipient email address.'];
        }
        $cfg = bc_mail_config();
        if (!$cfg['configured']) {
            return ['sent' => false, 'error' => 'Email delivery is not configured on this server.'];
        }

        $safeSubject = str_replace(["\r", "\n"], '', $subject);
        $safeFromName = str_replace(["\r", "\n", '"'], '', $cfg['from_name']);
        $boundary = 'bc_' . bin2hex(random_bytes(12));

        $headers = [
            'From: "' . $safeFromName . '" <' . $cfg['from_email'] . '>',
            'To: <' . $toEmail . '>',
            'Subject: ' . $safeSubject,
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'MIME-Version: 1.0',
        ];
        if ($htmlBody !== '') {
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $mimeBody = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$textBody}\r\n\r\n"
                . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$htmlBody}\r\n\r\n--{$boundary}--";
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $mimeBody = $textBody;
        }

        if ($cfg['driver'] === 'sendmail') {
            $rawHeaders = implode("\r\n", array_slice($headers, 0, 1)) . "\r\nMIME-Version: 1.0\r\n" . $headers[count($headers) - 1];
            $ok = @mail($toEmail, $safeSubject, $mimeBody, $rawHeaders);
            return $ok
                ? ['sent' => true, 'error' => '']
                : ['sent' => false, 'error' => 'Server mail transport failed to accept the message.'];
        }

        $target = ($cfg['encryption'] === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $cfg['port'];
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
        $sock = @stream_socket_client($target, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            error_log('SMTP connect failed: ' . $errstr . ' (' . $errno . ')');
            return ['sent' => false, 'error' => 'Could not connect to configured SMTP server.'];
        }

        try {
            stream_set_timeout($sock, 12);
            [$code] = bc_smtp_read($sock);
            if ($code !== 220) {
                throw new RuntimeException('Unexpected SMTP greeting.');
            }
            $heloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'buttercrunch.local')) ?: 'buttercrunch.local';
            [$ok] = bc_smtp_cmd($sock, 'EHLO ' . $heloHost, [250]);
            if (!$ok) throw new RuntimeException('SMTP EHLO failed.');

            if ($cfg['encryption'] === 'tls') {
                [$ok] = bc_smtp_cmd($sock, 'STARTTLS', [220]);
                if (!$ok || !@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('SMTP STARTTLS negotiation failed.');
                }
                [$ok] = bc_smtp_cmd($sock, 'EHLO ' . $heloHost, [250]);
                if (!$ok) throw new RuntimeException('SMTP EHLO after TLS failed.');
            }

            if ($cfg['user'] !== '') {
                [$ok] = bc_smtp_cmd($sock, 'AUTH LOGIN', [334]);
                if (!$ok) throw new RuntimeException('SMTP AUTH not supported.');
                [$ok] = bc_smtp_cmd($sock, base64_encode($cfg['user']), [334]);
                if (!$ok) throw new RuntimeException('SMTP username rejected.');
                [$ok] = bc_smtp_cmd($sock, base64_encode($cfg['pass']), [235]);
                if (!$ok) throw new RuntimeException('SMTP authentication failed.');
            }

            [$ok] = bc_smtp_cmd($sock, 'MAIL FROM:<' . $cfg['from_email'] . '>', [250]);
            if (!$ok) throw new RuntimeException('SMTP MAIL FROM rejected.');
            [$ok] = bc_smtp_cmd($sock, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
            if (!$ok) throw new RuntimeException('SMTP RCPT TO rejected.');
            [$ok] = bc_smtp_cmd($sock, 'DATA', [354]);
            if (!$ok) throw new RuntimeException('SMTP DATA rejected.');

            $normalized = str_replace(["\r\n", "\r"], "\n", implode("\r\n", $headers) . "\r\n\r\n" . $mimeBody);
            $dotStuffed = preg_replace('/^\./m', '..', $normalized);
            $wireData = str_replace("\n", "\r\n", $dotStuffed) . "\r\n.";
            fwrite($sock, $wireData . "\r\n");
            [$dCode] = bc_smtp_read($sock);
            if ($dCode !== 250) {
                throw new RuntimeException('SMTP refused message body.');
            }
            @bc_smtp_cmd($sock, 'QUIT', [221]);
            fclose($sock);
            return ['sent' => true, 'error' => ''];
        } catch (Throwable $e) {
            if (is_resource($sock)) @fclose($sock);
            error_log('SMTP dispatch error: ' . $e->getMessage());
            return ['sent' => false, 'error' => $e->getMessage()];
        }
    }
}
