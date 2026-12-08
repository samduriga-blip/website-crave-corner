
<?php
session_start();

require_once __DIR__ . "/../config/database.php";

if (empty($_SESSION['admin'])) {
    header("Location: login.php");
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: messages.php");
    exit;
}

$csrf = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['message_csrf']) ||
    !is_string($csrf) ||
    !hash_equals($_SESSION['message_csrf'], $csrf)
) {
    http_response_code(403);
    die("Invalid security token. Please refresh the page.");
}

$token = trim($_POST['conversation_token'] ?? '');
$message = trim($_POST['message'] ?? '');

if (
    strlen($token) !== 64 ||
    !ctype_xdigit($token) ||
    $message === '' ||
    strlen($message) > 3000
) {
    die("Invalid message information.");
}

/* GET CUSTOMER DETAILS */

$stmt = $conn->prepare("
    SELECT customer_name, customer_email
    FROM customer_messages
    WHERE conversation_token = ?
      AND sender = 'customer'
    ORDER BY id DESC
    LIMIT 1
");

$stmt->bind_param("s", $token);
$stmt->execute();

$customer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$customer) {
    die("Customer conversation not found.");
}

$name = $customer['customer_name'];
$email = $customer['customer_email'];

/* SAVE REPLY */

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
    VALUES (?, ?, ?, 'admin', ?, 1)
");

if (!$stmt) {
    die("Unable to prepare reply.");
}

$stmt->bind_param("ssss", $token, $name, $email, $message);

if (!$stmt->execute()) {
    $stmt->close();
    die("Unable to save reply.");
}

$stmt->close();

/* MARK CUSTOMER MESSAGES AS READ */

$stmt = $conn->prepare("
    UPDATE customer_messages
    SET is_read = 1
    WHERE conversation_token = ?
      AND sender = 'customer'
");

if ($stmt) {
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $stmt->close();
}

$_SESSION['message_success'] = "Reply sent successfully!";

/* RETURN TO ADMIN INBOX */

header("Location: messages.php");
exit;
?>
