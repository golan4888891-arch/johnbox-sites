<?php
// Olika contact form handler: validates, stores every lead, emails a notification.
header('Content-Type: application/json; charset=utf-8');

$TO      = getenv('LEADS_TO') ?: '';
$FROM    = getenv('MAIL_FROM') ?: 'info@john-box.com';
$LOGFILE = __DIR__ . '/../olika-leads/leads.csv'; // outside web root

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }
if (!empty($_POST['website'])) { echo '{"ok":true}'; exit; } // honeypot

$clean = fn($k, $max) => mb_substr(trim(strip_tags($_POST[$k] ?? '')), 0, $max);
$name    = $clean('name', 100);
$phone   = $clean('phone', 20);
$email   = filter_var($clean('email', 150), FILTER_VALIDATE_EMAIL) ?: '';
$topic   = $clean('topic', 60);
$message = $clean('message', 3000);
$consent = !empty($_POST['consent']);

if ($name === '' || !preg_match('/^[0-9+\-\s]{9,15}$/', $phone) || !$consent) {
  http_response_code(422); echo '{"ok":false}'; exit;
}

// simple rate limit: 5 per IP per hour
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$rl = sys_get_temp_dir() . '/olika_rl_' . md5($ip);
$hits = array_filter(explode("\n", @file_get_contents($rl) ?: ''), fn($t) => $t && $t > time() - 3600);
if (count($hits) >= 5) { http_response_code(429); echo '{"ok":false}'; exit; }
$hits[] = time(); file_put_contents($rl, implode("\n", $hits));

// store lead (consent evidence: timestamp + IP)
@mkdir(dirname($LOGFILE), 0750, true);
$fh = fopen($LOGFILE, 'a');
if ($fh) { fputcsv($fh, [date('c'), $ip, $name, $phone, $email, $topic, $message, 'consent=yes']); fclose($fh); }

$body = "פנייה חדשה מאתר אוליקה\n\nשם: $name\nטלפון: $phone\nאימייל: $email\nנושא: $topic\n\n$message\n";
$headers = "From: אוליקה <$FROM>\r\nContent-Type: text/plain; charset=UTF-8\r\n" . ($email ? "Reply-To: $email\r\n" : '');
if ($TO) @mail($TO, '=?UTF-8?B?' . base64_encode("פנייה חדשה מהאתר – $name") . '?=', $body, $headers);

echo '{"ok":true}';
