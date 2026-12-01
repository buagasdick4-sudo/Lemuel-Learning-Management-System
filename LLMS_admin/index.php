<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('LLMS_ADMIN');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/LLMS_admin',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

$config = require __DIR__ . '/../LLMS/includes/config.php';
$dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_name']);
$pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
require_once __DIR__ . '/../LLMS/includes/functions.php';

$page = (string)($_GET['page'] ?? 'dashboard');
$error = '';
$admin = $_SESSION['admin'] ?? null;
if ($admin) {
    $stmt = $pdo->prepare('SELECT name, email, role, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$admin['id']]);
    $storedAdmin = $stmt->fetch();
    if (!$storedAdmin || $storedAdmin['status'] !== 'active' || $storedAdmin['role'] !== 'admin') {
        $_SESSION = [];
        session_regenerate_id(true);
        $admin = null;
    } else {
        $_SESSION['admin']['name'] = $storedAdmin['name'];
        $_SESSION['admin']['email'] = $storedAdmin['email'];
        $admin = $_SESSION['admin'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'login') {
            $stmt = $pdo->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ? AND status = "active" LIMIT 1');
            $stmt->execute([trim((string)($_POST['email'] ?? ''))]);
            $candidate = $stmt->fetch();
            if ($candidate && $candidate['role'] === 'admin' && password_verify((string)($_POST['password'] ?? ''), $candidate['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin'] = ['id' => (int)$candidate['id'], 'name' => $candidate['name'], 'email' => $candidate['email'], 'role' => 'admin'];
                redirect('index.php');
            }
            $error = 'Email or password is incorrect, or this account is not an administrator.';
            $page = 'login';
        } elseif ($action === 'logout') {
            $_SESSION = [];
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            session_destroy();
            redirect('index.php?page=login');
        } elseif (in_array($action, ['create_user', 'update_user', 'delete_user', 'create_course', 'update_course', 'delete_course', 'create_enrollment', 'delete_enrollment'], true)) {
            if (!$admin || ($admin['role'] ?? '') !== 'admin') {
                http_response_code(403);
                exit('Administrator access is required.');
            }
            if ($action === 'delete_user') {
                $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                if (!$id || $id === (int)$admin['id']) {
                    throw new RuntimeException('You cannot delete the active administrator account.');
                }
                $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
                $stmt->execute([$id]);
                $target = $stmt->fetch();
                if (!$target) {
                    throw new RuntimeException('User not found.');
                }
                if ($target['role'] === 'teacher' && metric($pdo, 'SELECT COUNT(*) FROM courses WHERE teacher_id = ?', [$id]) > 0) {
                    throw new RuntimeException("Reassign or remove this teacher's courses before deleting the account.");
                }
                if ($target['role'] === 'admin' && metric($pdo, 'SELECT COUNT(*) FROM users WHERE role = "admin" AND status = "active"') <= 1) {
                    throw new RuntimeException('The last active administrator cannot be deleted.');
                }
                $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
                $stmt->execute([$id]);
                set_flash('User deleted.');
                redirect('index.php?page=users');
            }
            $name = trim((string)($_POST['name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $role = (string)($_POST['role'] ?? '');
            $status = (string)($_POST['status'] ?? 'active');
            $password = (string)($_POST['password'] ?? '');
            if (in_array($action, ['create_user', 'update_user'], true) && ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['student', 'teacher', 'admin'], true) || !in_array($status, ['active', 'inactive'], true))) {
                throw new RuntimeException('Provide a name, valid email, role, and account status.');
            }
            if ($action === 'create_user') {
                if (strlen($password) < 10) {
                    throw new RuntimeException('New user passwords must be at least 10 characters.');
                }
                $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $status]);
                set_flash('User created.');
            } elseif (in_array($action, ['create_course', 'update_course', 'delete_course'], true)) {
                if ($action === 'delete_course') {
                    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                    $stmt = $pdo->prepare('DELETE FROM courses WHERE id = ?');
                    $stmt->execute([$id]);
                    if ($stmt->rowCount() === 0) {
                        throw new RuntimeException('Course not found.');
                    }
                    set_flash('Course deleted along with its course content and enrollments.');
                } else {
                    $title = trim((string)($_POST['title'] ?? ''));
                    $subject = trim((string)($_POST['subject'] ?? ''));
                    $description = trim((string)($_POST['description'] ?? ''));
                    $teacherId = filter_input(INPUT_POST, 'teacher_id', FILTER_VALIDATE_INT);
                    $courseStatus = (string)($_POST['course_status'] ?? 'active');
                    if ($title === '' || $subject === '' || !$teacherId || !in_array($courseStatus, ['active', 'archived'], true)) {
                        throw new RuntimeException('Provide a course title, subject, active teacher, and status.');
                    }
                    $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = "teacher" AND status = "active"');
                    $stmt->execute([$teacherId]);
                    if (!$stmt->fetch()) {
                        throw new RuntimeException('Select an active teacher.');
                    }
                    if ($action === 'create_course') {
                        $stmt = $pdo->prepare('INSERT INTO courses (teacher_id, title, subject, description, status) VALUES (?, ?, ?, ?, ?)');
                        $stmt->execute([$teacherId, $title, $subject, $description, $courseStatus]);
                        set_flash('Course created.');
                    } else {
                        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                        $stmt = $pdo->prepare('UPDATE courses SET teacher_id = ?, title = ?, subject = ?, description = ?, status = ? WHERE id = ?');
                        $stmt->execute([$teacherId, $title, $subject, $description, $courseStatus, $id]);
                        if ($stmt->rowCount() === 0 && metric($pdo, 'SELECT COUNT(*) FROM courses WHERE id = ?', [$id]) === 0) {
                            throw new RuntimeException('Course not found.');
                        }
                        set_flash('Course updated.');
                    }
                }
                redirect('index.php?page=courses');
            } elseif ($action === 'create_enrollment') {
                $studentId = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);
                $courseId = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
                $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = "student" AND status = "active"');
                $stmt->execute([$studentId]);
                if (!$stmt->fetch()) {
                    throw new RuntimeException('Select an active student.');
                }
                $stmt = $pdo->prepare('INSERT INTO enrollments (course_id, student_id) SELECT id, ? FROM courses WHERE id = ? AND status = "active"');
                $stmt->execute([$studentId, $courseId]);
                if ($stmt->rowCount() === 0) {
                    throw new RuntimeException('Select an active course.');
                }
                set_flash('Student enrolled.');
                redirect('index.php?page=enrollments');
            } elseif ($action === 'delete_enrollment') {
                $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                $stmt = $pdo->prepare('DELETE FROM enrollments WHERE id = ?');
                $stmt->execute([$id]);
                if ($stmt->rowCount() === 0) {
                    throw new RuntimeException('Enrollment not found.');
                }
                set_flash('Enrollment removed.');
                redirect('index.php?page=enrollments');
            } else {
                $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new RuntimeException('Select a valid user to update.');
                }
                $stmt = $pdo->prepare('SELECT role, status FROM users WHERE id = ?');
                $stmt->execute([$id]);
                $existing = $stmt->fetch();
                if (!$existing) {
                    throw new RuntimeException('User not found.');
                }
                if ($existing['role'] === 'teacher' && $role !== 'teacher' && metric($pdo, 'SELECT COUNT(*) FROM courses WHERE teacher_id = ?', [$id]) > 0) {
                    throw new RuntimeException("Reassign or remove this teacher's courses before changing their role.");
                }
                if ($existing['role'] === 'admin' && $existing['status'] === 'active' && ($role !== 'admin' || $status !== 'active') && metric($pdo, 'SELECT COUNT(*) FROM users WHERE role = "admin" AND status = "active"') <= 1) {
                    throw new RuntimeException('At least one active administrator account must remain.');
                }
                if ($id === (int)$admin['id'] && $role !== 'admin') {
                    throw new RuntimeException('You cannot remove your own administrator role.');
                }
                if ($id === (int)$admin['id'] && $status !== 'active') {
                    throw new RuntimeException('You cannot deactivate your own administrator account.');
                }
                if ($password !== '' && strlen($password) < 10) {
                    throw new RuntimeException('Passwords must be at least 10 characters.');
                }
                if ($password !== '') {
                    $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, password_hash = ?, role = ?, status = ? WHERE id = ?');
                    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $status, $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, role = ?, status = ? WHERE id = ?');
                    $stmt->execute([$name, $email, $role, $status, $id]);
                }
                if ($id === (int)$admin['id']) {
                    $_SESSION['admin']['name'] = $name;
                    $_SESSION['admin']['email'] = $email;
                }
                set_flash('User updated.');
            }
            redirect('index.php?page=users');
        } else {
            http_response_code(400);
            $error = 'Unsupported request.';
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        $error = 'The request could not be completed. Check that values are unique and the selected records are valid.';
    }
}

