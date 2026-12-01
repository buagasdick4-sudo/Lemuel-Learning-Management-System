<?php
declare(strict_types=1);

$user = current_user();
if ($page === 'login' || !$user) {
    if ($page !== 'login' && !$user) {
        redirect('index.php?page=login');
    }
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Sign in | LLMS</title><link rel="stylesheet" href="assets/app.css">
    </head>
    <body class="login-page">
        <main class="login-card">
            <a class="brand login-brand" href="index.php"><span class="brand-mark">L</span><span><b>LLMS</b><small>Lemuel Learning Management System</small></span></a>
            <p class="eyebrow">WELCOME BACK</p><h1>Sign in to learn</h1><p class="muted">Continue your learning journey with Lemuel LMS.</p>
            <?php if ($error !== ''): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
            <form method="post" class="stack-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="login">
                <label>Email address<input name="email" type="email" autocomplete="username" required></label>
                <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
                <button class="button primary wide">Sign in</button>
            </form>
            <p class="login-foot">Student and teacher accounts are managed by your LLMS administrator.</p>
        </main>
    </body></html>
    <?php
    exit;
}

$role = $user['role'];
$pageTitles = [
    'dashboard' => 'Dashboard', 'courses' => 'My Courses', 'live-classes' => 'Live Classes',
    'calendar' => 'Calendar & Planner', 'assignments' => 'Assignments', 'attendance' => 'Attendance',
    'grades' => 'Grades', 'profile' => 'Profile', 'manage-content' => 'Manage Content',
    'students' => 'Students', 'grading' => 'Grading', 'messages' => 'Messages', 'settings' => 'Settings',
    'instructor' => 'Instructor Profile', 'course' => 'Course Details',
];
$title = $pageTitles[$page] ?? 'Dashboard';
$flash = take_flash();

$studentNav = [
    ['dashboard', 'Dashboard', 'dashboard'], ['courses', 'My Courses', 'book'],
    ['live-classes', 'Live Classes', 'calendar'], ['calendar', 'Calendar', 'calendar'],
    ['assignments', 'Assignments', 'task'], ['attendance', 'Attendance', 'chart'],
    ['grades', 'Grades', 'chart'], ['profile', 'Profile', 'profile'],
];
$teacherNav = [
    ['dashboard', 'Dashboard', 'dashboard'], ['courses', 'My Courses', 'book'],
    ['students', 'Students', 'users'], ['manage-content', 'Assignments & Lessons', 'task'],
    ['grading', 'Grading', 'chart'], ['attendance', 'Attendance', 'chart'],
    ['calendar', 'Calendar', 'calendar'], ['messages', 'Messages', 'profile'], ['settings', 'Settings', 'settings'],
];
$nav = $role === 'teacher' ? $teacherNav : $studentNav;

