<?php
// pages/doctor/history.php — PART B · TASK 3
// READ: past visits of one patient who has an appointment with THIS doctor.
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('doctor');

$doctorId = get_doctor_id($pdo, (int) $_SESSION['user_id']);
if (!$doctorId) {
    flash('error', 'Doctor profile not found.');
    redirect('/pages/doctor/dashboard.php');
}

$patientId = (int) ($_GET['patient'] ?? 0);

// Privacy check: only allow viewing a patient who has at least one appointment with THIS doctor.
$stmt = $pdo->prepare(
    'SELECT p.id, p.gender, p.date_of_birth, p.address, u.full_name, u.phone
     FROM patients p
     JOIN users u ON u.id = p.user_id
     WHERE p.id = ?
       AND EXISTS (
           SELECT 1 FROM appointments a
           WHERE a.patient_id = p.id AND a.doctor_id = ?
       )'
);
$stmt->execute([$patientId, $doctorId]);
$patient = $stmt->fetch();

if (!$patient) {
    flash('error', 'Patient not found or you do not have permission to view this patient.');
    redirect('/pages/doctor/today.php');
}

// Fetch this doctor's recorded visits for this patient.
$stmt = $pdo->prepare(
    'SELECT v.id, v.diagnosis, v.prescription, v.notes, v.created_at,
            a.appointment_date, a.appointment_time, a.reason
     FROM visits v
     JOIN appointments a ON a.id = v.appointment_id
     WHERE a.patient_id = ? AND a.doctor_id = ?
     ORDER BY a.appointment_date DESC, a.appointment_time DESC'
);
$stmt->execute([$patientId, $doctorId]);
$visits = $stmt->fetchAll();

// Load lab results for those visits.
$labsByVisit = [];
if ($visits) {
    $visitIds = array_map('intval', array_column($visits, 'id'));
    $placeholders = implode(',', array_fill(0, count($visitIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, visit_id, test_name, result, file_path
         FROM lab_results
         WHERE visit_id IN ($placeholders)
         ORDER BY created_at DESC"
    );
    $stmt->execute($visitIds);
    foreach ($stmt->fetchAll() as $lab) {
        $labsByVisit[(int) $lab['visit_id']][] = $lab;
    }
}

$pageTitle = 'Patient history';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Patient history</h1>
        <p class="muted" style="margin:4px 0 0;">Past visits recorded with you for <?= e($patient['full_name']) ?>.</p>
    </div>
    <a class="btn btn-light" href="today.php">Back to today</a>
</div>

<div class="info-strip">
    <div><small>Patient</small><b><?= e($patient['full_name']) ?></b></div>
    <div><small>Phone</small><b><?= e($patient['phone']) ?></b></div>
    <div><small>Gender</small><b><?= e(ucfirst($patient['gender'])) ?></b></div>
    <div><small>Date of birth</small><b><?= e($patient['date_of_birth'] ?: '—') ?></b></div>
    <div><small>Address</small><b><?= e($patient['address'] ?: '—') ?></b></div>
</div>

<?php if (!$visits): ?>
    <div class="card">
        <p class="muted" style="margin:0;">No past visits have been recorded for this patient yet.</p>
    </div>
<?php else: ?>
    <div class="visit-list">
        <?php foreach ($visits as $v): ?>
            <?php $labs = $labsByVisit[(int) $v['id']] ?? []; ?>
            <article class="card visit-card">
                <div class="visit-head">
                    <div>
                        <h3><?= e($v['appointment_date']) ?> · <?= e(substr($v['appointment_time'], 0, 5)) ?></h3>
                        <small>Reason: <?= e($v['reason'] ?: '—') ?></small>
                    </div>
                    <a class="btn btn-light btn-sm" href="lab-result.php?visit=<?= (int) $v['id'] ?>">+ Add / view lab results</a>
                </div>

                <div class="visit-grid">
                    <div>
                        <strong>Diagnosis</strong>
                        <p><?= e($v['diagnosis']) ?></p>
                    </div>
                    <div>
                        <strong>Prescription</strong>
                        <p><?= e($v['prescription'] ?: '—') ?></p>
                    </div>
                    <div>
                        <strong>Notes</strong>
                        <p><?= e($v['notes'] ?: '—') ?></p>
                    </div>
                </div>

                <?php if ($labs): ?>
                    <div class="lab-section">
                        <h4>Lab results (<?= count($labs) ?>)</h4>
                        <div class="lab-list">
                            <?php foreach ($labs as $lab): ?>
                                <div class="lab-item">
                                    <div>
                                        <b><?= e($lab['test_name']) ?></b>
                                        <?php if ($lab['result'] !== null && $lab['result'] !== ''): ?>
                                            <span class="lab-result-text">— <?= e($lab['result']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($lab['file_path'])): ?>
                                        <a class="btn btn-light btn-sm"
                                           href="<?= BASE_URL ?>/uploads/<?= rawurlencode(basename($lab['file_path'])) ?>"
                                           target="_blank" rel="noopener">
                                            View file
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
