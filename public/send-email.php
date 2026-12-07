<?php
/**
 * Dreamwarez Standalone Email Dispatch API (PHP / Apache for BigRock cPanel Hosting)
 * Handles Contact Form inquiries and Career Opportunities applications.
 * Sends emails via Gmail SMTP with automatic fallback to PHP mail().
 */

// 1. CORS and Response Headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, X-Requested-With');
header('Content-Type: application/json; charset=utf-8');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    echo json_encode(['success' => true]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed. Use POST.']);
    exit;
}

// 2. Parse Incoming JSON or Form Data
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (!is_array($data) || empty($data)) {
    $data = $_POST;
}

$name = trim($data['name'] ?? $data['user_name'] ?? '');
$email = trim($data['email'] ?? $data['user_email'] ?? '');
$phone = trim($data['phone'] ?? $data['user_phone'] ?? '');
$company = trim($data['company'] ?? $data['company_name'] ?? '');
$serviceArea = trim($data['serviceArea'] ?? $data['service_area'] ?? '');
$designation = trim($data['designation'] ?? '');
$message = trim($data['message'] ?? '');
$fileName = trim($data['fileName'] ?? '');
$fileAttachment = $data['fileAttachment'] ?? null;
$formType = trim($data['formType'] ?? 'Website Inquiry Form');

// 3. Validation
if (empty($name) || strlen($name) < 2) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Please provide a valid full name (minimum 2 characters).']);
    exit;
}

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Please provide a valid email address.']);
    exit;
}

$digitsOnly = preg_replace('/\D/', '', $phone);
if (strlen($digitsOnly) < 10 || strlen($digitsOnly) > 15) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Please provide a valid phone number (at least 10 digits).']);
    exit;
}

// 4. Configuration (reads from .env if present, otherwise uses production defaults)
$hostUser = 'ashitosh.rohom@gmail.com';
$hostPass = 'crwwheesfikpxikr'; // Gmail App Password without spaces
$adminEmail = 'ashitosh@dreamwarez.in';

// Try loading credentials from .env in current or parent directories
$envPaths = [
    __DIR__ . '/.env',
    __DIR__ . '/../.env',
    __DIR__ . '/../../.env',
    dirname(__DIR__) . '/.env'
];

foreach ($envPaths as $envPath) {
    if (file_exists($envPath) && is_readable($envPath)) {
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '#') === 0) continue;
            if (strpos($line, '=') !== false) {
                list($key, $val) = explode('=', $line, 2);
                $key = trim($key);
                $val = trim($val, " \t\n\r\0\x0B\"'");
                if ($key === 'EMAIL_HOST_USER' && !empty($val)) $hostUser = $val;
                if ($key === 'EMAIL_HOST_PASSWORD' && !empty($val)) $hostPass = preg_replace('/\s+/', '', $val);
                if ($key === 'ADMIN_NOTIFICATION_EMAIL' && !empty($val)) $adminEmail = $val;
            }
        }
        break;
    }
}

date_default_timezone_set('Asia/Kolkata');
$submittedAt = date('l, d F Y, h:i A') . ' IST';

$isCareer = (stripos($formType, 'career') !== false) || (stripos($formType, 'job') !== false) || !empty($fileName);

$positionRaw = trim($serviceArea ?: $designation ?: '');
$cleanMessage = trim($message ?: '');
if ($isCareer && $cleanMessage !== '') {
    if (!empty($fileName) || preg_match('/\bCV attachment:/i', $cleanMessage)) {
        $cleanMessage = trim(preg_replace('/(?:\.\s*|\s+)CV attachment:\s*.*$/is', '', $cleanMessage));
    }
    if (preg_match('/^Position applied:\s*/i', $cleanMessage)) {
        $cleanMessage = trim(preg_replace('/^Position applied:\s*/i', '', $cleanMessage));
    }
}

$hasDistinctPositionAndNote = $isCareer && $positionRaw !== '' && $cleanMessage !== '' && $cleanMessage !== $positionRaw;
$careerNoteText = $cleanMessage !== '' ? $cleanMessage : $positionRaw;

