<?php
// pages/admin/schedules/create.php — PART B · TASK 1
// CREATE: add a working day and hours for a doctor.
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/auth.php';
require_role('admin');

// Only active doctors appear in the drop-down list.
$doctors = $pdo->query(
    'SELECT d.id, u.full_name, dep.name AS department_name
     FROM doctors d
     JOIN users u         ON u.id = d.user_id
     JOIN departments dep ON dep.id = d.department_id
     WHERE u.is_active = 1
     ORDER BY u.full_name'
)->fetchAll();

$days = day_names();
$errors = [];
$old = [
    'doctor_id'    => '',
    'day_of_week'  => '',
    'start_time'   => '08:00',
    'end_time'     => '12:00',
    'slot_minutes' => '20',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach ($old as $key => $v) {
        $old[$key] = trim($_POST[$key] ?? '');
    }

    $doctorId    = (int) $old['doctor_id'];
    $dayOfWeek   = (int) $old['day_of_week'];
    $slotMinutes = (int) $old['slot_minutes'];
    $startObj    = DateTime::createFromFormat('H:i', $old['start_time']);
    $endObj      = DateTime::createFromFormat('H:i', $old['end_time']);
    $startValid  = $startObj && $startObj->format('H:i') === $old['start_time'];
    $endValid    = $endObj && $endObj->format('H:i') === $old['end_time'];

    // 1. Validate inputs
    if (!in_array($doctorId, array_map('intval', array_column($doctors, 'id')), true)) {
        $errors[] = 'Choose an active doctor.';
    }
    if (!isset($days[$dayOfWeek])) {
        $errors[] = 'Choose a valid day of the week (Monday to Sunday).';
    }
    if (!$startValid || !$endValid) {
        $errors[] = 'Enter valid start and end times (HH:MM).';
    } elseif ($old['start_time'] >= $old['end_time']) {
        $errors[] = 'The start time must be before the end time.';
    }
    if ($slotMinutes < 5 || $slotMinutes > 120) {
        $errors[] = 'Slot length must be between 5 and 120 minutes.';
    } elseif ($startValid && $endValid && $old['start_time'] < $old['end_time']) {
        $diffMinutes = (int) (($endObj->getTimestamp() - $startObj->getTimestamp()) / 60);
        if ($slotMinutes > $diffMinutes) {
            $errors[] = 'Slot length cannot be longer than the working hours.';
        }
    }

    // 2. Check that this doctor does not already have a schedule on this day
    if (!$errors) {
        $check = $pdo->prepare('SELECT id FROM doctor_schedules WHERE doctor_id = ? AND day_of_week = ?');
        $check->execute([$doctorId, $dayOfWeek]);
        if ($check->fetch()) {
            $errors[] = 'This doctor already has a schedule on ' . day_name($dayOfWeek) . '.';
        }
    }

    // 3. Save the schedule
    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time, slot_minutes)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $doctorId,
                $dayOfWeek,
                $old['start_time'] . ':00',
                $old['end_time'] . ':00',
                $slotMinutes,
            ]);
            flash('success', 'Schedule for ' . day_name($dayOfWeek) . ' was added.');
            redirect('/pages/admin/schedules/index.php');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = 'This doctor already has a schedule on ' . day_name($dayOfWeek) . '.';
            } else {
                $errors[] = 'Could not save the schedule. Please try again.';
            }
        }
    }
}

$pageTitle = 'Add schedule';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="card form-card">
    <h1>Add schedule</h1>

    <?php if (!$doctors): ?>
        <div class="alert alert-info">No active doctors found. <a href="<?= BASE_URL ?>/pages/admin/doctors/create.php">Add a doctor first</a>.</div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-error"><ul>
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul></div>
    <?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <label>Doctor
            <select name="doctor_id" required>
                <option value="">Choose…</option>
                <?php foreach ($doctors as $doc): ?>
                    <option value="<?= (int) $doc['id'] ?>" <?= (int) $old['doctor_id'] === (int) $doc['id'] ? 'selected' : '' ?>>
                        <?= e($doc['full_name']) ?> (<?= e($doc['department_name']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Day of week
            <select name="day_of_week" required>
                <option value="">Choose…</option>
                <?php foreach ($days as $num => $name): ?>
                    <option value="<?= $num ?>" <?= (int) $old['day_of_week'] === $num ? 'selected' : '' ?>>
                        <?= e($name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="grid2">
            <label>Start time
                <input type="time" name="start_time" value="<?= e($old['start_time']) ?>" required>
            </label>
            <label>End time
                <input type="time" name="end_time" value="<?= e($old['end_time']) ?>" required>
            </label>
        </div>
        <label>Appointment length (minutes)
            <input type="number" name="slot_minutes" min="5" max="120" value="<?= e($old['slot_minutes']) ?>" required>
        </label>
        <button type="submit" class="btn btn-primary">Save schedule</button>
        <a class="btn btn-light" href="index.php">Cancel</a>
    </form>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
