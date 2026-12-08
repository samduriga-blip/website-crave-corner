
<?php
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

/* =====================================
   CUSTOMER SESSION
===================================== */

if (empty($_SESSION["customer_id"])) {
    header("Location: index.php");
    exit;
}

$customerId = (int) $_SESSION["customer_id"];
$customerName = $_SESSION["customer_name"] ?? "Customer";
$customerEmail = $_SESSION["customer_email"] ?? $_SESSION["email"] ?? "";

/* =====================================
   CSRF TOKEN
===================================== */

if (empty($_SESSION["messages_token"])) {
    $_SESSION["messages_token"] = bin2hex(random_bytes(32));
}

$token = $_SESSION["messages_token"];

/* =====================================
   HELPER FUNCTIONS
===================================== */

function msgEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function messageResponse($success, $data = [], $status = 200) {

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status);

    header("Content-Type: application/json; charset=UTF-8");
    header("Cache-Control: no-store, no-cache, must-revalidate");

    echo json_encode(
        array_merge(["success" => $success], $data),
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

function columnExists($conn, $table, $column) {

    $column = $conn->real_escape_string($column);

    $result = $conn->query(
        "SHOW COLUMNS FROM `$table` LIKE '$column'"
    );

    return $result && $result->num_rows > 0;
}

/* =====================================
   CREATE CUSTOMER MESSAGES TABLE
===================================== */

$createMessages = $conn->query("
    CREATE TABLE IF NOT EXISTS customer_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_id INT NULL,
        customer_name VARCHAR(255) NULL,
        customer_email VARCHAR(255) NULL,
        sender ENUM('customer','admin') NOT NULL DEFAULT 'customer',
        message TEXT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_customer_id (customer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

if (!$createMessages) {
    die("Unable to create customer messages table: " . msgEscape($conn->error));
}

/* =====================================
   ENSURE CUSTOMER MESSAGE COLUMNS
===================================== */

$customerColumns = [
    "customer_id"    => "INT NULL",
    "customer_name"  => "VARCHAR(255) NULL",
    "customer_email" => "VARCHAR(255) NULL",
    "sender"         => "ENUM('customer','admin') NOT NULL DEFAULT 'customer'",
    "message"        => "TEXT NULL",
    "is_read"        => "TINYINT(1) NOT NULL DEFAULT 0",
    "created_at"     => "TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
];

foreach ($customerColumns as $column => $definition) {

    if (!columnExists($conn, "customer_messages", $column)) {

        if (!$conn->query("
            ALTER TABLE customer_messages
            ADD COLUMN `$column` $definition
        ")) {
            die("Unable to update customer_messages: " . msgEscape($conn->error));
        }
    }
}

/* =====================================
   CREATE ADMIN REPLIES TABLE
===================================== */

$conn->query("
    CREATE TABLE IF NOT EXISTS customer_message_replies (
        id INT AUTO_INCREMENT PRIMARY KEY,
        message_id INT NOT NULL,
        admin_name VARCHAR(255) NOT NULL DEFAULT 'Admin',
        reply TEXT NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_message_id (message_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* =====================================
   DETECT REPLY RELATIONSHIP COLUMN
===================================== */

$replyMessageColumn = "";

if (columnExists($conn, "customer_message_replies", "message_id")) {

    $replyMessageColumn = "message_id";

} elseif (columnExists($conn, "customer_message_replies", "customer_message_id")) {

    $replyMessageColumn = "customer_message_id";
}

if ($replyMessageColumn === "") {
    die("The customer_message_replies table needs a message_id or customer_message_id column.");
}

/* =====================================
   ENSURE REPLY TABLE COLUMNS
===================================== */

$replyColumns = [
    "admin_name" => "VARCHAR(255) NOT NULL DEFAULT 'Admin'",
    "reply"      => "TEXT NULL",
    "is_read"    => "TINYINT(1) NOT NULL DEFAULT 0",
    "created_at" => "TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
];

foreach ($replyColumns as $column => $definition) {

    if (!columnExists($conn, "customer_message_replies", $column)) {

        if (!$conn->query("
            ALTER TABLE customer_message_replies
            ADD COLUMN `$column` $definition
        ")) {
            die("Unable to update customer_message_replies: " . msgEscape($conn->error));
        }
    }
}

/* =====================================
   HANDLE AJAX REQUESTS
===================================== */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_GET["action"])
) {

    try {

        $input = json_decode(
            file_get_contents("php://input"),
            true
        );

        if (!is_array($input)) {
            messageResponse(false, [
                "message" => "Invalid request."
            ], 400);
        }

        /* VERIFY CSRF TOKEN */

        $requestToken = $input["token"] ?? "";

        if (
            !is_string($requestToken) ||
            !hash_equals($_SESSION["messages_token"], $requestToken)
        ) {
            messageResponse(false, [
                "message" => "Your session expired. Please refresh the page."
            ], 403);
        }

        $action = $_GET["action"];

        /* =====================================
           SEND CUSTOMER MESSAGE
        ===================================== */

        if ($action === "send") {

            $message = trim($input["message"] ?? "");

            if ($message === "") {
                messageResponse(false, [
                    "message" => "Please enter a message."
                ], 400);
            }

            if (strlen($message) > 2000) {
                messageResponse(false, [
                    "message" => "Your message is too long."
                ], 400);
            }

            $stmt = $conn->prepare("
                INSERT INTO customer_messages
                    (
                        customer_id,
                        customer_name,
                        customer_email,
                        sender,
                        message,
                        is_read
                    )
                VALUES (?, ?, ?, 'customer', ?, 0)
            ");

            if (!$stmt) {
                throw new Exception($conn->error);
            }

            $stmt->bind_param(
                "isss",
                $customerId,
                $customerName,
                $customerEmail,
                $message
            );

            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }

            $messageId = $stmt->insert_id;

            $stmt->close();

            messageResponse(true, [
                "message" => "Your message was sent successfully.",
                "id" => $messageId
            ]);
        }

        /* =====================================
           FETCH CUSTOMER CONVERSATION
        ===================================== */

        if ($action === "fetch") {

            $messages = [];

            /* GET CUSTOMER AND DIRECT ADMIN MESSAGES */

            $stmt = $conn->prepare("
                SELECT
                    id,
                    sender,
                    message,
                    created_at
                FROM customer_messages
                WHERE customer_id = ?
                   OR (
                        customer_email = ?
                        AND customer_id IS NULL
                   )
                ORDER BY created_at ASC, id ASC
            ");

            if (!$stmt) {
                throw new Exception($conn->error);
            }

            $stmt->bind_param("is", $customerId, $customerEmail);

            $stmt->execute();

            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {

                $sender = $row["sender"] === "admin"
                    ? "admin"
                    : "customer";

                $messages[] = [
                    "id" => (int)$row["id"],
                    "sender" => $sender,
                    "message" => $row["message"],
                    "admin_name" => $sender === "admin"
                        ? "CRAVE CORNER ADMIN"
                        : "",
                    "created_at" => $row["created_at"],
                    "sort_order" => $sender === "admin" ? 2 : 1
                ];
            }

            $stmt->close();

            /* GET ADMIN REPLIES */

            $replySql = "
                SELECT
                    r.id,
                    r.`$replyMessageColumn` AS parent_message_id,
                    r.admin_name,
                    r.reply,
                    r.created_at
                FROM customer_message_replies r
                INNER JOIN customer_messages m
                    ON m.id = r.`$replyMessageColumn`
                WHERE (
                    m.customer_id = ?
                    OR (
                        m.customer_email = ?
                        AND m.customer_id IS NULL
                    )
                )
                AND m.sender = 'customer'
                ORDER BY r.created_at ASC, r.id ASC
            ";

            $stmt = $conn->prepare($replySql);

            if (!$stmt) {
                throw new Exception($conn->error);
            }

            $stmt->bind_param("is", $customerId, $customerEmail);

            $stmt->execute();

            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {

                $messages[] = [
                    "id" => (int)$row["id"],
                    "sender" => "admin",
                    "message" => $row["reply"],
                    "admin_name" => $row["admin_name"] ?: "CRAVE CORNER ADMIN",
                    "parent_message_id" => (int)$row["parent_message_id"],
                    "created_at" => $row["created_at"],
                    "sort_order" => 2
                ];
            }

            $stmt->close();

            /* SORT MESSAGES BY DATE */

            usort($messages, function ($a, $b) {

                $timeA = strtotime($a["created_at"]);
                $timeB = strtotime($b["created_at"]);

                if ($timeA === $timeB) {

                    if ($a["sort_order"] !== $b["sort_order"]) {
                        return $a["sort_order"] <=> $b["sort_order"];
                    }

                    return $a["id"] <=> $b["id"];
                }

                return $timeA <=> $timeB;
            });

            /* MARK DIRECT ADMIN MESSAGES AS READ */

            $stmt = $conn->prepare("
                UPDATE customer_messages
                SET is_read = 1
                WHERE (
                    customer_id = ?
                    OR (
                        customer_email = ?
                        AND customer_id IS NULL
                    )
                )
                AND sender = 'admin'
                AND is_read = 0
            ");

            if ($stmt) {
                $stmt->bind_param("is", $customerId, $customerEmail);
                $stmt->execute();
                $stmt->close();
            }

            /* MARK ADMIN REPLIES AS READ */

            $markReplies = "
                UPDATE customer_message_replies r
                INNER JOIN customer_messages m
                    ON m.id = r.`$replyMessageColumn`
                SET r.is_read = 1
                WHERE (
                    m.customer_id = ?
                    OR (
                        m.customer_email = ?
                        AND m.customer_id IS NULL
                    )
                )
                AND m.sender = 'customer'
                AND r.is_read = 0
            ";

            $stmt = $conn->prepare($markReplies);

            if ($stmt) {
                $stmt->bind_param("is", $customerId, $customerEmail);
                $stmt->execute();
                $stmt->close();
            }

            /* REMOVE INTERNAL FIELDS */

            foreach ($messages as &$item) {
                unset($item["sort_order"]);
            }

            unset($item);

            messageResponse(true, [
                "messages" => $messages
            ]);
        }

        messageResponse(false, [
            "message" => "Invalid action."
        ], 400);

    } catch (Throwable $error) {

        error_log(
            "CRAVE CORNER MESSAGES ERROR: " .
            $error->getMessage()
        );

        messageResponse(false, [
            "message" => "Unable to process your request. Please try again."
        ], 500);
    }
}

/* =====================================
   TOKEN FOR JAVASCRIPT
===================================== */

$tokenJson = json_encode(
    $token,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#21150f">

<title>Customer Messages | CRAVE CORNER</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --orange: #e87924;
    --orange-dark: #bd5c12;
    --dark: #21150f;
    --cream: #fffaf4;
    --gray: #817469;
    --white: #ffffff;
}

body {
    min-height: 100vh;
    font-family: 'DM Sans', sans-serif;
    background: var(--cream);
    color: var(--dark);
}

/* HEADER */

header {
    background: var(--dark);
    color: white;
    padding: 20px;
    box-shadow: 0 5px 20px rgba(0,0,0,.1);
}

.header-content {
    max-width: 1000px;
    margin: auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.logo {
    font-family: 'Playfair Display', serif;
    font-size: 24px;
    font-weight: 800;
}

.logo span {
    color: #f3943d;
}

.back-link {
    color: white;
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
}

.back-link:hover {
    color: #ffbd72;
}

/* MAIN */

.container {
    max-width: 900px;
    margin: 45px auto;
    padding: 0 20px;
}

.page-heading {
    margin-bottom: 25px;
}

.page-heading h1 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    margin-bottom: 8px;
}

.page-heading p {
    color: var(--gray);
    font-size: 13px;
    line-height: 1.7;
}

/* CHAT CARD */

.chat-card {
    height: 650px;
    max-height: calc(100vh - 190px);
    min-height: 450px;
    background: white;
    border: 1px solid #eee0d2;
    border-radius: 20px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: 0 12px 35px rgba(33,21,15,.08);
}

/* CHAT HEADER */

.chat-heading {
    background: linear-gradient(135deg,#f3943d,#bd5c12);
    color: white;
    padding: 19px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.chat-profile {
    display: flex;
    align-items: center;
    gap: 12px;
}

.chat-avatar {
    width: 45px;
    height: 45px;
    background: white;
    color: var(--orange);
    border-radius: 14px;
    display: grid;
    place-items: center;
    font-size: 23px;
}

.chat-heading h3 {
    font-size: 16px;
    margin-bottom: 5px;
}

.chat-heading p {
    font-size: 11px;
    color: #fff0df;
}

.online {
    width: 9px;
    height: 9px;
    display: inline-block;
    background: #65e69b;
    border-radius: 50%;
    margin-right: 5px;
}

/* MESSAGES */

#messages {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 22px;
    display: flex;
    flex-direction: column;
    gap: 16px;
    background: var(--cream);
}

.message-row {
    display: flex;
    flex-direction: column;
    max-width: 80%;
}

.message-row.customer {
    align-self: flex-end;
    align-items: flex-end;
}

.message-row.admin {
    align-self: flex-start;
    align-items: flex-start;
}

.sender {
    color: #8c7b6e;
    font-size: 10px;
    font-weight: 800;
    margin-bottom: 6px;
}

.bubble {
    padding: 13px 16px;
    border-radius: 15px;
    font-size: 13px;
    line-height: 1.7;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.customer .bubble {
    color: white;
    background: linear-gradient(135deg,#f3943d,#d96c19);
    border-bottom-right-radius: 4px;
}

.admin .bubble {
    background: white;
    color: #39261b;
    border: 1px solid #eee0d2;
    border-bottom-left-radius: 4px;
}

.message-time {
    font-size: 9px;
    color: #988a80;
    margin-top: 6px;
}

/* EMPTY STATE */

.empty-state {
    text-align: center;
    margin: auto;
    color: var(--gray);
    font-size: 13px;
    line-height: 1.8;
    padding: 20px;
}

.empty-state strong {
    display: block;
    color: var(--dark);
    font-size: 18px;
    margin-bottom: 8px;
}

/* FOOTER */

.chat-footer {
    padding: 16px;
    border-top: 1px solid #eee5dc;
    background: white;
}

.status {
    min-height: 18px;
    margin-bottom: 9px;
    font-size: 11px;
    color: #777;
}

.status.error {
    color: #dc3545;
}

.status.success {
    color: #16834b;
}

.message-form {
    display: flex;
    gap: 10px;
}

#messageInput {
    flex: 1;
    min-width: 0;
    padding: 14px 17px;
    border: 1px solid #e7d9ca;
    border-radius: 30px;
    outline: none;
    font-size: 16px;
}

#messageInput:focus {
    border-color: var(--orange);
    box-shadow: 0 0 0 3px rgba(232,121,36,.1);
}

#sendButton {
    padding: 0 24px;
    background: var(--orange);
    color: white;
    border: none;
    border-radius: 30px;
    font-size: 13px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
}

#sendButton:hover {
    background: var(--orange-dark);
}

#sendButton:disabled {
    opacity: .5;
    cursor: not-allowed;
}

button:focus-visible,
input:focus-visible,
a:focus-visible {
    outline: 3px solid rgba(232,121,36,.4);
    outline-offset: 3px;
}

/* RESPONSIVE */

@media(max-width:600px) {

    header {
        padding: 16px;
    }

    .logo {
        font-size: 20px;
    }

    .container {
        margin: 25px auto;
        padding: 0 12px;
    }

    .page-heading h1 {
        font-size: 27px;
    }

    .chat-card {
        height: calc(100dvh - 190px);
        max-height: none;
        min-height: 400px;
    }

    .message-row {
        max-width: 90%;
    }

    #messages {
        padding: 15px 12px;
    }

    .chat-footer {
        padding: 12px;
    }

    #sendButton {
        padding: 0 18px;
    }
}

</style>

</head>

<body>

<header>

    <div class="header-content">

        <div class="logo">
            CRAVE <span>CORNER</span>
        </div>

        <a href="index.php" class="back-link">
            ← Back to Home
        </a>

    </div>

</header>

<main class="container">

    <div class="page-heading">

        <h1>Customer Messages 💬</h1>

        <p>
            Hello, <?= msgEscape($customerName) ?>!
            Send a message to our team.
            We're happy to assist you.
        </p>

    </div>

    <section class="chat-card">

        <div class="chat-heading">

            <div class="chat-profile">

                <div class="chat-avatar">
                    🍴
                </div>

                <div>

                    <h3>CRAVE CORNER Support</h3>

                    <p>
                        <span class="online"></span>
                        Customer Support
                    </p>

                </div>

            </div>

            <div>💬</div>

        </div>

        <div id="messages" aria-live="polite">

            <div class="empty-state">

                <strong>
                    Welcome to Customer Support! ❤️
                </strong>

                Send us a message if you have any questions
                or concerns.

            </div>

        </div>

        <div class="chat-footer">

            <div class="status" id="status"></div>

            <form class="message-form" id="messageForm">

                <input
                    type="text"
                    id="messageInput"
                    placeholder="Write your message..."
                    maxlength="2000"
                    autocomplete="off"
                    required
                >

                <button type="submit" id="sendButton">
                    Send ➤
                </button>

            </form>

        </div>

    </section>

</main>

<script>

/* =====================================
   ELEMENTS
===================================== */

const token = <?= $tokenJson ?>;

const messagesContainer =
    document.getElementById("messages");

const messageForm =
    document.getElementById("messageForm");

const messageInput =
    document.getElementById("messageInput");

const sendButton =
    document.getElementById("sendButton");

const statusText =
    document.getElementById("status");

/* =====================================
   VARIABLES
===================================== */

let sending = false;
let loading = false;

let lastMessageSignature = "";
let previousAdminSignature = "";
let firstMessageLoad = true;

/* =====================================
   DATE FORMAT
===================================== */

function formatDate(dateString) {

    const date = new Date(
        dateString.replace(" ", "T")
    );

    if (isNaN(date.getTime())) {
        return dateString;
    }

    return date.toLocaleString([], {
        month: "short",
        day: "numeric",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit"
    });
}

/* =====================================
   STATUS MESSAGE
===================================== */

function setStatus(message, type = "") {

    statusText.textContent = message;

    statusText.className = "status";

    if (type) {
        statusText.classList.add(type);
    }
}

/* =====================================
   NOTIFICATION SOUND
===================================== */

let audioContext = null;

function playMessageSound() {

    try {

        const AudioContext =
            window.AudioContext ||
            window.webkitAudioContext;

        if (!AudioContext) {
            return;
        }

        if (!audioContext) {
            audioContext = new AudioContext();
        }

        if (audioContext.state === "suspended") {
            audioContext.resume();
        }

        const oscillator = audioContext.createOscillator();
        const gain = audioContext.createGain();

        oscillator.connect(gain);
        gain.connect(audioContext.destination);

        oscillator.frequency.value = 850;
        oscillator.type = "sine";

        gain.gain.setValueAtTime(
            0.15,
            audioContext.currentTime
        );

        gain.gain.exponentialRampToValueAtTime(
            0.001,
            audioContext.currentTime + 0.4
        );

        oscillator.start();

        oscillator.stop(
            audioContext.currentTime + 0.4
        );

    } catch (error) {

        console.log("Notification sound unavailable.");

    }
}

/* =====================================
   ENABLE SOUND AFTER CUSTOMER INTERACTION
===================================== */

document.addEventListener("click", function enableSound() {

    const AudioContext =
        window.AudioContext ||
        window.webkitAudioContext;

    if (AudioContext && !audioContext) {

        audioContext = new AudioContext();

        if (audioContext.state === "suspended") {
            audioContext.resume();
        }
    }

}, { once: true });

/* =====================================
   DISPLAY MESSAGES
===================================== */

function displayMessages(messages) {

    const signature = JSON.stringify(
        messages.map(item => [
            item.id,
            item.sender,
            item.message,
            item.created_at,
            item.admin_name
        ])
    );

    if (signature === lastMessageSignature) {
        return;
    }

    const wasAtBottom =
        messagesContainer.scrollHeight -
        messagesContainer.scrollTop -
        messagesContainer.clientHeight < 100;

    lastMessageSignature = signature;

    messagesContainer.replaceChildren();

    if (!messages.length) {

        const empty = document.createElement("div");

        empty.className = "empty-state";

        const heading = document.createElement("strong");

        heading.textContent =
            "Welcome to Customer Support! ❤️";

        const paragraph = document.createElement("p");

        paragraph.textContent =
            "Send us a message if you have any questions or concerns.";

        empty.append(heading, paragraph);

        messagesContainer.appendChild(empty);

        return;
    }

    messages.forEach(item => {

        const sender =
            item.sender === "admin" ? "admin" : "customer";

        const row = document.createElement("div");

        row.className = "message-row " + sender;

        const label = document.createElement("div");

        label.className = "sender";

        label.textContent = sender === "admin"
            ? (item.admin_name || "CRAVE CORNER ADMIN")
            : "YOU";

        const bubble = document.createElement("div");

        bubble.className = "bubble";

        bubble.textContent = item.message;

        const time = document.createElement("div");

        time.className = "message-time";

        time.textContent = formatDate(item.created_at);

        row.append(label, bubble, time);

        messagesContainer.appendChild(row);

    });

    if (wasAtBottom) {

        messagesContainer.scrollTop =
            messagesContainer.scrollHeight;

    }
}

/* =====================================
   AJAX REQUEST
===================================== */

async function requestMessages(action, payload = {}) {

    const response = await fetch(
        "customer_messages.php?action=" + encodeURIComponent(action),
        {
            method: "POST",

            headers: {
                "Content-Type": "application/json",
                "Accept": "application/json"
            },

            credentials: "same-origin",
            cache: "no-store",

            body: JSON.stringify({
                token,
                ...payload
            })
        }
    );

    let data;

    try {

        data = await response.json();

    } catch (error) {

        throw new Error("Invalid server response.");

    }

    if (!response.ok || !data.success) {

        throw new Error(
            data.message || "Something went wrong."
        );

    }

    return data;
}

/* =====================================
   LOAD CUSTOMER AND ADMIN MESSAGES
===================================== */

async function loadMessages() {

    if (loading || document.hidden) {
        return;
    }

    loading = true;

    try {

        const data = await requestMessages("fetch");

        const messages = data.messages || [];

        /* DETECT NEW ADMIN MESSAGES */

        const adminMessages = messages.filter(
            item => item.sender === "admin"
        );

        const currentAdminSignature = JSON.stringify(
            adminMessages.map(item => [
                item.id,
                item.message,
                item.created_at
            ])
        );

        if (
            !firstMessageLoad &&
            currentAdminSignature !== previousAdminSignature
        ) {

            const previousMessages = JSON.parse(
                previousAdminSignature || "[]"
            );

            const previousKeys = new Set(
                previousMessages.map(item => JSON.stringify(item))
            );

            const hasNewAdminMessage = adminMessages.some(item => {

                const key = JSON.stringify([
                    item.id,
                    item.message,
                    item.created_at
                ]);

                return !previousKeys.has(key);

            });

            if (hasNewAdminMessage) {

                setStatus(
                    "You received a new message from CRAVE CORNER! ❤️",
                    "success"
                );

                playMessageSound();

            }
        }

        previousAdminSignature = currentAdminSignature;

        firstMessageLoad = false;

        displayMessages(messages);

    } catch (error) {

        console.error(
            "Loading messages failed:",
            error
        );

        setStatus(error.message, "error");

    } finally {

        loading = false;

    }
}

/* =====================================
   SEND CUSTOMER MESSAGE
===================================== */

messageForm.addEventListener("submit", async function(event) {

    event.preventDefault();

    const message = messageInput.value.trim();

    if (!message || sending) {
        return;
    }

    sending = true;

    sendButton.disabled = true;
    messageInput.disabled = true;

    setStatus("Sending message...");

    try {

        await requestMessages("send", {
            message: message
        });

        messageInput.value = "";

        setStatus(
            "Message sent successfully! ❤️",
            "success"
        );

        lastMessageSignature = "";

        await loadMessages();

    } catch (error) {

        console.error(
            "Sending message failed:",
            error
        );

        setStatus(error.message, "error");

    } finally {

        sending = false;

        sendButton.disabled = false;
        messageInput.disabled = false;

        messageInput.focus();

    }

});

/* =====================================
   AUTOMATIC ADMIN MESSAGE REFRESH
===================================== */

// Load messages immediately
loadMessages();

// Check for new messages every 2 seconds
const messageRefreshTimer = setInterval(function() {

    if (!document.hidden) {
        loadMessages();
    }

}, 2000);

// Refresh when customer returns to the page
document.addEventListener("visibilitychange", function() {

    if (!document.hidden) {
        loadMessages();
    }

});

// Refresh when browser becomes active
window.addEventListener("focus", function() {
    loadMessages();
});

// Stop timer when leaving the page
window.addEventListener("beforeunload", function() {
    clearInterval(messageRefreshTimer);
});

/* =====================================
   INITIAL STATE
===================================== */

messageInput.focus();

</script>

</body>
</html>
