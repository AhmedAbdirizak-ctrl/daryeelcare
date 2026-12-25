<?php
// pages/patient/history.php — PART B · TASK 2 & TASK 5
// READ: the logged-in patient's past visits and any attached lab results.
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('patient');

$patientId = get_patient_id($pdo, (int) $_SESSION['user_id']);
if (!$patientId) {
    flash('error', 'Patient profile not found. Please contact the clinic.');
    redirect('/pages/patient/dashboard.php');
}

// Only THIS patient's visits (JOIN visits -> appointments -> doctors -> users -> departments).
$stmt = $pdo->prepare(
    'SELECT v.id, v.diagnosis, v.prescription, v.notes, v.created_at,
            a.appointment_date, a.appointment_time, a.reason,
            u.full_name AS doctor_name, dep.name AS department_name
     FROM visits v
     JOIN appointments a  ON a.id = v.appointment_id
     JOIN doctors d       ON d.id = a.doctor_id
     JOIN users u         ON u.id = d.user_id
     JOIN departments dep ON dep.id = d.department_id
     WHERE a.patient_id = ?
     ORDER BY a.appointment_date DESC, a.appointment_time DESC'
);
$stmt->execute([$patientId]);
$visits = $stmt->fetchAll();

// Task 5: load lab results for all of this patient's visits.
$labsByVisit = [];
if ($visits) {
    $visitIds = array_map('intval', array_column($visits, 'id'));
    $placeholders = implode(',', array_fill(0, count($visitIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, visit_id, test_name, result, file_path, created_at
         FROM lab_results
         WHERE visit_id IN ($placeholders)
         ORDER BY created_at DESC"
    );
    $stmt->execute($visitIds);
    foreach ($stmt->fetchAll() as $lab) {
        $labsByVisit[(int) $lab['visit_id']][] = $lab;
    }
}

$pageTitle = 'My history';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>My visit history</h1>
        <p class="muted" style="margin:4px 0 0;">Your diagnoses, prescriptions, doctor notes and lab results.</p>
    </div>
    <a class="btn btn-light" href="my-appointments.php">My appointments</a>
</div>

<?php if (!$visits): ?>
    <div class="card">
        <p class="muted" style="margin:0;">You do not have any completed visit records yet.</p>
    </div>
<?php else: ?>
    <div class="visit-list">
        <?php foreach ($visits as $v): ?>
            <?php $labs = $labsByVisit[(int) $v['id']] ?? []; ?>
            <article class="card visit-card">
                <div class="visit-head">
                    <div>
                        <h3><?= e($v['appointment_date']) ?> · <?= e(substr($v['appointment_time'], 0, 5)) ?></h3>
                        <small><?= e($v['doctor_name']) ?> · <?= e($v['department_name']) ?></small>
                    </div>
                    <span class="status status-completed">Completed</span>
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
