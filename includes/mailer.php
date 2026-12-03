<?php
require_once __DIR__ . '/config.php';

function send_app_mail(string $to, string $subject, string $html): bool
{
    if (MAIL_HOST !== '') {
        $transport = MAIL_ENCRYPTION === 'ssl' ? 'ssl://' : '';
        $socket = @fsockopen($transport . MAIL_HOST, MAIL_PORT, $errorNumber, $errorMessage, 8);
        if ($socket) {
            stream_set_timeout($socket, 8);
            $read = static function () use ($socket): string {
                $reply = '';
                while (($line = fgets($socket, 515)) !== false) {
                    $reply .= $line;
                    if (isset($line[3]) && $line[3] === ' ') break;
                }
                return $reply;
            };
            $write = static function (string $command) use ($socket, $read): string {
                fwrite($socket, $command . "\r\n");
                return $read();
            };
            $ok = static fn(string $response, array $codes): bool => in_array(substr($response, 0, 3), $codes, true);
            $helloName = parse_url(APP_URL, PHP_URL_HOST) ?: 'studybuddy.local';
            if (!$ok($read(), ['220'])) { fclose($socket); return false; }
            $hello = $write('EHLO ' . $helloName);
            if (!$ok($hello, ['250'])) { fclose($socket); return false; }
            if (MAIL_ENCRYPTION === 'tls') {
                if (!$ok($write('STARTTLS'), ['220']) || !stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { fclose($socket); return false; }
                if (!$ok($write('EHLO ' . $helloName), ['250'])) { fclose($socket); return false; }
            }
            if (MAIL_USER !== '') {
                if (!$ok($write('AUTH LOGIN'), ['334']) || !$ok($write(base64_encode(MAIL_USER)), ['334']) || !$ok($write(base64_encode(MAIL_PASS)), ['235'])) { fclose($socket); return false; }
            }
            if (!$ok($write('MAIL FROM:<' . MAIL_FROM . '>'), ['250']) || !$ok($write('RCPT TO:<' . $to . '>'), ['250', '251']) || !$ok($write('DATA'), ['354'])) { fclose($socket); return false; }
            $headers = [
                'From: StudyBuddy <' . MAIL_FROM . '>',
                'To: <' . $to . '>',
                'Subject: ' . $subject,
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
            ];
            $payload = implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n.", "\n..", $html) . "\r\n.";
            $response = $write($payload);
            $write('QUIT');
            fclose($socket);
            return $ok($response, ['250']);
        }
    }

    $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'mail';
    if (!is_dir($directory)) mkdir($directory, 0775, true);
    $safeName = preg_replace('/[^a-z0-9_-]+/i', '_', $to) ?: 'message';
    return file_put_contents($directory . DIRECTORY_SEPARATOR . date('Ymd_His') . '_' . $safeName . '.html', $html) !== false;
}
