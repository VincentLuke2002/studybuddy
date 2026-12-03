<?php
require_once __DIR__ . '/config.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($token === '' || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        $message = 'Your session expired. Go back, refresh the page, and try again.';
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['error' => $message]));
        }
        exit($message);
    }
}

function normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function valid_email(string $email): bool
{
    return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function password_errors(string $password): array
{
    $errors = [];
    if (strlen($password) < 12) $errors[] = 'at least 12 characters';
    if (!preg_match('/[a-z]/', $password)) $errors[] = 'a lowercase letter';
    if (!preg_match('/[A-Z]/', $password)) $errors[] = 'an uppercase letter';
    if (!preg_match('/\d/', $password)) $errors[] = 'a number';
    if (!preg_match('/[^a-zA-Z0-9]/', $password)) $errors[] = 'a symbol';
    return $errors;
}

function password_hash_secure(string $password): string
{
    return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

function clean_text(string $value, int $maxLength): string
{
    $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '');
    return mb_substr($value, 0, $maxLength);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

function render_flashes(): void
{
    $flashes = get_flashes();

    if (!$flashes) {
        return;
    }

    foreach ($flashes as $flash) {
        $isError = ($flash['type'] ?? '') === 'error';
        $style = $isError
            ? 'background:#FFEAE6; color:var(--coral); border-color:#FFDAD3'
            : 'background:#EFFFD1; color:var(--lime-deep); border-color:#DDF6A1';
        echo '<div class="app-flash mb-5 rounded-xl border px-4 py-3 text-sm font-semibold" role="status" style="' . $style . '">' . e($flash['message']) . '</div>';
    }
}

function full_name(array $user): string
{
    return trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
}

function initials(array $user): string
{
    $first = trim($user['first_name'] ?? '');
    $last = trim($user['last_name'] ?? '');
    return strtoupper(substr($first, 0, 1) . substr($last, 0, 1));
}

function avatar_html(array $user, string $classes = 'w-10 h-10 text-sm'): string
{
    $path = $user['avatar_path'] ?? '';
    $absolutePath = $path ? dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path) : '';

    if ($path && (preg_match('#^https?://#i', $path) || str_starts_with($path, 'file.php?') || is_file($absolutePath))) {
        return '<img src="' . e($path) . '" alt="' . e(full_name($user)) . '" loading="lazy" decoding="async" class="' . e($classes) . ' rounded-full object-cover border border-[var(--line)]">';
    }

    return '<span class="avatar ' . e($classes) . '" style="background:var(--violet); color:#fff;">' . e(initials($user)) . '</span>';
}

function selected_attr($actual, $expected): string
{
    return (string) $actual === (string) $expected ? 'selected' : '';
}

function checked_attr(bool $checked): string
{
    return $checked ? 'checked' : '';
}

function format_session_date(string $date): string
{
    $sessionDate = new DateTimeImmutable($date);
    $today = new DateTimeImmutable('today');
    $tomorrow = $today->modify('+1 day');

    if ($sessionDate->format('Y-m-d') === $today->format('Y-m-d')) {
        return 'Today';
    }

    if ($sessionDate->format('Y-m-d') === $tomorrow->format('Y-m-d')) {
        return 'Tomorrow';
    }

    return $sessionDate->format('D, M j');
}

function format_long_session_date(string $date): string
{
    $sessionDate = new DateTimeImmutable($date);
    $today = new DateTimeImmutable('today');
    $tomorrow = $today->modify('+1 day');

    if ($sessionDate->format('Y-m-d') === $today->format('Y-m-d')) {
        return 'Today, ' . $sessionDate->format('M j');
    }

    if ($sessionDate->format('Y-m-d') === $tomorrow->format('Y-m-d')) {
        return 'Tomorrow, ' . $sessionDate->format('M j');
    }

    return $sessionDate->format('D, M j');
}

function format_time_value(string $time): string
{
    return (new DateTimeImmutable($time))->format('g:i A');
}

function format_time_range(string $start, string $end): string
{
    return format_time_value($start) . ' - ' . format_time_value($end);
}

function format_expenses($amount): string
{
    $amount = (float) $amount;
    if ($amount <= 0) {
        return 'Free';
    }

    return 'PHP ' . rtrim(rtrim(number_format($amount, 2), '0'), '.');
}

function session_tab(string $subject): string
{
    $colors = ['lime', 'violet', 'coral', 'sky'];
    return $colors[abs(crc32(strtolower($subject))) % count($colors)];
}

function tab_text_color(string $tab): string
{
    if ($tab === 'lime') {
        return 'var(--lime-deep)';
    }

    return 'var(--' . $tab . ')';
}

function is_session_past(array $session): bool
{
    $endsAt = new DateTimeImmutable($session['session_date'] . ' ' . $session['end_time']);
    return $endsAt < new DateTimeImmutable('now');
}

function is_session_full(array $session): bool
{
    return (int) $session['participant_count'] >= (int) $session['capacity'];
}

function spots_label(array $session): string
{
    return (int) $session['participant_count'] . '/' . (int) $session['capacity'];
}

function presence_label(?string $lastSeenAt): string
{
    if (!$lastSeenAt) return 'Offline';
    $seconds = time() - (new DateTimeImmutable($lastSeenAt, new DateTimeZone('UTC')))->getTimestamp();
    if ($seconds < 300) return 'Active now';
    if ($seconds < 3600) return 'Active ' . max(1, (int) floor($seconds / 60)) . 'm ago';
    if ($seconds < 86400) return 'Active ' . (int) floor($seconds / 3600) . 'h ago';
    return 'Active ' . (new DateTimeImmutable($lastSeenAt))->format('M j');
}

function user_is_online(array $user): bool
{
    if (!(bool) ($user['show_online_status'] ?? true) || empty($user['last_seen_at'])) return false;
    return time() - (new DateTimeImmutable($user['last_seen_at'], new DateTimeZone('UTC')))->getTimestamp() < 300;
}

function user_presence_label(array $user): string
{
    if (!(bool) ($user['show_online_status'] ?? true)) return 'Activity hidden';
    return presence_label($user['last_seen_at'] ?? null);
}

function session_calendar_times(array $session): array
{
    $timezone = new DateTimeZone(date_default_timezone_get());
    $start = new DateTimeImmutable($session['session_date'] . ' ' . $session['start_time'], $timezone);
    $end = new DateTimeImmutable($session['session_date'] . ' ' . $session['end_time'], $timezone);
    return [$start, $end];
}

function google_calendar_url(array $session): string
{
    [$start, $end] = session_calendar_times($session);
    $details = trim((string)($session['description'] ?? '')) . "\n\nView in StudyBuddy: " . APP_URL . '/session_details.php?id=' . (int)$session['id'];
    return 'https://calendar.google.com/calendar/render?' . http_build_query([
        'action' => 'TEMPLATE', 'text' => $session['title'],
        'dates' => $start->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z') . '/' . $end->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'),
        'details' => $details, 'location' => $session['location'] ?? '',
    ], '', '&', PHP_QUERY_RFC3986);
}

function outlook_calendar_url(array $session): string
{
    [$start, $end] = session_calendar_times($session);
    $body = trim((string)($session['description'] ?? '')) . "\n\nView in StudyBuddy: " . APP_URL . '/session_details.php?id=' . (int)$session['id'];
    return 'https://outlook.live.com/calendar/0/deeplink/compose?' . http_build_query([
        'path' => '/calendar/action/compose', 'rru' => 'addevent', 'subject' => $session['title'],
        'startdt' => $start->format(DateTimeInterface::ATOM), 'enddt' => $end->format(DateTimeInterface::ATOM),
        'body' => $body, 'location' => $session['location'] ?? '',
    ], '', '&', PHP_QUERY_RFC3986);
}

function safe_return_path(string $path, string $fallback = 'home.php'): string
{
    $parts = parse_url($path);
    if ($parts === false || $path === '' || preg_match('/[\\\\\x00-\x20\x7f]/', $path) || isset($parts['host']) || isset($parts['scheme']) || str_starts_with($path, '//')) return $fallback;
    return $path;
}
