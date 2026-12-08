
<?php
session_start();

require_once __DIR__ . "/config/database.php";

header("Content-Type: application/json; charset=utf-8");

function respond($success, $message, $extra = []) {
    echo json_encode(array_merge([
        "success" => $success,
        "message" => $message
    ], $extra));
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    respond(false, "Database connection failed.");
}

$conn->set_charset("utf8mb4");

if (empty($_SESSION['customer_chat_token'])) {
    $_SESSION['customer_chat_token'] = bin2hex(random_bytes(32));
}

$token = $_SESSION['customer_chat_token'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    if (($_GET['action'] ?? '') !== 'load') {
        http_response_code(400);
        respond(false, "Invalid request.");
    }

    $stmt = $conn->prepare("
        SELECT sender, message, created_at
        FROM customer_messages
        WHERE conversation_token = ?
        ORDER BY id ASC
    ");

    if (!$stmt) {
        http_response_code(500);
        respond(false, "Unable to load messages.");
    }

    $stmt->bind_param("s", $token);
    $stmt->execute();

    $result = $stmt->get_result();
    $messages = [];

    while ($row = $result->fetch_assoc()) {
        $messages[] = $row;
    }

    $stmt->close();

    respond(true, "Messages loaded.", [
        "messages" => $messages
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    respond(false, "Invalid request.");
}

$name = trim($_POST['customer_name'] ?? '');
$email = trim($_POST['customer_email'] ?? '');
$message = trim($_POST['message'] ?? '');

if ($name === '' || $email === '' || $message === '') {
    respond(false, "Please complete all fields.");
}

if (
    strlen($name) > 100 ||
    strlen($email) > 150 ||
    strlen($message) > 3000
) {
    respond(false, "Your message is too long.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, "Invalid email address.");
}

$stmt = $conn->prepare("
    INSERT INTO customer_messages
    (
        conversation_token,
        customer_name,
        customer_email,
        sender,
        message,
        is_read
    )
    VALUES (?, ?, ?, 'customer', ?, 0)
");

if (!$stmt) {
    http_response_code(500);
    respond(false, "Unable to prepare message.");
}

$stmt->bind_param("ssss", $token, $name, $email, $message);

if ($stmt->execute()) {
    $stmt->close();

    respond(true, "Your message has been sent successfully!");
}

$stmt->close();

http_response_code(500);
respond(false, "Unable to send your message.");
?>
