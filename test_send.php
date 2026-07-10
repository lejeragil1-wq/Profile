<?php
$smtpHost = 'smtp.gmail.com';
$smtpPort = 587;
$user = 'lejeragil1@gmail.com';
$pass = 'cinwbnbcyxuuzpmh';
$to = 'lejeragil1@gmail.com';
$from = $user;

$transport = 'tcp://';
$socket = stream_socket_client($transport . $smtpHost . ':' . $smtpPort, $errno, $errstr, 20);
if ($socket === false) {
    echo "connect-fail: $errno $errstr\n";
    exit(1);
}

function readResp($s){ $r=''; while(true){ $l=fgets($s,515); if($l===false) break; $r.=$l; if(isset($l[3]) && $l[3]===' ') break;} return $r; }

echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, "EHLO localhost\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, "STARTTLS\r\n");
echo "S: " . trim(readResp($socket)) . "\n";
stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);

fwrite($socket, "EHLO localhost\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, "AUTH LOGIN\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, base64_encode($user) . "\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, base64_encode($pass) . "\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, "MAIL FROM:<$from>\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, "RCPT TO:<$to>\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, "DATA\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

$headers = "From: $from\r\nTo: $to\r\nSubject: test send from local server\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";
$body = "This is a test email sent at " . date('c') . "\n";

fwrite($socket, $headers . $body . "\r\n.\r\n");
echo "S: " . trim(readResp($socket)) . "\n";

fwrite($socket, "QUIT\r\n");

fclose($socket);
echo "done\n";
