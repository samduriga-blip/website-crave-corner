
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (empty($_SESSION["admin"])) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION["payment_admin_csrf"])) {
    $_SESSION["payment_admin_csrf"] = bin2hex(random_bytes(32));
}

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals(
        $_SESSION["payment_admin_csrf"],
        $_POST["csrf_token"] ?? ""
    )) {
        die("Invalid request.");
    }

    $payment_id = (int)($_POST["payment_id"] ?? 0);
    $status = $_POST["payment_status"] ?? "";

    if ($payment_id > 0 &&
        in_array($status, ["Approved", "Rejected"], true)) {

        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare(
                "SELECT order_id FROM payments
                 WHERE id = ? FOR UPDATE"
            );
            $stmt->bind_param("i", $payment_id);
            $stmt->execute();
            $payment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$payment) {
                throw new Exception("Payment record not found.");
            }

            $order_id = (int)$payment["order_id"];

            $stmt = $conn->prepare(
                "UPDATE payments
                 SET payment_status = ?
                 WHERE id = ?"
            );
            $stmt->bind_param("si", $status, $payment_id);
            $stmt->execute();
            $stmt->close();

            $order_status = ($status === "Approved")
                ? "Paid"
                : "Rejected";

            $stmt = $conn->prepare(
                "UPDATE orders
                 SET payment_status = ?
                 WHERE id = ?"
            );
            $stmt->bind_param("si", $order_status, $order_id);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $message = "Payment status updated successfully.";

        } catch (Throwable $e) {
            $conn->rollback();
            $message = "Update failed: " . $e->getMessage();
        }
    } else {
        $message = "Invalid payment information.";
    }
}

$result = $conn->query(
    "SELECT * FROM payments ORDER BY created_at DESC"
);

$payments = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $payments[] = $row;
    }
}

$count_pending = 0;
$count_approved = 0;
$count_rejected = 0;

foreach ($payments as $p) {
    if ($p["payment_status"] === "Pending") $count_pending++;
    if ($p["payment_status"] === "Approved") $count_approved++;
    if ($p["payment_status"] === "Rejected") $count_rejected++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CRAVE CORNER - Payments</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    padding: 25px;
    background: #f5f1eb;
    font-family: Arial, sans-serif;
}
.container {
    max-width: 1200px;
    margin: auto;
}
h2 { color: #633b20; }
.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(160px,1fr));
    gap: 15px;
    margin: 20px 0;
}
.stat, .table-box {
    background: white;
    padding: 18px;
    border-radius: 10px;
}
.stat h3 { margin: 0 0 8px; color: #777; }
.stat strong { font-size: 25px; color: #633b20; }
.table-box { overflow-x: auto; }
table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}
th, td {
    padding: 12px;
    border-bottom: 1px solid #eee;
    text-align: left;
}
th { background: #633b20; color: white; }
select, button {
    padding: 8px;
    border-radius: 5px;
}
button {
    background: #633b20;
    color: white;
    border: 0;
    cursor: pointer;
}
.message {
    padding: 12px;
    background: #eee3d5;
    border-radius: 6px;
    margin: 15px 0;
}
.status { font-weight: bold; }
</style>
</head>
<body>

<div class="container">

<h2>CRAVE CORNER - Customer Payments</h2>

<a href="dashboard.php">Back to Dashboard</a>

<?php if ($message): ?>
    <div class="message">
        <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<div class="stats">
    <div class="stat">
        <h3>Pending Payments</h3>
        <strong><?= $count_pending ?></strong>
    </div>

    <div class="stat">
        <h3>Approved Payments</h3>
        <strong><?= $count_approved ?></strong>
    </div>

    <div class="stat">
        <h3>Rejected Payments</h3>
        <strong><?= $count_rejected ?></strong>
    </div>

    <div class="stat">
        <h3>Total Payments</h3>
        <strong><?= count($payments) ?></strong>
    </div>
</div>

<div class="table-box">
<table>
<thead>
<tr>
    <th>ID</th>
    <th>Order ID</th>
    <th>Customer</th>
    <th>Method</th>
    <th>Reference</th>
    <th>Receipt</th>
    <th>Date</th>
    <th>Status</th>
    <th>Action</th>
</tr>
</thead>
<tbody>

<?php if (empty($payments)): ?>
<tr>
    <td colspan="9">No payment records found.</td>
</tr>
<?php else: ?>

<?php foreach ($payments as $p): ?>
<tr>
    <td><?= (int)$p["id"] ?></td>
    <td><?= (int)$p["order_id"] ?></td>
    <td><?= htmlspecialchars($p["customer_name"]) ?></td>
    <td><?= htmlspecialchars($p["payment_method"]) ?></td>
    <td><?= htmlspecialchars($p["reference_number"] ?? "-") ?></td>
    <td>
        <?php if (!empty($p["proof_image"])): ?>
            <a href="../uploads/payments/<?= rawurlencode(basename($p["proof_image"])) ?>"
               target="_blank" rel="noopener">View Receipt</a>
        <?php else: ?>
            No receipt
        <?php endif; ?>
    </td>
    <td><?= htmlspecialchars($p["created_at"]) ?></td>
    <td class="status">
        <?= htmlspecialchars($p["payment_status"]) ?>
    </td>
    <td>
        <?php if ($p["payment_status"] === "Pending"): ?>
        <form method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION["payment_admin_csrf"]) ?>">
            <input type="hidden" name="payment_id"
                   value="<?= (int)$p["id"] ?>">

            <select name="payment_status" required>
                <option value="">Choose</option>
                <option value="Approved">Approve</option>
                <option value="Rejected">Reject</option>
            </select>

            <button type="submit">Update</button>
        </form>
        <?php else: ?>
            Completed
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>

<?php endif; ?>

</tbody>
</table>
</div>

</div>
</body>
</html>
