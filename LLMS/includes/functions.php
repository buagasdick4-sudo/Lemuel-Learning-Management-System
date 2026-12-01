<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $provided = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals(csrf_token(), $provided)) {
        http_response_code(419);
        exit('Your session expired. Reload the page and try again.');
    }
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function require_role(string ...$roles): array
{
    $user = current_user();
    if (!$user) {
        redirect('index.php?page=login');
    }
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('You are not authorized to access this page.');
    }
    return $user;
}

function page_url(string $page, array $params = []): string
{
    return 'index.php?' . http_build_query(['page' => $page] + $params);
}

function paginate(int $total, int $perPage = 10): array
{
    $page = max(1, (int)($_GET['p'] ?? 1));
    return [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'pages' => max(1, (int)ceil($total / $perPage)),
        'offset' => ($page - 1) * $perPage,
    ];
}

function is_assignment_closed(array $assignment): bool
{
    $deadline = strtotime($assignment['due_date'] . ' ' . $assignment['due_time']);
    return $deadline === false || time() > $deadline;
}

function valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function valid_time(string $value): bool
{
    $time = DateTimeImmutable::createFromFormat('!H:i', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $time !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $time->format('H:i') === $value;
}

function icon(string $name): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
        'book' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 0 4 22z"/><path d="M4 5.5v14A2.5 2.5 0 0 1 6.5 17H20"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'task' => '<path d="M9 11l2 2 4-4"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h10l4 4z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-5 5"/>',
        'profile' => '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-1.6 2.77-.08-.02a1.7 1.7 0 0 0-1.75.6l-.05.07h-3.2l-.04-.08a1.7 1.7 0 0 0-1.55-.95h-.1a1.7 1.7 0 0 0-1.55.95l-.04.08h-3.2l-.05-.07a1.7 1.7 0 0 0-1.75-.6l-.08.02-1.6-2.77.06-.06A1.7 1.7 0 0 0 3.9 15l-.09-.03v-3.2l.09-.03a1.7 1.7 0 0 0 .34-1.88l-.06-.06 1.6-2.77.08.02a1.7 1.7 0 0 0 1.75-.6l.05-.07h3.2l.04.08a1.7 1.7 0 0 0 1.55.95h.1a1.7 1.7 0 0 0 1.55-.95l.04-.08h3.2l.05.07a1.7 1.7 0 0 0 1.75.6l.08-.02 1.6 2.77-.06.06A1.7 1.7 0 0 0 20.1 12l.09.03v3.2z"/>',
        'logout' => '<path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/>',
        'flame' => '<path d="M12 22c4.4 0 7-3 7-7 0-2.8-1.5-5.3-4-7-.2 2-1.3 3.4-2.5 4C13 8 11 4.5 8 2c.2 4-1 6.4-2.7 8.3A7.4 7.4 0 0 0 5 19c1.4 1.9 3.8 3 7 3z"/><path d="M12 22a4 4 0 0 0 4-4c0-1.5-.8-3-2.5-4-.2 1.3-.9 2.2-1.8 2.7-.1-1.8-.9-3.3-2.2-4.5-.1 2.1-1.5 3.2-1.5 5.1A4.2 4.2 0 0 0 12 22z"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['dashboard']) . '</svg>';
}

function set_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}
