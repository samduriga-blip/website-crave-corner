
<?php
require "config/database.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}

$name = trim($_POST['customer_name'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$address = trim($_POST['address'] ?? '');

if ($name === '' || $phone === '' || $address === '') {
    die("Please complete all customer information.");
}

$conn->begin_transaction();

try {
    $total = 0;
    $orderItems = [];

    foreach ($_SESSION['cart'] as $id => $qty) {
        $id = (int)$id;
        $qty = (int)$qty;

        if ($id <= 0 || $qty < 1) {
            throw new Exception("Invalid item quantity.");
        }

        $stmt = $conn->prepare(
            "SELECT id, name, price, stock
             FROM menu_items
             WHERE id = ?
             FOR UPDATE"
        );

        $stmt->bind_param("i", $id);
        $stmt->execute();

        $item = $stmt->get_result()->fetch_assoc();

        if (!$item || $item['stock'] < $qty) {
            throw new Exception(
                "Insufficient stock for " .
                ($item['name'] ?? 'one of your items')
            );
        }

        $total += $item['price'] * $qty;

        $orderItems[] = [
            'id' => $item['id'],
            'name' => $item['name'],
            'price' => $item['price'],
            'quantity' => $qty
        ];
    }

    $stmt = $conn->prepare(
        "INSERT INTO orders
        (customer_name, phone, address, total)
        VALUES (?, ?, ?, ?)"
    );

    $stmt->bind_param("sssd", $name, $phone, $address, $total);
    $stmt->execute();

    $orderId = $conn->insert_id;

    $insert = $conn->prepare(
        "INSERT INTO order_items
        (order_id, menu_id, item_name, quantity, price)
        VALUES (?, ?, ?, ?, ?)"
    );

    $update = $conn->prepare(
        "UPDATE menu_items
         SET stock = stock - ?,
             availability = CASE
                 WHEN stock - ? > 0 THEN 'Available'
                 ELSE 'Unavailable'
             END
         WHERE id = ? AND stock >= ?"
    );

    foreach ($orderItems as $item) {
        $itemId = (int)$item['id'];
        $quantity = (int)$item['quantity'];
        $itemName = $item['name'];
        $price = (float)$item['price'];

        $insert->bind_param(
            "iisid",
            $orderId,
            $itemId,
            $itemName,
            $quantity,
            $price
        );
        $insert->execute();

        $update->bind_param(
            "iiii",
            $quantity,
            $quantity,
            $itemId,
            $quantity
        );
        $update->execute();

        if ($update->affected_rows !== 1) {
            throw new Exception("Unable to update stock.");
        }
    }

    $conn->commit();
    unset($_SESSION['cart']);

    $success = true;

} catch (Throwable $e) {
    $conn->rollback();
    $success = false;
    $error = $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Order Confirmation | Crave Corner</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #fff8f0;
    color: #29231f;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 25px;
}

.container {
    width: 100%;
    max-width: 520px;
    background: white;
    border-radius: 20px;
    padding: 40px 35px;
    text-align: center;
    box-shadow: 0 10px 40px rgba(70, 40, 15, 0.10);
}

.logo {
    color: #d97706;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: 1px;
    margin-bottom: 30px;
}

.icon {
    width: 85px;
    height: 85px;
    border-radius: 50%;
    background: #dcfce7;
    color: #16a34a;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 45px;
    margin: 0 auto 22px;
}

.error-icon {
    background: #fee2e2;
    color: #dc2626;
}

h1 {
    font-size: 27px;
    margin-bottom: 12px;
    color: #29231f;
}

.description {
    color: #777;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 28px;
}

.order-box {
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 14px;
    padding: 20px;
    margin-bottom: 22px;
}

.order-label {
    color: #888;
    font-size: 12px;
    margin-bottom: 7px;
}

.order-number {
    color: #c45b12;
    font-size: 25px;
    font-weight: bold;
}

.customer {
    text-align: left;
    border-top: 1px solid #eee;
    padding-top: 18px;
    margin-bottom: 20px;
}

.customer p {
    font-size: 14px;
    color: #666;
    margin: 9px 0;
    overflow-wrap: anywhere;
}

.customer strong {
    color: #29231f;
}

.total-box {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #f9fafb;
    padding: 18px;
    border-radius: 12px;
    margin-bottom: 25px;
}

.total-box span {
    color: #666;
    font-size: 14px;
}

.total-box strong {
    font-size: 23px;
    color: #d97706;
}

.buttons {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.btn {
    display: block;
    width: 100%;
    padding: 15px;
    border-radius: 10px;
    text-decoration: none;
    font-size: 14px;
    font-weight: bold;
    transition: 0.3s;
}

.primary {
    background: #d97706;
    color: white;
}

.primary:hover {
    background: #b45309;
}

.secondary {
    border: 1px solid #ddd;
    color: #555;
}

.secondary:hover {
    background: #f5f5f5;
}

.footer {
    color: #aaa;
    font-size: 12px;
    margin-top: 28px;
}

@media (max-width: 480px) {
    .container {
        padding: 30px 22px;
    }

    h1 {
        font-size: 23px;
    }

    .order-number {
        font-size: 22px;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="logo">CRAVE CORNER</div>

    <?php if ($success): ?>

        <div class="icon">✓</div>

        <h1>Order Successfully Placed!</h1>

        <p class="description">
            Thank you for choosing Crave Corner!
            Your order has been received successfully.
        </p>

        <div class="order-box">
            <div class="order-label">YOUR ORDER NUMBER</div>
            <div class="order-number">
                #<?= (int)$orderId ?>
            </div>
        </div>

        <div class="customer">
            <p><strong>Customer:</strong>
                <?= htmlspecialchars($name) ?></p>

            <p><strong>Phone:</strong>
                <?= htmlspecialchars($phone) ?></p>

            <p><strong>Address:</strong>
                <?= htmlspecialchars($address) ?></p>
        </div>

        <div class="total-box">
            <span>Total Amount</span>
            <strong>₱<?= number_format($total, 2) ?></strong>
        </div>

        <div class="buttons">
            <a href="index.php" class="btn primary">
                Back to Home
            </a>

            <a href="menu.php" class="btn secondary">
                Order More Food
            </a>
        </div>

    <?php else: ?>

        <div class="icon error-icon">!</div>

        <h1>Order Unsuccessful</h1>

        <p class="description">
            Sorry! We couldn't process your order.
            Please check your cart and try again.
        </p>

        <div class="order-box">
            <p style="color:#dc2626;font-weight:bold;">
                <?= htmlspecialchars($error) ?>
            </p>
        </div>

        <div class="buttons">
            <a href="cart.php" class="btn primary">
                Return to Cart
            </a>

            <a href="index.php" class="btn secondary">
                Back to Home
            </a>
        </div>

    <?php endif; ?>

    <div class="footer">
        © <?= date('Y') ?> Crave Corner. All Rights Reserved.
    </div>

</div>

</body>
</html>
