<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$page = (string)($_GET['page'] ?? 'dashboard');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'login') {
            if (authenticate_user($pdo, trim((string)($_POST['email'] ?? '')), (string)($_POST['password'] ?? ''))) {
                redirect('index.php');
            }
            $error = 'Email or password is incorrect, or this account cannot access the learning portal.';
            $page = 'login';
        } elseif ($action === 'logout') {
            logout_user();
            redirect('index.php?page=login');
        } elseif ($action === 'submit_assignment') {
            $user = require_role('student');
            $assignmentId = filter_input(INPUT_POST, 'assignment_id', FILTER_VALIDATE_INT);
            $body = trim((string)($_POST['body'] ?? ''));
            $stmt = $pdo->prepare('SELECT a.id, a.due_date, a.due_time FROM assignments a JOIN enrollments e ON e.course_id = a.course_id WHERE a.id = ? AND e.student_id = ? AND e.status = "active"');
            $stmt->execute([$assignmentId, $user['id']]);
            $assignment = $stmt->fetch();
            if (!$assignment) {
                throw new RuntimeException('Assignment not found for your enrolled courses.');
            }
            if (is_assignment_closed($assignment)) {
                throw new RuntimeException('Deadline passed. Late submissions are not accepted.');
            }
            if ($body === '') {
                throw new RuntimeException('Add your submission before sending it.');
            }
            $stmt = $pdo->prepare('INSERT INTO submissions (assignment_id, student_id, body) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE body = VALUES(body), submitted_at = CURRENT_TIMESTAMP');
            $stmt->execute([$assignmentId, $user['id'], $body]);
            set_flash('Your work was submitted.');
            redirect('index.php?page=assignments');
        } elseif ($action === 'save_content') {
            $teacher = require_role('teacher');
            $kind = (string)($_POST['kind'] ?? '');
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $courseId = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
            $courseCheck = $pdo->prepare('SELECT id FROM courses WHERE id = ? AND teacher_id = ?');
            $courseCheck->execute([$courseId, $teacher['id']]);
            if (!$courseCheck->fetch()) {
                throw new RuntimeException('Choose one of your courses.');
            }
            if ($kind === 'lesson') {
                $title = trim((string)($_POST['title'] ?? ''));
                $description = trim((string)($_POST['description'] ?? ''));
                $week = max(1, (int)($_POST['week_number'] ?? 1));
                $dueDate = (string)($_POST['due_date'] ?? '');
                $dueTime = (string)($_POST['due_time'] ?? '');
                if ($title === '' || !valid_date($dueDate) || !valid_time($dueTime)) {
                    throw new RuntimeException('Provide a lesson title and valid schedule date and time.');
                }
                $scheduled = $dueDate . ' ' . $dueTime . ':00';
                if ($id) {
                    $existing = $pdo->prepare('SELECT id FROM lessons WHERE id = ? AND course_id = ?');
                    $existing->execute([$id, $courseId]);
                    if (!$existing->fetch()) {
                        throw new RuntimeException('Lesson not found in the selected course.');
                    }
                    $stmt = $pdo->prepare('UPDATE lessons SET title = ?, description = ?, week_number = ?, due_date = ?, due_time = ?, scheduled_at = ? WHERE id = ? AND course_id = ?');
                    $stmt->execute([$title, $description, $week, $dueDate, $dueTime, $scheduled, $id, $courseId]);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO lessons (course_id, title, description, week_number, due_date, due_time, scheduled_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$courseId, $title, $description, $week, $dueDate, $dueTime, $scheduled]);
                }
            } elseif ($kind === 'assignment') {
                $title = trim((string)($_POST['title'] ?? ''));
                $dueDate = (string)($_POST['due_date'] ?? '');
                $dueTime = (string)($_POST['due_time'] ?? '');
                $instructions = trim((string)($_POST['instructions'] ?? ''));
                $attachment = null;
                if ($title === '' || !valid_date($dueDate) || !valid_time($dueTime)) {
                    throw new RuntimeException('Provide a title and valid due date and time.');
                }
                if (!empty($_FILES['attachment']['name'])) {
                    $allowed = ['pdf' => ['application/pdf'], 'doc' => ['application/msword'], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document']];
                    $extension = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
                    if ($_FILES['attachment']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['attachment']['tmp_name'])) {
                        throw new RuntimeException('The attachment upload failed.');
                    }
                    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['attachment']['tmp_name']);
                    if (!isset($allowed[$extension]) || !in_array($mime, $allowed[$extension], true) || $_FILES['attachment']['size'] > 10 * 1024 * 1024) {
                        throw new RuntimeException('Attachment must be a PDF or Word document smaller than 10 MB.');
                    }
                    $folder = __DIR__ . '/uploads/assignments';
                    if (!is_dir($folder) && !mkdir($folder, 0750, true) && !is_dir($folder)) {
                        throw new RuntimeException('Could not create the assignment upload directory.');
                    }
                    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
                    if (!move_uploaded_file($_FILES['attachment']['tmp_name'], $folder . '/' . $filename)) {
                        throw new RuntimeException('Could not save the attachment.');
                    }
                    $attachment = 'uploads/assignments/' . $filename;
                }
                if ($id) {
                    $existing = $pdo->prepare('SELECT id FROM assignments WHERE id = ? AND course_id = ?');
                    $existing->execute([$id, $courseId]);
                    if (!$existing->fetch()) {
                        throw new RuntimeException('Assignment not found in the selected course.');
                    }
                    $stmt = $pdo->prepare('UPDATE assignments SET title = ?, instructions = ?, due_date = ?, due_time = ?, attachment_path = COALESCE(?, attachment_path) WHERE id = ? AND course_id = ?');
                    $stmt->execute([$title, $instructions, $dueDate, $dueTime, $attachment, $id, $courseId]);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO assignments (course_id, title, instructions, due_date, due_time, attachment_path) VALUES (?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$courseId, $title, $instructions, $dueDate, $dueTime, $attachment]);
                }
            } else {
                throw new RuntimeException('Unsupported content type.');
            }
            set_flash(ucfirst($kind) . ' saved successfully.');
            redirect('index.php?page=manage-content');
        } elseif ($action === 'delete_content') {
            $teacher = require_role('teacher');
            $kind = (string)($_POST['kind'] ?? '');
            $table = $kind === 'lesson' ? 'lessons' : ($kind === 'assignment' ? 'assignments' : '');
            if ($table === '') {
                throw new RuntimeException('Unsupported content type.');
            }
            $stmt = $pdo->prepare("DELETE item FROM {$table} item JOIN courses c ON c.id = item.course_id WHERE item.id = ? AND c.teacher_id = ?");
            $stmt->execute([(int)($_POST['id'] ?? 0), $teacher['id']]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Content not found in your courses.');
            }
            set_flash('Content removed.');
            redirect('index.php?page=manage-content');
        } elseif ($action === 'grade_submission') {
            $teacher = require_role('teacher');
            $id = filter_input(INPUT_POST, 'submission_id', FILTER_VALIDATE_INT);
            $gradeInput = trim((string)($_POST['grade'] ?? ''));
            if ($gradeInput !== '' && (!is_numeric($gradeInput) || (float)$gradeInput < 0 || (float)$gradeInput > 100)) {
                throw new RuntimeException('Grade must be a number from 0 to 100.');
            }
            $grade = $gradeInput === '' ? null : (float)$gradeInput;
            $feedback = trim((string)($_POST['feedback'] ?? ''));
            $existing = $pdo->prepare('SELECT s.id FROM submissions s JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id WHERE s.id = ? AND c.teacher_id = ?');
            $existing->execute([$id, $teacher['id']]);
            if (!$existing->fetch()) {
                throw new RuntimeException('Submission not found in your courses.');
            }
            $stmt = $pdo->prepare('UPDATE submissions s JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id SET s.grade = ?, s.feedback = ? WHERE s.id = ? AND c.teacher_id = ?');
            $stmt->execute([$grade, $feedback, $id, $teacher['id']]);
            set_flash('Grade saved.');
            redirect('index.php?page=grading');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        $error = 'The request could not be completed. Please check the provided information and try again.';
    }
}

require __DIR__ . '/includes/views.php';
