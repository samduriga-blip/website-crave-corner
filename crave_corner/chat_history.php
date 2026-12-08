
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header("Content-Type: application/json; charset=UTF-8");

require "config/database.php";

$sessionKey = session_id();

$stmt = $conn->prepare(
    "SELECT id FROM chat_conversations WHERE session_key=?"
);
$stmt->bind_param("s",$sessionKey);
$stmt->execute();

$conversation = $stmt->get_result()->fetch_assoc();

if (!$conversation) {
    echo json_encode(["messages"=>[]]);
    exit;
}

$id = (int)$conversation["id"];

$stmt = $conn->prepare(
    "SELECT sender,message,created_at
     FROM chat_messages
     WHERE conversation_id=?
     ORDER BY id ASC"
);

$stmt->bind_param("i",$id);
$stmt->execute();

$result = $stmt->get_result();
$messages = [];

while ($row = $result->fetch_assoc()) {
    $messages[] = $row;
}

echo json_encode(["messages"=>$messages]);
