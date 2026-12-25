<?php
// pages/patient/book.php — PART B · TASK 2
// CREATE: the patient chooses a department, doctor and date, sees only free times, and books one.
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('patient');

$patientId = get_patient_id($pdo, (int) $_SESSION['user_id']);
if (!$patientId) {
    flash('error', 'Patient profile not found. Please contact the clinic.');
    redirect('/pages/patient/dashboard.php');
}

// Date limits for BR-3: only in the future, at most 30 days ahead.
$today   = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+30 days'));

// Helper: calculate all free future time slots for one doctor on one date (BR-1, BR-2, BR-3).
function get_free_slots(PDO $pdo, int $doctorId, string $date): array
{
    $day = (int) date('N', strtotime($date)); // 1 = Monday ... 7 = Sunday
    $stmt = $pdo->prepare(
        'SELECT start_time, end_time, slot_minutes
         FROM doctor_schedules
         WHERE doctor_id = ? AND day_of_week = ?'
    );
    $stmt->execute([$doctorId, $day]);
    $schedule = $stmt->fetch();

    if (!$schedule) {
        return ['schedule' => null, 'slots' => []];
    }

    // Which times are already actively booked?
    $stmt = $pdo->prepare(
        'SELECT appointment_time
         FROM appointments
         WHERE doctor_id = ? AND appointment_date = ? AND slot_active = 1'
    );
    $stmt->execute([$doctorId, $date]);
    $taken = array_map(
        fn($t) => substr($t, 0, 5),
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );

    // Build every slot from start_time to end_time, keeping only free future slots.
    $slots = [];
    $step  = max(5, (int) $schedule['slot_minutes']) * 60;
    $time  = strtotime($date . ' ' . $schedule['start_time']);
    $end   = strtotime($date . ' ' . $schedule['end_time']);
    $now   = time();

    while ($time < $end) {
        $label = date('H:i', $time);
        if (!in_array($label, $taken, true) && $time > $now) {
            $slots[] = $label;
        }
        $time += $step;
    }

    return ['schedule' => $schedule, 'slots' => $slots];
}

// Helper: validate a YYYY-MM-DD date strictly.
function is_valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

// Active departments for the first drop-down.
$departments = $pdo->query(
    'SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name'
)->fetchAll();

// Read Part 1 GET values (or keep them if POST had a validation error).
$departmentId = (int) ($_POST['department_id'] ?? $_GET['department_id'] ?? 0);
$doctorId     = (int) ($_POST['doctor_id']     ?? $_GET['doctor_id']     ?? 0);
$date         = trim($_POST['appointment_date'] ?? $_GET['date']         ?? '');
$reason       = trim($_POST['reason'] ?? '');
$chosenTime   = trim($_POST['appointment_time'] ?? '');

// Active doctors (filtered by selected department when one is chosen).
if ($departmentId > 0) {
    $stmt = $pdo->prepare(
        'SELECT d.id, d.department_id, u.full_name, dep.name AS department_name
         FROM doctors d
         JOIN users u         ON u.id = d.user_id
         JOIN departments dep ON dep.id = d.department_id
         WHERE u.is_active = 1 AND dep.is_active = 1 AND d.department_id = ?
         ORDER BY u.full_name'
    );
    $stmt->execute([$departmentId]);
    $doctors = $stmt->fetchAll();
} else {
    $doctors = $pdo->query(
        'SELECT d.id, d.department_id, u.full_name, dep.name AS department_name
         FROM doctors d
         JOIN users u         ON u.id = d.user_id
         JOIN departments dep ON dep.id = d.department_id
         WHERE u.is_active = 1 AND dep.is_active = 1
         ORDER BY u.full_name'
    )->fetchAll();
}

$errors = [];

