<?php
// pages/admin/dashboard.php — only a logged-in admin can open this page
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('admin');            // authorisation: check the role on EVERY private page

// Task 4: real numbers for today using one COUNT + GROUP BY query.
$stmt = $pdo->prepare(
    'SELECT status, COUNT(*) FROM appointments WHERE appointment_date = ? GROUP BY status'
);
$stmt->execute([date('Y-m-d')]);
$counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$booked    = (int) ($counts['booked'] ?? 0);
$completed = (int) ($counts['completed'] ?? 0);
$cancelled = (int) ($counts['cancelled'] ?? 0);
$noShows   = (int) ($counts['no_show'] ?? 0);
$todayAll  = $booked + $completed + $cancelled + $noShows;

$user = current_user();
$pageTitle = 'Admin dashboard';
require __DIR__ . '/../../includes/header.php';
?>
<section class="welcome">
    <div>
        <p class="eyebrow">Admin dashboard</p>
        <h1>Welcome, <?= e($user['name']) ?></h1>
        <p>You are logged in as <b>admin</b>. Manage the clinic below.</p>
    </div>
    <span class="chip"><i class="icon ic-calendar"></i> <?= date('l, j F Y') ?></span>
</section>

<div class="section section-head"><h2>Today in numbers</h2></div>
<div class="stats-grid">
    <div class="stat-card stat-booked">
        <span class="stat-label">Appointments today</span>
        <span class="stat-num"><?= $todayAll ?></span>
        <span class="stat-sub"><?= $booked ?> still booked</span>
    </div>
    <div class="stat-card stat-completed">
        <span class="stat-label">Completed visits</span>
        <span class="stat-num"><?= $completed ?></span>
        <span class="stat-sub">Seen by a doctor</span>
    </div>
    <div class="stat-card stat-cancelled">
        <span class="stat-label">Cancelled</span>
        <span class="stat-num"><?= $cancelled ?></span>
        <span class="stat-sub">Slots freed again</span>
    </div>
    <div class="stat-card stat-no_show">
        <span class="stat-label">No-shows</span>
        <span class="stat-num"><?= $noShows ?></span>
        <span class="stat-sub">Patient did not arrive</span>
    </div>
</div>

<div class="section section-head"><h2>Manage the clinic</h2></div>
<div class="tiles">
    <a class="tile" href="<?= BASE_URL ?>/pages/admin/departments/index.php">
        <span class="icon-box"><i class="icon ic-building"></i></span>
        <b>Departments</b><span>Add and edit clinic sections</span><em class="open">Open</em>
    </a>
    <a class="tile" href="<?= BASE_URL ?>/pages/admin/doctors/index.php">
        <span class="icon-box"><i class="icon ic-users"></i></span>
        <b>Doctors</b><span>Add, edit and deactivate doctors</span><em class="open">Open</em>
    </a>
    <a class="tile" href="<?= BASE_URL ?>/pages/admin/schedules/index.php">
        <span class="icon-box"><i class="icon ic-clock"></i></span>
        <b>Schedules</b><span>Working days and hours</span><em class="open">Open</em>
    </a>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