$subjectPosition = 'Career Opportunity';
if ($isCareer && $positionRaw !== '') {
    $lines = preg_split('/\r\n|\r|\n/', $positionRaw);
    $firstLine = trim($lines[0] ?? '');
    if ($firstLine !== '') {
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            $subjectPosition = mb_strlen($firstLine, 'UTF-8') > 60
                ? rtrim(mb_substr($firstLine, 0, 57, 'UTF-8')) . '...'
                : $firstLine;
        } else {
            $subjectPosition = strlen($firstLine) > 60
                ? rtrim(substr($firstLine, 0, 57)) . '...'
                : $firstLine;
        }
    }
}

$subject = $isCareer
    ? "[Job Application] " . ($name ?: 'Candidate') . " - " . $subjectPosition
    : "[New Website Inquiry] " . ($name ?: 'Prospective Client') . " - " . ($serviceArea ?: 'General Inquiry');

$headerBadge = $isCareer ? 'Dreamwarez Career Application' : 'Dreamwarez Website Lead';
$headerTitle = $isCareer ? 'New Job Application' : 'New Client Inquiry';
$safeFormType = htmlspecialchars($formType, ENT_QUOTES, 'UTF-8');
$headerSubtitle = $isCareer
    ? "A candidate has submitted a job application via the website {$safeFormType}."
    : "A visitor has submitted a new inquiry via the website {$safeFormType}.";

$labelStyle = "font-weight:600;color:#64748b;width:35%;background-color:#f8fafc;padding:12px 16px;border-bottom:1px solid #f1f5f9;vertical-align:top;word-wrap:break-word;overflow-wrap:break-word;";
$valueStyle = "font-weight:500;color:#0f172a;width:65%;padding:12px 16px;border-bottom:1px solid #f1f5f9;vertical-align:top;word-wrap:break-word;overflow-wrap:anywhere;word-break:break-word;";
$lastLabelStyle = "font-weight:600;color:#64748b;width:35%;background-color:#f8fafc;padding:12px 16px;vertical-align:top;word-wrap:break-word;overflow-wrap:break-word;";
$lastValueStyle = "font-weight:500;color:#0f172a;width:65%;padding:12px 16px;vertical-align:top;word-wrap:break-word;overflow-wrap:anywhere;word-break:break-word;";
$linkStyle = "color:#0284c7;text-decoration:none;font-weight:600;word-break:break-all;overflow-wrap:anywhere;";
$pillStyle = "display:inline-block;max-width:100%;background:#e0f2fe;color:#0369a1;padding:4px 10px;border-radius:6px;font-weight:600;font-size:13px;line-height:1.4;word-wrap:break-word;overflow-wrap:break-word;box-sizing:border-box;";

