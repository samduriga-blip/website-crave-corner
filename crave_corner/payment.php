
<?php
session_start();
require_once __DIR__ . "/config/database.php";

$message = "";

if (empty($_SESSION["payment_csrf"])) {
    $_SESSION["payment_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals(
        $_SESSION["payment_csrf"],
        $_POST["csrf_token"] ?? ""
    )) {
        die("Invalid request. Please refresh the page.");
    }

    $order_id = (int)($_POST["order_id"] ?? 0);
    $customer_name = trim($_POST["customer_name"] ?? "");
    $method = $_POST["payment_method"] ?? "";
    $reference = trim($_POST["reference_number"] ?? "");

    $allowed = ["Cash", "GCash", "Bank Transfer"];

    if ($order_id <= 0 || $customer_name === "" ||
        !in_array($method, $allowed, true)) {
        $message = "Please complete all required fields.";
    } else {

        $stmt = $conn->prepare(
            "SELECT id, customer_name FROM orders
             WHERE id = ? AND customer_name = ? LIMIT 1"
        );
        $stmt->bind_param("is", $order_id, $customer_name);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$order) {
            $message = "Order not found. Check your order details.";
        } else {

            $check = $conn->prepare(
                "SELECT id FROM payments
                 WHERE order_id = ? LIMIT 1"
            );
            $check->bind_param("i", $order_id);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();

            if ($existing) {
                $message = "A payment has already been submitted for this order.";
            } else {

                $proof_name = null;
                $upload_error = "";

                if ($method !== "Cash") {

                    if (empty($_FILES["proof"]["name"])) {
                        $upload_error = "Please upload your payment receipt.";
                    } elseif ($_FILES["proof"]["error"] !== UPLOAD_ERR_OK) {
                        $upload_error = "There was an error uploading your receipt.";
                    } elseif ($_FILES["proof"]["size"] > 5 * 1024 * 1024) {
                        $upload_error = "Receipt must be 5MB or smaller.";
                    } else {

                        $tmp = $_FILES["proof"]["tmp_name"];
                        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);

                        $types = [
                            "image/jpeg" => "jpg",
                            "image/png" => "png",
                            "image/webp" => "webp"
                        ];

                        if (!isset($types[$mime])) {
                            $upload_error = "Only JPG, PNG, and WEBP images are allowed.";
                        } else {

                            $folder = __DIR__ . "/uploads/payments/";

                            if (!is_dir($folder)) {
                                mkdir($folder, 0755, true);
                            }

                            $proof_name = bin2hex(random_bytes(16))
                                . "." . $types[$mime];

                            if (!move_uploaded_file(
                                $tmp,
                                $folder . $proof_name
                            )) {
                                $upload_error = "Unable to save payment receipt.";
                            }
                        }
                    }
                }

                if ($upload_error !== "") {
                    $message = $upload_error;
                } else {

                    $stmt = $conn->prepare(
                        "INSERT INTO payments
                        (order_id, customer_name, payment_method,
                         reference_number, proof_image)
                         VALUES (?, ?, ?, ?, ?)"
                    );

                    $stmt->bind_param(
                        "issss",
                        $order_id,
                        $customer_name,
                        $method,
                        $reference,
                        $proof_name
                    );

                    if ($stmt->execute()) {
                        $message = "Payment submitted successfully. Waiting for admin verification.";
                    } else {
                        $message = "Unable to submit payment.";
                        if ($proof_name) {
                            @unlink(__DIR__ . "/uploads/payments/" . $proof_name);
                        }
                    }

                    $stmt->close();
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CRAVE CORNER - Customer Payment</title>
<style>
* { box-sizing: border-box; }
body {
    font-family: Arial, sans-serif;
    background: #f5f1eb;
    margin: 0;
    padding: 30px 15px;
}
.container {
    max-width: 500px;
    margin: auto;
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 4px 15px #0001;
}
h2 { text-align: center; color: #633b20; }
label { display: block; margin-top: 15px; font-weight: bold; }
input, select {
    width: 100%;
    padding: 12px;
    margin-top: 7px;
    border: 1px solid #ccc;
    border-radius: 6px;
}
button {
    width: 100%;
    padding: 13px;
    margin-top: 20px;
    border: 0;
    border-radius: 6px;
    background: #633b20;
    color: white;
    font-weight: bold;
    cursor: pointer;
}
.message {
    padding: 12px;
    background: #f1e8dc;
    border-radius: 6px;
    margin-bottom: 15px;
}
</style>
</head>
<body>

<div class="container">
    <h2>CRAVE CORNER PAYMENT</h2>

    <?php if ($message): ?>
        <div class="message">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION["payment_csrf"]) ?>">

        <label>Order ID</label>
        <input type="number" name="order_id" min="1" required>

        <label>Customer Name</label>
        <input type="text" name="customer_name" required>

        <label>Payment Method</label>
        <select name="payment_method" id="payment_method" required>
            <option value="">Select Payment Method</option>
            <option value="Cash">Cash</option>
            <option value="GCash">GCash</option>
            <option value="Bank Transfer">Bank Transfer</option>
        </select>

        <div id="online_payment" style="display:none;">
            <label>Reference Number</label>
            <input type="text" name="reference_number">

            <label>Upload Payment Receipt</label>
            <input type="file" name="proof"
                   accept="image/jpeg,image/png,image/webp">
        </div>

        <button type="submit">Submit Payment</button>
    </form>
</div>

<script>
const method = document.getElementById("payment_method");
const online = document.getElementById("online_payment");
const reference = document.querySelector('[name="reference_number"]');
const proof = document.querySelector('[name="proof"]');

function updatePaymentFields() {
    const show = method.value === "GCash" ||
                 method.value === "Bank Transfer";

    online.style.display = show ? "block" : "none";
    reference.required = show;
    proof.required = show;
}

method.addEventListener("change", updatePaymentFields);
updatePaymentFields();
</script>

</body>
</html>
