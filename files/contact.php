<?php
/**
 * Lumière Restaurant — Contact Form Handler
 * File: contact.php
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

$adminEmail = 'hello@lumiere.com';
$fromEmail  = 'noreply@lumiere.com';
$fromName   = 'Lumière Restaurant Website';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, 'Method not allowed.');
}

$data    = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$fname   = sanitise($data['fname']   ?? '');
$lname   = sanitise($data['lname']   ?? '');
$email   = filter_var($data['email'] ?? '', FILTER_SANITIZE_EMAIL);
$subject = sanitise($data['subject'] ?? '');
$message = sanitise($data['message'] ?? '');

$errors = [];
if (empty($fname))                              $errors[] = 'First name required.';
if (empty($lname))                              $errors[] = 'Last name required.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email required.';
if (empty($subject))                            $errors[] = 'Subject required.';
if (empty($message))                            $errors[] = 'Message required.';
if (strlen($message) < 10)                      $errors[] = 'Message is too short.';

if (!empty($errors)) respond(422, implode(' ', $errors), ['errors' => $errors]);

// Store in DB (optional — uses same PDO setup as reserve.php)
// You could log contact messages here similarly to reservations.

// Email admin
$headers = "From: {$fromName} <{$fromEmail}>\r\nContent-Type: text/html; charset=UTF-8\r\nMIME-Version: 1.0\r\n";
$body = "<h3>New Contact Message — {$subject}</h3>
<p><strong>From:</strong> {$fname} {$lname} &lt;{$email}&gt;</p>
<p><strong>Subject:</strong> {$subject}</p>
<hr/>
<p>" . nl2br($message) . "</p>";

@mail($adminEmail, "Website Enquiry: {$subject} — {$fname} {$lname}", $body, $headers);

// Auto-reply to sender
$replyBody = "<p>Dear {$fname},</p>
<p>Thank you for contacting Lumière. We have received your message and will respond within 24 hours.</p>
<p style='color:#8C7A5E;font-size:0.85rem;'>12 Rue de Lumière, Paris 75008 · hello@lumiere.com · +33 1 42 96 00 00</p>";
@mail($email, 'Thank you for contacting Lumière', $replyBody, $headers);

respond(200, 'Message sent successfully!');

function sanitise(string $v): string {
    return htmlspecialchars(strip_tags(trim($v)), ENT_QUOTES, 'UTF-8');
}
function respond(int $code, string $msg, array $extra = []): never {
    http_response_code($code);
    echo json_encode(array_merge(['status' => $code, 'message' => $msg], $extra));
    exit;
}
