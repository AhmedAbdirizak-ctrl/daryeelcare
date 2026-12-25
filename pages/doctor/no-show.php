<?php
// pages/doctor/no-show.php — PART B · TASK 3
// UPDATE: mark a booked appointment of THIS doctor as no_show (POST only with CSRF token).
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('doctor');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/doctor/today.php');
}
check_csrf();

$doctorId = get_doctor_id($pdo, (int) $_SESSION['user_id']);
if (!$doctorId) {
    flash('error', 'Doctor profile not found.');
    redirect('/pages/doctor/today.php');
}

$appointmentId = (int) ($_POST['appointment_id'] ?? $_POST['id'] ?? 0);

// Only allow marking THIS doctor's still-booked appointment as no_show.
$stmt = $pdo->prepare(
    'UPDATE appointments
     SET status = ?
     WHERE id = ? AND doctor_id = ? AND status = ?'
);
$stmt->execute(['no_show', $appointmentId, $doctorId, 'booked']);

if ($stmt->rowCount() > 0) {
    flash('success', 'Appointment marked as no-show.');
} else {
    flash('error', 'Only your booked appointments can be marked as no-show.');
}

redirect('/pages/doctor/today.php');
