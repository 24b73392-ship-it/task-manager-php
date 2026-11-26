
<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

function h($v): string {
    return htmlspecialchars(
        (string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
    );
}

$userId = (int)$_SESSION['user_id'];
$pageTitle = 'Менің тапсырмаларым | Task Manager';

require_once __DIR__ . '/includes/task_query.php';

$message = $_SESSION['task_message'] ?? '';
$error = $_SESSION['task_error'] ?? '';

unset($_SESSION['task_message'], $_SESSION['task_error']);

$priorities = [
    'low' => 'Төмен',
    'medium' => 'Орташа',
    'high' => 'Жоғары'
];

$colorLabels = [
    'red' => 'Қызыл',
    'blue' => 'Көк',
    'green' => 'Жасыл',
    'orange' => 'Сары',
    'purple' => 'Күлгін'
];

$sortLabels = [
    'newest' => 'Алдымен жаңалары',
    'oldest' => 'Алдымен ескілері',
    'due_asc' => 'Мерзімі: ертерек',
    'due_desc' => 'Мерзімі: кейінірек',
    'priority' => 'Басымдық бойынша',
    'subject' => 'Пән атауы бойынша',
    'color' => 'Түс бойынша'
];

include __DIR__ . '/includes/header.php';
?>

<main class="dashboard">

    <div class="dashboard-heading">
        <p class="eyebrow">TASK MANAGER</p>
        <h2>Менің тапсырмаларым</h2>
        <p>
            Пәндер бойынша тапсырмаларды жоспарлау
            және нәтижелерді бақылау.
        </p>
        <a href="subjects.php" class="reset-btn">
            + Менің пәндерім
        </a>
    </div>

    <?php if ($message): ?>
        <p class="form-success"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="form-error"><?= h($error) ?></p>
    <?php endif; ?>

    <!-- Статистика -->
    <section class="stats-grid">
        <div class="stat-card">
            <p>Барлық тапсырма</p>
            <h3><?= $total ?></h3>
        </div>

        <div class="stat-card">
            <p>Орындалмаған</p>
            <h3><?= $pending ?></h3>
        </div>

        <div class="stat-card">
            <p>Орындалған</p>
            <h3><?= $completed ?></h3>
        </div>
    </section>

    <!-- Тапсырма қосу -->
    <section class="task-panel">
        <h3>Жаңа тапсырма қосу</h3>

        <form method="POST"
              action="task_action.php"
              class="task-form">

            <input type="hidden" name="csrf_token"
                   value="<?= h($_SESSION['csrf_token']) ?>">

            <input type="hidden" name="action" value="create">

            <div class="form-group">
                <label for="title">Тапсырма атауы</label>
                <input id="title" name="title" maxlength="150"
                       placeholder="Мысалы: SQL зертханасы"
                       required>
            </div>

            <div class="form-group">
                <label for="due_date">Мерзімі</label>
                <input id="due_date" type="date" name="due_date">
            </div>

            <div class="form-group">
                <label for="category_id">Пән</label>
                <select id="category_id" name="category_id">
                    <option value="">Пәнсіз</option>

                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int)$category['id'] ?>">
                            <?= h($category['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="priority">Басымдық</label>
                <select id="priority" name="priority">
                    <?php foreach ($priorities as $key => $label): ?>
                        <option value="<?= h($key) ?>"
                            <?= $key === 'medium' ? 'selected' : '' ?>>
                            <?= h($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group wide-field">
                <label for="description">Сипаттама</label>
                <textarea id="description"
                          name="description"
                          maxlength="2000" rows="3"></textarea>
            </div>

            <label class="flag-checkbox">
                <input type="checkbox" name="is_flagged" value="1">
                ⚑ Маңызды тапсырма
            </label>

            <button type="submit" class="primary-btn">
                + Тапсырма қосу
            </button>
        </form>
    </section>

    <!-- Серверлік іздеу және сүзу -->
    <section class="task-panel">
        <h3>Іздеу және сүзгілеу</h3>

        <form method="GET" action="tasks.php"
              class="filters-form">

            <div class="form-group">
                <label for="q">Іздеу</label>
                <input type="search" id="q" name="q"
                       maxlength="100"
                       placeholder="Тапсырма атауы..."
                       value="<?= h($search) ?>">
            </div>

            <div class="form-group">
                <label for="status">Статус</label>
                <select id="status" name="status">
                    <option value="all">Барлығы</option>

                    <option value="pending"
                        <?= $status === 'pending' ? 'selected' : '' ?>>
                        Орындалмаған
                    </option>

                    <option value="completed"
                        <?= $status === 'completed' ? 'selected' : '' ?>>
                        Орындалған
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="subject">Пән бойынша</label>
                <select id="subject" name="subject">
                    <option value="all">Барлық пәндер</option>

                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int)$category['id'] ?>"
                            <?= $subjectFilter === (string)$category['id']
                                ? 'selected' : '' ?>>
                            <?= h($category['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="color">Түс бойынша</label>
                <select id="color" name="color">
                    <option value="all">Барлық түстер</option>

                    <?php foreach ($colorLabels as $key => $label): ?>
                        <option value="<?= h($key) ?>"
                            <?= $colorFilter === $key ? 'selected' : '' ?>>
                            <?= h($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="date">Мерзімі бойынша</label>
                <input id="date" type="date" name="date"
                       value="<?= h($date) ?>">
            </div>

            <div class="form-group">
                <label for="sort">Сұрыптау</label>
                <select id="sort" name="sort">
                    <?php foreach ($sortLabels as $key => $label): ?>
                        <option value="<?= h($key) ?>"
                            <?= $sort === $key ? 'selected' : '' ?>>
                            <?= h($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-buttons">
                <button type="submit" class="primary-btn">
                    Сүзгіні қолдану
                </button>

                <a href="tasks.php" class="reset-btn">
                    Тазалау
                </a>
            </div>
        </form>
    </section>

    <!-- Тапсырмалар тізімі -->
    <section class="task-panel">

        <div class="results-heading">
            <h3>Тапсырмалар тізімі</h3>
            <span>Табылды: <?= $matchedCount ?></span>
        </div>

        <?php if (!$tasks): ?>
            <p class="empty-message">
                Сәйкес тапсырмалар табылмады.
            </p>
        <?php endif; ?>

        <div class="task-list">

        <?php foreach ($tasks as $task): ?>
            <?php
            $taskColor = $task['display_color'] ?? 'blue';
            $hex = $allowedColors[$taskColor] ?? '#3b82f6';

            $subjectName =
                $task['subject_name'] ?: 'Пәнсіз';
            ?>

            <article
                class="task-item <?= $task['status'] === 'completed' ? 'completed' : '' ?>"
                style="border-left: 5px solid <?= h($hex) ?>">

                <div class="task-info">

                    <span class="subject-pill"
                          style="--subject-color: <?= h($hex) ?>">
                        <?= h($subjectName) ?>
                    </span>

                    <div class="task-title-row">
                        <h4><?= h($task['title']) ?></h4>

                        <?php if ($task['is_flagged']): ?>
                            <span class="task-flag">⚑</span>
                        <?php endif; ?>
                    </div>

                    <p>
                        Мерзімі:
                        <?= h($task['due_date'] ?: 'Көрсетілмеген') ?>
                    </p>

                    <?php if ($task['description']): ?>
                        <p><?= nl2br(h($task['description'])) ?></p>
                    <?php endif; ?>

                    <span class="priority-badge priority-<?= h($task['priority']) ?>">
                        <?= h($priorities[$task['priority']] ?? 'Орташа') ?>
                    </span>
                </div>

                <div class="task-actions">

                    <!-- Орындалды / Қайтару -->
                    <form method="POST" action="task_action.php">
                        <input type="hidden" name="csrf_token"
                               value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="task_id"
                               value="<?= (int)$task['id'] ?>">

                        <button type="submit" class="complete-btn">
                            <?= $task['status'] === 'completed'
                                ? 'Қайтару' : 'Орындалды' ?>
                        </button>
                    </form>

                    <a class="edit-btn"
                       href="edit_task.php?id=<?= (int)$task['id'] ?>">
                        Өңдеу
                    </a>

                    <!-- Жою -->
                    <form method="POST" action="task_action.php"
                          class="delete-form">
                        <input type="hidden" name="csrf_token"
                               value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="task_id"
                               value="<?= (int)$task['id'] ?>">

                        <button type="submit" class="delete-btn">
                            Жою
                        </button>
                    </form>
                </div>
            </article>

        <?php endforeach; ?>

        </div>

        <!-- Пагинация -->
        <?php if ($totalPages > 1): ?>
            <nav class="pagination">

                <?php if ($page > 1): ?>
                    <a href="<?= h(taskPageUrl(
                        $page - 1, $search, $status,
                        $subjectFilter, $colorFilter, $date, $sort
                    )) ?>">← Алдыңғы</a>
                <?php endif; ?>

                <?php
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);
                ?>

                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                    <a class="<?= $i === $page ? 'active-page' : '' ?>"
                       href="<?= h(taskPageUrl(
                           $i, $search, $status,
                           $subjectFilter, $colorFilter, $date, $sort
                       )) ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= h(taskPageUrl(
                        $page + 1, $search, $status,
                        $subjectFilter, $colorFilter, $date, $sort
                    )) ?>">Келесі →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

        <p class="page-info">
            <?= $page ?> / <?= $totalPages ?> бет
        </p>
    </section>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
