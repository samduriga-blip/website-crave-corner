
<?php
require "config/database.php";

header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit(json_encode(["success" => false, "message" => "Invalid request"]));
}

$name = trim($_POST['customer_name'] ?? '');
$email = trim($_POST['customer_email'] ?? '');
$message = trim($_POST['message'] ?? '');

if ($name === '' || $message === '') {
    exit(json_encode(["success" => false, "message" => "Please complete the required fields."]));
}

if (strlen($name) > 100 || strlen($email) > 150) {
    exit(json_encode(["success" => false, "message" => "Input is too long."]));
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit(json_encode(["success" => false, "message" => "Invalid email address."]));
}

$stmt = $conn->prepare("
    INSERT INTO customer_messages
    (customer_name, customer_email, message)
    VALUES (?, ?, ?)
");

$stmt->bind_param("sss", $name, $email, $message);

if ($stmt->execute()) {
    echo json_encode([
        "success" => true,
        "message" => "Your message has been sent successfully!"
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Unable to send your message."
    ]);
}

$stmt->close();
?>