if ($isCareer) {
    $positionRow = $hasDistinctPositionAndNote
        ? "<tr><td class=\"label\" style=\"{$labelStyle}\">Position Applied For</td><td class=\"value\" style=\"{$valueStyle}\"><span style=\"{$pillStyle}\">" . htmlspecialchars($positionRaw, ENT_QUOTES, 'UTF-8') . "</span></td></tr>"
        : "";
    $detailsRows = "
        <tr><td class=\"label\" style=\"{$labelStyle}\">Candidate Name</td><td class=\"value\" style=\"{$valueStyle}\"><strong>" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</strong></td></tr>
        <tr><td class=\"label\" style=\"{$labelStyle}\">Email Address</td><td class=\"value\" style=\"{$valueStyle}\"><a href=\"mailto:" . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . "\" style=\"{$linkStyle}\">" . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . "</a></td></tr>
        <tr><td class=\"label\" style=\"{$labelStyle}\">Phone Number</td><td class=\"value\" style=\"{$valueStyle}\"><a href=\"tel:" . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . "\" style=\"{$linkStyle}\">" . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . "</a></td></tr>
        {$positionRow}
        <tr><td class=\"label\" style=\"{$labelStyle}\">Resume / CV File</td><td class=\"value\" style=\"{$valueStyle}\"><strong>" . htmlspecialchars($fileName ?: 'Attached', ENT_QUOTES, 'UTF-8') . "</strong></td></tr>
        <tr><td class=\"label\" style=\"{$lastLabelStyle}\">Submission Date</td><td class=\"value\" style=\"{$lastValueStyle}\">" . htmlspecialchars($submittedAt, ENT_QUOTES, 'UTF-8') . "</td></tr>
    ";
    $messageBoxTitle = 'Candidate Cover / Position Note:';
    $defaultMessage = 'No additional note provided.';
    $finalMessage = $careerNoteText !== '' ? $careerNoteText : $defaultMessage;
} else {
    $detailsRows = "
        <tr><td class=\"label\" style=\"{$labelStyle}\">Full Name</td><td class=\"value\" style=\"{$valueStyle}\"><strong>" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</strong></td></tr>
        <tr><td class=\"label\" style=\"{$labelStyle}\">Email Address</td><td class=\"value\" style=\"{$valueStyle}\"><a href=\"mailto:" . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . "\" style=\"{$linkStyle}\">" . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . "</a></td></tr>
        <tr><td class=\"label\" style=\"{$labelStyle}\">Phone Number</td><td class=\"value\" style=\"{$valueStyle}\"><a href=\"tel:" . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . "\" style=\"{$linkStyle}\">" . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . "</a></td></tr>
        <tr><td class=\"label\" style=\"{$labelStyle}\">Company Name</td><td class=\"value\" style=\"{$valueStyle}\">" . htmlspecialchars($company ?: 'N/A', ENT_QUOTES, 'UTF-8') . "</td></tr>
        <tr><td class=\"label\" style=\"{$labelStyle}\">Service Area</td><td class=\"value\" style=\"{$valueStyle}\"><span style=\"{$pillStyle}\">" . htmlspecialchars($serviceArea ?: 'General', ENT_QUOTES, 'UTF-8') . "</span></td></tr>
        <tr><td class=\"label\" style=\"{$labelStyle}\">Designation / Role</td><td class=\"value\" style=\"{$valueStyle}\">" . htmlspecialchars($designation ?: 'N/A', ENT_QUOTES, 'UTF-8') . "</td></tr>
        <tr><td class=\"label\" style=\"{$lastLabelStyle}\">Submission Date</td><td class=\"value\" style=\"{$lastValueStyle}\">" . htmlspecialchars($submittedAt, ENT_QUOTES, 'UTF-8') . "</td></tr>
    ";
    $messageBoxTitle = 'Project Requirements & Scope:';
    $defaultMessage = 'No additional message provided.';
    $finalMessage = $message ?: $defaultMessage;
}

$safeMessage = htmlspecialchars($finalMessage, ENT_QUOTES, 'UTF-8');
$safeSubject = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
$safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
$safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

$htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeSubject}</title>
  <style>
    @media only screen and (max-width: 600px) {
      body { padding: 8px !important; }
      .email-container { width: 100% !important; border-radius: 12px !important; }
      .email-header { padding: 22px 16px !important; }
      .email-title { font-size: 20px !important; }
      .email-content { padding: 18px 16px !important; }
      .details-table { margin-bottom: 18px !important; }
      .details-table, .details-table tbody, .details-table tr { display: block !important; width: 100% !important; }
      .details-table td { display: block !important; width: 100% !important; box-sizing: border-box !important; }
      .details-table td.label { padding: 10px 14px 2px 14px !important; border-bottom: none !important; font-size: 11px !important; text-transform: uppercase !important; letter-spacing: 0.04em !important; }
      .details-table td.value { padding: 2px 14px 12px 14px !important; font-size: 14px !important; }
      .message-box { padding: 14px 16px !important; }
      .message-text { font-size: 14px !important; line-height: 1.6 !important; }
      .email-footer { padding: 16px !important; }
    }
  </style>