// PART 2: handle booking submission (POST).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    // Re-check doctor exists, is active, and belongs to an active department.
    $stmt = $pdo->prepare(
        'SELECT d.id, d.department_id, u.full_name
         FROM doctors d
         JOIN users u         ON u.id = d.user_id
         JOIN departments dep ON dep.id = d.department_id
         WHERE d.id = ? AND u.is_active = 1 AND dep.is_active = 1'
    );
    $stmt->execute([$doctorId]);
    $selectedDoctor = $stmt->fetch();

    if (!$selectedDoctor) {
        $errors[] = 'Please choose an active doctor.';
    } else {
        $departmentId = (int) $selectedDoctor['department_id'];
    }

    // Re-check BR-3: date must be today..+30 days.
    if (!is_valid_date($date)) {
        $errors[] = 'Please choose a valid appointment date.';
    } elseif ($date < $today) {
        $errors[] = 'You can only book an appointment in the future.';
    } elseif ($date > $maxDate) {
        $errors[] = 'You can only book up to 30 days ahead.';
    }

    // Re-check reason length.
    if ($reason === '') {
        $errors[] = 'Please write a short reason for your visit.';
    } elseif (mb_strlen($reason) > 255) {
        $errors[] = 'Reason must be 255 characters or fewer.';
    }

    // Re-check BR-1 and BR-3 on the server for the chosen time (users can edit HTML values).
    if (!$errors) {
        $timeObj = DateTime::createFromFormat('H:i', $chosenTime);
        if (!$timeObj || $timeObj->format('H:i') !== $chosenTime) {
            $errors[] = 'Please choose one of the available appointment times.';
        } else {
            $availability = get_free_slots($pdo, $doctorId, $date);
            if (!$availability['schedule']) {
                $errors[] = 'This doctor does not work on ' . day_name((int) date('N', strtotime($date))) . '.';
            } elseif (!in_array($chosenTime, $availability['slots'], true)) {
                $errors[] = 'That time slot is no longer available or is not in the future. Please pick another time.';
            }
        }
    }

    // Save booking; MySQL UNIQUE constraint stops double bookings (BR-2).
    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, reason, status, slot_active)
                 VALUES (?, ?, ?, ?, ?, ?, 1)'
            );
            $stmt->execute([
                $patientId,
                $doctorId,
                $date,
                $chosenTime . ':00',
                $reason,
                'booked',
            ]);
            flash('success', 'Your appointment with ' . $selectedDoctor['full_name'] . ' on ' . $date . ' at ' . $chosenTime . ' is booked.');
            redirect('/pages/patient/my-appointments.php');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = 'Sorry, that time slot was just booked by another patient. Please pick a different time.';
            } else {
                $errors[] = 'Could not save your appointment. Please try again.';
            }
        }
    }
}

// Compute free slots when doctor and date are chosen for Part 1 display.
$showSlots = false;
$selectedDoctorInfo = null;
$schedule = null;
$freeSlots = [];
$searchError = '';

if ($doctorId > 0 && $date !== '') {
    $stmt = $pdo->prepare(
        'SELECT d.id, d.department_id, u.full_name, dep.name AS department_name
         FROM doctors d
         JOIN users u         ON u.id = d.user_id
         JOIN departments dep ON dep.id = d.department_id
         WHERE d.id = ? AND u.is_active = 1 AND dep.is_active = 1'
    );
    $stmt->execute([$doctorId]);
    $selectedDoctorInfo = $stmt->fetch();

    if (!$selectedDoctorInfo) {
        $searchError = 'Selected doctor is not available.';
    } elseif (!is_valid_date($date)) {
        $searchError = 'Please choose a valid date.';
    } elseif ($date < $today) {
        $searchError = 'You can only book an appointment in the future.';
    } elseif ($date > $maxDate) {
        $searchError = 'You can only book up to 30 days ahead.';
    } else {
        $departmentId = (int) $selectedDoctorInfo['department_id'];
        $availability = get_free_slots($pdo, $doctorId, $date);
        $schedule     = $availability['schedule'];
        $freeSlots    = $availability['slots'];
        $showSlots    = true;
    }
}

$pageTitle = 'Book an appointment';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Book an appointment</h1>
        <p class="muted" style="margin:4px 0 0;">Choose a department, doctor and date (up to 30 days ahead) to see free times.</p>
    </div>
    <a class="btn btn-light" href="my-appointments.php">My appointments</a>
