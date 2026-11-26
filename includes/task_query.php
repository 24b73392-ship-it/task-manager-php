
<?php
// 13-апта: Серверлік іздеу және мәліметтерді реттеу

$allowedColors = [
    'red' => '#ef4444',
    'blue' => '#3b82f6',
    'green' => '#22c55e',
    'orange' => '#f59e0b',
    'purple' => '#8b5cf6'
];

// Өз пәндерімді MySQL-дан алу
$categoryStmt = $pdo->prepare(
    'SELECT id, name, color
     FROM categories
     WHERE user_id = ?
     ORDER BY name'
);
$categoryStmt->execute([$userId]);
$categories = $categoryStmt->fetchAll();

// GET параметрлерін қабылдау
$search = $_GET['q'] ?? '';
$status = $_GET['status'] ?? 'all';
$subjectFilter = $_GET['subject'] ?? 'all';
$colorFilter = $_GET['color'] ?? 'all';
$date = $_GET['date'] ?? '';
$sort = $_GET['sort'] ?? 'newest';

$search = is_string($search)
    ? mb_substr(trim($search), 0, 100)
    : '';

$status = is_string($status) ? $status : 'all';
$subjectFilter = is_string($subjectFilter)
    ? $subjectFilter : 'all';
$colorFilter = is_string($colorFilter)
    ? $colorFilter : 'all';
$date = is_string($date) ? $date : '';
$sort = is_string($sort) ? $sort : 'newest';

// Статусты тексеру
if (!in_array($status, ['all','pending','completed'], true)) {
    $status = 'all';
}

// Түсті тексеру
if ($colorFilter !== 'all' &&
    !isset($allowedColors[$colorFilter])) {
    $colorFilter = 'all';
}

// Пән ID тексеру
if ($subjectFilter !== 'all') {
    $subjectId = filter_var(
        $subjectFilter,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $subjectFilter = $subjectId
        ? (string)$subjectId : 'all';
}

// Күнді тексеру
if ($date !== '') {
    $dateObj = DateTimeImmutable::createFromFormat(
        '!Y-m-d', $date
    );

    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        $date = '';
    }
}

// Сұрыптаудың қауіпсіз SQL тізімі
$sortOptions = [
    'newest' => 't.id DESC',
    'oldest' => 't.id ASC',

    'due_asc' =>
        't.due_date IS NULL, t.due_date ASC, t.id DESC',

    'due_desc' =>
        't.due_date IS NULL, t.due_date DESC, t.id DESC',

    'priority' =>
        "FIELD(t.priority, 'high','medium','low'), t.id DESC",

    'subject' =>
        'c.name IS NULL, c.name ASC, t.id DESC',

    'color' =>
        "CASE COALESCE(c.color, t.color)
            WHEN 'red' THEN 1
            WHEN 'orange' THEN 2
            WHEN 'green' THEN 3
            WHEN 'blue' THEN 4
            WHEN 'purple' THEN 5
            ELSE 6 END, t.id DESC"
];

if (!isset($sortOptions[$sort])) {
    $sort = 'newest';
}

// SQL шарттарын құрастыру
$where = ['t.user_id = :user_id'];

$params = [
    ':user_id' => [$userId, PDO::PARAM_INT]
];

// Тапсырманы мәтін бойынша іздеу
if ($search !== '') {
    $where[] = '(
        t.title LIKE :search_title
        OR t.description LIKE :search_description
    )';

    $params[':search_title'] = [
        '%' . $search . '%', PDO::PARAM_STR
    ];
    $params[':search_description'] = [
        '%' . $search . '%', PDO::PARAM_STR
    ];
}

// Статус бойынша сүзу
if ($status !== 'all') {
    $where[] = 't.status = :status';
    $params[':status'] = [$status, PDO::PARAM_STR];
}

// Пән бойынша сүзу
if ($subjectFilter !== 'all') {
    $where[] = 't.category_id = :category_id';
    $params[':category_id'] = [
        (int)$subjectFilter, PDO::PARAM_INT
    ];
}

// Түс бойынша сүзу
if ($colorFilter !== 'all') {
    $where[] = 'COALESCE(c.color, t.color) = :color';
    $params[':color'] = [$colorFilter, PDO::PARAM_STR];
}

// Мерзімі бойынша сүзу
if ($date !== '') {
    $where[] = 't.due_date = :due_date';
    $params[':due_date'] = [$date, PDO::PARAM_STR];
}

$whereSql = implode(' AND ', $where);

$fromSql = '
    FROM tasks t
    LEFT JOIN categories c
      ON c.id = t.category_id
     AND c.user_id = t.user_id
';

// PDO параметрлерін байланыстыру
function bindTaskParams(
    PDOStatement $stmt,
    array $params
): void {
    foreach ($params as $key => $value) {
        $stmt->bindValue(
            $key, $value[0], $value[1]
        );
    }
}

// Неше тапсырма табылғанын есептеу
$countStmt = $pdo->prepare(
    "SELECT COUNT(*) $fromSql WHERE $whereSql"
);

bindTaskParams($countStmt, $params);
$countStmt->execute();

$matchedCount = (int)$countStmt->fetchColumn();

// Пагинация: бір бетте 5 тапсырма
$perPage = 5;

$requestedPage = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$requestedPage) {
    $requestedPage = 1;
}

$totalPages = max(1, (int)ceil($matchedCount / $perPage));
$page = min($requestedPage, $totalPages);
$offset = ($page - 1) * $perPage;

// Нәтижені MySQL-дан алу
$orderSql = $sortOptions[$sort];

$sql = "
    SELECT t.id, t.title, t.description,
           t.due_date, t.status, t.priority,
           t.color, t.is_flagged, t.category_id,
           c.name AS subject_name,
           COALESCE(c.color, t.color) AS display_color
    $fromSql
    WHERE $whereSql
    ORDER BY $orderSql
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

bindTaskParams($stmt, $params);

$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$tasks = $stmt->fetchAll();

// Жалпы тапсырмалар статистикасы
$statsStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(
                SUM(CASE WHEN status = 'completed'
                    THEN 1 ELSE 0 END),
                0
            ) AS completed
     FROM tasks
     WHERE user_id = ?"
);

$statsStmt->execute([$userId]);
$stats = $statsStmt->fetch();

$total = (int)$stats['total'];
$completed = (int)$stats['completed'];
$pending = $total - $completed;

// Келесі бетке өткенде сүзгілер сақталады
function taskPageUrl(
    int $page,
    string $search,
    string $status,
    string $subject,
    string $color,
    string $date,
    string $sort
): string {
    return 'tasks.php?' . http_build_query([
        'q' => $search,
        'status' => $status,
        'subject' => $subject,
        'color' => $color,
        'date' => $date,
        'sort' => $sort,
        'page' => $page
    ]);
}
