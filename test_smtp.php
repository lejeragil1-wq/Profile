<?php
$smtpHost = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
$smtpPort = (int)(getenv('SMTP_PORT') ?: 587);
$user = getenv('GMAIL_USERNAME');
$pass = getenv('GMAIL_APP_PASSWORD');

if (!$user || !$pass) {
    echo "missing-vars\n";
    exit(2);
}

$transport = $smtpPort === 465 ? 'ssl://' : 'tcp://';
$socket = @stream_socket_client($transport . $smtpHost . ':' . $smtpPort, $errno, $errstr, 20);
if ($socket === false) {
    echo "connect-fail: $errno $errstr\n";
    exit(3);
}

stream_set_timeout($socket, 15);
$line = fgets($socket);
echo "S: " . trim($line) . "\n";

fwrite($socket, "EHLO localhost\r\n");
while (($line = fgets($socket)) !== false) {
    echo "S: " . trim($line) . "\n";
    if (isset($line[3]) && $line[3] === ' ') break;
}

if ($smtpPort === 587) {
    fwrite($socket, "STARTTLS\r\n");
    $line = fgets($socket);
    echo "S: " . trim($line) . "\n";
    if (strpos($line, '220') !== 0) { fclose($socket); echo "starttls-fail\n"; exit(4); }
    if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { fclose($socket); echo "tls-fail\n"; exit(5); }
    fwrite($socket, "EHLO localhost\r\n");
    while (($line = fgets($socket)) !== false) {
        echo "S: " . trim($line) . "\n";
        if (isset($line[3]) && $line[3] === ' ') break;
    }
}

fwrite($socket, "AUTH LOGIN\r\n");
$line = fgets($socket); echo "S: " . trim($line) . "\n";

fwrite($socket, base64_encode($user) . "\r\n");
$line = fgets($socket); echo "S: " . trim($line) . "\n";

fwrite($socket, base64_encode($pass) . "\r\n");
$line = fgets($socket); echo "S: " . trim($line) . "\n";

if (strpos($line, '235') === 0) {
    echo "auth-ok\n";
} else {
    echo "auth-fail\n";
}

fwrite($socket, "QUIT\r\n");
fclose($socket);
