<?php
// includes/functions.php
// Small helper functions used by many pages.

// Escape text before printing it in HTML (stops XSS - Chapter 7).
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Send the browser to another page of our project and stop.
function redirect(string $path): void
{
    header('Location: ' . BASE_URL . $path);
    exit;
}

// Flash message: saved now, shown once on the next page.
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function show_flash(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<div class="alert alert-' . e($f['type']) . '">' . e($f['message']) . '</div>';
}

// CSRF protection (Chapter 7): every form carries a secret token.
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function check_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $sent)) {
        http_response_code(403);
        exit('Invalid request. Please go back, refresh the page and try again.');
    }
}

// The dashboard of each role.
function dashboard_path(string $role): string
{
    return '/pages/' . $role . '/dashboard.php';
}

// Convert ISO day number (1 = Monday ... 7 = Sunday) to day name.
function day_names(): array
{
    return [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
    ];
}

function day_name(int $day): string
{
    $names = day_names();
    return $names[$day] ?? 'Unknown';
}

// Get the patients.id for the currently logged-in patient user.
function get_patient_id(PDO $pdo, int $userId): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM patients WHERE user_id = ?');
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int) $id : null;
}

// Get the doctors.id for the currently logged-in doctor user.
function get_doctor_id(PDO $pdo, int $userId): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM doctors WHERE user_id = ?');
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int) $id : null;
}

// Build a safe human label for an appointment status.
function appointment_status_label(string $status): string
{
    $labels = [
        'booked'    => 'Booked',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'no_show'   => 'No-show',
    ];
    return $labels[$status] ?? ucfirst($status);
}
