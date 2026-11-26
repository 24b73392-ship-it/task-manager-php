
<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$pageTitle = 'Менің пәндерім | Task Manager';

function h($v): string {
    return htmlspecialchars(
        (string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
    );
}

$colors = [
    'red' => ['Қызыл', '#ef4444'],
    'blue' => ['Көк', '#3b82f6'],
    'green' => ['Жасыл', '#22c55e'],
    'orange' => ['Сары', '#f59e0b'],
    'purple' => ['Күлгін', '#8b5cf6']
];

// POST: пән қосу, өзгерту, жою
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrfValid()) {
        http_response_code(403);
        exit('Қауіпсіздік тексерісі өтпеді.');
    }

    $action = $_POST['action'] ?? '';
    $name = $_POST['name'] ?? '';
    $color = $_POST['color'] ?? 'blue';

    $name = is_string($name) ? trim($name) : '';

    $subjectId = filter_var(
        $_POST['subject_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $error = '';

    if (in_array($action, ['create', 'update'], true)) {

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $error = 'Пән атауы 2–100 таңба болуы керек.';
        } elseif (!is_string($color) || !isset($colors[$color])) {
            $error = 'Түс дұрыс таңдалмаған.';
        } elseif ($action === 'update' && !$subjectId) {
            $error = 'Пән нөмірі дұрыс емес.';
        }

        // Бір аккаунттағы пән аттарын қайталамау
        if ($error === '') {
            $check = $pdo->prepare(
                'SELECT id FROM categories
                 WHERE user_id = ? AND name = ? AND id <> ?'
            );
            $check->execute([$userId, $name, $subjectId ?: 0]);

            if ($check->fetch()) {
                $error = 'Мұндай пән бұрын қосылған.';
            }
        }

        if ($error === '') {
            if ($action === 'create') {

                $stmt = $pdo->prepare(
                    'INSERT INTO categories (user_id, name, color)
                     VALUES (?, ?, ?)'
                );
                $stmt->execute([$userId, $name, $color]);

                $_SESSION['subject_message'] = 'Пән қосылды.';

            } else {

                $check = $pdo->prepare(
                    'SELECT id FROM categories
                     WHERE id = ? AND user_id = ?'
                );
                $check->execute([$subjectId, $userId]);

                if (!$check->fetch()) {
                    $error = 'Пән табылмады.';
                } else {
                    $pdo->beginTransaction();

                    try {
                        $stmt = $pdo->prepare(
                            'UPDATE categories SET name = ?, color = ?
                             WHERE id = ? AND user_id = ?'
                        );
                        $stmt->execute([
                            $name, $color, $subjectId, $userId
                        ]);

                        // Байланысқан тапсырмалардың түсін жаңарту
                        $stmt = $pdo->prepare(
                            'UPDATE tasks SET color = ?
                             WHERE category_id = ? AND user_id = ?'
                        );
                        $stmt->execute([$color, $subjectId, $userId]);

                        $pdo->commit();
                        $_SESSION['subject_message'] =
                            'Пән өзгертілді.';
                    } catch (Throwable $e) {
                        $pdo->rollBack();
                        error_log($e->getMessage());
                        $error = 'Пәнді сақтау мүмкін болмады.';
                    }
                }
            }
        }

    } elseif ($action === 'delete') {

        if (!$subjectId) {
            $error = 'Пән нөмірі дұрыс емес.';
        } else {
            $check = $pdo->prepare(
                'SELECT id FROM categories
                 WHERE id = ? AND user_id = ?'
            );
            $check->execute([$subjectId, $userId]);

            if (!$check->fetch()) {
                $error = 'Пән табылмады.';
            } else {
                $pdo->beginTransaction();

                try {
                    // Тапсырмаларды сақтап, пән байланысын үзу
                    $stmt = $pdo->prepare(
                        'UPDATE tasks SET category_id = NULL
                         WHERE category_id = ? AND user_id = ?'
                    );
                    $stmt->execute([$subjectId, $userId]);

                    $stmt = $pdo->prepare(
                        'DELETE FROM categories
                         WHERE id = ? AND user_id = ?'
                    );
                    $stmt->execute([$subjectId, $userId]);

                    $pdo->commit();
                    $_SESSION['subject_message'] =
                        'Пән жойылды. Тапсырмалар сақталды.';
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    error_log($e->getMessage());
                    $error = 'Пәнді жою мүмкін болмады.';
                }
            }
        }

    } else {
        $error = 'Белгісіз әрекет.';
    }

    if ($error !== '') {
        $_SESSION['subject_error'] = $error;
    }

    header('Location: subjects.php');
    exit;
}

