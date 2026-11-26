
<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Тек POST сұранысына рұқсат.');
}

if (!csrfValid()) {
    http_response_code(403);
    exit('CSRF тексерісі өтпеді.');
}

$userId = (int)$_SESSION['user_id'];
$action = $_POST['action'] ?? '';

$taskId = filter_var(
    $_POST['task_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// DELETE: тапсырманы жою
// TOGGLE: тапсырманың статусын өзгерту
if ($action === 'delete' || $action === 'toggle') {

    if (!$taskId) {
        http_response_code(400);
        exit('Тапсырма ID дұрыс емес.');
    }

    if ($action === 'delete') {

        $stmt = $pdo->prepare(
            'DELETE FROM tasks
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$taskId, $userId]);

        $_SESSION['task_message'] = 'Тапсырма жойылды.';

    } else {

        $stmt = $pdo->prepare(
            "UPDATE tasks
             SET status = CASE
                WHEN status = 'pending'
                THEN 'completed'
                ELSE 'pending'
             END
             WHERE id = ? AND user_id = ?"
        );
        $stmt->execute([$taskId, $userId]);

        $_SESSION['task_message'] =
            'Тапсырманың статусы өзгерді.';
    }

    header('Location: tasks.php');
    exit;
}

// CREATE немесе UPDATE
if (!in_array($action, ['create','update'], true)) {
    http_response_code(400);
    exit('Белгісіз әрекет.');
}

if ($action === 'update' && !$taskId) {
    http_response_code(400);
    exit('Тапсырма ID дұрыс емес.');
}

// Өз тапсырмасын ғана өңдеуге рұқсат
if ($action === 'update') {
    $check = $pdo->prepare(
        'SELECT id FROM tasks
         WHERE id = ? AND user_id = ?'
    );
    $check->execute([$taskId, $userId]);

    if (!$check->fetch()) {
        http_response_code(404);
        exit('Тапсырма табылмады.');
    }
}

// Формадан мәліметтерді алу
$title = $_POST['title'] ?? '';
$description = $_POST['description'] ?? '';
$dueDate = $_POST['due_date'] ?? '';
$priority = $_POST['priority'] ?? 'medium';
$status = $_POST['status'] ?? 'pending';
$rawCategory = $_POST['category_id'] ?? '';
$flag = isset($_POST['is_flagged']) ? 1 : 0;

$title = is_string($title) ? trim($title) : '';
$description = is_string($description)
    ? trim($description) : '';
$dueDate = is_string($dueDate) ? trim($dueDate) : '';

$errors = [];

// Атауын тексеру
if (mb_strlen($title) < 1 || mb_strlen($title) > 150) {
    $errors[] = 'Атауы 1–150 таңба болуы керек.';
}

// Сипаттамасын тексеру
if (mb_strlen($description) > 2000) {
    $errors[] = 'Сипаттама тым ұзын.';
}

// Мерзімді тексеру
if ($dueDate !== '') {
    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d', $dueDate
    );

    if (!$date || $date->format('Y-m-d') !== $dueDate) {
        $errors[] = 'Күн дұрыс енгізілмеген.';
    }
} else {
    $dueDate = null;
}

// Басымдық пен статусты тексеру
if (!in_array(
    $priority,
    ['low','medium','high'],
    true
)) {
    $errors[] = 'Басымдық дұрыс емес.';
}

if (!in_array(
    $status,
    ['pending','completed'],
    true
)) {
    $errors[] = 'Статус дұрыс емес.';
}

// Пәннің ID нөмірін тексеру
$categoryId = null;
$taskColor = 'blue';

if ($rawCategory !== '') {

    $categoryId = filter_var(
        $rawCategory,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$categoryId) {
        $errors[] = 'Пән дұрыс таңдалмаған.';
    } else {

        // Таңдалған пән осы пайдаланушыныкі ме?
        $stmt = $pdo->prepare(
            'SELECT color FROM categories
             WHERE id = ? AND user_id = ?'
        );

        $stmt->execute([$categoryId, $userId]);
        $category = $stmt->fetch();

        if (!$category) {
            $errors[] = 'Пән табылмады.';
        } else {
            $taskColor = $category['color'];
        }
    }
}

if ($errors) {
    $_SESSION['task_error'] = implode(' ', $errors);

    $redirect = $action === 'update'
        ? 'edit_task.php?id=' . $taskId
        : 'tasks.php';

    header('Location: ' . $redirect);
    exit;
}

// Жаңа тапсырма
if ($action === 'create') {

    $stmt = $pdo->prepare(
        'INSERT INTO tasks
         (user_id, category_id, title, description,
          due_date, status, priority, color, is_flagged)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        $userId,
        $categoryId,
        $title,
        $description,
        $dueDate,
        'pending',
        $priority,
        $taskColor,
        $flag
    ]);

    $_SESSION['task_message'] = 'Тапсырма қосылды.';

// Бар тапсырманы өңдеу
} else {

    $stmt = $pdo->prepare(
        'UPDATE tasks
         SET category_id = ?,
             title = ?,
             description = ?,
             due_date = ?,
             status = ?,
             priority = ?,
             color = ?,
             is_flagged = ?
         WHERE id = ? AND user_id = ?'
    );

    $stmt->execute([
        $categoryId,
        $title,
        $description,
        $dueDate,
        $status,
        $priority,
        $taskColor,
        $flag,
        $taskId,
        $userId
    ]);

    $_SESSION['task_message'] =
        'Тапсырма жаңартылды.';
}

header('Location: tasks.php');
exit;
