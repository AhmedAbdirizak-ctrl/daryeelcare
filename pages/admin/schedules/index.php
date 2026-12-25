<?php
// pages/admin/schedules/index.php — PART B · TASK 1
// READ: list all doctor working days and hours with doctor name (JOIN).
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/auth.php';
require_role('admin');

// Fetch every schedule together with its doctor's name and department.
$schedules = $pdo->query(
    'SELECT s.id, s.day_of_week, s.start_time, s.end_time, s.slot_minutes,
            u.full_name AS doctor_name, u.is_active AS doctor_active,
            dep.name AS department_name
     FROM doctor_schedules s
     JOIN doctors d       ON d.id = s.doctor_id
     JOIN users u         ON u.id = d.user_id
     JOIN departments dep ON dep.id = d.department_id
     ORDER BY u.full_name, s.day_of_week'
)->fetchAll();

$pageTitle = 'Doctor schedules';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Doctor schedules</h1>
        <p class="muted" style="margin:4px 0 0;">Set the working days, hours and appointment length for each doctor.</p>
    </div>
    <a class="btn btn-primary" href="create.php">+ Add schedule</a>
</div>

<div class="table-wrap">
    <table class="table">
        <tr>
            <th>Doctor</th>
            <th>Department</th>
            <th>Day</th>
            <th>Hours</th>
            <th>Slot length</th>
            <th></th>
        </tr>
        <?php foreach ($schedules as $s): ?>
            <tr>
                <td>
                    <b><?= e($s['doctor_name']) ?></b>
                    <?php if (!(int) $s['doctor_active']): ?>
                        <span class="status off" style="margin-left:6px;">Inactive</span>
                    <?php endif; ?>
                </td>
                <td><?= e($s['department_name']) ?></td>
                <td><?= e(day_name((int) $s['day_of_week'])) ?></td>
                <td><?= e(substr($s['start_time'], 0, 5)) ?> – <?= e(substr($s['end_time'], 0, 5)) ?></td>
                <td><?= (int) $s['slot_minutes'] ?> min</td>
                <td class="row-actions">
                    <a class="btn btn-light btn-sm" href="edit.php?id=<?= (int) $s['id'] ?>">Edit</a>
                    <form method="post" action="delete.php" class="inline"
                          onsubmit="return confirm('Remove this working day from the schedule?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$schedules): ?>
            <tr><td colspan="6" class="muted">No schedules yet. Click "+ Add schedule" to add a doctor's working day.</td></tr>
        <?php endif; ?>
    </table>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