// GET: пәндердің тізімін оқу
$stmt = $pdo->prepare(
    'SELECT c.id, c.name, c.color,
            COUNT(t.id) AS task_count
     FROM categories c
     LEFT JOIN tasks t
       ON t.category_id = c.id AND t.user_id = c.user_id
     WHERE c.user_id = ?
     GROUP BY c.id, c.name, c.color
     ORDER BY c.name'
);
$stmt->execute([$userId]);
$subjects = $stmt->fetchAll();

$message = $_SESSION['subject_message'] ?? '';
$error = $_SESSION['subject_error'] ?? '';
unset($_SESSION['subject_message'], $_SESSION['subject_error']);

include __DIR__ . '/includes/header.php';
?>

<main class="dashboard">
    <div class="dashboard-heading">
        <p class="eyebrow">TASK MANAGER</p>
        <h2>Менің пәндерім</h2>
        <p>Пәндердің атауын және түсін басқарыңыз.</p>
    </div>

    <?php if ($message): ?>
        <p class="form-success"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="form-error"><?= h($error) ?></p>
    <?php endif; ?>

    <section class="task-panel">
        <h3>Жаңа пән қосу</h3>

        <form method="POST" class="subject-form">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="csrf_token"
                   value="<?= h($_SESSION['csrf_token']) ?>">

            <div class="form-group">
                <label for="name">Пән атауы</label>
                <input id="name" name="name" maxlength="100"
                       placeholder="Мысалы: Жасанды интеллект" required>
            </div>

            <div class="form-group">
                <label for="color">Түсі</label>
                <select id="color" name="color">
                    <?php foreach ($colors as $key => $item): ?>
                        <option value="<?= h($key) ?>">
                            <?= h($item[0]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="primary-btn">
                + Пән қосу
            </button>
        </form>
    </section>

    <section class="task-panel">
        <h3>Қосылған пәндер</h3>

        <?php if (!$subjects): ?>
            <p>Әзірге пән қосылмаған.</p>
        <?php endif; ?>

        <div class="subject-grid">
            <?php foreach ($subjects as $subject): ?>
                <?php
                $hex = $colors[$subject['color']][1] ?? '#3b82f6';
                ?>

                <article class="subject-card"
                         style="border-left: 5px solid <?= h($hex) ?>">

                    <form method="POST" class="subject-edit-form">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="subject_id"
                               value="<?= (int)$subject['id'] ?>">
                        <input type="hidden" name="csrf_token"
                               value="<?= h($_SESSION['csrf_token']) ?>">

                        <div class="form-group">
                            <label>Пән атауы</label>
                            <input name="name" maxlength="100"
                                   value="<?= h($subject['name']) ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Түсі</label>
                            <select name="color">
                                <?php foreach ($colors as $key => $item): ?>
                                    <option value="<?= h($key) ?>"
                                        <?= $subject['color'] === $key
                                            ? 'selected' : '' ?>>
                                        <?= h($item[0]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <p class="subject-count">
                            Байланысты тапсырмалар:
                            <?= (int)$subject['task_count'] ?>
                        </p>

                        <button type="submit" class="primary-btn">
                            Өзгерістерді сақтау
                        </button>
                    </form>

                    <form method="POST" class="subject-delete-form"
                          onsubmit="return confirm('Пәнді жоясыз ба? Тапсырмалар сақталады.');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="subject_id"
                               value="<?= (int)$subject['id'] ?>">
                        <input type="hidden" name="csrf_token"
                               value="<?= h($_SESSION['csrf_token']) ?>">

                        <button type="submit" class="delete-btn">
                            Пәнді жою
                        </button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <a href="tasks.php">← Тапсырмаларға қайту</a>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
