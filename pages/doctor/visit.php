<?php
// pages/doctor/visit.php — PART B · TASK 3
// CREATE: record a visit for one booked appointment of THIS doctor (BR-5).
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('doctor');

$doctorId = get_doctor_id($pdo, (int) $_SESSION['user_id']);
if (!$doctorId) {
    flash('error', 'Doctor profile not found.');
    redirect('/pages/doctor/dashboard.php');
}

$appointmentId = (int) ($_GET['appointment'] ?? $_POST['appointment_id'] ?? 0);

// Fetch the appointment only if it belongs to THIS doctor.
$stmt = $pdo->prepare(
    'SELECT a.id, a.patient_id, a.appointment_date, a.appointment_time, a.reason, a.status,
            u.full_name AS patient_name, u.phone AS patient_phone,
            v.id AS existing_visit_id
     FROM appointments a
     JOIN patients p    ON p.id = a.patient_id
     JOIN users u       ON u.id = p.user_id
     LEFT JOIN visits v ON v.appointment_id = a.id
     WHERE a.id = ? AND a.doctor_id = ?'
);
$stmt->execute([$appointmentId, $doctorId]);
$appointment = $stmt->fetch();

if (!$appointment) {
    flash('error', 'Appointment not found.');
    redirect('/pages/doctor/today.php');
}

// BR-5: a visit can be recorded only for a booked appointment, and only once.
if ($appointment['status'] !== 'booked' || $appointment['existing_visit_id']) {
    flash('error', 'A visit can only be recorded once for a booked appointment.');
    redirect('/pages/doctor/today.php');
}

$errors = [];
$old = [
    'diagnosis'    => '',
    'prescription' => '',
    'notes'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach ($old as $key => $v) {
        $old[$key] = trim($_POST[$key] ?? '');
    }

    if (mb_strlen($old['diagnosis']) < 2) {
        $errors[] = 'Please enter a diagnosis.';
    } elseif (mb_strlen($old['diagnosis']) > 255) {
        $errors[] = 'Diagnosis must be 255 characters or fewer.';
    }

    // Save in ONE transaction: UPDATE appointment to completed + INSERT visit (all or nothing).
    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'UPDATE appointments
                 SET status = ?
                 WHERE id = ? AND doctor_id = ? AND status = ?'
            );
            $stmt->execute(['completed', $appointmentId, $doctorId, 'booked']);

            if ($stmt->rowCount() !== 1) {
                $pdo->rollBack();
                flash('error', 'This appointment is no longer booked.');
                redirect('/pages/doctor/today.php');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO visits (appointment_id, diagnosis, prescription, notes)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([
                $appointmentId,
                $old['diagnosis'],
                $old['prescription'] !== '' ? $old['prescription'] : null,
                $old['notes'] !== '' ? $old['notes'] : null,
            ]);

            $pdo->commit();
            flash('success', 'Visit saved for ' . $appointment['patient_name'] . '. You can now add lab results from Today\'s appointments.');
            redirect('/pages/doctor/today.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                $errors[] = 'A visit has already been recorded for this appointment.';
            } else {
                $errors[] = 'Could not save the visit. Please try again.';
            }
        }
    }
}

$pageTitle = 'Record a visit';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card form-card" style="max-width:680px;">
    <div class="page-head" style="margin-bottom:14px;">
        <h1>Record a visit</h1>
        <a class="btn btn-light btn-sm" href="history.php?patient=<?= (int) $appointment['patient_id'] ?>">Patient history</a>
    </div>

    <div class="info-strip">
        <div><small>Patient</small><b><?= e($appointment['patient_name']) ?></b></div>
        <div><small>Date &amp; time</small><b><?= e($appointment['appointment_date']) ?> · <?= e(substr($appointment['appointment_time'], 0, 5)) ?></b></div>
        <div><small>Reason</small><b><?= e($appointment['reason'] ?: '—') ?></b></div>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error"><ul>
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul></div>
    <?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="appointment_id" value="<?= (int) $appointment['id'] ?>">

        <label>Diagnosis
            <input type="text" name="diagnosis" value="<?= e($old['diagnosis']) ?>" maxlength="255"
                   placeholder="e.g. Malaria (uncomplicated)" required autofocus>
        </label>
        <label>Prescription
            <textarea name="prescription" rows="3" placeholder="e.g. Artemether-Lumefantrine 20/120mg twice daily for 3 days"><?= e($old['prescription']) ?></textarea>
        </label>
        <label>Doctor notes
            <textarea name="notes" rows="3" placeholder="Optional follow-up advice or observations"><?= e($old['notes']) ?></textarea>
        </label>
        <button type="submit" class="btn btn-primary">Save visit &amp; mark completed</button>
        <a class="btn btn-light" href="today.php">Cancel</a>
    </form>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
