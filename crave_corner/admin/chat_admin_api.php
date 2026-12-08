
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header("Content-Type: application/json; charset=UTF-8");

require "../config/database.php";

function output($success,$reply="",$extra=[]) {
    echo json_encode(array_merge([
        "success"=>$success,
        "reply"=>$reply
    ],$extra));
    exit;
}

if (empty($_SESSION["admin"])) {
    http_response_code(403);
    output(false,"Admin login required.");
}

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $action=$_GET["action"] ?? "";
    $id=(int)($_GET["id"] ?? 0);

    if($id<1) output(false,"Invalid conversation.");

    if($action==="messages") {
        $stmt=$conn->prepare("
            SELECT sender,message,created_at
            FROM chat_messages
            WHERE conversation_id=?
            ORDER BY id ASC
        ");

        $stmt->bind_param("i",$id);
        $stmt->execute();

        $result=$stmt->get_result();
        $messages=[];

        while($row=$result->fetch_assoc()) {
            $messages[]=$row;
        }

        output(true,"",["messages"=>$messages]);
    }

    if($action==="status") {
        $stmt=$conn->prepare("
            SELECT status FROM chat_conversations WHERE id=?
        ");

        $stmt->bind_param("i",$id);
        $stmt->execute();

        $row=$stmt->get_result()->fetch_assoc();

        if(!$row) output(false,"Conversation not found.");

        output(true,"",["status"=>$row["status"]]);
    }

    output(false,"Invalid action.");
}

if($_SERVER["REQUEST_METHOD"]!=="POST") {
    http_response_code(405);
    output(false,"Invalid method.");
}

$data=json_decode(file_get_contents("php://input"),true);

$action=$data["action"] ?? "";
$id=(int)($data["id"] ?? 0);

if($id<1) output(false,"Invalid conversation.");

$stmt=$conn->prepare("SELECT id FROM chat_conversations WHERE id=?");
$stmt->bind_param("i",$id);
$stmt->execute();

if(!$stmt->get_result()->fetch_assoc()) {
    output(false,"Conversation not found.");
}

if($action==="status") {
    $status=$data["status"] ?? "";

    if(!in_array($status,["bot","human","closed"],true)) {
        output(false,"Invalid status.");
    }

    $stmt=$conn->prepare("
        UPDATE chat_conversations SET status=? WHERE id=?
    ");

    $stmt->bind_param("si",$status,$id);
    $stmt->execute();

    output(true,"Chat status updated.");
}

if($action==="reply") {
    $message=trim($data["message"] ?? "");

    if($message==="" || strlen($message)>1000) {
        output(false,"Please enter a valid message.");
    }

    $stmt=$conn->prepare("
        INSERT INTO chat_messages
        (conversation_id,sender,message)
        VALUES (?,'admin',?)
    ");

    $stmt->bind_param("is",$id,$message);
    $stmt->execute();

    $stmt=$conn->prepare("
        UPDATE chat_conversations
        SET status='human'
        WHERE id=?
    ");

    $stmt->bind_param("i",$id);
    $stmt->execute();

    output(true,"Message sent successfully.");
}

output(false,"Unknown action.");