function metric(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function progress_ring(int $percent, string $label, string $caption): void
{
    $percent = max(0, min(100, $percent));
    ?>
    <div class="ring-wrap"><div class="progress-ring" style="--progress:<?= $percent ?>%"><div><strong><?= $percent ?>%</strong><span><?= e($label) ?></span></div></div><p class="muted small"><?= e($caption) ?></p></div>
    <?php
}

function instructor_avatar(array $person, string $extraClass = ''): string
{
    $classes = trim('avatar instructor-avatar ' . $extraClass);
    $path = trim((string)($person['avatar_path'] ?? ''));
    if ($path !== '') {
        $src = e($path);
        $alt = e($person['name'] ?? 'Teacher');
        return '<span class="' . e($classes) . '"><img src="' . $src . '" alt="' . $alt . '" loading="lazy"></span>';
    }
    $initial = strtoupper(substr((string)($person['name'] ?? 'T'), 0, 1));
    return '<span class="' . e($classes) . '">' . e($initial) . '</span>';
}

function pagination_links(array $pagination, string $page, string $search = '', array $extra = []): void
{
    if ($pagination['pages'] <= 1) {
        return;
    }
    echo '<nav class="pagination" aria-label="Pagination">';
    for ($i = 1; $i <= $pagination['pages']; $i++) {
        $href = page_url($page, array_merge($extra, ['q' => $search, 'p' => $i]));
        echo '<a class="' . ($i === $pagination['page'] ? 'active' : '') . '" href="' . e($href) . '">' . $i . '</a>';
    }
    echo '</nav>';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | LLMS</title><link rel="stylesheet" href="assets/app.css"><link rel="stylesheet" href="assets/components.css?v=4">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="index.php"><span class="brand-mark">L</span><span><b>LLMS</b><small>Lemuel Learning</small></span></a>
        <div class="nav-caption">MENU</div>
        <nav class="side-nav">
            <?php foreach ($nav as [$key, $label, $symbol]): ?>
                <a class="<?= $page === $key ? 'selected' : '' ?>" href="<?= e(page_url($key)) ?>"><?= icon($symbol) ?><span><?= e($label) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom">
            <div class="help-card"><span class="help-icon">?</span><b>Need a hand?</b><small>Our learning team is here to help.</small></div>
            <form method="post" action="index.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button type="submit" class="logout-link"><?= icon('logout') ?> Sign out</button></form>
        </div>
    </aside>
    <main class="main-area">
        <header class="topbar">
            <button class="mobile-menu" aria-label="Open menu" onclick="document.body.classList.toggle('nav-open')">☰</button>
            <div><p class="eyebrow"><?= $role === 'teacher' ? 'TEACHING SPACE' : 'LEARNING SPACE' ?></p><h1><?= e($title) ?></h1></div>
            <div class="top-actions"><button class="icon-button" aria-label="Notifications">♧<i></i></button><span class="avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span><div class="user-summary"><b><?= e($user['name']) ?></b><small><?= ucfirst(e($role)) ?></small></div><form class="header-logout" method="post" action="index.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="logout"><button class="button secondary" type="submit" title="Sign out"><?= icon('logout') ?><span>Sign out</span></button></form></div>
        </header>
        <?php if ($flash): ?><div class="notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
        <?php
        $allowed = $role === 'teacher'
            ? ['dashboard', 'courses', 'course', 'students', 'manage-content', 'grading', 'attendance', 'calendar', 'messages', 'settings']
            : ['dashboard', 'courses', 'course', 'live-classes', 'calendar', 'assignments', 'attendance', 'grades', 'profile', 'instructor'];
        if (!in_array($page, $allowed, true)) {
            http_response_code(403);
            echo '<div class="notice error">This page is not available for your role.</div>';
        } elseif ($page === 'dashboard') {
            if ($role === 'student') {
                $courseCount = metric($pdo, 'SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND status = "active"', [$user['id']]);
                $todayClasses = metric($pdo, 'SELECT COUNT(*) FROM calendar_events ev JOIN enrollments en ON en.course_id = ev.course_id WHERE en.student_id = ? AND DATE(ev.starts_at) = CURDATE()', [$user['id']]);
                $dueCount = metric($pdo, 'SELECT COUNT(*) FROM assignments a JOIN enrollments en ON en.course_id = a.course_id LEFT JOIN submissions s ON s.assignment_id = a.id AND s.student_id = en.student_id WHERE en.student_id = ? AND TIMESTAMP(a.due_date, a.due_time) >= NOW() AND s.id IS NULL', [$user['id']]);
                $attendance = metric($pdo, 'SELECT COUNT(*) FROM attendance_records WHERE student_id = ? AND status IN ("present", "late")', [$user['id']]);
                $attendanceTotal = metric($pdo, 'SELECT COUNT(*) FROM attendance_records WHERE student_id = ?', [$user['id']]);
                $attendancePct = $attendanceTotal ? (int)round($attendance * 100 / $attendanceTotal) : 0;
                $progressPct = $courseCount
                    ? min(100, (int)round(metric($pdo, 'SELECT COUNT(*) FROM lessons l JOIN enrollments en ON en.course_id = l.course_id WHERE en.student_id = ?', [$user['id']]) * 100 / max(1, metric($pdo, 'SELECT COUNT(*) FROM courses c JOIN enrollments en ON en.course_id = c.id WHERE en.student_id = ?', [$user['id']]) * 8)))
                    : 0;
                $stmt = $pdo->prepare('SELECT ev.title, ev.starts_at, ev.event_type, c.title AS course_title FROM calendar_events ev JOIN enrollments en ON en.course_id = ev.course_id LEFT JOIN courses c ON c.id = ev.course_id WHERE en.student_id = ? AND DATE(ev.starts_at) = CURDATE() ORDER BY ev.starts_at LIMIT 4');
                $stmt->execute([$user['id']]);
                $schedule = $stmt->fetchAll();
                $stmt = $pdo->prepare('SELECT u.id, u.name, u.bio, u.avatar_path, COUNT(DISTINCT c.id) AS course_count, GROUP_CONCAT(DISTINCT c.subject ORDER BY c.subject SEPARATOR ", ") AS subjects FROM users u JOIN courses c ON c.teacher_id = u.id JOIN enrollments en ON en.course_id = c.id WHERE en.student_id = ? GROUP BY u.id ORDER BY course_count DESC, u.name LIMIT 3');
                $stmt->execute([$user['id']]);
                $instructors = $stmt->fetchAll();
                ?>
                <section class="metric-grid">
                    <article class="metric-card"><span class="metric-icon purple"><?= icon('book') ?></span><small>Courses Enrolled</small><strong><?= $courseCount ?></strong><span class="trend">Keep up the great work</span></article>
                    <article class="metric-card"><span class="metric-icon blue"><?= icon('calendar') ?></span><small>Classes Today</small><strong><?= $todayClasses ?></strong><span class="trend">On your schedule</span></article>
                    <article class="metric-card"><span class="metric-icon pink"><?= icon('task') ?></span><small>Assignments Due</small><strong><?= $dueCount ?></strong><span class="trend">Stay on track</span></article>
                    <article class="metric-card"><span class="metric-icon green"><?= icon('chart') ?></span><small>Attendance</small><strong><?= $attendancePct ?>%</strong><span class="trend">Your learning rhythm</span></article>
                </section>
                <section class="dashboard-grid">
                    <article class="card schedule-card"><div class="card-heading"><div><h2>Today's Schedule</h2><p class="muted">Your learning plan for today</p></div><a class="text-link" href="<?= e(page_url('calendar')) ?>">View calendar</a></div>
                        <?php if (!$schedule): ?><div class="empty-state">No classes scheduled for today. Enjoy the extra study time.</div><?php endif; ?>
                        <?php foreach ($schedule as $event): ?><div class="schedule-row"><div class="time-pill"><?= e(date('g:i A', strtotime($event['starts_at']))) ?></div><div class="schedule-info"><b><?= e($event['title']) ?></b><small><?= e($event['course_title'] ?? 'LLMS class') ?></small></div><span class="badge <?= $event['event_type'] === 'class' ? 'live' : '' ?>"><?= $event['event_type'] === 'class' ? 'Live Class' : ucfirst(e($event['event_type'])) ?></span></div><?php endforeach; ?>
                    </article>
                    <article class="card ring-card"><div class="card-heading"><div><h2>Learning Progress</h2><p class="muted">Your learning rhythm</p></div></div><div class="ring-pair"><?php progress_ring($progressPct, 'Progress', 'Course plan'); progress_ring($attendancePct, 'Attendance', 'Sessions attended'); ?></div></article>
                    <article class="card goal-card"><div class="card-heading"><div><h2>Study Goals</h2><p class="muted">Small steps, big results</p></div></div><div class="goal-line"><span class="goal-check">✓</span><div><b>Review your course notes</b><small>Suggested for today</small></div></div><div class="goal-line"><span class="goal-check pale">2</span><div><b>Complete a learning session</b><small>Build a consistent routine</small></div></div></article>
                    <article class="card streak-card"><div><p class="eyebrow">CURRENT STREAK</p><h2>Keep it going!</h2><p class="muted">Learning a little each day adds up.</p></div><div class="streak-flame"><?= icon('flame') ?><strong>3</strong><small>days</small></div></article>
                    <article class="card performance-card"><div class="card-heading"><div><h2>Performance Overview</h2><p class="muted">Your progress over time</p></div><span class="select-static">This month⌄</span></div><div class="chart-lines"><div class="chart-y"><span>100</span><span>75</span><span>50</span><span>25</span></div><svg viewBox="0 0 640 190" preserveAspectRatio="none" role="img" aria-label="Learning performance trend"><defs><linearGradient id="area" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#6c5dd3" stop-opacity=".2"/><stop offset="1" stop-color="#6c5dd3" stop-opacity="0"/></linearGradient></defs><path d="M0 145 C60 130 70 95 130 110 S220 126 260 75 S340 120 400 62 S480 84 520 45 S590 72 640 20 L640 190 L0 190Z" fill="url(#area)"/><path d="M0 145 C60 130 70 95 130 110 S220 126 260 75 S340 120 400 62 S480 84 520 45 S590 72 640 20" fill="none" stroke="#6c5dd3" stroke-width="4" stroke-linecap="round"/></svg></div><div class="chart-x"><span>Week 1</span><span>Week 2</span><span>Week 3</span><span>Week 4</span><span>Today</span></div></article>
                    <article class="card grades-card"><div class="card-heading"><div><h2>Grades</h2><p class="muted">Recent assessment scores</p></div><a class="text-link" href="<?= e(page_url('grades')) ?>">Details</a></div><div class="grade-bars"><?php foreach ([['Quiz', 76], ['Project', 88], ['Midterm', 68], ['Final', 92]] as [$label, $value]): ?><div><div class="bar-track"><span style="height:<?= $value ?>%"></span></div><small><?= e($label) ?></small></div><?php endforeach; ?></div><div class="gpa"><span>Current GPA</span><b>3.7 <small>/ 4.0</small></b></div></article>
                    <article class="card instructor-card"><div class="card-heading"><div><h2>Top Instructors</h2><p class="muted">Meet your learning guides</p></div></div><?php foreach ($instructors as $instructor): ?><a class="instructor-row" href="<?= e(page_url('instructor', ['id' => $instructor['id']])) ?>"><?= instructor_avatar($instructor) ?><span><b><?= e($instructor['name']) ?></b><small><?= e($instructor['subjects'] ?: 'LLMS Instructor') ?></small></span><span class="arrow">→</span></a><?php endforeach; ?><?php if (!$instructors): ?><div class="empty-state">Your instructors will appear here when you enroll in a course.</div><?php endif; ?></article>
                </section>
                <?php
            } else {
                $courseCount = metric($pdo, 'SELECT COUNT(*) FROM courses WHERE teacher_id = ?', [$user['id']]);
                $studentsCount = metric($pdo, 'SELECT COUNT(DISTINCT e.student_id) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.teacher_id = ? AND e.status = "active"', [$user['id']]);
                $pendingCount = metric($pdo, 'SELECT COUNT(*) FROM submissions s JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id WHERE c.teacher_id = ? AND s.grade IS NULL', [$user['id']]);
                $present = metric($pdo, 'SELECT COUNT(*) FROM attendance_records r JOIN courses c ON c.id = r.course_id WHERE c.teacher_id = ? AND r.status IN ("present", "late")', [$user['id']]);
                $totalAttendance = metric($pdo, 'SELECT COUNT(*) FROM attendance_records r JOIN courses c ON c.id = r.course_id WHERE c.teacher_id = ?', [$user['id']]);
                $attendancePct = $totalAttendance ? (int)round(100 * $present / $totalAttendance) : 0;
                ?>
                <section class="metric-grid">
                    <article class="metric-card"><span class="metric-icon purple"><?= icon('book') ?></span><small>My Courses</small><strong><?= $courseCount ?></strong><span class="trend">Courses you lead</span></article>
                    <article class="metric-card"><span class="metric-icon blue"><?= icon('users') ?></span><small>Students Enrolled</small><strong><?= $studentsCount ?></strong><span class="trend">Across your courses</span></article>
                    <article class="metric-card"><span class="metric-icon pink"><?= icon('task') ?></span><small>Pending Submissions</small><strong><?= $pendingCount ?></strong><span class="trend">Ready for review</span></article>
                    <article class="metric-card"><span class="metric-icon green"><?= icon('chart') ?></span><small>Class Attendance</small><strong><?= $attendancePct ?>%</strong><span class="trend">Average attendance</span></article>
                </section>
                <section class="dashboard-grid teacher-dashboard">
                    <article class="card schedule-card"><div class="card-heading"><div><h2>Today's Teaching Schedule</h2><p class="muted">Your upcoming classes</p></div><a class="text-link" href="<?= e(page_url('calendar')) ?>">Calendar</a></div><?php
                    $stmt = $pdo->prepare('SELECT ev.title, ev.starts_at, c.title AS course_title FROM calendar_events ev JOIN courses c ON c.id = ev.course_id WHERE c.teacher_id = ? AND DATE(ev.starts_at) = CURDATE() ORDER BY ev.starts_at LIMIT 5');
                    $stmt->execute([$user['id']]);
                    foreach ($stmt->fetchAll() as $event): ?><div class="schedule-row"><div class="time-pill"><?= e(date('g:i A', strtotime($event['starts_at']))) ?></div><div class="schedule-info"><b><?= e($event['title']) ?></b><small><?= e($event['course_title']) ?></small></div><span class="badge live">Live Class</span></div><?php endforeach; ?></article>
                    <article class="card ring-card"><div class="card-heading"><div><h2>Course Progress</h2><p class="muted">Content published</p></div></div><?php progress_ring($courseCount ? min(100, (int)round(metric($pdo, 'SELECT COUNT(*) FROM lessons l JOIN courses c ON c.id = l.course_id WHERE c.teacher_id = ?', [$user['id']]) * 12)) : 0, 'Progress', 'Across your active courses'); ?></article>
                    <article class="card"><div class="card-heading"><div><h2>Upcoming Deadlines</h2><p class="muted">Assignment due dates</p></div></div><?php
                    $stmt = $pdo->prepare('SELECT a.title, a.due_date, a.due_time, c.title AS course_title FROM assignments a JOIN courses c ON c.id = a.course_id WHERE c.teacher_id = ? AND TIMESTAMP(a.due_date, a.due_time) >= NOW() ORDER BY a.due_date, a.due_time LIMIT 4');
                    $stmt->execute([$user['id']]);
                    foreach ($stmt->fetchAll() as $row): ?><div class="simple-list-row"><span class="dot purple-dot"></span><span><b><?= e($row['title']) ?></b><small><?= e($row['course_title']) ?></small></span><time><?= e(date('M j', strtotime($row['due_date']))) ?></time></div><?php endforeach; ?></article>
                    <article class="card"><div class="card-heading"><div><h2>Recent Submissions</h2><p class="muted">Student work to review</p></div><a class="text-link" href="<?= e(page_url('grading')) ?>">View all</a></div><?php
                    $stmt = $pdo->prepare('SELECT s.id, s.submitted_at, s.grade, u.name AS student_name, a.title AS assignment_title FROM submissions s JOIN users u ON u.id = s.student_id JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id WHERE c.teacher_id = ? ORDER BY s.submitted_at DESC LIMIT 4');
                    $stmt->execute([$user['id']]);
                    foreach ($stmt->fetchAll() as $row): ?><div class="simple-list-row"><span class="avatar tiny-avatar"><?= e(strtoupper(substr($row['student_name'], 0, 1))) ?></span><span><b><?= e($row['student_name']) ?></b><small><?= e($row['assignment_title']) ?></small></span><span class="badge"><?= $row['grade'] === null ? 'Review' : e($row['grade']) ?></span></div><?php endforeach; ?></article>
                    <article class="card performance-card"><div class="card-heading"><div><h2>Course Progress Overview</h2><p class="muted">Teaching activity</p></div></div><div class="chart-lines"><div class="chart-y"><span>100</span><span>75</span><span>50</span><span>25</span></div><svg viewBox="0 0 640 190" preserveAspectRatio="none" aria-label="Course progress chart"><path d="M0 138 C75 124 90 75 150 102 S230 85 290 60 S360 112 430 55 S525 62 570 30 S610 55 640 20" fill="none" stroke="#8b85ff" stroke-width="4" stroke-linecap="round"/></svg></div></article>
                    <article class="card quick-card"><h2>Quick actions</h2><p class="muted">Keep your courses moving.</p><a class="button primary" href="<?= e(page_url('manage-content')) ?>">Manage course content</a><a class="button secondary" href="<?= e(page_url('students')) ?>">View students</a></article>
                </section>
                <?php
            }
        } elseif ($page === 'courses') {
            $search = trim((string)($_GET['q'] ?? ''));
            if ($role === 'student') {
                $base = ' FROM courses c JOIN enrollments e ON e.course_id = c.id JOIN users t ON t.id = c.teacher_id WHERE e.student_id = ? AND e.status = "active"';
                $params = [$user['id']];
                if ($search !== '') {
                    $base .= ' AND (c.title LIKE ? OR c.subject LIKE ? OR t.name LIKE ? OR CAST(c.id AS CHAR) LIKE ?)';
                    array_push($params, "%$search%", "%$search%", "%$search%", "%$search%");
                }
                $count = $pdo->prepare('SELECT COUNT(*)' . $base); $count->execute($params);
                $pagination = paginate((int)$count->fetchColumn());
                $stmt = $pdo->prepare('SELECT c.id, c.title, c.subject, c.description, t.name AS teacher_name' . $base . ' ORDER BY c.title LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']);
                $stmt->execute($params); $rows = $stmt->fetchAll();
            } else {
                $base = ' FROM courses c JOIN users t ON t.id = c.teacher_id WHERE c.teacher_id = ?';
                $params = [$user['id']];
                if ($search !== '') {
                    $base .= ' AND (c.title LIKE ? OR c.subject LIKE ? OR CAST(c.id AS CHAR) LIKE ?)';
                    array_push($params, "%$search%", "%$search%", "%$search%");
                }
                $count = $pdo->prepare('SELECT COUNT(*)' . $base); $count->execute($params);
                $pagination = paginate((int)$count->fetchColumn());
                $stmt = $pdo->prepare('SELECT c.id, c.title, c.subject, c.description, t.name AS teacher_name' . $base . ' ORDER BY c.title LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']);
                $stmt->execute($params); $rows = $stmt->fetchAll();
            }
            ?>
            <section class="card table-card"><div class="card-heading"><div><h2><?= $role === 'teacher' ? 'Courses I teach' : 'Courses you are enrolled in' ?></h2><p class="muted">Search by course, subject, instructor, or ID.</p></div></div><form class="search-form"><input type="hidden" name="page" value="courses"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search courses..."><button class="button secondary">Search</button></form><div class="course-grid"><?php foreach ($rows as $row): ?><a class="course-card" href="<?= e(page_url('course', ['id' => $row['id']])) ?>"><span class="course-symbol"><?= icon('book') ?></span><span class="badge"><?= e($row['subject']) ?></span><h3><?= e($row['title']) ?></h3><p class="muted"><?= e($row['description'] ?: 'Explore lessons, course resources, and upcoming learning activities.') ?></p><div class="course-footer"><span><?= e($row['teacher_name']) ?></span><span class="muted">#<?= e($row['id']) ?></span></div></a><?php endforeach; ?></div><?php if (!$rows): ?><div class="empty-state">No courses match your search.</div><?php endif; ?><?php pagination_links($pagination, 'courses', $search); ?></section>
            <?php
        } elseif ($page === 'assignments') {
            $search = trim((string)($_GET['q'] ?? ''));
            $base = ' FROM assignments a JOIN courses c ON c.id = a.course_id JOIN enrollments e ON e.course_id = c.id LEFT JOIN submissions s ON s.assignment_id = a.id AND s.student_id = e.student_id WHERE e.student_id = ? AND e.status = "active"';
            $params = [$user['id']];
            if ($search !== '') {
                $base .= ' AND (a.title LIKE ? OR c.title LIKE ? OR CAST(a.id AS CHAR) LIKE ?)';
                array_push($params, "%$search%", "%$search%", "%$search%");
            }
            $count = $pdo->prepare('SELECT COUNT(*)' . $base); $count->execute($params);
            $pagination = paginate((int)$count->fetchColumn());
            $stmt = $pdo->prepare('SELECT a.id, a.title, a.instructions, a.due_date, a.due_time, c.title AS course_title, s.id AS submission_id, s.submitted_at' . $base . ' ORDER BY a.due_date, a.due_time LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']);
            $stmt->execute($params); $rows = $stmt->fetchAll();
            ?>
            <section class="card table-card"><div class="card-heading"><div><h2>Assignments</h2><p class="muted">Check the deadline before submitting your work.</p></div></div><form class="search-form"><input type="hidden" name="page" value="assignments"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search assignments or courses..."><button class="button secondary">Search</button></form>
            <?php foreach ($rows as $row): $closed = is_assignment_closed($row); ?><article class="assignment-row"><div class="assignment-symbol"><?= icon('task') ?></div><div class="assignment-body"><b><?= e($row['title']) ?></b><small><?= e($row['course_title']) ?> · Due <?= e(date('M j, Y', strtotime($row['due_date']))) ?> at <?= e(date('g:i A', strtotime($row['due_time']))) ?></small><?php if ($row['instructions']): ?><p><?= e($row['instructions']) ?></p><?php endif; ?></div><?php if ($row['submission_id']): ?><span class="badge success">Submitted</span><?php elseif ($closed): ?><span class="badge closed">Deadline Passed</span><?php else: ?><form method="post" class="inline-submit"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="submit_assignment"><input type="hidden" name="assignment_id" value="<?= e($row['id']) ?>"><input name="body" placeholder="Write a short response..." required><button class="button primary">Submit</button></form><?php endif; ?></article><?php endforeach; ?>
            <?php if (!$rows): ?><div class="empty-state">No assignments found.</div><?php endif; ?><?php pagination_links($pagination, 'assignments', $search); ?></section>
            <?php
        } elseif ($page === 'manage-content') {
            $stmt = $pdo->prepare('SELECT id, title FROM courses WHERE teacher_id = ? ORDER BY title'); $stmt->execute([$user['id']]); $courses = $stmt->fetchAll();
            $search = trim((string)($_GET['q'] ?? ''));
            $editKind = (string)($_GET['edit_kind'] ?? '');
            $editId = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
            $editItem = null;
            if ($editId && in_array($editKind, ['lesson', 'assignment'], true)) {
                $table = $editKind === 'lesson' ? 'lessons' : 'assignments';
                $stmt = $pdo->prepare("SELECT item.* FROM {$table} item JOIN courses c ON c.id = item.course_id WHERE item.id = ? AND c.teacher_id = ?");
                $stmt->execute([$editId, $user['id']]);
                $editItem = $stmt->fetch();
            }
            $query = 'SELECT item_id, kind, title, course_title, due_date, due_time, week_number FROM (SELECT l.id AS item_id, "lesson" AS kind, l.title, c.title AS course_title, l.due_date, l.due_time, l.week_number FROM lessons l JOIN courses c ON c.id = l.course_id WHERE c.teacher_id = ? UNION ALL SELECT a.id, "assignment", a.title, c.title, a.due_date, a.due_time, NULL FROM assignments a JOIN courses c ON c.id = a.course_id WHERE c.teacher_id = ?) content';
            $params = [$user['id'], $user['id']];
            if ($search !== '') { $query .= ' WHERE title LIKE ? OR course_title LIKE ? OR CAST(item_id AS CHAR) LIKE ?'; array_push($params, "%$search%", "%$search%", "%$search%"); }
            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM (' . $query . ') result'); $countStmt->execute($params); $pagination = paginate((int)$countStmt->fetchColumn());
            $stmt = $pdo->prepare($query . ' ORDER BY kind, title LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']); $stmt->execute($params); $items = $stmt->fetchAll();
            ?>
            <?php if ($editItem): ?><section class="card edit-content-card"><div class="card-heading"><div><h2>Edit <?= e($editKind) ?></h2><p class="muted">Update content and its due date/time.</p></div></div><form method="post" enctype="multipart/form-data" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_content"><input type="hidden" name="kind" value="<?= e($editKind) ?>"><input type="hidden" name="id" value="<?= e($editItem['id']) ?>"><label>Course<select name="course_id" required><?php foreach ($courses as $course): ?><option value="<?= e($course['id']) ?>" <?= (int)$editItem['course_id'] === (int)$course['id'] ? 'selected' : '' ?>><?= e($course['title']) ?></option><?php endforeach; ?></select></label><label>Title<input name="title" required value="<?= e($editItem['title']) ?>"></label><?php if ($editKind === 'lesson'): ?><label>Week number<input type="number" min="1" name="week_number" value="<?= e($editItem['week_number']) ?>"></label><div class="form-pair"><label>Due date<input type="date" name="due_date" required value="<?= e($editItem['due_date']) ?>"></label><label>Due time<input type="time" name="due_time" required value="<?= e(substr($editItem['due_time'], 0, 5)) ?>"></label></div><label>Description<textarea name="description" rows="3"><?= e($editItem['description']) ?></textarea></label><?php else: ?><div class="form-pair"><label>Due date<input type="date" name="due_date" required value="<?= e($editItem['due_date']) ?>"></label><label>Due time<input type="time" name="due_time" required value="<?= e(substr($editItem['due_time'], 0, 5)) ?>"></label></div><label>Instructions<textarea name="instructions" rows="3"><?= e($editItem['instructions']) ?></textarea></label><label>Replacement attachment (optional)<input type="file" name="attachment" accept=".pdf,.doc,.docx"></label><?php endif; ?><button class="button primary">Save changes</button><a class="button secondary" href="<?= e(page_url('manage-content', ['q' => $search])) ?>">Cancel</a></form></section><?php endif; ?>
            <section class="content-columns"><article class="card"><div class="card-heading"><div><h2>Create a lesson</h2><p class="muted">Organize weekly course content.</p></div></div><form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_content"><input type="hidden" name="kind" value="lesson"><label>Course<select name="course_id" required><?php foreach ($courses as $course): ?><option value="<?= e($course['id']) ?>"><?= e($course['title']) ?></option><?php endforeach; ?></select></label><label>Lesson title<input name="title" required placeholder="e.g. Arrays and Linked Lists"></label><label>Week number<input type="number" min="1" name="week_number" value="1"></label><div class="form-pair"><label>Due date<input type="date" name="due_date" required></label><label>Due time<input type="time" name="due_time" required></label></div><label>Description<textarea name="description" rows="3"></textarea></label><button class="button primary">Add lesson</button></form></article>
            <article class="card"><div class="card-heading"><div><h2>Create an assignment</h2><p class="muted">Set a clear due date and time.</p></div></div><form method="post" enctype="multipart/form-data" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_content"><input type="hidden" name="kind" value="assignment"><label>Course<select name="course_id" required><?php foreach ($courses as $course): ?><option value="<?= e($course['id']) ?>"><?= e($course['title']) ?></option><?php endforeach; ?></select></label><label>Assignment title<input name="title" required></label><div class="form-pair"><label>Due date<input type="date" name="due_date" required></label><label>Due time<input type="time" name="due_time" required></label></div><label>Instructions<textarea name="instructions" rows="3"></textarea></label><label>Attachment (PDF or DOC/DOCX, max 10 MB)<input type="file" name="attachment" accept=".pdf,.doc,.docx"></label><button class="button primary">Add assignment</button></form></article></section>
            <section class="card table-card"><div class="card-heading"><div><h2>Lessons & Assignments</h2><p class="muted">Search by title, course, or ID.</p></div></div><form class="search-form"><input type="hidden" name="page" value="manage-content"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search content..."><button class="button secondary">Search</button></form><div class="table-wrap"><table><thead><tr><th>Title</th><th>Type</th><th>Course</th><th>Schedule / Deadline</th><th>Actions</th></tr></thead><tbody><?php foreach ($items as $item): ?><tr><td><?= e($item['title']) ?> <small>#<?= e($item['item_id']) ?></small></td><td><?= ucfirst(e($item['kind'])) ?></td><td><?= e($item['course_title']) ?></td><td><?= e($item['due_date'] . ' ' . $item['due_time']) ?><?= $item['week_number'] ? ' · Week ' . e($item['week_number']) : '' ?></td><td class="admin-actions"><a class="text-link" href="<?= e(page_url('manage-content', ['q' => $search, 'edit_kind' => $item['kind'], 'edit_id' => $item['item_id']])) ?>">Edit</a><form method="post" onsubmit="return confirm('Remove this item?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_content"><input type="hidden" name="kind" value="<?= e($item['kind']) ?>"><input type="hidden" name="id" value="<?= e($item['item_id']) ?>"><button class="text-danger">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$items): ?><div class="empty-state">No course content yet.</div><?php endif; ?><?php pagination_links($pagination, 'manage-content', $search); ?></section>
            <?php
        } elseif ($page === 'students') {
            $search = trim((string)($_GET['q'] ?? ''));
            $base = ' FROM users u JOIN enrollments e ON e.student_id = u.id JOIN courses c ON c.id = e.course_id WHERE c.teacher_id = ? AND e.status = "active"';
            $params = [$user['id']];
            if ($search !== '') { $base .= ' AND (u.name LIKE ? OR u.email LIKE ? OR c.title LIKE ? OR CAST(u.id AS CHAR) LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%", "%$search%"); }
            $count = $pdo->prepare('SELECT COUNT(*)' . $base); $count->execute($params); $pagination = paginate((int)$count->fetchColumn());
            $stmt = $pdo->prepare('SELECT u.id, u.name, u.email, c.title AS course_title, e.enrolled_at' . $base . ' ORDER BY u.name LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']); $stmt->execute($params); $rows = $stmt->fetchAll();
            ?>
            <section class="card table-card"><div class="card-heading"><div><h2>Enrolled Students</h2><p class="muted">Search by name, email, course, or student ID.</p></div></div><form class="search-form"><input type="hidden" name="page" value="students"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search students..."><button class="button secondary">Search</button></form><div class="table-wrap"><table><thead><tr><th>Student</th><th>Email</th><th>Course</th><th>Enrollment date</th><th>ID</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?= e($row['name']) ?></td><td><?= e($row['email']) ?></td><td><?= e($row['course_title']) ?></td><td><?= e(date('M j, Y', strtotime($row['enrolled_at']))) ?></td><td>#<?= e($row['id']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$rows): ?><div class="empty-state">No students match your search.</div><?php endif; ?><?php pagination_links($pagination, 'students', $search); ?></section>
            <?php
        } elseif ($page === 'grading') {
            $search = trim((string)($_GET['q'] ?? ''));
            $base = ' FROM submissions s JOIN users u ON u.id = s.student_id JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id WHERE c.teacher_id = ?';
            $params = [$user['id']];
            if ($search !== '') { $base .= ' AND (u.name LIKE ? OR u.email LIKE ? OR a.title LIKE ? OR c.title LIKE ? OR CAST(s.id AS CHAR) LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%", "%$search%", "%$search%"); }
            $count = $pdo->prepare('SELECT COUNT(*)' . $base); $count->execute($params); $pagination = paginate((int)$count->fetchColumn());
            $stmt = $pdo->prepare('SELECT s.id, s.body, s.submitted_at, s.grade, s.feedback, u.name AS student_name, u.email, a.title AS assignment_title, a.due_date, a.due_time' . $base . ' ORDER BY s.submitted_at DESC LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']); $stmt->execute($params); $rows = $stmt->fetchAll();
            ?>
            <section class="card table-card"><div class="card-heading"><div><h2>Submission grading</h2><p class="muted">Filter by learner, email, course work, or submission ID.</p></div></div><form class="search-form"><input type="hidden" name="page" value="grading"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search submissions..."><button class="button secondary">Search</button></form><?php foreach ($rows as $row): $late = strtotime($row['submitted_at']) > strtotime($row['due_date'] . ' ' . $row['due_time']); ?><article class="submission-row"><div class="submission-meta"><b><?= e($row['student_name']) ?></b><small><?= e($row['email']) ?> · <?= e($row['assignment_title']) ?></small><?php if ($late): ?><span class="badge closed">Late attempt</span><?php endif; ?><p><?= e($row['body']) ?></p></div><form method="post" class="grade-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="grade_submission"><input type="hidden" name="submission_id" value="<?= e($row['id']) ?>"><label>Grade<input type="number" min="0" step="0.1" name="grade" value="<?= e($row['grade']) ?>"></label><label>Feedback<input name="feedback" value="<?= e($row['feedback']) ?>" placeholder="Feedback"></label><button class="button primary">Save</button></form></article><?php endforeach; ?><?php if (!$rows): ?><div class="empty-state">No submissions found.</div><?php endif; ?><?php pagination_links($pagination, 'grading', $search); ?></section>
            <?php
        } elseif ($page === 'calendar' || $page === 'live-classes') {
            $filter = $role === 'student' ? 'en.student_id = ?' : 'c.teacher_id = ?';
            $enrollmentJoin = $role === 'student' ? ' JOIN enrollments en ON en.course_id = c.id AND en.status = "active"' : '';
            $teacherName = $role === 'student' ? 't.name' : 'NULL';
            $monthStart = null;
            $calendarStart = null;
            $calendarEnd = null;
            if ($role === 'student' && $page === 'calendar') {
                $requestedMonth = (string)($_GET['month'] ?? date('Y-m'));
                $monthDate = DateTimeImmutable::createFromFormat('!Y-m', $requestedMonth);
                $dateErrors = DateTimeImmutable::getLastErrors();
                if (!$monthDate || $monthDate->format('Y-m') !== $requestedMonth || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))) {
                    $monthDate = new DateTimeImmutable('first day of this month');
                }
                $monthStart = $monthDate->modify('first day of this month');
                $calendarStart = $monthStart->modify('-' . (int)$monthStart->format('w') . ' days');
                $calendarEnd = $calendarStart->modify('+42 days');
                $calendarDayCount = (int)(ceil(((int)$monthStart->format('t') + (int)$monthStart->format('w')) / 7) * 7);
            }
            $sql = "SELECT title, event_type, starts_at, course_title, teacher_name FROM (
                SELECT l.title, 'lesson' AS event_type, COALESCE(l.scheduled_at, TIMESTAMP(l.due_date, l.due_time)) AS starts_at, c.title AS course_title, {$teacherName} AS teacher_name FROM lessons l JOIN courses c ON c.id = l.course_id{$enrollmentJoin} JOIN users t ON t.id = c.teacher_id WHERE {$filter}
                UNION ALL
                SELECT a.title, 'assignment', TIMESTAMP(a.due_date, a.due_time), c.title, {$teacherName} FROM assignments a JOIN courses c ON c.id = a.course_id{$enrollmentJoin} JOIN users t ON t.id = c.teacher_id WHERE {$filter}
                UNION ALL
                SELECT ev.title, ev.event_type, ev.starts_at, c.title, {$teacherName} FROM calendar_events ev JOIN courses c ON c.id = ev.course_id{$enrollmentJoin} JOIN users t ON t.id = c.teacher_id WHERE {$filter}
            ) calendar_feed ORDER BY starts_at LIMIT 100";
            if ($calendarStart && $calendarEnd) {
                $sql = str_replace(' ORDER BY starts_at LIMIT 100', ' WHERE starts_at >= ? AND starts_at < ? ORDER BY starts_at', $sql);
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_merge(array_fill(0, 3, $user['id']), [$calendarStart->format('Y-m-d H:i:s'), $calendarEnd->format('Y-m-d H:i:s')]));
            } else {
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_fill(0, 3, $user['id']));
            }
            $events = $stmt->fetchAll();
            if ($page === 'live-classes') {
                $events = array_values(array_filter($events, static fn(array $event): bool => $event['event_type'] === 'class'));
            }
            ?>
            <?php if ($role === 'student' && $page === 'calendar'): ?>
                <?php
                $eventsByDate = [];
                foreach ($events as $event) {
                    $eventDate = date('Y-m-d', strtotime($event['starts_at']));
                    $eventsByDate[$eventDate][] = $event;
                }
                $previousMonth = $monthStart->modify('-1 month')->format('Y-m');
                $nextMonth = $monthStart->modify('+1 month')->format('Y-m');
                $today = date('Y-m-d');
                ?>
                <section class="card calendar-card">
                    <div class="calendar-toolbar">
                        <div>
                            <h2><?= e($monthStart->format('F Y')) ?></h2>
                            <p class="muted">Your classes, lessons, and assignment deadlines</p>
                        </div>
                        <div class="calendar-controls">
                            <a class="calendar-nav-button" href="<?= e(page_url('calendar', ['month' => $previousMonth])) ?>" aria-label="Previous month">‹</a>
                            <a class="calendar-today-button" href="<?= e(page_url('calendar', ['month' => date('Y-m')])) ?>">Today</a>
                            <a class="calendar-nav-button" href="<?= e(page_url('calendar', ['month' => $nextMonth])) ?>" aria-label="Next month">›</a>
                        </div>
                    </div>
                    <div class="calendar-grid" role="grid" aria-label="<?= e($monthStart->format('F Y')) ?>">
                        <?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $weekday): ?>
                            <div class="calendar-weekday" role="columnheader"><span><?= e($weekday) ?></span><span class="weekday-short"><?= e(substr($weekday, 0, 1)) ?></span></div>
                        <?php endforeach; ?>
                        <?php for ($dayIndex = 0; $dayIndex < $calendarDayCount; $dayIndex++):
                            $cellDate = $calendarStart->modify('+' . $dayIndex . ' days');
                            $dateKey = $cellDate->format('Y-m-d');
                            $dayEvents = $eventsByDate[$dateKey] ?? [];
                            $classes = ['calendar-day'];
                            if ($cellDate->format('m') !== $monthStart->format('m')) { $classes[] = 'outside-month'; }
                            if ($dateKey === $today) { $classes[] = 'is-today'; }
                            ?>
                            <div class="<?= e(implode(' ', $classes)) ?>" role="gridcell" aria-label="<?= e($cellDate->format('l, F j')) ?>">
                                <span class="calendar-day-number"><?= e($cellDate->format('j')) ?></span>
                                <?php foreach (array_slice($dayEvents, 0, 2) as $dayEvent): ?>
                                    <div class="calendar-event <?= e('event-' . preg_replace('/[^a-z]/', '', strtolower((string)$dayEvent['event_type']))) ?>" title="<?= e($dayEvent['title'] . ' · ' . $dayEvent['course_title']) ?>">
                                        <span><?= e(date('g:i', strtotime($dayEvent['starts_at']))) ?></span>
                                        <b><?= e($dayEvent['title']) ?></b>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (count($dayEvents) > 2): ?><span class="calendar-more">+<?= count($dayEvents) - 2 ?> more</span><?php endif; ?>
                            </div>
                        <?php endfor; ?>
                    </div>
                    <div class="calendar-legend"><span><i class="legend-class"></i>Classes</span><span><i class="legend-lesson"></i>Lessons</span><span><i class="legend-assignment"></i>Assignments</span></div>
                </section>
            <?php else: ?>
                <section class="card table-card"><div class="card-heading"><div><h2><?= $page === 'live-classes' ? 'Live Classes' : 'Planner & Calendar' ?></h2><p class="muted">Lessons and assignments scheduled by week and due date.</p></div></div><div class="timeline"><?php foreach ($events as $event): ?><div class="timeline-row"><div class="timeline-date"><b><?= e(date('d', strtotime($event['starts_at']))) ?></b><small><?= e(date('M', strtotime($event['starts_at']))) ?></small></div><span class="timeline-dot"></span><div class="timeline-content"><b><?= e($event['title']) ?></b><small><?= e($event['course_title'] ?? 'LLMS activity') ?><?= $event['teacher_name'] ? ' · ' . e($event['teacher_name']) : '' ?></small><span class="badge"><?= ucfirst(e($event['event_type'])) ?> · <?= e(date('g:i A', strtotime($event['starts_at']))) ?></span></div></div><?php endforeach; ?><?php if (!$events): ?><div class="empty-state">No events have been added to your calendar yet.</div><?php endif; ?></div></section>
            <?php endif; ?>
            <?php
        } elseif ($page === 'attendance') {
            $studentId = $user['id'];
            $attended = $role === 'student' ? metric($pdo, 'SELECT COUNT(*) FROM attendance_records WHERE student_id = ? AND status IN ("present", "late")', [$studentId]) : metric($pdo, 'SELECT COUNT(*) FROM attendance_records r JOIN courses c ON c.id = r.course_id WHERE c.teacher_id = ? AND r.status IN ("present", "late")', [$user['id']]);
            $total = $role === 'student' ? metric($pdo, 'SELECT COUNT(*) FROM attendance_records WHERE student_id = ?', [$studentId]) : metric($pdo, 'SELECT COUNT(*) FROM attendance_records r JOIN courses c ON c.id = r.course_id WHERE c.teacher_id = ?', [$user['id']]);
            ?>
            <section class="card ring-card centered-card"><div class="card-heading"><div><h2>Attendance</h2><p class="muted">Your attendance record</p></div></div><?php progress_ring($total ? (int)round(100 * $attended / $total) : 0, 'Attendance', $attended . ' of ' . $total . ' sessions attended'); ?></section>
            <?php
        } elseif ($page === 'grades') {
            $stmt = $pdo->prepare('SELECT a.title, c.title AS course_title, s.grade, s.feedback FROM submissions s JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id WHERE s.student_id = ? ORDER BY s.submitted_at DESC LIMIT 100'); $stmt->execute([$user['id']]); $rows = $stmt->fetchAll();
            ?><section class="card table-card"><div class="card-heading"><div><h2>Grades & GPA</h2><p class="muted">A clear view of your submitted work.</p></div><div class="gpa-box"><small>GPA</small><b>3.7 / 4.0</b></div></div><div class="table-wrap"><table><thead><tr><th>Assignment</th><th>Course</th><th>Grade</th><th>Feedback</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?= e($row['title']) ?></td><td><?= e($row['course_title']) ?></td><td><?= $row['grade'] === null ? 'Pending' : e($row['grade']) ?></td><td><?= e($row['feedback']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$rows): ?><div class="empty-state">Graded work will show here after you submit assignments.</div><?php endif; ?></section><?php
        } elseif ($page === 'course') {
            $courseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
            $courseSql = $role === 'teacher'
                ? 'SELECT c.id, c.title, c.subject, c.description, u.name AS teacher_name FROM courses c JOIN users u ON u.id = c.teacher_id WHERE c.id = ? AND c.teacher_id = ?'
                : 'SELECT c.id, c.title, c.subject, c.description, u.name AS teacher_name FROM courses c JOIN users u ON u.id = c.teacher_id JOIN enrollments e ON e.course_id = c.id WHERE c.id = ? AND e.student_id = ? AND e.status = "active"';
            $stmt = $pdo->prepare($courseSql);
            $stmt->execute([$courseId, $user['id']]);
            $course = $stmt->fetch();
            if (!$course) {
                echo '<div class="notice error">Course not found or you do not have access.</div>';
            } else {
                ?><section class="card course-detail-card"><span class="badge"><?= e($course['subject']) ?></span><h2><?= e($course['title']) ?></h2><p class="muted"><?= e($course['description'] ?: 'Course resources and planned activities.') ?></p><p class="course-teacher">Instructor: <b><?= e($course['teacher_name']) ?></b></p></section><?php
                if ($role === 'teacher') {
                    $search = trim((string)($_GET['q'] ?? ''));
                    $base = ' FROM users u JOIN enrollments e ON e.student_id = u.id WHERE e.course_id = ? AND e.status = "active"';
                    $params = [$courseId];
                    if ($search !== '') {
                        $base .= ' AND (u.name LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR) LIKE ?)';
                        array_push($params, "%$search%", "%$search%", "%$search%");
                    }
                    $count = $pdo->prepare('SELECT COUNT(*)' . $base);
                    $count->execute($params);
                    $pagination = paginate((int)$count->fetchColumn());
                    $stmt = $pdo->prepare('SELECT u.id, u.name, u.email, e.enrolled_at' . $base . ' ORDER BY u.name LIMIT ' . $pagination['per_page'] . ' OFFSET ' . $pagination['offset']);
                    $stmt->execute($params);
                    $students = $stmt->fetchAll();
                    ?><section class="card table-card"><div class="card-heading"><div><h2>Enrolled Students</h2><p class="muted">Search this class by name, email, or student ID.</p></div></div><form class="search-form"><input type="hidden" name="page" value="course"><input type="hidden" name="id" value="<?= e($courseId) ?>"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search students in this course..."><button class="button secondary">Search</button></form><div class="table-wrap"><table><thead><tr><th>Student</th><th>Email</th><th>Enrollment date</th><th>ID</th></tr></thead><tbody><?php foreach ($students as $student): ?><tr><td><?= e($student['name']) ?></td><td><?= e($student['email']) ?></td><td><?= e(date('M j, Y', strtotime($student['enrolled_at']))) ?></td><td>#<?= e($student['id']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php if (!$students): ?><div class="empty-state">No students match this search.</div><?php endif; ?><?php pagination_links($pagination, 'course', $search, ['id' => $courseId]); ?></section><?php
                } else {
                    $stmt = $pdo->prepare('SELECT title, due_date, due_time, week_number FROM lessons WHERE course_id = ? ORDER BY due_date, due_time');
                    $stmt->execute([$courseId]);
                    $lessons = $stmt->fetchAll();
                    ?><section class="card table-card"><div class="card-heading"><div><h2>Course Plan</h2><p class="muted">Weekly lessons and learning activities.</p></div></div><?php foreach ($lessons as $lesson): ?><div class="simple-list-row"><span class="dot purple-dot"></span><span><b>Week <?= e($lesson['week_number']) ?> · <?= e($lesson['title']) ?></b></span><time><?= e(date('M j, g:i A', strtotime($lesson['due_date'] . ' ' . $lesson['due_time']))) ?></time></div><?php endforeach; ?><?php if (!$lessons): ?><div class="empty-state">No lessons have been scheduled yet.</div><?php endif; ?></section><?php
                }
            }
        } elseif ($page === 'instructor') {
            $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
            $stmt = $pdo->prepare('SELECT id, name, email, phone, bio, avatar_path FROM users WHERE id = ? AND role = "teacher" AND EXISTS (SELECT 1 FROM courses c JOIN enrollments e ON e.course_id = c.id WHERE c.teacher_id = users.id AND e.student_id = ?)'); $stmt->execute([$id, $user['id']]); $instructor = $stmt->fetch();
            if (!$instructor) { echo '<div class="notice error">Instructor profile not found.</div>'; } else {
                $stmt = $pdo->prepare('SELECT c.id, c.title, c.subject, ev.title AS event_title, ev.starts_at FROM courses c LEFT JOIN calendar_events ev ON ev.course_id = c.id WHERE c.teacher_id = ? ORDER BY c.title, ev.starts_at'); $stmt->execute([$id]); $courses = $stmt->fetchAll();
                ?><section class="card profile-card"><?= instructor_avatar($instructor, 'profile-avatar') ?><div><p class="eyebrow">INSTRUCTOR</p><h2><?= e($instructor['name']) ?></h2><p class="muted"><?= e($instructor['bio'] ?: 'Dedicated to helping students learn and grow.') ?></p><p><b>Contact:</b> <a class="text-link" href="mailto:<?= e($instructor['email']) ?>"><?= e($instructor['email']) ?></a><?= $instructor['phone'] ? ' · ' . e($instructor['phone']) : '' ?></p></div></section><section class="card table-card"><div class="card-heading"><div><h2>Courses, subjects & schedule</h2><p class="muted">Subjects and upcoming sessions led by this instructor.</p></div></div><div class="table-wrap"><table><thead><tr><th>Course</th><th>Subject</th><th>Schedule</th></tr></thead><tbody><?php foreach ($courses as $course): ?><tr><td><?= e($course['title']) ?></td><td><?= e($course['subject']) ?></td><td><?= $course['starts_at'] ? e($course['event_title'] . ' · ' . date('M j, g:i A', strtotime($course['starts_at']))) : 'Schedule to be announced' ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php
            }
        } elseif ($page === 'profile') {
            $stmt = $pdo->prepare('SELECT name, email, role, created_at FROM users WHERE id = ?');
            $stmt->execute([$user['id']]);
            $profile = $stmt->fetch();
            ?><section class="profile-layout"><article class="card profile-card"><span class="avatar profile-avatar"><?= e(strtoupper(substr($profile['name'], 0, 1))) ?></span><div><p class="eyebrow">MY PROFILE</p><h2><?= e($profile['name']) ?></h2><p class="muted"><?= ucfirst(e($profile['role'])) ?> · LLMS member since <?= e(date('M Y', strtotime($profile['created_at']))) ?></p><p><a class="text-link" href="mailto:<?= e($profile['email']) ?>"><?= e($profile['email']) ?></a></p></div></article><article class="card achievements-card"><div class="card-heading"><div><h2>Achievements</h2><p class="muted">Celebrate your learning milestones.</p></div></div><div class="achievement-grid"><div class="achievement-item"><span>✦</span><b>First Steps</b><small>Joined the LLMS community</small></div><div class="achievement-item"><span>◷</span><b>Consistent Learner</b><small>Build a daily study streak</small></div><div class="achievement-item"><span>✓</span><b>Course Explorer</b><small>Discover your enrolled courses</small></div></div></article></section><?php
        } else {
            ?><section class="card"><div class="card-heading"><div><h2><?= e($title) ?></h2><p class="muted">This space is ready for your learning workflow.</p></div></div><div class="empty-state">No new items to show.</div></section><?php
        }
        ?>
    </main>
</div>
<nav class="mobile-bottom-nav"><a class="<?= $page === 'dashboard' ? 'active' : '' ?>" href="<?= e(page_url('dashboard')) ?>"><?= icon('dashboard') ?><span>Home</span></a><a class="<?= $page === 'courses' ? 'active' : '' ?>" href="<?= e(page_url('courses')) ?>"><?= icon('book') ?><span>Classes</span></a><a class="<?= $page === 'calendar' ? 'active' : '' ?>" href="<?= e(page_url('calendar')) ?>"><?= icon('calendar') ?><span>Planner</span></a><a class="<?= $page === 'profile' ? 'active' : '' ?>" href="<?= e(page_url('profile')) ?>"><?= icon('profile') ?><span>Profile</span></a></nav>
<script src="assets/search.js"></script>
</body></html>
