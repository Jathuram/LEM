<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/pdf_invoice.php';

$user = current_user();
if (!$user) {
    http_response_code(403);
    render_403();
    exit;
}

if (!isset($_GET['id']) || !ctype_digit((string)$_GET['id'])) {
    http_response_code(404);
    exit('Invoice not found.');
}

$bookingId = (int)$_GET['id'];
$pdo = db();

$stmt = $pdo->prepare(
    'SELECT b.*, u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
            e.event_date, e.location, e.guest_count, e.notes, et.name AS event_type_name
     FROM bookings b
     INNER JOIN users u ON u.id = b.user_id
     INNER JOIN events e ON e.id = b.event_id
     INNER JOIN event_types et ON et.id = e.event_type_id
     WHERE b.id = ?
     LIMIT 1'
);
$stmt->execute([$bookingId]);
$booking = $stmt->fetch();

if (!$booking) {
    http_response_code(404);
    exit('Invoice not found.');
}

// Enforce ownership (only booking owner or admin may access invoice)
if ($user['role'] !== 'admin' && (int)$booking['user_id'] !== (int)$user['id']) {
    http_response_code(403);
    render_403();
    exit;
}

$iStmt = $pdo->prepare('SELECT * FROM booking_items WHERE booking_id = ? ORDER BY mode ASC, id ASC');
$iStmt->execute([$bookingId]);
$items = $iStmt->fetchAll();

$studio = [
    'site_name'        => setting('site_name', 'EMS'),
    'contact_location' => setting('contact_location', 'Colombo & Islandwide, Sri Lanka'),
    'contact_phone'    => setting('contact_phone', '+94 11 234 5678'),
    'contact_email'    => setting('contact_email', 'concierge@aurelia.test'),
];

$builder = new SimplePdfInvoice();
$pdfData = $builder->buildInvoice($booking, $items, $studio);

$safeRef = preg_replace('/[^A-Za-z0-9\-]/', '', (string)$booking['reference']) ?: (string)$bookingId;
$filename = 'EMS-Invoice-' . $safeRef . '.pdf';
$disposition = isset($_GET['download']) ? 'attachment' : 'inline';

header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdfData));
header('X-Content-Type-Options: nosniff');
echo $pdfData;
exit;
