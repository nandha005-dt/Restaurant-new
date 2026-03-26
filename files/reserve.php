<?php
/**
 * Lumière Restaurant — Reservation Handler
 * File: reserve.php
 * 
 * Place this file in the same directory as index.html on your PHP server.
 * Configure $config below for your environment.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// ── CONFIGURATION ──────────────────────────────────────
$config = [
    // Database
    'db_host'     => 'localhost',
    'db_name'     => 'lumiere_db',
    'db_user'     => 'root',
    'db_pass'     => '',

    // Email (restaurant receives booking notification)
    'admin_email' => 'reservations@lumiere.com',
    'from_email'  => 'noreply@lumiere.com',
    'from_name'   => 'Lumière Restaurant',
];
// ───────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, 'Method not allowed.');
}

// ── READ + SANITISE INPUT ──
$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    // Also accept classic form-post
    $data = $_POST;
}

$fname    = sanitise($data['fname']    ?? '');
$lname    = sanitise($data['lname']    ?? '');
$email    = filter_var($data['email']  ?? '', FILTER_SANITIZE_EMAIL);
$phone    = sanitise($data['phone']    ?? '');
$date     = sanitise($data['date']     ?? '');
$time     = sanitise($data['time']     ?? '');
$guests   = (int)($data['guests']      ?? 0);
$occasion = sanitise($data['occasion'] ?? '');
$notes    = sanitise($data['notes']    ?? '');

// ── SERVER-SIDE VALIDATION ──
$errors = [];

if (empty($fname))                              $errors[] = 'First name is required.';
if (empty($lname))                              $errors[] = 'Last name is required.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
if (empty($phone))                              $errors[] = 'Phone number is required.';
if (empty($date))                               $errors[] = 'Date is required.';
if (strtotime($date) < strtotime('today'))      $errors[] = 'Date must be today or in the future.';
if (strtotime($date) > strtotime('+30 days'))   $errors[] = 'Reservations can only be made up to 30 days in advance.';
if (empty($time))                               $errors[] = 'Time is required.';
if ($guests < 1 || $guests > 7)                 $errors[] = 'Guest count must be between 1 and 7.';

if (!empty($errors)) {
    respond(422, implode(' ', $errors), ['errors' => $errors]);
}

// ── DATABASE ──
try {
    $pdo = new PDO(
        "mysql:host={$config['db_host']};dbname={$config['db_name']};charset=utf8mb4",
        $config['db_user'],
        $config['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Create table if it doesn't exist (dev convenience)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS reservations (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            first_name   VARCHAR(80)  NOT NULL,
            last_name    VARCHAR(80)  NOT NULL,
            email        VARCHAR(180) NOT NULL,
            phone        VARCHAR(30)  NOT NULL,
            res_date     DATE         NOT NULL,
            res_time     VARCHAR(10)  NOT NULL,
            guests       TINYINT      NOT NULL,
            occasion     VARCHAR(60),
            notes        TEXT,
            status       ENUM('pending','confirmed','cancelled') DEFAULT 'confirmed',
            created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $stmt = $pdo->prepare("
        INSERT INTO reservations
          (first_name, last_name, email, phone, res_date, res_time, guests, occasion, notes)
        VALUES
          (:fname, :lname, :email, :phone, :date, :time, :guests, :occasion, :notes)
    ");
    $stmt->execute([
        ':fname'    => $fname,
        ':lname'    => $lname,
        ':email'    => $email,
        ':phone'    => $phone,
        ':date'     => $date,
        ':time'     => $time,
        ':guests'   => $guests,
        ':occasion' => $occasion,
        ':notes'    => $notes,
    ]);
    $bookingId = $pdo->lastInsertId();

} catch (PDOException $e) {
    error_log('Lumière DB error: ' . $e->getMessage());
    respond(500, 'Unable to save reservation. Please call us directly.');
}

// ── SEND CONFIRMATION EMAIL TO GUEST ──
$guestSubject = "Reservation Confirmed — Lumière, {$date} at {$time}";
$guestBody    = buildGuestEmail($fname, $lname, $date, $time, $guests, $occasion, $notes, $bookingId);
$headers      = "From: {$config['from_name']} <{$config['from_email']}>\r\n"
              . "Content-Type: text/html; charset=UTF-8\r\n"
              . "MIME-Version: 1.0\r\n";

@mail($email, $guestSubject, $guestBody, $headers);

// ── NOTIFY RESTAURANT ──
$adminSubject = "New Booking #{$bookingId} — {$fname} {$lname} · {$date} {$time} · {$guests} guests";
$adminBody    = buildAdminEmail($fname, $lname, $email, $phone, $date, $time, $guests, $occasion, $notes, $bookingId);
@mail($config['admin_email'], $adminSubject, $adminBody, $headers);

// ── SUCCESS ──
respond(200, 'Reservation confirmed!', [
    'booking_id' => $bookingId,
    'name'       => "$fname $lname",
    'date'       => $date,
    'time'       => $time,
    'guests'     => $guests,
]);


// ══════════════════════════════════════════
//  HELPERS
// ══════════════════════════════════════════

function sanitise(string $v): string {
    return htmlspecialchars(strip_tags(trim($v)), ENT_QUOTES, 'UTF-8');
}

function respond(int $code, string $message, array $extra = []): never {
    http_response_code($code);
    echo json_encode(array_merge(['status' => $code, 'message' => $message], $extra));
    exit;
}

function buildGuestEmail(
    string $fname, string $lname,
    string $date,  string $time, int $guests,
    string $occasion, string $notes, int $id
): string {
    $formattedDate = date('l, F j, Y', strtotime($date));
    $occasionLine  = $occasion ? "<p><strong>Occasion:</strong> {$occasion}</p>" : '';
    $notesLine     = $notes    ? "<p><strong>Special requests:</strong> {$notes}</p>" : '';
    return <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"/></head>
<body style="font-family:Georgia,serif; background:#0E0B07; color:#F5EFE0; margin:0; padding:2rem;">
  <div style="max-width:520px; margin:0 auto; border:1px solid rgba(201,168,76,0.3); padding:3rem;">
    <h1 style="font-size:2rem; font-weight:300; color:#C9A84C; margin-bottom:0.5rem;">Lumière</h1>
    <p style="font-size:0.75rem; letter-spacing:0.2em; text-transform:uppercase; color:#8C7A5E; margin-bottom:2rem;">Fine Dining · Paris</p>
    <h2 style="font-weight:300; font-size:1.5rem; margin-bottom:1.5rem;">Your reservation is confirmed.</h2>
    <p>Dear {$fname},</p>
    <p style="line-height:1.8; color:#C9A84C; font-size:1.1rem;">We look forward to welcoming you.</p>
    <div style="border:1px solid rgba(201,168,76,0.3); padding:1.5rem; margin:2rem 0;">
      <p><strong>Booking Reference:</strong> #LUM{$id}</p>
      <p><strong>Name:</strong> {$fname} {$lname}</p>
      <p><strong>Date:</strong> {$formattedDate}</p>
      <p><strong>Time:</strong> {$time}</p>
      <p><strong>Guests:</strong> {$guests}</p>
      {$occasionLine}
      {$notesLine}
    </div>
    <p style="font-size:0.82rem; color:#8C7A5E; line-height:1.8;">
      To modify or cancel your reservation, please contact us at least 24 hours in advance.<br/>
      Tel: +33 1 42 96 00 00 &nbsp;|&nbsp; reservations@lumiere.com
    </p>
    <p style="margin-top:2rem; font-size:0.75rem; color:#8C7A5E;">12 Rue de Lumière, Paris 75008 · Mon–Sat 6pm–11pm</p>
  </div>
</body>
</html>
HTML;
}

function buildAdminEmail(
    string $fname, string $lname, string $email, string $phone,
    string $date,  string $time,  int $guests,
    string $occasion, string $notes, int $id
): string {
    $formattedDate = date('l, F j, Y', strtotime($date));
    $occasionLine  = $occasion ? "<tr><td><strong>Occasion</strong></td><td>{$occasion}</td></tr>" : '';
    $notesLine     = $notes    ? "<tr><td><strong>Notes</strong></td><td>{$notes}</td></tr>" : '';
    return <<<HTML
<!DOCTYPE html><html><body style="font-family:sans-serif;padding:1rem;">
<h2>New Reservation #{$id}</h2>
<table cellpadding="8" border="1" style="border-collapse:collapse;width:100%;max-width:500px;">
  <tr><td><strong>Name</strong></td><td>{$fname} {$lname}</td></tr>
  <tr><td><strong>Email</strong></td><td>{$email}</td></tr>
  <tr><td><strong>Phone</strong></td><td>{$phone}</td></tr>
  <tr><td><strong>Date</strong></td><td>{$formattedDate}</td></tr>
  <tr><td><strong>Time</strong></td><td>{$time}</td></tr>
  <tr><td><strong>Guests</strong></td><td>{$guests}</td></tr>
  {$occasionLine}
  {$notesLine}
</table>
</body></html>
HTML;
}
