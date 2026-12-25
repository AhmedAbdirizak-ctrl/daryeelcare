<?php
// pages/doctor/today.php — PART B · TASK 3
// READ: today's appointments of THIS doctor only, sorted by time.
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('doctor');

$doctorId = get_doctor_id($pdo, (int) $_SESSION['user_id']);
if (!$doctorId) {
    flash('error', 'Doctor profile not found. Please contact the clinic admin.');
    redirect('/pages/doctor/dashboard.php');
}

$today = date('Y-m-d');

// Only THIS doctor's appointments for today, sorted by time.
$stmt = $pdo->prepare(
    'SELECT a.id, a.patient_id, a.appointment_time, a.reason, a.status,
            u.full_name AS patient_name, u.phone AS patient_phone,
            v.id AS visit_id
     FROM appointments a
     JOIN patients p    ON p.id = a.patient_id
     JOIN users u       ON u.id = p.user_id
     LEFT JOIN visits v ON v.appointment_id = a.id
     WHERE a.doctor_id = ? AND a.appointment_date = ?
     ORDER BY a.appointment_time ASC'
);
$stmt->execute([$doctorId, $today]);
$appointments = $stmt->fetchAll();

// Small counts for today's summary strip.
$counts = ['booked' => 0, 'completed' => 0, 'cancelled' => 0, 'no_show' => 0];
foreach ($appointments as $a) {
    if (isset($counts[$a['status']])) {
        $counts[$a['status']]++;
    }
}

$pageTitle = "Today's appointments";
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Today's appointments</h1>
        <p class="muted" style="margin:4px 0 0;"><?= date('l, j F Y') ?></p>
    </div>
    <a class="btn btn-light" href="dashboard.php">Back to dashboard</a>
</div>

<div class="info-strip">
    <div><small>Total today</small><b><?= count($appointments) ?></b></div>
    <div><small>Waiting</small><b><?= $counts['booked'] ?></b></div>
    <div><small>Completed</small><b><?= $counts['completed'] ?></b></div>
    <div><small>No-show</small><b><?= $counts['no_show'] ?></b></div>
    <div><small>Cancelled</small><b><?= $counts['cancelled'] ?></b></div>
</div>

<div class="table-wrap">
    <table class="table">
        <tr>
            <th>Time</th>
            <th>Patient</th>
            <th>Reason</th>
            <th>Status</th>
            <th style="text-align:right;">Actions</th>
        </tr>
        <?php foreach ($appointments as $a): ?>
            <tr>
                <td><b><?= e(substr($a['appointment_time'], 0, 5)) ?></b></td>
                <td>
                    <b><?= e($a['patient_name']) ?></b><br>
                    <span class="muted"><?= e($a['patient_phone']) ?></span>
                </td>
                <td><?= e($a['reason'] ?: '—') ?></td>
                <td><span class="status status-<?= e($a['status']) ?>"><?= e(appointment_status_label($a['status'])) ?></span></td>
                <td>
                    <div class="row-actions-wrap">
                        <a class="btn btn-light btn-sm" href="history.php?patient=<?= (int) $a['patient_id'] ?>">History</a>

                        <?php if ($a['status'] === 'booked'): ?>
                            <a class="btn btn-primary btn-sm" href="visit.php?appointment=<?= (int) $a['id'] ?>">Record visit</a>
                            <form method="post" action="no-show.php" class="inline"
                                  onsubmit="return confirm('Mark this appointment as no-show?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="appointment_id" value="<?= (int) $a['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">No-show</button>
                            </form>
                        <?php elseif ($a['status'] === 'completed' && $a['visit_id']): ?>
                            <a class="btn btn-primary btn-sm" href="lab-result.php?visit=<?= (int) $a['visit_id'] ?>">Lab results</a>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$appointments): ?>
            <tr><td colspan="5" class="muted">You have no appointments scheduled for today.</td></tr>
        <?php endif; ?>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
