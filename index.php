<?php
$submitted = false;
$feedback = '';
$dbPath = __DIR__ . '/data/messages.json';

// Ensure data directory exists
if (!is_dir(__DIR__ . '/data')) {
    mkdir(__DIR__ . '/data', 0777, true);
}

// Helper function to get all messages from JSON database
function getMessages() {
    global $dbPath;
    if (!file_exists($dbPath)) {
        return [];
    }
    $json = file_get_contents($dbPath);
    return json_decode($json, true) ?? [];
}

// Helper function to save a message to JSON database
function saveMessage($name, $email, $message) {
    global $dbPath;
    $messages = getMessages();
    
    $newMessage = [
        'id' => count($messages) + 1,
        'name' => $name,
        'email' => $email,
        'message' => $message,
        'submitted_at' => date('Y-m-d H:i:s')
    ];
    
    $messages[] = $newMessage;
    return file_put_contents($dbPath, json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
}

function sendSmtpCommand($socket, $command) {
    fwrite($socket, $command . "\r\n");
    return readSmtpResponse($socket);
}

function readSmtpResponse($socket) {
    $response = '';
    while (true) {
        $line = fgets($socket, 515);
        if ($line === false) {
            break;
        }
        $response .= $line;
        if (substr($line, 3, 1) === ' ') {
            break;
        }
    }
    return $response;
}

function sendContactEmail($name, $email, $message) {
    $smtpHost = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
    $smtpPort = (int) (getenv('SMTP_PORT') ?: 587);
    $smtpUsername = getenv('GMAIL_USERNAME') ?: getenv('SMTP_USERNAME');
    $smtpPassword = getenv('GMAIL_APP_PASSWORD') ?: getenv('SMTP_PASSWORD');
    
    if ($smtpUsername === '' || $smtpPassword === '') {
        return false;
    }

    // If PHPMailer is installed via Composer, use it (preferred)
    $composerAutoload = __DIR__ . '/vendor/autoload.php';
    if (file_exists($composerAutoload)) {
        try {
            require_once $composerAutoload;
            if (class_exists('\\PHPMailer\\PHPMailer\\PHPMailer')) {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host = $smtpHost;
                $mail->SMTPAuth = true;
                $mail->Username = $smtpUsername;
                $mail->Password = $smtpPassword;
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = $smtpPort;

                $mail->setFrom($smtpUsername, 'Portfolio Contact');
                $mail->addAddress('lejeragil1@gmail.com');
                $mail->addReplyTo($email);

                $mail->Subject = 'New portfolio message from ' . $name;
                $mail->Body = "Name: {$name}\nEmail: {$email}\n\nMessage:\n{$message}";

                $mail->send();
                // log success
                $logPath = __DIR__ . '/logs/smtp.log';
                file_put_contents($logPath, "PHPMailer: sent at " . date('c') . "\n", FILE_APPEND);
                return true;
            }
        } catch (Exception $e) {
            $logPath = __DIR__ . '/logs/smtp.log';
            file_put_contents($logPath, "PHPMailer error: " . $e->getMessage() . "\n", FILE_APPEND);
            // fall through to built-in SMTP code
        }
    }

    // Prepare logging
    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }
    $logPath = $logDir . '/smtp.log';
    $log = "--- SMTP send: " . date('Y-m-d H:i:s') . " ---\n";
    $log .= "Recipient: {$name} <{$email}>\n";

    $to = 'lejeragil1@gmail.com';
    $from = $smtpUsername;
    $subject = 'New portfolio message from ' . $name;
    $body = "Name: {$name}\nEmail: {$email}\n\nMessage:\n{$message}";
    $headers = "From: {$from}\r\nReply-To: {$email}\r\nTo: {$to}\r\nSubject: {$subject}\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";

    $transport = $smtpPort === 465 ? 'ssl://' : 'tcp://';
    $socket = stream_socket_client($transport . $smtpHost . ':' . $smtpPort, $errno, $errstr, 20);
    if ($socket === false) {
        return false;
    }

    stream_set_timeout($socket, 15);
    $response = readSmtpResponse($socket);
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '220') !== 0) {
        file_put_contents($logPath, $log . "ERROR: no 220 greeting\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    $response = sendSmtpCommand($socket, 'EHLO localhost');
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '250') !== 0) {
        file_put_contents($logPath, $log . "ERROR: EHLO failed\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    if ($smtpPort === 587) {
        $response = sendSmtpCommand($socket, 'STARTTLS');
        $log .= "S: " . trim($response) . "\n";
        if (strpos($response, '220') !== 0) {
            file_put_contents($logPath, $log . "ERROR: STARTTLS failed\n\n", FILE_APPEND);
            fclose($socket);
            return false;
        }

        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            file_put_contents($logPath, $log . "ERROR: TLS enable failed\n\n", FILE_APPEND);
            fclose($socket);
            return false;
        }

        $response = sendSmtpCommand($socket, 'EHLO localhost');
        $log .= "S: " . trim($response) . "\n";
        if (strpos($response, '250') !== 0) {
            file_put_contents($logPath, $log . "ERROR: EHLO after STARTTLS failed\n\n", FILE_APPEND);
            fclose($socket);
            return false;
        }
    }

    $response = sendSmtpCommand($socket, 'AUTH LOGIN');
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '334') !== 0) {
        file_put_contents($logPath, $log . "ERROR: AUTH LOGIN not accepted\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    $response = sendSmtpCommand($socket, base64_encode($smtpUsername));
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '334') !== 0) {
        file_put_contents($logPath, $log . "ERROR: username not accepted\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    $response = sendSmtpCommand($socket, base64_encode($smtpPassword));
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '235') !== 0) {
        file_put_contents($logPath, $log . "ERROR: auth failed\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    $response = sendSmtpCommand($socket, 'MAIL FROM:<' . $from . '>');
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '250') !== 0) {
        file_put_contents($logPath, $log . "ERROR: MAIL FROM rejected\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    $response = sendSmtpCommand($socket, 'RCPT TO:<' . $to . '>');
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '250') !== 0 && strpos($response, '251') !== 0) {
        file_put_contents($logPath, $log . "ERROR: RCPT TO rejected\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    $response = sendSmtpCommand($socket, 'DATA');
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '354') !== 0) {
        file_put_contents($logPath, $log . "ERROR: DATA not accepted\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    fwrite($socket, $headers . $body . "\r\n.");
    $response = readSmtpResponse($socket);
    $log .= "S: " . trim($response) . "\n";
    if (strpos($response, '250') !== 0) {
        file_put_contents($logPath, $log . "ERROR: message not accepted\n\n", FILE_APPEND);
        fclose($socket);
        return false;
    }

    sendSmtpCommand($socket, 'QUIT');
    $log .= "S: QUIT\n";
    fclose($socket);
    file_put_contents($logPath, $log . "SUCCESS\n\n", FILE_APPEND);
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $email === '' || $message === '') {
        $feedback = 'Please complete all fields before sending your message.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $feedback = 'Please enter a valid email address.';
    } else {
        if (saveMessage($name, $email, $message)) {
            $emailSent = sendContactEmail($name, $email, $message);
            $submitted = true;
            $feedback = $emailSent
                ? 'Thank you! Your message has been received and emailed to lejeragil1@gmail.com.'
                : 'Thank you! Your message has been received and saved locally. Email delivery may need server SMTP setup.';
        } else {
            $feedback = 'Error saving message. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gil Angelo S. Lejera | Portfolio</title>
    <meta name="description" content="Portfolio website of Gil Angelo S. Lejera, a 3rd year college student exploring web development, PHP, Python, and databases.">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes popHover {
            0% {
                transform: translateY(0) scale(1);
            }
            100% {
                transform: translateY(-8px) scale(1.02);
            }
        }
        
        .glass-card {
            background: rgba(15, 23, 42, 0.7);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(148, 163, 184, 0.2);
        }
        
        .glass-card:hover {
            animation: popHover 0.4s ease-out forwards;
            border-color: rgba(34, 211, 238, 0.5);
            background: rgba(15, 23, 42, 0.85);
            box-shadow: 0 8px 32px rgba(34, 211, 238, 0.15);
        }
        
        .glass-button {
            background: rgba(6, 182, 212, 0.8);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(34, 211, 238, 0.3);
            transition: all 0.3s ease;
        }
        
        .glass-button:hover {
            animation: popHover 0.4s ease-out forwards;
            background: rgba(34, 211, 238, 0.9);
            box-shadow: 0 8px 32px rgba(34, 211, 238, 0.3);
        }
        
        .glass-button-outline {
            background: rgba(71, 85, 105, 0.2);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(148, 163, 184, 0.3);
            transition: all 0.3s ease;
        }
        
        .glass-button-outline:hover {
            animation: popHover 0.4s ease-out forwards;
            background: rgba(34, 211, 238, 0.15);
            border-color: rgba(34, 211, 238, 0.6);
            box-shadow: 0 8px 32px rgba(34, 211, 238, 0.2);
        }
    </style>
</head>
<body class="bg-slate-950 text-slate-100 antialiased">
    <header class="sticky top-0 z-50 border-b border-slate-800/70 bg-slate-950/80 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
            <a href="#home" class="text-lg font-semibold tracking-wide text-cyan-400">Gil Angelo</a>
            <nav class="hidden gap-6 text-sm md:flex">
                <a href="#about" class="hover:text-cyan-400">About</a>
                <a href="#skills" class="hover:text-cyan-400">Skills</a>
                <a href="#services" class="hover:text-cyan-400">What I Do</a>
                <a href="#contact" class="hover:text-cyan-400">Contact</a>
            </nav>
        </div>
    </header>

    <main id="home">
        <section class="mx-auto grid max-w-6xl items-center gap-10 px-6 py-20 lg:grid-cols-[1.2fr_0.8fr] lg:py-28">
            <div>
                <p class="mb-4 text-sm uppercase tracking-[0.3em] text-cyan-400">Student Developer Portfolio</p>
                <h1 class="mb-6 text-4xl font-bold leading-tight sm:text-5xl lg:text-6xl">
                    Hi, I’m <span class="text-cyan-400">Gil Angelo S. Lejera</span>
                </h1>
                <p class="mb-8 max-w-2xl text-lg text-slate-300">
                    I am currently a 3rd year college student at Kolehiyo ng Dasmariñas, and I enjoy building simple yet meaningful websites and applications using HTML, PHP, Python, and MySQL.
                </p>
                <div class="flex flex-wrap gap-4">
                    <a href="#contact" class="glass-button rounded-full px-6 py-3 font-medium text-slate-950">Let's Connect</a>
                    <a href="#skills" class="glass-button-outline rounded-full px-6 py-3 font-medium text-slate-200">View Skills</a>
                </div>
            </div>
            <div class="rounded-3xl border border-slate-800 bg-slate-900/70 p-8 shadow-2xl shadow-cyan-950/40">
                <div class="mb-6 flex h-24 w-24 items-center justify-center rounded-full bg-cyan-500/20 text-4xl font-bold text-cyan-400">
                    G
                </div>
                <h2 class="mb-3 text-2xl font-semibold">About Me</h2>
                <p class="text-slate-300">
                    I am a beginner developer who is eager to grow through hands-on projects. I love learning new tools, building practical solutions, and improving every day.
                </p>
            </div>
        </section>

        <section id="about" class="mx-auto max-w-6xl px-6 py-16">
            <div class="glass-card grid gap-8 rounded-3xl p-8 lg:grid-cols-[1fr_0.9fr]">
                <div>
                    <p class="mb-3 text-sm font-semibold uppercase tracking-[0.3em] text-cyan-400">Who I Am</p>
                    <h2 class="mb-4 text-3xl font-semibold">A student with a passion for web development</h2>
                    <p class="text-slate-300 leading-7">
                        I am currently taking my studies at Kolehiyo ng Dasmariñas and building my foundation in programming and web development. I enjoy creating responsive websites, learning backend logic, and exploring how databases work behind the scenes.
                    </p>
                </div>
                <div class="rounded-2xl border border-slate-800 bg-slate-950/80 p-6">
                    <h3 class="mb-3 text-xl font-semibold text-cyan-400">Education</h3>
                    <ul class="space-y-3 text-slate-300">
                        <li>• 3rd Year College Student</li>
                        <li>• Kolehiyo ng Dasmariñas</li>
                        <li>• Interested in programming, web design, and software development</li>
                    </ul>
                </div>
            </div>
        </section>

        <section id="skills" class="mx-auto max-w-6xl px-6 py-16">
            <div class="mb-10 text-center">
                <p class="mb-3 text-sm font-semibold uppercase tracking-[0.3em] text-cyan-400">Skills</p>
                <h2 class="text-3xl font-semibold">Beginner level skills I am improving every day</h2>
            </div>
            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
                <?php
                $skills = [
                    ['name' => 'HTML', 'level' => 'Beginner'],
                    ['name' => 'Python (Django)', 'level' => 'Beginner'],
                    ['name' => 'PHP', 'level' => 'Beginner'],
                    ['name' => 'MySQL', 'level' => 'Beginner'],
                    ['name' => 'JavaScript', 'level' => 'Beginner'],
                    ['name' => 'Java', 'level' => 'Beginner'],
                    ['name' => 'CSS', 'level' => 'Beginner'],
                ];
                foreach ($skills as $skill) {
                    echo '<div class="glass-card rounded-2xl p-6">';
                    echo '<h3 class="mb-2 text-xl font-semibold">' . htmlspecialchars($skill['name']) . '</h3>';
                    echo '<p class="text-cyan-400">' . htmlspecialchars($skill['level']) . '</p>';
                    echo '</div>';
                }
                ?>
            </div>
        </section>

        <section id="services" class="mx-auto max-w-6xl px-6 py-16">
            <div class="mb-10 text-center">
                <p class="mb-3 text-sm font-semibold uppercase tracking-[0.3em] text-cyan-400">What I Do</p>
                <h2 class="text-3xl font-semibold">I also do these activities while growing as a developer</h2>
            </div>
            <div class="grid gap-6 md:grid-cols-3">
                <div class="glass-card rounded-2xl p-6">
                    <h3 class="mb-3 text-xl font-semibold">Web Development</h3>
                    <p class="text-slate-300">I build simple and responsive websites using HTML, CSS, and PHP.</p>
                </div>
                <div class="glass-card rounded-2xl p-6">
                    <h3 class="mb-3 text-xl font-semibold">Backend Basics</h3>
                    <p class="text-slate-300">I explore backend development with PHP and Python frameworks like Django.</p>
                </div>
                <div class="glass-card rounded-2xl p-6">
                    <h3 class="mb-3 text-xl font-semibold">Database Work</h3>
                    <p class="text-slate-300">I am learning how to organize and manage data using MySQL effectively.</p>
                </div>
            </div>
        </section>

        <section id="contact" class="mx-auto max-w-6xl px-6 py-16">
            <div class="grid gap-8 lg:grid-cols-[0.9fr_1.1fr]">
                <div>
                    <p class="mb-3 text-sm font-semibold uppercase tracking-[0.3em] text-cyan-400">Contact</p>
                    <h2 class="mb-4 text-3xl font-semibold">Let’s work together</h2>
                    <p class="mb-6 text-slate-300 leading-7">
                        If you want to connect, collaborate, or ask about my projects, feel free to send me a message.
                    </p>
                    <div class="glass-card rounded-2xl p-6">
                        <p class="text-slate-300">Email: <a href="mailto:lejeragil1@gmail.com" class="text-cyan-400 hover:text-cyan-300">lejeragil1@gmail.com</a></p>
                        <p class="mt-2 text-slate-300">Phone: <span class="text-cyan-400">+63 961 106 9543</span></p>
                        <p class="mt-2 text-slate-300">Address: BLK 57 LOT 3 BARANGAY FATIMA 3 PHASE 5 DASMARIÑAS CAVITE 4114</p>
                    </div>
                </div>
                <div class="glass-card rounded-3xl p-8">
                    <?php if ($submitted || $feedback !== ''): ?>
                        <div class="mb-6 rounded-xl border border-cyan-500/40 bg-cyan-500/10 p-4 text-cyan-300">
                            <?php echo htmlspecialchars($feedback); ?>
                        </div>
                    <?php endif; ?>
                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="space-y-4">
                        <div>
                            <label class="mb-2 block text-sm text-slate-300" for="name">Name</label>
                            <input id="name" name="name" type="text" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-slate-100 outline-none ring-0 focus:border-cyan-400" required>
                        </div>
                        <div>
                            <label class="mb-2 block text-sm text-slate-300" for="email">Email</label>
                            <input id="email" name="email" type="email" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-slate-100 outline-none ring-0 focus:border-cyan-400" required>
                        </div>
                        <div>
                            <label class="mb-2 block text-sm text-slate-300" for="message">Message</label>
                            <textarea id="message" name="message" rows="5" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-slate-100 outline-none ring-0 focus:border-cyan-400" required></textarea>
                        </div>
                        <button type="submit" class="glass-button rounded-full px-6 py-3 font-medium text-slate-950">Send Message</button>
                    </form>
                </div>
            </div>
        </section>

        <section class="mx-auto max-w-6xl px-6 pb-20">
            <div class="glass-card rounded-3xl p-6">
                <h2 class="mb-4 text-2xl font-semibold">My Location</h2>
                <p class="mb-4 text-slate-300">Home Address: BLK 57 LOT 3 BARANGAY FATIMA 3 PHASE 5 DASMARIÑAS CAVITE 4114</p>
                <div class="overflow-hidden rounded-2xl border border-slate-800">
                    <iframe
                        src="https://www.google.com/maps?q=BLK+57+LOT+3+BARANGAY+FATIMA+3+PHASE+5+DASMARI%C3%B1AS+CAVITE+4114&output=embed"
                        class="h-80 w-full"
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                        title="Map of Home Address"
                    ></iframe>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-800 bg-slate-950/90">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-6 py-6 text-sm text-slate-400 md:flex-row md:items-center md:justify-between">
            <p>© <?php echo date('Y'); ?> Gil Angelo S. Lejera</p>
            <p>Built with HTML, PHP, and Tailwind CSS</p>
        </div>
    </footer>
</body>
</html>
