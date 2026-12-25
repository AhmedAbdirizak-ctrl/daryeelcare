<?php
// pages/admin/schedules/delete.php — PART B · TASK 1
// DELETE: remove one working day (POST only with CSRF token).
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/auth.php';
require_role('admin');

// Only a POST form with a valid CSRF token may delete data.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/admin/schedules/index.php');
}
check_csrf();

$id = (int) ($_POST['id'] ?? 0);

// No other table points to doctor_schedules, so a real DELETE is safe here.
$stmt = $pdo->prepare('DELETE FROM doctor_schedules WHERE id = ?');
$stmt->execute([$id]);

if ($stmt->rowCount() > 0) {
    flash('success', 'The working day was removed from the schedule.');
} else {
    flash('error', 'Schedule not found.');
}

redirect('/pages/admin/schedules/index.php');
