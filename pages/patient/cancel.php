<?php
// pages/patient/cancel.php — PART B · TASK 2
// UPDATE: cancel one upcoming appointment with a reason (POST only with CSRF token).
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('patient');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/patient/my-appointments.php');
}
check_csrf();

$patientId    = get_patient_id($pdo, (int) $_SESSION['user_id']);
$id           = (int) ($_POST['id'] ?? 0);
$cancelReason = trim($_POST['cancel_reason'] ?? '');

if (!$patientId) {
    flash('error', 'Patient profile not found.');
    redirect('/pages/patient/my-appointments.php');
}

if (mb_strlen($cancelReason) < 3) {
    flash('error', 'Please enter a short reason for cancelling (at least 3 letters).');
    redirect('/pages/patient/my-appointments.php');
}
if (mb_strlen($cancelReason) > 255) {
    flash('error', 'Cancel reason must be 255 characters or fewer.');
    redirect('/pages/patient/my-appointments.php');
}

// BR-4: verify the appointment belongs to THIS patient and is still booked in the future.
$stmt = $pdo->prepare(
    'SELECT id, appointment_date, appointment_time, status
     FROM appointments
     WHERE id = ? AND patient_id = ?'
);
$stmt->execute([$id, $patientId]);
$appointment = $stmt->fetch();

if (!$appointment) {
    flash('error', 'Appointment not found.');
    redirect('/pages/patient/my-appointments.php');
}

if ($appointment['status'] !== 'booked') {
    flash('error', 'Only booked appointments can be cancelled.');
    redirect('/pages/patient/my-appointments.php');
}

$appointmentTimestamp = strtotime($appointment['appointment_date'] . ' ' . $appointment['appointment_time']);
if ($appointmentTimestamp <= time()) {
    flash('error', 'You can only cancel an appointment before its start time.');
    redirect('/pages/patient/my-appointments.php');
}

// BR-6: set status = 'cancelled' and slot_active = NULL so the time slot becomes free again.
$stmt = $pdo->prepare(
    'UPDATE appointments
     SET status = ?, cancel_reason = ?, slot_active = NULL
     WHERE id = ? AND patient_id = ? AND status = ?'
);
$stmt->execute(['cancelled', $cancelReason, $id, $patientId, 'booked']);

if ($stmt->rowCount() > 0) {
    flash('success', 'Your appointment was cancelled and the time slot is now free again.');
} else {
    flash('error', 'Could not cancel the appointment. Please try again.');
}

redirect('/pages/patient/my-appointments.php');