</head>
<body style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;background-color:#f8fafc;margin:0;padding:16px;color:#1e293b;-webkit-text-size-adjust:100%;">
  <div class="email-container" style="width:100%;max-width:600px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 16px rgba(15,23,42,0.05);box-sizing:border-box;">
    <div class="email-header" style="background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);color:#ffffff;padding:32px 28px;text-align:left;">
      <div style="display:inline-block;background:rgba(14,165,233,0.2);color:#38bdf8;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.1em;padding:4px 10px;border-radius:9999px;margin-bottom:12px;">{$headerBadge}</div>
      <h1 class="email-title" style="margin:0 0 8px 0;font-size:22px;font-weight:800;color:#ffffff;">{$headerTitle}</h1>
      <p style="margin:0;font-size:13px;color:#94a3b8;line-height:1.5;">{$headerSubtitle}</p>
    </div>
    <div class="email-content" style="padding:28px;">
      <table class="details-table" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:100%;table-layout:fixed;border-collapse:separate;border-spacing:0;margin-bottom:24px;border:1px solid #f1f5f9;border-radius:12px;overflow:hidden;font-size:14px;">
        {$detailsRows}
      </table>
      <div class="message-box" style="background-color:#f8fafc;border-left:4px solid #0ea5e9;border-radius:0 12px 12px 0;padding:16px 20px;margin-top:8px;box-sizing:border-box;">
        <p style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:#0369a1;margin:0 0 8px 0;">{$messageBoxTitle}</p>
        <p class="message-text" style="font-size:14px;line-height:1.6;color:#334155;margin:0;white-space:pre-wrap;word-wrap:break-word;overflow-wrap:break-word;">{$safeMessage}</p>
      </div>
    </div>
    <div class="email-footer" style="padding:20px 28px;background-color:#f8fafc;border-top:1px solid #f1f5f9;text-align:center;font-size:12px;color:#94a3b8;line-height:1.5;">
      <p style="margin:0 0 4px 0;">This email was sent automatically from <strong>Dreamwarez Website {$safeFormType}</strong>.</p>
      <p style="margin:0;">Hit "Reply" to respond directly to <a href="mailto:{$safeEmail}" style="color:#0284c7;text-decoration:none;">{$safeName}</a>.</p>
    </div>
  </div>
</body>
</html>
HTML;

$textPositionLine = $hasDistinctPositionAndNote ? "\nPosition: {$positionRaw}" : '';
$textBody = $isCareer
    ? "NEW JOB APPLICATION - DREAMWAREZ\nCandidate: {$name}\nEmail: {$email}\nPhone: {$phone}{$textPositionLine}\nCV: {$fileName}\nDate: {$submittedAt}\n\nNote:\n" . ($careerNoteText ?: 'N/A')
    : "NEW WEBSITE INQUIRY - DREAMWAREZ\nName: {$name}\nEmail: {$email}\nPhone: {$phone}\nCompany: {$company}\nService: {$serviceArea}\nRole: {$designation}\nDate: {$submittedAt}\n\nRequirements:\n" . ($message ?: 'N/A');

