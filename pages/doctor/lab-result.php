<?php
// pages/doctor/lab-result.php — PART B · TASK 5
// CREATE: add a lab test (name, result, optional safe PDF/photo upload) to a visit.
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('doctor');

// Upload check 1 (who): logged-in doctor who owns THIS visit.
$doctorId = get_doctor_id($pdo, (int) $_SESSION['user_id']);
if (!$doctorId) {
    flash('error', 'Doctor profile not found.');
    redirect('/pages/doctor/dashboard.php');
}

$visitId = (int) ($_GET['visit'] ?? $_POST['visit_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT v.id, v.diagnosis, a.patient_id, a.appointment_date, a.appointment_time,
            u.full_name AS patient_name
     FROM visits v
     JOIN appointments a ON a.id = v.appointment_id
     JOIN patients p     ON p.id = a.patient_id
     JOIN users u        ON u.id = p.user_id
     WHERE v.id = ? AND a.doctor_id = ?'
);
$stmt->execute([$visitId, $doctorId]);
$visit = $stmt->fetch();

if (!$visit) {
    flash('error', 'Visit not found or you do not have permission to access it.');
    redirect('/pages/doctor/today.php');
}

$errors = [];
$old = ['test_name' => '', 'result' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $old['test_name'] = trim($_POST['test_name'] ?? '');
    $old['result']    = trim($_POST['result'] ?? '');

    if (mb_strlen($old['test_name']) < 2) {
        $errors[] = 'Enter the lab test name (at least 2 letters).';
    } elseif (mb_strlen($old['test_name']) > 100) {
        $errors[] = 'Test name must be 100 characters or fewer.';
    }
    if (mb_strlen($old['result']) > 255) {
        $errors[] = 'Result must be 255 characters or fewer.';
    }

    $savedFileName = null;
    $savedFilePath = null;

    // Optional file upload — follows the 5 safe upload checks (Chapter 7 Part 4):
    // 1. Who (checked above: doctor owns this visit)
    // 2. Size (max 5 MB)
    // 3. Real type (finfo MIME check, not browser extension)
    // 4. New random file name
    // 5. Safe uploads/ folder (with .htaccess disabling PHP execution)
    if (isset($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['file'];
        $maxBytes = 5 * 1024 * 1024; // 5 MB

        $allowedTypes = [
            'application/pdf' => 'pdf',
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
        ];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
                $errors[] = 'The file is too large. Maximum size is 5 MB.';
            } else {
                $errors[] = 'File upload failed. Please try again.';
            }
        } elseif (!is_uploaded_file($file['tmp_name'])) {
            $errors[] = 'Invalid uploaded file.';
        } elseif ($file['size'] <= 0 || $file['size'] > $maxBytes) {
            $errors[] = 'The file must be smaller than 5 MB.';
        } else {
            // Check 3: inspect the real content type of the file.
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($file['tmp_name']);

            if (!isset($allowedTypes[$mime])) {
                $errors[] = 'Only PDF, JPG, PNG or WebP files are allowed.';
            } else {
                // Check 4: create a brand-new random file name.
                $ext = $allowedTypes[$mime];
                $savedFileName = bin2hex(random_bytes(16)) . '.' . $ext;

                // Check 5: save inside the safe uploads/ folder.
                $uploadDir = __DIR__ . '/../../uploads';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $savedFilePath = $uploadDir . '/' . $savedFileName;
            }
        }
    }

    if (!$errors) {
        if ($savedFilePath !== null) {
            if (!move_uploaded_file($_FILES['file']['tmp_name'], $savedFilePath)) {
                $errors[] = 'Could not save the uploaded file. Please try again.';
            }
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO lab_results (visit_id, test_name, result, file_path)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([
                $visitId,
                $old['test_name'],
                $old['result'] !== '' ? $old['result'] : null,
                $savedFileName,
            ]);
            flash('success', 'Lab result "' . $old['test_name'] . '" was added.');
            redirect('/pages/doctor/lab-result.php?visit=' . $visitId);
        } catch (PDOException $e) {
            // Remove orphan file if DB insert failed.
            if ($savedFilePath !== null && is_file($savedFilePath)) {
                @unlink($savedFilePath);
            }
            $errors[] = 'Could not save the lab result. Please try again.';
        }
    }
}

// Fetch lab results already saved for this visit.
$stmt = $pdo->prepare(
    'SELECT id, test_name, result, file_path, created_at
     FROM lab_results
     WHERE visit_id = ?
     ORDER BY created_at DESC'
);
$stmt->execute([$visitId]);
$labs = $stmt->fetchAll();

$pageTitle = 'Lab results';
require __DIR__ . '/../../includes/header.php';
?>
<div class="card form-card" style="max-width:720px;">
    <div class="page-head" style="margin-bottom:14px;">
        <h1>Lab results</h1>
        <div class="row-actions">
            <a class="btn btn-light btn-sm" href="history.php?patient=<?= (int) $visit['patient_id'] ?>">Patient history</a>
            <a class="btn btn-light btn-sm" href="today.php">Back to today</a>
        </div>
    </div>

    <div class="info-strip">
        <div><small>Patient</small><b><?= e($visit['patient_name']) ?></b></div>
        <div><small>Visit date</small><b><?= e($visit['appointment_date']) ?> · <?= e(substr($visit['appointment_time'], 0, 5)) ?></b></div>
        <div><small>Diagnosis</small><b><?= e($visit['diagnosis']) ?></b></div>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error"><ul>
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="visit_id" value="<?= (int) $visit['id'] ?>">

        <label>Test name
            <input type="text" name="test_name" value="<?= e($old['test_name']) ?>" maxlength="100"
                   placeholder="e.g. Malaria RDT, Blood sugar, CBC" required>
        </label>
        <label>Result summary
            <input type="text" name="result" value="<?= e($old['result']) ?>" maxlength="255"
                   placeholder="e.g. Positive / Normal (92 mg/dL)">
        </label>
        <label>Report file (optional — PDF, JPG, PNG or WebP, max 5 MB)
            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp">
        </label>
        <button type="submit" class="btn btn-primary">Add lab result</button>
    </form>

    <?php if ($labs): ?>
        <div class="lab-section">
            <h4>Saved lab results for this visit (<?= count($labs) ?>)</h4>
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
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