function metric(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

if (!$admin || ($admin['role'] ?? '') !== 'admin') {
    $page = 'login';
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Admin sign in | LLMS</title><link rel="stylesheet" href="../LLMS/assets/app.css"><link rel="stylesheet" href="assets/admin.css"></head>
    <body class="login-page"><main class="login-card"><a class="brand login-brand" href="index.php"><span class="brand-mark">L</span><span><b>LLMS</b><small>Lemuel Learning Management System</small></span></a><p class="eyebrow">ADMIN PORTAL</p><h1>Administrator sign in</h1><p class="muted">Manage the Lemuel Learning Management System.</p><?php if ($error !== ''): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?><form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="login"><label>Email address<input name="email" type="email" autocomplete="username" required></label><label>Password<input name="password" type="password" autocomplete="current-password" required></label><button class="button primary wide">Sign in to admin</button></form></main></body></html>
    <?php
    exit;
}

$titles = ['dashboard' => 'Dashboard', 'users' => 'User Management', 'courses' => 'Course Management', 'enrollments' => 'Enrollment List', 'reports' => 'Reports', 'announcements' => 'Announcements', 'settings' => 'Settings'];
$title = $titles[$page] ?? 'Dashboard';
$flash = take_flash();
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($title) ?> | LLMS Admin</title><link rel="stylesheet" href="../LLMS/assets/app.css"><link rel="stylesheet" href="../LLMS/assets/components.css?v=3"><link rel="stylesheet" href="assets/admin.css"></head>
<body class="admin-app"><div class="app-shell"><aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">L</span><span><b>LLMS</b><small>Administrator portal</small></span></a><div class="nav-caption">ADMIN MENU</div><nav class="side-nav">
<?php foreach ([['dashboard', 'Dashboard', 'dashboard'], ['users', 'User Management', 'users'], ['courses', 'Course Management', 'book'], ['reports', 'Reports', 'chart'], ['announcements', 'Announcements', 'calendar'], ['settings', 'Settings', 'settings']] as [$key, $label, $symbol]): ?><a class="<?= $page === $key ? 'selected' : '' ?>" href="<?= e(page_url($key)) ?>"><?= icon($symbol) ?><span><?= e($label) ?></span></a><?php endforeach; ?>
</nav><div class="sidebar-bottom"><div class="help-card"><span class="help-icon">?</span><b>Platform Admin</b><small>LLMS system controls</small></div><form method="post" action="index.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button type="submit" class="logout-link"><?= icon('logout') ?> Sign out</button></form></div></aside>
<main class="main-area"><header class="topbar"><button class="mobile-menu" aria-label="Open menu" onclick="document.body.classList.toggle('nav-open')">☰</button><div><p class="eyebrow">ADMINISTRATION</p><h1><?= e($title) ?></h1></div><div class="top-actions"><span class="avatar"><?= e(strtoupper(substr($admin['name'], 0, 1))) ?></span><div class="user-summary"><b><?= e($admin['name']) ?></b><small>Administrator</small></div><form class="header-logout" method="post" action="index.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button class="button secondary" type="submit" title="Sign out"><?= icon('logout') ?><span>Sign out</span></button></form></div></header>
<?php if ($flash): ?><div class="notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?><?php if ($error !== ''): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<?php if ($page === 'dashboard'):
$totalUsers = metric($pdo, 'SELECT COUNT(*) FROM users');
$totalCourses = metric($pdo, 'SELECT COUNT(*) FROM courses');
$teacherCount = metric($pdo, 'SELECT COUNT(*) FROM users WHERE role = "teacher" AND status = "active"');
$present = metric($pdo, 'SELECT COUNT(*) FROM attendance_records WHERE status IN ("present", "late")');
$attendanceTotal = metric($pdo, 'SELECT COUNT(*) FROM attendance_records');
$attendancePct = $attendanceTotal ? (int)round(100 * $present / $attendanceTotal) : 0;
?>
<section class="metric-grid"><article class="metric-card"><span class="metric-icon purple"><?= icon('users') ?></span><small>Total Users</small><strong><?= $totalUsers ?></strong><span class="trend">Across all roles</span></article><article class="metric-card"><span class="metric-icon blue"><?= icon('book') ?></span><small>Total Courses</small><strong><?= $totalCourses ?></strong><span class="trend">Active learning spaces</span></article><article class="metric-card"><span class="metric-icon pink"><?= icon('profile') ?></span><small>Active Teachers</small><strong><?= $teacherCount ?></strong><span class="trend">Ready to teach</span></article><article class="metric-card"><span class="metric-icon green"><?= icon('chart') ?></span><small>System Attendance</small><strong><?= $attendancePct ?>%</strong><span class="trend">Overall platform rate</span></article></section>
<section class="dashboard-grid admin-grid"><article class="card admin-chart"><div class="card-heading"><div><h2>User Growth</h2><p class="muted">New accounts over the last six months</p></div></div><div class="chart-lines"><div class="chart-y"><span>Users</span><span>—</span><span>—</span><span>—</span></div><svg viewBox="0 0 640 190" preserveAspectRatio="none" aria-label="User growth chart"><path d="M0 160 C60 150 100 130 145 138 S225 95 275 108 S365 75 420 86 S520 40 565 55 S610 25 640 22" fill="none" stroke="#6c5dd3" stroke-width="4" stroke-linecap="round"/></svg></div></article><article class="card"><div class="card-heading"><div><h2>Course Distribution</h2><p class="muted">Subjects across the platform</p></div></div><?php $stmt = $pdo->query('SELECT subject, COUNT(*) AS count FROM courses GROUP BY subject ORDER BY count DESC LIMIT 5'); foreach ($stmt->fetchAll() as $row): ?><div class="distribution-row"><span><?= e($row['subject']) ?></span><b><?= e($row['count']) ?></b></div><?php endforeach; ?></article><article class="card"><div class="card-heading"><div><h2>Recent Activity Log</h2><p class="muted">Latest platform updates</p></div></div><?php $stmt = $pdo->query('SELECT name, role, created_at FROM users ORDER BY created_at DESC LIMIT 5'); foreach ($stmt->fetchAll() as $row): ?><div class="simple-list-row"><span class="dot purple-dot"></span><span><b><?= e($row['name']) ?> joined</b><small><?= ucfirst(e($row['role'])) ?> account</small></span><time><?= e(date('M j', strtotime($row['created_at']))) ?></time></div><?php endforeach; ?></article><article class="card performance-card"><div class="card-heading"><div><h2>Platform Performance</h2><p class="muted">System health overview</p></div></div><div class="platform-stat"><span>Active users</span><b><?= metric($pdo, 'SELECT COUNT(*) FROM users WHERE status = "active"') ?></b></div><div class="platform-stat"><span>Submissions</span><b><?= metric($pdo, 'SELECT COUNT(*) FROM submissions') ?></b></div><div class="platform-stat"><span>Scheduled events</span><b><?= metric($pdo, 'SELECT COUNT(*) FROM calendar_events WHERE starts_at >= NOW()') ?></b></div><div class="health-indicator"><i></i>Database connected</div></article></section>
<?php elseif ($page === 'users'):
$search = trim((string)($_GET['q'] ?? ''));
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editUser = null;
if ($editId) { $stmt = $pdo->prepare('SELECT id, name, email, role, status FROM users WHERE id = ?'); $stmt->execute([$editId]); $editUser = $stmt->fetch(); }
$where = '';
$params = [];
if ($search !== '') { $where = ' WHERE name LIKE ? OR email LIKE ? OR CAST(id AS CHAR) LIKE ? OR role LIKE ?'; array_push($params, "%$search%", "%$search%", "%$search%", "%$search%"); }
$count = $pdo->prepare('SELECT COUNT(*) FROM users' . $where); $count->execute($params); $pagination = paginate((int)$count->fetchColumn());
$stmt = $pdo->prepare('SELECT id, name, email, role, status, created_at FROM users' . $where . ' ORDER BY id DESC LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']); $stmt->execute($params); $users = $stmt->fetchAll();
?>
<section class="admin-user-grid"><article class="card"><div class="card-heading"><div><h2><?= $editUser ? 'Edit user' : 'Create user' ?></h2><p class="muted">Manage student, teacher, and admin accounts.</p></div></div><form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $editUser ? 'update_user' : 'create_user' ?>"><?php if ($editUser): ?><input type="hidden" name="id" value="<?= e($editUser['id']) ?>"><?php endif; ?><label>Full name<input name="name" required value="<?= e($editUser['name'] ?? '') ?>"></label><label>Email<input type="email" name="email" required value="<?= e($editUser['email'] ?? '') ?>"></label><label>Role<select name="role"><?php foreach (['student', 'teacher', 'admin'] as $role): ?><option value="<?= $role ?>" <?= ($editUser['role'] ?? 'student') === $role ? 'selected' : '' ?>><?= ucfirst($role) ?></option><?php endforeach; ?></select></label><label>Status<select name="status"><option value="active" <?= ($editUser['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= ($editUser['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></label><label><?= $editUser ? 'New password (optional)' : 'Temporary password' ?><input type="password" name="password" minlength="10" <?= $editUser ? '' : 'required' ?> autocomplete="new-password"></label><button class="button primary"><?= $editUser ? 'Save changes' : 'Create user' ?></button><?php if ($editUser): ?><a class="button secondary" href="<?= e(page_url('users', ['q' => $search])) ?>">Cancel edit</a><?php endif; ?></form></article><article class="card table-card user-table-card"><div class="card-heading"><div><h2>Users</h2><p class="muted">Search by name, email, role, or ID. <?= $pagination['total'] ?> total.</p></div></div><form class="search-form"><input type="hidden" name="page" value="users"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search users..."><button class="button secondary">Search</button></form><div class="table-wrap"><table><thead><tr><th>User</th><th>Role</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead><tbody><?php foreach ($users as $row): ?><tr><td><b><?= e($row['name']) ?></b><small><?= e($row['email']) ?> · #<?= e($row['id']) ?></small></td><td><?= ucfirst(e($row['role'])) ?></td><td><span class="badge <?= $row['status'] === 'active' ? 'success' : 'closed' ?>"><?= ucfirst(e($row['status'])) ?></span></td><td><?= e(date('M j, Y', strtotime($row['created_at']))) ?></td><td class="admin-actions"><a class="text-link" href="<?= e(page_url('users', ['q' => $search, 'edit' => $row['id']])) ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this user? Related records may also be removed.')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="<?= e($row['id']) ?>"><button class="text-danger" <?= (int)$row['id'] === (int)$admin['id'] ? 'disabled' : '' ?>>Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$users): ?><div class="empty-state">No users match your search.</div><?php endif; ?><?php pagination_links($pagination, 'users', $search); ?></article></section>
<?php elseif ($page === 'courses'):
$search = trim((string)($_GET['q'] ?? ''));
$editCourseId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editCourse = null;
if ($editCourseId) { $stmt = $pdo->prepare('SELECT id, teacher_id, title, subject, description, status FROM courses WHERE id = ?'); $stmt->execute([$editCourseId]); $editCourse = $stmt->fetch(); }
$teacherStmt = $pdo->query('SELECT id, name FROM users WHERE role = "teacher" AND status = "active" ORDER BY name');
$teachers = $teacherStmt->fetchAll();
$where = ''; $params = [];
if ($search !== '') { $where = ' WHERE c.title LIKE ? OR c.subject LIKE ? OR u.name LIKE ? OR CAST(c.id AS CHAR) LIKE ?'; array_push($params, "%$search%", "%$search%", "%$search%", "%$search%"); }
$count = $pdo->prepare('SELECT COUNT(*) FROM courses c JOIN users u ON u.id = c.teacher_id' . $where); $count->execute($params); $pagination = paginate((int)$count->fetchColumn());
$stmt = $pdo->prepare('SELECT c.id, c.title, c.subject, c.status, u.name AS teacher_name, COUNT(DISTINCT e.student_id) AS students FROM courses c JOIN users u ON u.id = c.teacher_id LEFT JOIN enrollments e ON e.course_id = c.id' . ($where ? ' WHERE c.title LIKE ? OR c.subject LIKE ? OR u.name LIKE ? OR CAST(c.id AS CHAR) LIKE ?' : '') . ' GROUP BY c.id, c.title, c.subject, c.status, u.name ORDER BY c.id DESC LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']);
$stmt->execute($params); $courses = $stmt->fetchAll();
?>
<section class="admin-user-grid"><article class="card"><div class="card-heading"><div><h2><?= $editCourse ? 'Edit course' : 'Create course' ?></h2><p class="muted">Set up a course and assign its teacher.</p></div></div><form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $editCourse ? 'update_course' : 'create_course' ?>"><?php if ($editCourse): ?><input type="hidden" name="id" value="<?= e($editCourse['id']) ?>"><?php endif; ?><label>Course title<input name="title" required value="<?= e($editCourse['title'] ?? '') ?>"></label><label>Subject<input name="subject" required value="<?= e($editCourse['subject'] ?? '') ?>"></label><label>Teacher<select name="teacher_id" required><?php foreach ($teachers as $teacher): ?><option value="<?= e($teacher['id']) ?>" <?= (int)($editCourse['teacher_id'] ?? 0) === (int)$teacher['id'] ? 'selected' : '' ?>><?= e($teacher['name']) ?></option><?php endforeach; ?></select></label><label>Description<textarea name="description" rows="3"><?= e($editCourse['description'] ?? '') ?></textarea></label><label>Status<select name="course_status"><option value="active" <?= ($editCourse['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option><option value="archived" <?= ($editCourse['status'] ?? '') === 'archived' ? 'selected' : '' ?>>Archived</option></select></label><button class="button primary"><?= $editCourse ? 'Save course' : 'Create course' ?></button><?php if ($editCourse): ?><a class="button secondary" href="<?= e(page_url('courses', ['q' => $search])) ?>">Cancel edit</a><?php endif; ?></form></article><article class="card table-card"><div class="card-heading"><div><h2>Course List</h2><p class="muted">Search by course, subject, instructor, or ID.</p></div><a class="button secondary" href="<?= e(page_url('enrollments')) ?>">View enrollments</a></div><form class="search-form"><input type="hidden" name="page" value="courses"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search courses..."><button class="button secondary">Search</button></form><div class="table-wrap"><table><thead><tr><th>Course</th><th>Subject</th><th>Teacher</th><th>Students</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach ($courses as $row): ?><tr><td><?= e($row['title']) ?></td><td><?= e($row['subject']) ?></td><td><?= e($row['teacher_name']) ?></td><td><?= e($row['students']) ?></td><td><?= ucfirst(e($row['status'])) ?></td><td class="admin-actions"><a class="text-link" href="<?= e(page_url('courses', ['q' => $search, 'edit' => $row['id']])) ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this course, its content, and enrollments?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_course"><input type="hidden" name="id" value="<?= e($row['id']) ?>"><button class="text-danger">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$courses): ?><div class="empty-state">No courses match your search.</div><?php endif; ?><?php pagination_links($pagination, 'courses', $search); ?></article></section>
<?php elseif ($page === 'enrollments'):
$search = trim((string)($_GET['q'] ?? ''));
$base = ' FROM enrollments e JOIN users s ON s.id = e.student_id JOIN courses c ON c.id = e.course_id JOIN users t ON t.id = c.teacher_id';
$params = [];
if ($search !== '') { $base .= ' WHERE s.name LIKE ? OR s.email LIKE ? OR c.title LIKE ? OR t.name LIKE ? OR CAST(e.id AS CHAR) LIKE ? OR CAST(s.id AS CHAR) LIKE ?'; array_push($params, "%$search%", "%$search%", "%$search%", "%$search%", "%$search%", "%$search%"); }
$count = $pdo->prepare('SELECT COUNT(*)' . $base); $count->execute($params); $pagination = paginate((int)$count->fetchColumn());
$stmt = $pdo->prepare('SELECT e.id, e.enrolled_at, e.status, s.name AS student_name, s.email, s.id AS student_id, c.title AS course_title, t.name AS teacher_name' . $base . ' ORDER BY e.enrolled_at DESC LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']); $stmt->execute($params); $enrollments = $stmt->fetchAll();
?>
<section class="admin-user-grid"><article class="card"><div class="card-heading"><div><h2>Enroll a student</h2><p class="muted">Choose an active student and course.</p></div></div><form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_enrollment"><label>Student<select name="student_id" required><?php $studentStmt = $pdo->query('SELECT id, name, email FROM users WHERE role = "student" AND status = "active" ORDER BY name'); foreach ($studentStmt->fetchAll() as $student): ?><option value="<?= e($student['id']) ?>"><?= e($student['name'] . ' · ' . $student['email']) ?></option><?php endforeach; ?></select></label><label>Course<select name="course_id" required><?php $courseStmt = $pdo->query('SELECT id, title FROM courses WHERE status = "active" ORDER BY title'); foreach ($courseStmt->fetchAll() as $course): ?><option value="<?= e($course['id']) ?>"><?= e($course['title']) ?></option><?php endforeach; ?></select></label><button class="button primary">Enroll student</button></form></article><article class="card table-card"><div class="card-heading"><div><h2>Enrollment List</h2><p class="muted">Search by student name, email, course, teacher, or ID.</p></div></div><form class="search-form"><input type="hidden" name="page" value="enrollments"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search enrollments..."><button class="button secondary">Search</button></form><div class="table-wrap"><table><thead><tr><th>Student</th><th>Email</th><th>Course</th><th>Teacher</th><th>Enrolled</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach ($enrollments as $row): ?><tr><td><?= e($row['student_name']) ?></td><td><?= e($row['email']) ?></td><td><?= e($row['course_title']) ?></td><td><?= e($row['teacher_name']) ?></td><td><?= e(date('M j, Y', strtotime($row['enrolled_at']))) ?></td><td><?= ucfirst(e($row['status'])) ?></td><td><form method="post" onsubmit="return confirm('Remove this enrollment?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_enrollment"><input type="hidden" name="id" value="<?= e($row['id']) ?>"><button class="text-danger">Remove</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$enrollments): ?><div class="empty-state">No enrollments match your search.</div><?php endif; ?><?php pagination_links($pagination, 'enrollments', $search); ?></article></section>
<?php else: ?><section class="card"><div class="card-heading"><div><h2><?= e($title) ?></h2><p class="muted">LLMS platform information and management.</p></div></div><div class="empty-state">No new items to show.</div></section><?php endif; ?>
</main></div><nav class="mobile-bottom-nav"><a href="<?= e(page_url('dashboard')) ?>"><?= icon('dashboard') ?><span>Home</span></a><a href="<?= e(page_url('users')) ?>"><?= icon('users') ?><span>Users</span></a><a href="<?= e(page_url('courses')) ?>"><?= icon('book') ?><span>Courses</span></a><a href="<?= e(page_url('settings')) ?>"><?= icon('settings') ?><span>Settings</span></a></nav><script src="../LLMS/assets/search.js"></script></body></html>
