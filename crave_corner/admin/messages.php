<?php
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../config/database.php";

if (empty($_SESSION['admin'])) {
    header("Location: login.php");
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

/* =========================================
   HELPER FUNCTIONS
========================================= */

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function tableExists($conn, $table) {
    $allowed = ['customer_messages', 'customer_message_replies'];

    if (!in_array($table, $allowed, true)) {
        return false;
    }

    $table = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '$table'");

    return $result && $result->num_rows > 0;
}

function columnExists($conn, $table, $column) {
    $allowed = ['customer_messages', 'customer_message_replies'];

    if (!in_array($table, $allowed, true)) {
        return false;
    }

    $table = $conn->real_escape_string($table);
    $column = $conn->real_escape_string($column);

    $result = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");

    return $result && $result->num_rows > 0;
}

function redirectMessage($message, $type = 'success', $anchor = '') {
    $_SESSION['message_flash'] = [
        'message' => $message,
        'type' => $type
    ];

    header("Location: messages.php" . $anchor);
    exit;
}

/* =========================================
   ADMIN INFORMATION
========================================= */

$adminData = $_SESSION['admin'];

if (is_array($adminData)) {
    $adminName = $adminData['name']
        ?? $adminData['username']
        ?? 'Administrator';
} else {
    $adminName = is_string($adminData)
        ? $adminData
        : 'Administrator';
}

$adminName = (string)$adminName;
$adminInitial = strtoupper(substr($adminName, 0, 1));

/* =========================================
   CHECK DATABASE
========================================= */

if (!tableExists($conn, 'customer_messages')) {
    die("The customer_messages table does not exist.");
}

foreach (['id', 'message', 'created_at', 'is_read'] as $column) {
    if (!columnExists($conn, 'customer_messages', $column)) {
        die("Missing customer_messages column: " . e($column));
    }
}

/* Add sender column if missing */

if (!columnExists($conn, 'customer_messages', 'sender')) {
    if (!$conn->query("
        ALTER TABLE customer_messages
        ADD COLUMN sender VARCHAR(20) NOT NULL DEFAULT 'customer'
    ")) {
        die("Unable to add sender column: " . e($conn->error));
    }
}

/* =========================================
   CREATE REPLY TABLE IF MISSING
========================================= */

if (!tableExists($conn, 'customer_message_replies')) {

    $created = $conn->query("
        CREATE TABLE customer_message_replies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            message_id INT NOT NULL,
            admin_name VARCHAR(150) NOT NULL,
            reply TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (message_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if (!$created) {
        die("Unable to create reply table: " . e($conn->error));
    }
}

/* =========================================
   DETECT REPLY TABLE COLUMNS
========================================= */

$replyColumn = null;

if (columnExists($conn, 'customer_message_replies', 'message_id')) {
    $replyColumn = 'message_id';
} elseif (columnExists($conn, 'customer_message_replies', 'customer_message_id')) {
    $replyColumn = 'customer_message_id';
}

if (!$replyColumn) {
    die("The reply table needs a message_id or customer_message_id column.");
}

$replyHasAdminName = columnExists($conn, 'customer_message_replies', 'admin_name');
$replyHasCreatedAt = columnExists($conn, 'customer_message_replies', 'created_at');
$replyHasReply = columnExists($conn, 'customer_message_replies', 'reply');

if (!$replyHasReply) {
    die("The customer_message_replies table is missing the reply column.");
}

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION['message_csrf_token'])) {
    $_SESSION['message_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['message_csrf_token'];

/* =========================================
   SEND ADMIN REPLY
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_reply'])) {

    $messageId = filter_var(
        $_POST['message_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $replyText = trim((string)($_POST['reply'] ?? ''));
    $postedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $postedToken)) {
        redirectMessage("Invalid request. Please try again.", "error");
    }

    if (!$messageId || $messageId <= 0 || $replyText === '') {
        redirectMessage("Please enter a valid reply.", "error");
    }

    if (strlen($replyText) > 20000) {
        redirectMessage(
            "Your reply is too long.",
            "error",
            "#message-" . $messageId
        );
    }

    $check = $conn->prepare("
        SELECT id
        FROM customer_messages
        WHERE id = ?
          AND sender = 'customer'
        LIMIT 1
    ");

    if (!$check) {
        redirectMessage("Database error while checking the message.", "error");
    }

    $check->bind_param("i", $messageId);
    $check->execute();

    $parentMessage = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$parentMessage) {
        redirectMessage("Customer message was not found.", "error");
    }

    $columns = ["`$replyColumn`", "`reply`"];
    $values = ["?", "?"];
    $types = "is";
    $params = [$messageId, $replyText];

    if ($replyHasAdminName) {
        $columns[] = "`admin_name`";
        $values[] = "?";
        $types .= "s";
        $params[] = $adminName;
    }

    if ($replyHasCreatedAt) {
        $columns[] = "`created_at`";
        $values[] = "NOW()";
    }

    $sql = "
        INSERT INTO customer_message_replies
        (" . implode(", ", $columns) . ")
        VALUES (" . implode(", ", $values) . ")
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        error_log("Reply prepare error: " . $conn->error);
        redirectMessage("Unable to prepare your reply.", "error");
    }

    $stmt->bind_param($types, ...$params);

    if ($stmt->execute()) {

        $stmt->close();

        $readStmt = $conn->prepare("
            UPDATE customer_messages
            SET is_read = 1
            WHERE id = ?
              AND sender = 'customer'
        ");

        if ($readStmt) {
            $readStmt->bind_param("i", $messageId);
            $readStmt->execute();
            $readStmt->close();
        }

        redirectMessage(
            "Your reply was sent successfully. The customer can now see it.",
            "success",
            "#message-" . $messageId
        );

    } else {
        error_log("Reply execution error: " . $stmt->error);
        $stmt->close();

        redirectMessage("Unable to save your reply.", "error");
    }
}

/* =========================================
   MARK AS READ
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {

    $messageId = filter_var($_POST['mark_read'], FILTER_VALIDATE_INT);
    $postedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $postedToken)) {
        redirectMessage("Invalid request. Please try again.", "error");
    }

    if ($messageId && $messageId > 0) {

        $stmt = $conn->prepare("
            UPDATE customer_messages
            SET is_read = 1
            WHERE id = ?
              AND sender = 'customer'
        ");

        if ($stmt) {
            $stmt->bind_param("i", $messageId);
            $stmt->execute();
            $stmt->close();
        }
    }

    redirectMessage(
        "Message marked as read.",
        "success",
        "#message-" . (int)$messageId
    );
}

/* =========================================
   AJAX NOTIFICATIONS
========================================= */

if (($_GET['action'] ?? '') === 'check_notifications') {

    header("Content-Type: application/json; charset=UTF-8");
    header("Cache-Control: no-store, no-cache, must-revalidate");

    $result = $conn->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(is_read = 0), 0) AS unread
        FROM customer_messages
        WHERE sender = 'customer'
    ");

    if (!$result) {
        http_response_code(500);
        echo json_encode(['success' => false]);
        exit;
    }

    $stats = $result->fetch_assoc();

    $hasCustomerName = columnExists(
        $conn,
        'customer_messages',
        'customer_name'
    );

    $nameSelect = $hasCustomerName
        ? "customer_name"
        : "'Customer' AS customer_name";

    $latestResult = $conn->query("
        SELECT id, $nameSelect, created_at
        FROM customer_messages
        WHERE sender = 'customer'
        ORDER BY id DESC
        LIMIT 1
    ");

    $latest = $latestResult
        ? $latestResult->fetch_assoc()
        : null;

    $replyResult = $conn->query("
        SELECT MAX(id) AS latest_reply
        FROM customer_message_replies
    ");

    $replyData = $replyResult
        ? $replyResult->fetch_assoc()
        : ['latest_reply' => 0];

    echo json_encode([
        'success' => true,
        'total' => (int)$stats['total'],
        'unread' => (int)$stats['unread'],
        'read' => (int)$stats['total'] - (int)$stats['unread'],

        'latest' => $latest ? [
            'id' => (int)$latest['id'],
            'customer_name' => $latest['customer_name'] ?? 'Customer',
            'created_at' => $latest['created_at']
        ] : null,

        'latest_reply' => (int)($replyData['latest_reply'] ?? 0)
    ]);

    exit;
}

/* =========================================
   FLASH MESSAGE
========================================= */

$flash = $_SESSION['message_flash'] ?? null;
unset($_SESSION['message_flash']);

/* =========================================
   LOAD CUSTOMER MESSAGES
========================================= */

$messageResult = $conn->query("
    SELECT *
    FROM customer_messages
    WHERE sender = 'customer'
    ORDER BY id DESC
");

if (!$messageResult) {
    die("Unable to load customer messages: " . e($conn->error));
}

$messageList = [];

while ($row = $messageResult->fetch_assoc()) {
    $messageList[] = $row;
}

/* =========================================
   LOAD REPLIES
========================================= */

$replies = [];

$replyOrder = $replyHasCreatedAt
    ? "ORDER BY created_at ASC, id ASC"
    : "ORDER BY id ASC";

foreach ($messageList as $msg) {

    $messageId = (int)$msg['id'];

    $replySql = "
        SELECT *
        FROM customer_message_replies
        WHERE `$replyColumn` = ?
        $replyOrder
    ";

    $replyStmt = $conn->prepare($replySql);

    if ($replyStmt) {
        $replyStmt->bind_param("i", $messageId);
        $replyStmt->execute();

        $replyResult = $replyStmt->get_result();

        while ($reply = $replyResult->fetch_assoc()) {
            $replies[$messageId][] = $reply;
        }

        $replyStmt->close();
    }
}

/* =========================================
   STATISTICS
========================================= */

$statsResult = $conn->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(is_read = 0), 0) AS unread,
        COALESCE(SUM(is_read = 1), 0) AS read_count
    FROM customer_messages
    WHERE sender = 'customer'
");

$stats = $statsResult
    ? $statsResult->fetch_assoc()
    : ['total' => 0, 'unread' => 0, 'read_count' => 0];

$totalMessages = (int)$stats['total'];
$unread = (int)$stats['unread'];
$readMessages = (int)$stats['read_count'];

$latestMessageId = !empty($messageList)
    ? (int)$messageList[0]['id']
    : 0;

$latestReplyResult = $conn->query("
    SELECT MAX(id) AS latest_reply
    FROM customer_message_replies
");

$latestReplyId = 0;

if ($latestReplyResult) {
    $latestReplyData = $latestReplyResult->fetch_assoc();
    $latestReplyId = (int)($latestReplyData['latest_reply'] ?? 0);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Customer Messages | CRAVE CORNER</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --primary: #E87855;
    --primary-dark: #C95D3C;
    --primary-soft: #FFF0E9;
    --navy: #211B2B;
    --cream: #F8F5F0;
    --white: #FFFFFF;
    --text: #292331;
    --muted: #918997;
    --border: #ECE7E1;
    --green: #39866B;
    --green-soft: #E9F5EF;
    --red: #C65353;
    --red-soft: #FCEEEE;
    --shadow: 0 8px 28px rgba(33,27,43,.045);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--cream);
    color: var(--text);
    min-height: 100vh;
}

button, input, textarea, select {
    font: inherit;
}

button {
    cursor: pointer;
}

.container {
    max-width: 1450px;
    margin: auto;
    padding: 32px 38px;
}

/* =========================================
   HEADER
========================================= */

.topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 28px;
}

.header-left,
.header-right {
    display: flex;
    align-items: center;
    gap: 14px;
}

.back-button,
.notification-button {
    width: 43px;
    height: 43px;
    display: grid;
    place-items: center;
    background: white;
    border: 1px solid var(--border);
    border-radius: 12px;
    color: var(--navy);
    font-size: 20px;
    text-decoration: none;
}

.header-title small {
    display: block;
    color: var(--primary-dark);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.8px;
    margin-bottom: 5px;
}

.header-title h1 {
    font-family: 'Outfit', sans-serif;
    font-size: 27px;
    color: var(--navy);
}

.header-title p {
    color: var(--muted);
    font-size: 11px;
    margin-top: 5px;
}

.admin-info {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 13px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 30px;
}

.admin-avatar {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    background: linear-gradient(145deg, #F59B76, #D65F43);
    border-radius: 50%;
    color: white;
    font-weight: 800;
}

.admin-info strong {
    display: block;
    font-size: 11px;
    color: var(--navy);
}

.admin-info small {
    display: block;
    font-size: 9px;
    color: var(--muted);
    margin-top: 3px;
}

.notification-button {
    position: relative;
}

.notification-count {
    position: absolute;
    top: -6px;
    right: -6px;
    min-width: 19px;
    height: 19px;
    padding: 0 5px;
    display: grid;
    place-items: center;
    background: #D94D4D;
    border: 2px solid var(--cream);
    border-radius: 20px;
    color: white;
    font-size: 9px;
    font-weight: 800;
}

.notification-count:empty {
    display: none;
}

/* =========================================
   HERO
========================================= */

.hero {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    padding: 31px 35px;
    margin-bottom: 25px;
    border-radius: 19px;
    color: white;
    background: linear-gradient(115deg, #30263A, #49374C 65%, #68474B);
    box-shadow: 0 12px 28px rgba(33,27,43,.10);
}

.hero-label {
    display: inline-block;
    color: #F7B49D;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.8px;
    margin-bottom: 11px;
}

.hero h2 {
    font-family: 'Outfit', sans-serif;
    font-size: 23px;
    margin-bottom: 8px;
}

.hero p {
    color: #D8CEDD;
    font-size: 11px;
    line-height: 1.8;
    max-width: 600px;
}

.hero-icon {
    width: 78px;
    height: 78px;
    display: grid;
    place-items: center;
    border: 1px solid rgba(255,255,255,.15);
    border-radius: 23px;
    background: rgba(255,255,255,.09);
    font-size: 36px;
}

/* =========================================
   NOTIFICATIONS
========================================= */

.notification-settings {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 15px 18px;
    margin-bottom: 25px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    box-shadow: var(--shadow);
}

.notification-settings-left {
    display: flex;
    align-items: center;
    gap: 12px;
}

.notification-settings-icon {
    width: 39px;
    height: 39px;
    display: grid;
    place-items: center;
    background: var(--primary-soft);
    color: var(--primary-dark);
    border-radius: 11px;
    font-size: 18px;
}

.notification-settings strong {
    display: block;
    font-size: 11px;
    color: var(--navy);
}

.notification-settings p {
    margin-top: 4px;
    font-size: 10px;
    color: var(--muted);
    line-height: 1.5;
}

.enable-button {
    border: 0;
    padding: 10px 14px;
    border-radius: 9px;
    background: var(--navy);
    color: white;
    font-size: 10px;
    font-weight: 800;
}

/* =========================================
   STATISTICS
========================================= */

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 28px;
}

.stat-card {
    padding: 20px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: var(--shadow);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.stat-label {
    color: #817988;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .8px;
}

.stat-icon {
    width: 40px;
    height: 40px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    font-size: 18px;
}

.orange {
    background: var(--primary-soft);
    color: var(--primary-dark);
}

.red {
    background: var(--red-soft);
    color: var(--red);
}

.green {
    background: var(--green-soft);
    color: var(--green);
}

.stat-card h2 {
    font-family: 'Outfit', sans-serif;
    font-size: 29px;
    color: var(--navy);
}

.stat-card p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

/* =========================================
   INBOX
========================================= */

.message-section {
    background: white;
    border: 1px solid var(--border);
    border-radius: 17px;
    padding: 24px;
    box-shadow: var(--shadow);
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}

.section-header h2 {
    font-family: 'Outfit', sans-serif;
    font-size: 18px;
    color: var(--navy);
}

.section-header p {
    font-size: 10px;
    color: var(--muted);
    margin-top: 5px;
}

.message-total {
    padding: 8px 12px;
    background: var(--primary-soft);
    color: var(--primary-dark);
    border-radius: 9px;
    font-size: 10px;
    font-weight: 800;
}

.toolbar {
    display: flex;
    gap: 10px;
    margin-bottom: 19px;
}

.search-box {
    position: relative;
    flex: 1;
}

.search-box span {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #958C98;
    font-size: 17px;
}

.search-box input {
    width: 100%;
    height: 43px;
    padding: 10px 13px 10px 38px;
    border: 1px solid var(--border);
    border-radius: 10px;
    outline: none;
    background: #FCFAF8;
    font-size: 11px;
}

.filter-select {
    width: 165px;
    height: 43px;
    padding: 0 12px;
    background: #FCFAF8;
    border: 1px solid var(--border);
    border-radius: 10px;
    color: var(--text);
    outline: none;
    font-size: 11px;
}

.message-list {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.message-card {
    padding: 21px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: white;
    transition: .2s;
    scroll-margin-top: 20px;
}

.message-card:hover {
    border-color: #E8C9BC;
    box-shadow: 0 7px 20px rgba(33,27,43,.045);
}

.message-card.unread {
    border-left: 4px solid var(--primary);
    background: linear-gradient(110deg, #FFFAF7, #FFFFFF 55%);
}

.message-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
}

.customer-info {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.customer-avatar {
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 13px;
    background: linear-gradient(145deg, #F8D8C8, #F0B49B);
    color: #944E38;
    font-size: 17px;
    font-weight: 800;
}

.customer-info h3 {
    font-size: 13px;
    color: var(--navy);
    overflow-wrap: anywhere;
}

.email {
    margin-top: 5px;
    color: var(--muted);
    font-size: 10px;
    overflow-wrap: anywhere;
}

.message-meta {
    text-align: right;
    flex-shrink: 0;
}

.message-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
}

.message-status.new {
    background: var(--primary-soft);
    color: var(--primary-dark);
}

.message-status.read {
    background: var(--green-soft);
    color: var(--green);
}

.message-date {
    margin-top: 8px;
    color: var(--muted);
    font-size: 9px;
}

.message-divider {
    height: 1px;
    background: #F0ECE7;
    margin: 17px 0;
}

.message-body-label {
    color: #958C98;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .8px;
    margin-bottom: 8px;
}

.message-text {
    color: #554D5C;
    font-size: 12px;
    line-height: 1.8;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

/* =========================================
   MODERN CHAT CONVERSATION
========================================= */

.conversation {
    margin-top: 22px;
    padding: 20px;
    background: #F7F8FA;
    border: 1px solid #E8EAF0;
    border-radius: 16px;
}

.conversation-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 20px;
    color: #25283B;
    font-size: 12px;
    font-weight: 800;
}

.conversation-title span {
    color: #9296A5;
    font-size: 10px;
    font-weight: 500;
}

.chat-messages {
    display: flex;
    flex-direction: column;
    gap: 17px;
}

.chat-row {
    display: flex;
    align-items: flex-end;
    gap: 9px;
    max-width: 85%;
}

.chat-row.customer {
    align-self: flex-start;
}

.chat-row.admin {
    align-self: flex-end;
    flex-direction: row-reverse;
}

.chat-avatar {
    width: 32px;
    height: 32px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #FCE4D9;
    color: #B9573D;
    font-size: 11px;
    font-weight: 800;
}

.chat-row.admin .chat-avatar {
    background: #E5E7F5;
    color: #4C508A;
}

.chat-content {
    min-width: 0;
}

.chat-sender {
    display: block;
    margin-bottom: 6px;
    color: #777C8B;
    font-size: 10px;
    font-weight: 800;
}

.chat-row.admin .chat-sender {
    text-align: right;
}

.chat-bubble {
    padding: 12px 15px;
    border-radius: 14px 14px 14px 4px;
    background: #FFFFFF;
    border: 1px solid #E8EAF0;
    color: #343747;
    font-size: 12px;
    line-height: 1.7;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    box-shadow: 0 2px 6px rgba(30, 35, 60, .025);
}

.chat-row.admin .chat-bubble {
    background: #37334D;
    border-color: #37334D;
    color: #FFFFFF;
    border-radius: 14px 14px 4px 14px;
}

.chat-time {
    display: block;
    margin-top: 6px;
    color: #969AA8;
    font-size: 9px;
}

.chat-row.admin .chat-time {
    text-align: right;
}

.no-replies {
    padding: 22px 12px;
    text-align: center;
    color: #858A99;
    font-size: 11px;
    line-height: 1.7;
}

/* =========================================
   ADMIN REPLY COMPOSER
========================================= */

.reply-form {
    margin-top: 18px;
    padding: 18px;
    background: #FFFFFF;
    border: 1px solid #E6E8EF;
    border-radius: 15px;
}

.reply-form-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 13px;
}

.reply-form-icon {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: #FCEBE4;
    color: #C45F42;
    font-size: 16px;
}

.reply-form-header strong {
    display: block;
    color: #292B3D;
    font-size: 12px;
}

.reply-form-header small {
    display: block;
    margin-top: 3px;
    color: #9296A5;
    font-size: 10px;
}

.reply-form textarea {
    display: block;
    width: 100%;
    min-height: 110px;
    resize: vertical;
    padding: 14px;
    border: 1px solid #E2E5EC;
    border-radius: 11px;
    outline: none;
    background: #FAFBFC;
    color: #292B3D;
    font-size: 12px;
    line-height: 1.7;
    transition: .2s;
}

.reply-form textarea:focus {
    border-color: #D8795A;
    background: #FFFFFF;
    box-shadow: 0 0 0 3px rgba(216, 121, 90, .10);
}

.reply-form textarea::placeholder {
    color: #A3A6B2;
}

.reply-form-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 13px;
}

.reply-hint {
    color: #969AA8;
    font-size: 10px;
    line-height: 1.5;
}

.send-reply-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 12px 19px;
    border: 0;
    border-radius: 10px;
    background: #D96F50;
    color: #FFFFFF;
    font-size: 11px;
    font-weight: 800;
    transition: .2s;
}

.send-reply-button:hover {
    background: #BD573B;
    transform: translateY(-1px);
}

.send-reply-button:active {
    transform: scale(.98);
}

/* =========================================
   MESSAGE ACTIONS
========================================= */

.message-actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
}

.mark-read-button {
    padding: 10px 14px;
    border: 0;
    border-radius: 9px;
    background: #E8F5EE;
    color: #32815E;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
}

.mark-read-button:hover {
    background: #D8EDE1;
}

/* =========================================
   EMPTY STATE
========================================= */

.empty {
    text-align: center;
    padding: 55px 20px;
    border: 1px dashed #DED6CE;
    border-radius: 13px;
    background: #FFFEFD;
}

.empty-icon {
    width: 65px;
    height: 65px;
    display: grid;
    place-items: center;
    margin: 0 auto 15px;
    border-radius: 20px;
    background: var(--primary-soft);
    font-size: 29px;
}

.empty h3 {
    font-family: 'Outfit', sans-serif;
    font-size: 17px;
    color: var(--navy);
    margin-bottom: 7px;
}

.empty p {
    color: var(--muted);
    font-size: 11px;
}

/* =========================================
   FLASH MESSAGE
========================================= */

.flash {
    padding: 13px 16px;
    margin-bottom: 20px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 700;
}

.flash.success {
    background: var(--green-soft);
    color: var(--green);
}

.flash.error {
    background: var(--red-soft);
    color: var(--red);
}

/* =========================================
   TOAST NOTIFICATION
========================================= */

.toast {
    position: fixed;
    right: 25px;
    bottom: 25px;
    z-index: 5000;
    width: min(370px, calc(100% - 30px));
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 16px;
    background: var(--navy);
    color: white;
    border-radius: 14px;
    box-shadow: 0 15px 40px rgba(0,0,0,.22);
    opacity: 0;
    visibility: hidden;
    transform: translateY(15px);
    transition: .3s;
}

.toast.show {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
}

.toast-icon {
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 12px;
    background: rgba(232,120,85,.20);
    font-size: 20px;
}

.toast-content strong {
    display: block;
    font-size: 12px;
}

.toast-content p {
    color: #D1C9D8;
    font-size: 10px;
    margin-top: 5px;
    line-height: 1.5;
}

/* =========================================
   FOOTER
========================================= */

.footer {
    padding: 23px 5px 5px;
    text-align: center;
    color: #A39AA4;
    font-size: 10px;
}

/* =========================================
   RESPONSIVE
========================================= */

@media(max-width: 900px) {
    .container {
        padding: 25px 20px;
    }
}

@media(max-width: 650px) {
    .container {
        padding: 19px 13px;
    }

    .topbar {
        align-items: flex-start;
    }

    .header-title h1 {
        font-size: 22px;
    }

    .admin-info {
        padding: 6px;
    }

    .admin-info > div:last-child {
        display: none;
    }

    .hero {
        padding: 24px 20px;
    }

    .hero h2 {
        font-size: 19px;
    }

    .hero-icon {
        width: 58px;
        height: 58px;
        font-size: 27px;
    }

    .stats {
        gap: 10px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-card h2 {
        font-size: 23px;
    }

    .notification-settings {
        align-items: flex-start;
        flex-direction: column;
    }

    .enable-button {
        width: 100%;
    }

    .message-section {
        padding: 17px 12px;
    }

    .toolbar {
        flex-direction: column;
    }

    .filter-select {
        width: 100%;
    }

    .message-card {
        padding: 16px 12px;
    }

    .message-top {
        flex-direction: column;
    }

    .message-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        text-align: left;
    }

    .message-date {
        margin-top: 0;
    }

    .conversation {
        padding: 14px 10px;
    }

    .chat-row {
        max-width: 96%;
    }

    .reply-form {
        padding: 13px;
    }

    .reply-form-bottom {
        align-items: stretch;
        flex-direction: column;
    }

    .send-reply-button {
        width: 100%;
    }
}

@media(max-width: 390px) {
    .stats {
        grid-template-columns: 1fr;
    }

    .hero-icon {
        display: none;
    }

    .header-title h1 {
        font-size: 19px;
    }
}
</style>
</head>

<body>

<div class="container">

<!-- =====================================
     HEADER
===================================== -->

<header class="topbar">

    <div class="header-left">

        <a href="dashboard.php" class="back-button">←</a>

        <div class="header-title">
            <small>CRAVE CORNER MANAGEMENT</small>
            <h1>Customer Messages</h1>
            <p>Manage customer inquiries and company communication.</p>
        </div>

    </div>

    <div class="header-right">

        <button type="button"
                class="notification-button"
                onclick="scrollToMessages()"
                title="Unread messages">

            ♧

            <span class="notification-count" id="notificationCount">
                <?= $unread > 0 ? $unread : '' ?>
            </span>

        </button>

        <div class="admin-info">

            <div class="admin-avatar">
                <?= e($adminInitial) ?>
            </div>

            <div>
                <strong><?= e($adminName) ?></strong>
                <small>Administrator</small>
            </div>

        </div>

    </div>

</header>

<!-- =====================================
     HERO
===================================== -->

<section class="hero">

    <div>
        <span class="hero-label">CUSTOMER COMMUNICATION CENTER</span>

        <h2>Stay connected with your customers.</h2>

        <p>
            Read customer inquiries, manage conversations,
            and send replies directly from your administrator account.
        </p>
    </div>

    <div class="hero-icon">💬</div>

</section>

<!-- =====================================
     FLASH MESSAGE
===================================== -->

<?php if ($flash): ?>

    <div class="flash <?= e($flash['type']) ?>">
        <?= e($flash['message']) ?>
    </div>

<?php endif; ?>

<!-- =====================================
     NOTIFICATION SETTINGS
===================================== -->

<section class="notification-settings">

    <div class="notification-settings-left">

        <div class="notification-settings-icon">🔔</div>

        <div>
            <strong>Desktop Message Notifications</strong>

            <p id="notificationPermissionText">
                Enable browser notifications to receive alerts
                when a new customer message arrives.
            </p>
        </div>

    </div>

    <button type="button"
            class="enable-button"
            id="enableNotifications"
            onclick="enableNotifications()">

        Enable Notifications

    </button>

</section>

<!-- =====================================
     STATISTICS
===================================== -->

<section class="stats">

    <div class="stat-card">

        <div class="stat-top">
            <span class="stat-label">TOTAL MESSAGES</span>
            <div class="stat-icon orange">✉</div>
        </div>

        <h2 id="totalMessages">
            <?= number_format($totalMessages) ?>
        </h2>

        <p>All customer inquiries received</p>

    </div>

    <div class="stat-card">

        <div class="stat-top">
            <span class="stat-label">UNREAD MESSAGES</span>
            <div class="stat-icon red">●</div>
        </div>

        <h2 id="unreadMessages">
            <?= number_format($unread) ?>
        </h2>

        <p>Messages waiting for review</p>

    </div>

    <div class="stat-card">

        <div class="stat-top">
            <span class="stat-label">READ MESSAGES</span>
            <div class="stat-icon green">✓</div>
        </div>

        <h2 id="readMessages">
            <?= number_format($readMessages) ?>
        </h2>

        <p>Messages already reviewed</p>

    </div>

</section>

<!-- =====================================
     CUSTOMER INBOX
===================================== -->

<section class="message-section" id="messageSection">

    <div class="section-header">

        <div>
            <h2>Customer Inbox</h2>
            <p>Read customer messages and reply to their inquiries.</p>
        </div>

        <span class="message-total" id="messageTotal">
            <?= number_format($totalMessages) ?> Messages
        </span>

    </div>

    <!-- SEARCH AND FILTER -->

    <div class="toolbar">

        <div class="search-box">

            <span>⌕</span>

            <input type="search"
                   id="messageSearch"
                   placeholder="Search customer name, email, or message...">

        </div>

        <select class="filter-select" id="messageFilter">

            <option value="all">All Messages</option>
            <option value="unread">Unread Messages</option>
            <option value="read">Read Messages</option>

        </select>

    </div>

    <!-- MESSAGE LIST -->

    <div class="message-list" id="messageList">

    <?php if (!empty($messageList)): ?>

        <?php foreach ($messageList as $msg): ?>

            <?php

            $messageId = (int)$msg['id'];

            $isUnread = (int)$msg['is_read'] === 0;

            $customerName = trim(
                (string)($msg['customer_name'] ?? 'Customer')
            );

            if ($customerName === '') {
                $customerName = 'Customer';
            }

            $initial = strtoupper(substr($customerName, 0, 1));

            $customerEmail = $msg['customer_email'] ?? 'No email provided';

            $searchText =
                ($msg['customer_name'] ?? '') . ' ' .
                ($msg['customer_email'] ?? '') . ' ' .
                ($msg['subject'] ?? '') . ' ' .
                ($msg['message'] ?? '');

            foreach (($replies[$messageId] ?? []) as $replySearch) {
                $searchText .= ' ' . ($replySearch['reply'] ?? '');
            }

            ?>

            <article
                class="message-card <?= $isUnread ? 'unread' : '' ?>"
                id="message-<?= $messageId ?>"
                data-status="<?= $isUnread ? 'unread' : 'read' ?>"
                data-search="<?= e(strtolower($searchText)) ?>"
            >

                <!-- CUSTOMER INFORMATION -->

                <div class="message-top">

                    <div class="customer-info">

                        <div class="customer-avatar">
                            <?= e($initial) ?>
                        </div>

                        <div>

                            <h3>
                                <?= e($customerName) ?>
                            </h3>

                            <p class="email">
                                <?= e($customerEmail) ?>
                            </p>

                            <?php if (!empty($msg['subject'])): ?>

                                <p class="email">
                                    Subject: <?= e($msg['subject']) ?>
                                </p>

                            <?php endif; ?>

                        </div>

                    </div>

                    <div class="message-meta">

                        <?php if ($isUnread): ?>

                            <span class="message-status new">
                                ● NEW MESSAGE
                            </span>

                        <?php else: ?>

                            <span class="message-status read">
                                ✓ READ
                            </span>

                        <?php endif; ?>

                        <p class="message-date">
                            <?= e($msg['created_at'] ?? '') ?>
                        </p>

                    </div>

                </div>

                <div class="message-divider"></div>

                <!-- ORIGINAL CUSTOMER MESSAGE -->

                <div class="message-body-label">
                    CUSTOMER MESSAGE
                </div>

                <p class="message-text">
                    <?= e($msg['message'] ?? '') ?>
                </p>

                <!-- =================================
                     CHAT CONVERSATION
                ================================== -->

                <div class="conversation">

                    <div class="conversation-title">

                        <div>💬 Customer Conversation</div>

                        <span>
                            <?= count($replies[$messageId] ?? []) ?>
                            Admin Replies
                        </span>

                    </div>

                    <div class="chat-messages">

                        <!-- CUSTOMER MESSAGE -->

                        <div class="chat-row customer">

                            <div class="chat-avatar">
                                <?= e($initial) ?>
                            </div>

                            <div class="chat-content">

                                <span class="chat-sender">
                                    <?= e($customerName) ?> · Customer
                                </span>

                                <div class="chat-bubble">
                                    <?= e($msg['message'] ?? '') ?>
                                </div>

                                <span class="chat-time">
                                    <?= e($msg['created_at'] ?? '') ?>
                                </span>

                            </div>

                        </div>

                        <!-- ADMIN REPLIES -->

                        <?php if (!empty($replies[$messageId])): ?>

                            <?php foreach ($replies[$messageId] as $reply): ?>

                                <?php

                                $replyAdminName =
                                    $reply['admin_name'] ?? $adminName;

                                $replyAdminInitial = strtoupper(
                                    substr($replyAdminName, 0, 1)
                                );

                                ?>

                                <div class="chat-row admin">

                                    <div class="chat-avatar">
                                        <?= e($replyAdminInitial) ?>
                                    </div>

                                    <div class="chat-content">

                                        <span class="chat-sender">
                                            <?= e($replyAdminName) ?> · Admin
                                        </span>

                                        <div class="chat-bubble">
                                            <?= e($reply['reply'] ?? '') ?>
                                        </div>

                                        <span class="chat-time">
                                            <?= e($reply['created_at'] ?? '') ?>
                                        </span>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <div class="no-replies">
                                No admin replies yet.<br>
                                Send a reply below to start the conversation.
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

                <!-- =================================
                     ADMIN REPLY BOX
                ================================== -->

                <form action="messages.php#message-<?= $messageId ?>"
                      method="POST"
                      class="reply-form">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($csrfToken) ?>">

                    <input type="hidden"
                           name="message_id"
                           value="<?= $messageId ?>">

                    <div class="reply-form-header">

                        <div class="reply-form-icon">✉</div>

                        <div>

                            <strong>Write a Reply</strong>

                            <small>
                                Your response will be sent to
                                <?= e($customerName) ?>.
                            </small>

                        </div>

                    </div>

                    <textarea
                        name="reply"
                        id="reply-<?= $messageId ?>"
                        placeholder="Type your message here..."
                        required
                        maxlength="20000"
                    ></textarea>

                    <div class="reply-form-bottom">

                        <span class="reply-hint">
                            Your message will appear in the customer's chat.
                        </span>

                        <button type="submit"
                                name="send_reply"
                                value="1"
                                class="send-reply-button">

                            ➤ Send Reply

                        </button>

                    </div>

                </form>

                <!-- =================================
                     MARK AS READ
                ================================== -->

                <?php if ($isUnread): ?>

                    <div class="message-actions">

                        <form action="messages.php#message-<?= $messageId ?>"
                              method="POST">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= e($csrfToken) ?>">

                            <input type="hidden"
                                   name="mark_read"
                                   value="<?= $messageId ?>">

                            <button type="submit"
                                    class="mark-read-button">

                                ✓ Mark as Read

                            </button>

                        </form>

                    </div>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty">

            <div class="empty-icon">📭</div>

            <h3>No Customer Messages Yet</h3>

            <p>
                Customer messages will appear here when someone
                sends an inquiry through your customer page.
            </p>

        </div>

    <?php endif; ?>

    </div>

    <!-- SEARCH EMPTY STATE -->

    <div class="empty" id="searchEmpty" style="display:none;">

        <div class="empty-icon">⌕</div>

        <h3>No Matching Messages</h3>

        <p>Try another name, email, or keyword.</p>

    </div>

</section>

<!-- FOOTER -->

<footer class="footer">
    © <?= date('Y') ?> CRAVE CORNER. All Rights Reserved.
</footer>

</div>

<!-- =====================================
     TOAST NOTIFICATION
===================================== -->

<div class="toast" id="notificationToast">

    <div class="toast-icon">✉</div>

    <div class="toast-content">

        <strong id="toastTitle">
            New Customer Message!
        </strong>

        <p id="toastMessage">
            A customer has sent a message.
        </p>

    </div>

</div>

<!-- =====================================
     JAVASCRIPT
===================================== -->

<script>

let previousLatestId = <?= $latestMessageId ?>;
let previousReplyId = <?= $latestReplyId ?>;

let notificationTimer = null;
let toastTimer = null;

const notificationButton =
    document.getElementById('enableNotifications');

const notificationText =
    document.getElementById('notificationPermissionText');

/* =========================================
   BROWSER NOTIFICATIONS
========================================= */

function updateNotificationPermissionUI() {

    if (!("Notification" in window)) {

        notificationButton.textContent = "Not Supported";
        notificationButton.disabled = true;

        notificationText.textContent =
            "Your browser does not support desktop notifications.";

        return;
    }

    if (Notification.permission === "granted") {

        notificationButton.textContent =
            "✓ Notifications Enabled";

        notificationButton.disabled = true;

        notificationText.textContent =
            "Browser notifications are enabled.";

    } else if (Notification.permission === "denied") {

        notificationButton.textContent =
            "Permission Blocked";

        notificationText.textContent =
            "Notifications are blocked. Change your browser site permissions.";

    }
}

function enableNotifications() {

    if (!("Notification" in window)) {

        alert("Your browser does not support notifications.");
        return;

    }

    Notification.requestPermission().then(permission => {

        updateNotificationPermissionUI();

        if (permission === "granted") {
            showToast("Notifications enabled.");
        }

    });

}

updateNotificationPermissionUI();

/* =========================================
   TOAST NOTIFICATION
========================================= */

function showToast(
    message,
    title = "New Customer Message!"
) {

    const toast =
        document.getElementById('notificationToast');

    document.getElementById('toastTitle').textContent =
        title;

    document.getElementById('toastMessage').textContent =
        message;

    toast.classList.add('show');

    clearTimeout(toastTimer);

    toastTimer = setTimeout(() => {

        toast.classList.remove('show');

    }, 5000);

}

/* =========================================
   NOTIFICATION SOUND
========================================= */

function playNotificationSound() {

    try {

        const AudioContextClass =
            window.AudioContext || window.webkitAudioContext;

        if (!AudioContextClass) return;

        const audioContext = new AudioContextClass();

        const oscillator =
            audioContext.createOscillator();

        const gain =
            audioContext.createGain();

        oscillator.connect(gain);
        gain.connect(audioContext.destination);

        oscillator.type = "sine";

        oscillator.frequency.setValueAtTime(
            880,
            audioContext.currentTime
        );

        gain.gain.setValueAtTime(
            0.15,
            audioContext.currentTime
        );

        gain.gain.exponentialRampToValueAtTime(
            0.001,
            audioContext.currentTime + 0.35
        );

        oscillator.start();

        oscillator.stop(
            audioContext.currentTime + 0.35
        );

        oscillator.onended = () => {
            audioContext.close();
        };

    } catch (error) {

        console.log("Notification sound unavailable.");

    }

}

/* =========================================
   DESKTOP NOTIFICATION
========================================= */

function sendBrowserNotification(
    message,
    title = "CRAVE CORNER"
) {

    if (!("Notification" in window)) return;

    if (Notification.permission !== "granted") return;

    const notification = new Notification(title, {

        body: message,
        tag: "crave-corner-message",
        renotify: true

    });

    notification.onclick = function() {

        window.focus();

        notification.close();

        scrollToMessages();

    };

}

/* =========================================
   CHECK NEW MESSAGES AND REPLIES
========================================= */

async function checkNewMessages() {

    try {

        const response = await fetch(
            "messages.php?action=check_notifications&_=" + Date.now(),
            {
                method: "GET",
                cache: "no-store",
                headers: {
                    "X-Requested-With": "XMLHttpRequest"
                }
            }
        );

        if (!response.ok) return;

        const data = await response.json();

        if (!data.success) return;

        document.getElementById('totalMessages').textContent =
            Number(data.total).toLocaleString();

        document.getElementById('unreadMessages').textContent =
            Number(data.unread).toLocaleString();

        document.getElementById('readMessages').textContent =
            Number(data.read).toLocaleString();

        document.getElementById('notificationCount').textContent =
            Number(data.unread) > 0 ? data.unread : '';

        document.getElementById('messageTotal').textContent =
            Number(data.total).toLocaleString() + " Messages";

        const latest = data.latest;

        /* NEW CUSTOMER MESSAGE */

        if (latest && Number(latest.id) > previousLatestId) {

            const customerName =
                latest.customer_name || "A customer";

            showToast(
                customerName + " has sent a new message."
            );

            playNotificationSound();

            sendBrowserNotification(
                customerName + " has sent a message."
            );

            previousLatestId = Number(latest.id);

            setTimeout(() => {

                window.location.reload();

            }, 1200);

            return;

        }

        /* NEW ADMIN REPLY */

        const currentReplyId =
            Number(data.latest_reply || 0);

        if (currentReplyId > previousReplyId) {

            previousReplyId = currentReplyId;

            showToast(
                "The conversation has been updated.",
                "New Conversation Activity"
            );

            setTimeout(() => {

                window.location.reload();

            }, 1200);

        }

    } catch (error) {

        console.log("Message checking error:", error);

    }

}

/* =========================================
   AUTOMATIC CHECK EVERY 5 SECONDS
========================================= */

function startNotificationChecking() {

    if (notificationTimer) {
        clearInterval(notificationTimer);
    }

    notificationTimer = setInterval(() => {

        if (!document.hidden) {
            checkNewMessages();
        }

    }, 5000);

}

startNotificationChecking();

/* =========================================
   SEARCH AND FILTER
========================================= */

const messageSearch =
    document.getElementById('messageSearch');

const messageFilter =
    document.getElementById('messageFilter');

function filterMessages() {

    const searchValue =
        messageSearch.value.toLowerCase().trim();

    const filterValue =
        messageFilter.value;

    const cards =
        document.querySelectorAll('.message-card');

    let visible = 0;

    cards.forEach(card => {

        const searchText =
            card.dataset.search || '';

        const status =
            card.dataset.status || '';

        const matchesSearch =
            searchText.includes(searchValue);

        const matchesFilter =
            filterValue === 'all' ||
            status === filterValue;

        const show =
            matchesSearch && matchesFilter;

        card.style.display =
            show ? '' : 'none';

        if (show) visible++;

    });

    document.getElementById('searchEmpty').style.display =
        visible === 0 && cards.length > 0
            ? 'block'
            : 'none';

}

messageSearch.addEventListener(
    'input',
    filterMessages
);

messageFilter.addEventListener(
    'change',
    filterMessages
);

/* =========================================
   SCROLL TO INBOX
========================================= */

function scrollToMessages() {

    document.getElementById('messageSection').scrollIntoView({

        behavior: 'smooth',
        block: 'start'

    });

}

/* =========================================
   CLEAN UP
========================================= */

window.addEventListener('beforeunload', function() {

    if (notificationTimer) {
        clearInterval(notificationTimer);
    }

});

</script>

</body>
</html>