<?php
// pages/patient/my-appointments.php — PART B · TASK 2
// READ: the logged-in patient's upcoming and past appointments.
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('patient');

$patientId = get_patient_id($pdo, (int) $_SESSION['user_id']);
if (!$patientId) {
    flash('error', 'Patient profile not found. Please contact the clinic.');
    redirect('/pages/patient/dashboard.php');
}

// Fetch only THIS patient's appointments.
$stmt = $pdo->prepare(
    'SELECT a.id, a.appointment_date, a.appointment_time, a.reason, a.status, a.cancel_reason,
            u.full_name AS doctor_name, dep.name AS department_name,
            v.id AS visit_id
     FROM appointments a
     JOIN doctors d       ON d.id = a.doctor_id
     JOIN users u         ON u.id = d.user_id
     JOIN departments dep ON dep.id = d.department_id
     LEFT JOIN visits v   ON v.appointment_id = a.id
     WHERE a.patient_id = ?
     ORDER BY a.appointment_date DESC, a.appointment_time DESC'
);
$stmt->execute([$patientId]);
$allAppointments = $stmt->fetchAll();

// Split into upcoming (booked & in the future) and past/other.
$now = time();
$upcoming = [];
$past = [];

foreach ($allAppointments as $appt) {
    $apptTime = strtotime($appt['appointment_date'] . ' ' . $appt['appointment_time']);
    if ($appt['status'] === 'booked' && $apptTime > $now) {
        $upcoming[] = $appt;
    } else {
        $past[] = $appt;
    }
}

// Sort upcoming soonest first.
usort($upcoming, function ($a, $b) {
    return strcmp($a['appointment_date'] . ' ' . $a['appointment_time'], $b['appointment_date'] . ' ' . $b['appointment_time']);
});

$pageTitle = 'My appointments';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>My appointments</h1>
        <p class="muted" style="margin:4px 0 0;">View upcoming visits, cancel before the appointment time, or review past bookings.</p>
    </div>
    <a class="btn btn-primary" href="book.php">+ Book appointment</a>
</div>

<h2 class="section-subhead" style="margin-top:8px;">Upcoming appointments</h2>
<div class="table-wrap">
    <table class="table">
        <tr>
            <th>Date &amp; time</th>
            <th>Doctor</th>
            <th>Department</th>
            <th>Reason</th>
            <th>Status</th>
            <th style="text-align:right;">Cancel</th>
        </tr>
        <?php foreach ($upcoming as $a): ?>
            <tr>
                <td>
                    <b><?= e($a['appointment_date']) ?></b><br>
                    <span class="muted"><?= e(substr($a['appointment_time'], 0, 5)) ?></span>
                </td>
                <td><?= e($a['doctor_name']) ?></td>
                <td><?= e($a['department_name']) ?></td>
                <td><?= e($a['reason'] ?: '—') ?></td>
                <td><span class="status status-<?= e($a['status']) ?>"><?= e(appointment_status_label($a['status'])) ?></span></td>
                <td>
                    <form method="post" action="cancel.php" class="cancel-form"
                          onsubmit="return confirm('Cancel this appointment? The time slot will become free again.')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                        <input type="text" name="cancel_reason" maxlength="255" placeholder="Reason for cancelling" required>
                        <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$upcoming): ?>
            <tr><td colspan="6" class="muted">You have no upcoming appointments. <a href="book.php">Book one now</a>.</td></tr>
        <?php endif; ?>
    </table>
</div>

<h2 class="section-subhead">Past &amp; cancelled appointments</h2>
<div class="table-wrap">
    <table class="table">
        <tr>
            <th>Date &amp; time</th>
            <th>Doctor</th>
            <th>Department</th>
            <th>Reason</th>
            <th>Status</th>
            <th>Details</th>
        </tr>
        <?php foreach ($past as $a): ?>
            <tr>
                <td>
                    <b><?= e($a['appointment_date']) ?></b><br>
                    <span class="muted"><?= e(substr($a['appointment_time'], 0, 5)) ?></span>
                </td>
                <td><?= e($a['doctor_name']) ?></td>
                <td><?= e($a['department_name']) ?></td>
                <td><?= e($a['reason'] ?: '—') ?></td>
                <td><span class="status status-<?= e($a['status']) ?>"><?= e(appointment_status_label($a['status'])) ?></span></td>
                <td>
                    <?php if ($a['status'] === 'cancelled' && $a['cancel_reason']): ?>
                        <span class="muted">Reason: <?= e($a['cancel_reason']) ?></span>
                    <?php elseif ($a['status'] === 'completed' && $a['visit_id']): ?>
                        <a class="btn btn-light btn-sm" href="history.php">View visit</a>
                    <?php else: ?>
                        <span class="muted">—</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$past): ?>
            <tr><td colspan="6" class="muted">No past appointments yet.</td></tr>
        <?php endif; ?>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
