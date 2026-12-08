
<?php
require_once __DIR__ . "/../config/database.php";

header("Content-Type: application/json; charset=UTF-8");

if (empty($_SESSION['admin'])) {
    http_response_code(401);

    echo json_encode([
        "success" => false,
        "unread" => 0
    ]);

    exit;
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM customer_messages
    WHERE is_read = 0
");

if (!$result) {
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "unread" => 0
    ]);

    exit;
}

$count = (int)$result->fetch_assoc()['total'];

echo json_encode([
    "success" => true,
    "unread" => $count
]);