</div>

<div class="card book-card">
    <h2>1. Choose doctor and date</h2>
    <form method="get" action="book.php" id="filterForm">
        <div class="grid3-form">
            <label>Department
                <select name="department_id" onchange="document.getElementById('doctorSelect').value=''; this.form.submit();">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $dep): ?>
                        <option value="<?= (int) $dep['id'] ?>" <?= $departmentId === (int) $dep['id'] ? 'selected' : '' ?>>
                            <?= e($dep['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Doctor
                <select name="doctor_id" id="doctorSelect" required>
                    <option value="">Choose doctor…</option>
                    <?php foreach ($doctors as $doc): ?>
                        <option value="<?= (int) $doc['id'] ?>" <?= $doctorId === (int) $doc['id'] ? 'selected' : '' ?>>
                            <?= e($doc['full_name']) ?><?= $departmentId === 0 ? ' (' . e($doc['department_name']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Date
                <input type="date" name="date" value="<?= e($date) ?>" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" required>
            </label>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Show free times</button>
            <?php if ($departmentId || $doctorId || $date): ?>
                <a class="btn btn-light" href="book.php">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ($errors): ?>
    <div class="card book-card" style="padding:18px 24px;">
        <div class="alert alert-error" style="margin:0;"><ul>
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul></div>
    </div>
<?php endif; ?>

<?php if ($searchError): ?>
    <div class="card book-card" style="padding:18px 24px;">
        <div class="alert alert-error" style="margin:0;"><?= e($searchError) ?></div>
    </div>
<?php endif; ?>

<?php if ($showSlots && $selectedDoctorInfo): ?>
    <div class="card book-card">
        <h2>2. Pick a free time</h2>
        <div class="info-strip">
            <div><small>Doctor</small><b><?= e($selectedDoctorInfo['full_name']) ?></b></div>
            <div><small>Department</small><b><?= e($selectedDoctorInfo['department_name']) ?></b></div>
            <div><small>Date</small><b><?= e(day_name((int) date('N', strtotime($date)))) ?>, <?= e($date) ?></b></div>
            <?php if ($schedule): ?>
                <div><small>Hours</small><b><?= e(substr($schedule['start_time'], 0, 5)) ?> – <?= e(substr($schedule['end_time'], 0, 5)) ?> (<?= (int) $schedule['slot_minutes'] ?> min)</b></div>
            <?php endif; ?>
        </div>

        <?php if (!$schedule): ?>
            <div class="alert alert-info" style="margin:0;">
                <?= e($selectedDoctorInfo['full_name']) ?> does not work on <?= e(day_name((int) date('N', strtotime($date)))) ?>. Please choose another date or doctor.
            </div>
        <?php elseif (!$freeSlots): ?>
            <div class="alert alert-info" style="margin:0;">
                There are no free future times left on <?= e($date) ?>. Please choose another date.
            </div>
        <?php else: ?>
            <form method="post" action="book.php">
                <?= csrf_field() ?>
                <input type="hidden" name="department_id" value="<?= (int) $selectedDoctorInfo['department_id'] ?>">
                <input type="hidden" name="doctor_id" value="<?= (int) $selectedDoctorInfo['id'] ?>">
                <input type="hidden" name="appointment_date" value="<?= e($date) ?>">

                <label style="margin-bottom:4px;">Available times</label>
                <div class="slot-grid">
                    <?php foreach ($freeSlots as $slot): ?>
                        <label class="slot-option">
                            <input type="radio" name="appointment_time" value="<?= e($slot) ?>"
                                   <?= $chosenTime === $slot ? 'checked' : '' ?> required>
                            <span><?= e($slot) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <label>Reason for visit
                    <input type="text" name="reason" value="<?= e($reason) ?>" maxlength="255"
                           placeholder="e.g. Fever and headache for 2 days" required>
                </label>

                <button type="submit" class="btn btn-primary">Confirm booking</button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