// 5. Function to send email via SMTP Socket (SSL port 465)
function sendSmtpMail($host, $port, $user, $pass, $from, $to, $replyTo, $subject, $htmlBody, $textBody, $attachment = null) {
    $timeout = 15;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true,
        ]
    ]);

    $socket = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new Exception("SMTP connection to {$host}:{$port} failed: {$errstr} ({$errno})");
    }

    stream_set_timeout($socket, $timeout);

    $getResponse = function() use ($socket) {
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (substr($line, 3, 1) === ' ') break;
        }
        return $response;
    };

    $sendCommand = function($cmd, $expectedCode) use ($socket, $getResponse) {
        fwrite($socket, $cmd . "\r\n");
        $res = $getResponse();
        $code = substr($res, 0, 3);
        if ($code != $expectedCode) {
            throw new Exception("SMTP command failed ({$cmd}): Expected {$expectedCode}, received: {$res}");
        }
        return $res;
    };

    // Greeting
    $res = $getResponse();
    if (substr($res, 0, 3) != '220') {
        throw new Exception("Unexpected SMTP greeting: {$res}");
    }

    $sendCommand("EHLO " . (gethostname() ?: 'localhost'), '250');
    $sendCommand("AUTH LOGIN", '334');
    $sendCommand(base64_encode($user), '334');
    $sendCommand(base64_encode($pass), '235');
    $sendCommand("MAIL FROM: <{$from}>", '250');
    $sendCommand("RCPT TO: <{$to}>", '250');
    $sendCommand("DATA", '354');

    // Build MIME message
    $boundaryMixed = "----=_Mixed_" . md5(uniqid(time()));
    $boundaryAlt = "----=_Alt_" . md5(uniqid(time()));

    $encodedSubject = "=?UTF-8?B?" . base64_encode($subject) . "?=";

    $headers = [];
    $headers[] = "From: \"Dreamwarez Website\" <{$from}>";
    $headers[] = "To: <{$to}>";
    $headers[] = "Reply-To: <{$replyTo}>";
    $headers[] = "Subject: {$encodedSubject}";
    $headers[] = "MIME-Version: 1.0";

    $hasAttachment = !empty($attachment) && !empty($attachment['filename']) && !empty($attachment['content']);

    if ($hasAttachment) {
        $headers[] = "Content-Type: multipart/mixed; boundary=\"{$boundaryMixed}\"";
        
        $body = "--{$boundaryMixed}\r\n";
        $body .= "Content-Type: multipart/alternative; boundary=\"{$boundaryAlt}\"\r\n\r\n";
        
        $body .= "--{$boundaryAlt}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($textBody)) . "\r\n";
        
        $body .= "--{$boundaryAlt}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
        $body .= "--{$boundaryAlt}--\r\n\r\n";

        // Attachment
        $attName = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $attachment['filename']);
        $rawAttContent = $attachment['content'];
        if (strpos($rawAttContent, ';base64,') !== false) {
            $rawAttContent = explode(';base64,', $rawAttContent)[1];
        }

        $body .= "--{$boundaryMixed}\r\n";
        $body .= "Content-Type: application/octet-stream; name=\"{$attName}\"\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n";
        $body .= "Content-Disposition: attachment; filename=\"{$attName}\"\r\n\r\n";
        $body .= chunk_split($rawAttContent) . "\r\n";
        $body .= "--{$boundaryMixed}--\r\n";
    } else {
        $headers[] = "Content-Type: multipart/alternative; boundary=\"{$boundaryAlt}\"";
        
        $body = "--{$boundaryAlt}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($textBody)) . "\r\n";
        
        $body .= "--{$boundaryAlt}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
        $body .= "--{$boundaryAlt}--\r\n";
    }

    $emailData = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.";
    $sendCommand($emailData, '250');
    $sendCommand("QUIT", '221');
    fclose($socket);

    return true;
}

// 6. Attempt Sending
$sent = false;
$lastError = null;

// Primary attempt: Gmail SMTP over SSL
try {
    $sent = sendSmtpMail(
        'smtp.gmail.com',
        465,
        $hostUser,
        $hostPass,
        $hostUser,
        $adminEmail,
        $email,
        $subject,
        $htmlBody,
        $textBody,
        $fileAttachment
    );
} catch (Exception $smtpErr) {
    $lastError = $smtpErr->getMessage();
}

// Secondary attempt if SMTP failed: PHP standard mail()
if (!$sent) {
    try {
        $mailHeaders = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . $hostUser,
            'Reply-To: ' . $email,
            'X-Mailer: PHP/' . phpversion()
        ];
        $sent = @mail($adminEmail, $subject, $htmlBody, implode("\r\n", $mailHeaders));
    } catch (Exception $mailErr) {
        $lastError = $mailErr->getMessage();
    }
}

if ($sent) {
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Email sent successfully!',
        'recipient' => $adminEmail
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Failed to send email. Server error: ' . ($lastError ?: 'Unknown transport error.')
    ]);
}
