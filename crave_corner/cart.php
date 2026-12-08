
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";

$conn->set_charset("utf8mb4");

// HELPER FUNCTION
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// SAVE PAYMENT METHOD
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["save_payment_method"])
) {
    $method = $_POST["payment_method"] ?? "";
    $allowed_methods = ["Cash", "Bank Transfer"];

    if (in_array($method, $allowed_methods, true)) {
        $_SESSION["payment_method"] = $method;
        $_SESSION["cart_message"] = "Payment method saved successfully.";
    } else {
        $_SESSION["cart_message"] = "Please select a valid payment method.";
    }

    header("Location: cart.php");
    exit;
}

// ADD TO CART
if (isset($_POST["add_to_cart"])) {
    $id = (int)($_POST["menu_id"] ?? 0);

    $stmt = $conn->prepare("
        SELECT stock
        FROM menu_items
        WHERE id = ?
        AND availability = 'Available'
    ");

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($item && (int)$item["stock"] > 0) {
        $currentQty = (int)($_SESSION["cart"][$id] ?? 0);

        if ($currentQty < (int)$item["stock"]) {
            $_SESSION["cart"][$id] = $currentQty + 1;
        } else {
            $_SESSION["cart_message"] = "Maximum available stock reached.";
        }
    } else {
        $_SESSION["cart_message"] = "This item is currently unavailable.";
    }

    header("Location: cart.php");
    exit;
}

// REMOVE ITEM
if (isset($_GET["remove"])) {
    $id = (int)$_GET["remove"];

    unset($_SESSION["cart"][$id]);

    header("Location: cart.php");
    exit;
}

// DISPLAY MESSAGE
$message = $_SESSION["cart_message"] ?? "";
unset($_SESSION["cart_message"]);

// GET CART ITEMS
$cart = $_SESSION["cart"] ?? [];

$items = [];
$total = 0;
$cartCount = 0;

foreach ($cart as $id => $qty) {
    $id = (int)$id;
    $qty = max(1, (int)$qty);

    $stmt = $conn->prepare("
        SELECT *
        FROM menu_items
        WHERE id = ?
        AND availability = 'Available'
    ");

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($item && (int)$item["stock"] >= $qty) {
        $item["quantity"] = $qty;
        $item["subtotal"] = (float)$item["price"] * $qty;

        $total += $item["subtotal"];
        $cartCount += $qty;

        $items[] = $item;
    } else {
        unset($_SESSION["cart"][$id]);
    }
}

$selectedPayment = $_SESSION["payment_method"] ?? "";
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Your Cart | CRAVE CORNER</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --primary: #e87925;
    --primary-dark: #c65c13;
    --primary-light: #fff0e2;

    --dark: #261b16;
    --dark-soft: #49362c;

    --background: #faf8f5;
    --white: #ffffff;

    --text: #342923;
    --muted: #8a817a;

    --border: #eee7e0;
    --green: #198754;
    --red: #dc3545;

    --shadow: 0 10px 35px rgba(45, 29, 19, .06);
    --radius: 18px;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    scroll-behavior: smooth;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--background);
    color: var(--text);
    min-height: 100vh;
}

a {
    text-decoration: none;
}

/* ==============================
   HEADER
============================== */

header {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: rgba(255,255,255,.96);
    backdrop-filter: blur(15px);
    border-bottom: 1px solid var(--border);
}

.nav-container {
    max-width: 1250px;
    margin: auto;
    min-height: 82px;
    padding: 14px 25px;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--dark);
}

.logo-icon {
    width: 47px;
    height: 47px;

    display: grid;
    place-items: center;

    background: var(--primary);
    color: white;

    border-radius: 15px;
    font-size: 23px;
    box-shadow: 0 5px 15px rgba(232,121,37,.25);
}

.logo h2 {
    font-family: 'Playfair Display', serif;
    font-size: 24px;
    letter-spacing: -.5px;
}

.logo h2 span {
    color: var(--primary);
}

nav {
    display: flex;
    align-items: center;
    gap: 30px;
}

nav a {
    color: var(--dark-soft);
    font-size: 13px;
    font-weight: 700;
    transition: .25s;
}

nav a:hover {
    color: var(--primary);
}

.cart-link {
    display: flex;
    align-items: center;
    gap: 8px;

    background: var(--dark);
    color: white !important;

    padding: 13px 20px;
    border-radius: 50px;

    transition: .25s;
}

.cart-link:hover {
    background: var(--primary);
    transform: translateY(-2px);
}

/* ==============================
   PAGE HERO
============================== */

.page-heading {
    position: relative;
    overflow: hidden;

    background:
        linear-gradient(
            110deg,
            rgba(32, 22, 17, .94),
            rgba(68, 40, 25, .80)
        ),
        url('https://images.unsplash.com/photo-1547592180-85f173990554?w=1600')
        center/cover;

    padding: 75px 20px;
    text-align: center;
    color: white;
}

.hero-content {
    position: relative;
    z-index: 1;
}

.page-heading small {
    display: inline-block;
    color: #ffbd78;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 4px;
    margin-bottom: 12px;
}

.page-heading h1 {
    font-family: 'Playfair Display', serif;
    font-size: clamp(36px, 5vw, 55px);
    margin-bottom: 13px;
}

.page-heading p {
    color: #eee2d8;
    font-size: 14px;
    line-height: 1.8;
}

/* ==============================
   MAIN CONTAINER
============================== */

.cart-section {
    max-width: 1250px;
    margin: auto;
    padding: 65px 25px 90px;
}

.cart-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 30px;
}

.cart-title h2 {
    font-family: 'Playfair Display', serif;
    font-size: 31px;
    color: var(--dark);
}

.cart-title p {
    color: var(--muted);
    font-size: 13px;
    margin-top: 7px;
}

.cart-status {
    display: flex;
    align-items: center;
    gap: 8px;

    background: #edf8f0;
    color: var(--green);

    padding: 10px 15px;
    border-radius: 30px;

    font-size: 12px;
    font-weight: 800;
}

/* ==============================
   NOTIFICATION
============================== */

.message {
    display: flex;
    align-items: center;
    gap: 10px;

    background: #fff2df;
    color: #93531c;

    border: 1px solid #f6dfc3;
    border-radius: 12px;

    padding: 15px 18px;
    margin-bottom: 25px;

    font-size: 13px;
    font-weight: 600;
}

/* ==============================
   CART LAYOUT
============================== */

.cart-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 365px;
    gap: 28px;
    align-items: start;
}

.cart-items {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

/* ==============================
   PRODUCT CARD
============================== */

.cart-card {
    display: grid;
    grid-template-columns: 145px minmax(0, 1fr) auto;
    align-items: center;
    gap: 22px;

    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius);

    padding: 18px;

    box-shadow: var(--shadow);
    transition: .25s;
}

.cart-card:hover {
    border-color: #f2c49e;
    transform: translateY(-3px);
    box-shadow: 0 15px 35px rgba(45,29,19,.09);
}

.cart-image {
    width: 145px;
    height: 135px;

    border-radius: 14px;
    object-fit: cover;

    background: var(--primary-light);
}

.cart-details {
    min-width: 0;
}

.cart-details h3 {
    color: var(--dark);
    font-size: 17px;
    font-weight: 800;
    margin-bottom: 8px;
}

.cart-details p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
    margin-bottom: 12px;

    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.cart-price {
    color: var(--primary-dark);
    font-size: 17px;
    font-weight: 800;
}

.quantity {
    display: inline-flex;
    align-items: center;
    gap: 6px;

    background: var(--primary-light);
    color: var(--primary-dark);

    padding: 8px 13px;
    border-radius: 30px;

    font-size: 11px;
    font-weight: 800;

    margin-top: 12px;
}

.cart-action {
    text-align: right;
    min-width: 105px;
}

.subtotal-label {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-bottom: 5px;
}

.subtotal {
    color: var(--dark);
    font-size: 17px;
    font-weight: 800;
    margin-bottom: 18px;
}

.remove-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;

    background: #fff0ef;
    color: var(--red);

    padding: 10px 13px;
    border-radius: 9px;

    font-size: 11px;
    font-weight: 800;

    transition: .25s;
}

.remove-btn:hover {
    background: var(--red);
    color: white;
}

/* ==============================
   CONTINUE SHOPPING
============================== */

.continue-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    width: fit-content;

    color: var(--muted);
    font-size: 12px;
    font-weight: 800;

    margin-top: 12px;
    transition: .25s;
}

.continue-link:hover {
    color: var(--primary);
}

/* ==============================
   ORDER SUMMARY
============================== */

.summary {
    position: sticky;
    top: 105px;

    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius);

    padding: 27px;

    box-shadow: var(--shadow);
}

.summary-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 25px;
}

.summary-heading h3 {
    font-family: 'Playfair Display', serif;
    font-size: 24px;
    color: var(--dark);
}

.summary-icon {
    width: 42px;
    height: 42px;

    display: grid;
    place-items: center;

    background: var(--primary-light);
    color: var(--primary);

    border-radius: 12px;
    font-size: 19px;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;

    margin-bottom: 17px;

    color: var(--muted);
    font-size: 13px;
}

.summary-row strong {
    color: var(--dark);
    font-weight: 800;
}

.summary-divider {
    border: none;
    border-top: 1px dashed #e7ded6;
    margin: 22px 0;
}

.total-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 25px;
}

.total-row span {
    font-size: 14px;
    font-weight: 800;
}

.total-row strong {
    color: var(--primary-dark);
    font-size: 25px;
    font-weight: 800;
}

/* ==============================
   PAYMENT OPTIONS
============================== */

.payment-title {
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 13px;
    color: var(--dark);
}

.payment-subtitle {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.6;
    margin-bottom: 15px;
}

.payment-option {
    display: flex;
    align-items: center;
    gap: 12px;

    border: 1.5px solid var(--border);
    border-radius: 12px;

    padding: 14px;
    margin-bottom: 11px;

    cursor: pointer;
    transition: .25s;
}

.payment-option:hover {
    border-color: var(--primary);
    background: #fffaf5;
}

.payment-option:has(input:checked) {
    border-color: var(--primary);
    background: #fff7ee;
    box-shadow: 0 0 0 2px rgba(232,121,37,.08);
}

.payment-option input {
    width: 17px;
    height: 17px;
    accent-color: var(--primary);
    flex-shrink: 0;
    cursor: pointer;
}

.payment-option-content {
    display: flex;
    align-items: center;
    gap: 10px;
}

.payment-option-icon {
    width: 38px;
    height: 38px;

    display: grid;
    place-items: center;

    background: var(--primary-light);
    border-radius: 10px;
    font-size: 18px;
    flex-shrink: 0;
}

.payment-option span {
    display: block;
    color: var(--dark);
    font-size: 12px;
    font-weight: 800;
}

.payment-option small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    font-weight: 500;
    line-height: 1.6;
    margin-top: 4px;
}

.save-payment-btn {
    width: 100%;
    border: none;

    background: var(--dark);
    color: white;

    padding: 14px;
    border-radius: 10px;

    font-family: inherit;
    font-size: 12px;
    font-weight: 800;

    cursor: pointer;
    transition: .25s;
}

.save-payment-btn:hover {
    background: var(--primary);
}

/* ==============================
   CHECKOUT BUTTON
============================== */

.checkout-btn {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 10px;

    width: 100%;

    background: var(--primary);
    color: white;

    padding: 17px;
    border-radius: 11px;

    font-size: 13px;
    font-weight: 800;

    margin-top: 15px;
    transition: .25s;
    box-shadow: 0 7px 18px rgba(232,121,37,.22);
}

.checkout-btn:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
    box-shadow: 0 10px 23px rgba(232,121,37,.28);
}

.checkout-disabled {
    width: 100%;
    text-align: center;

    background: #eeeae6;
    color: #898078;

    padding: 16px;
    border-radius: 10px;

    font-size: 11px;
    font-weight: 800;

    margin-top: 15px;
}

.summary-note {
    display: flex;
    align-items: flex-start;
    gap: 9px;

    background: #fff8ef;
    border: 1px solid #f6e5d1;
    border-radius: 11px;

    padding: 13px;
    margin-top: 20px;

    color: #95602e;
    font-size: 10px;
    line-height: 1.7;
}

/* ==============================
   EMPTY CART
============================== */

.empty-cart {
    background: white;
    border: 1px solid var(--border);
    border-radius: 22px;

    padding: 75px 20px;
    text-align: center;

    box-shadow: var(--shadow);
}

.empty-icon {
    width: 100px;
    height: 100px;

    display: grid;
    place-items: center;

    margin: 0 auto 25px;

    background: var(--primary-light);
    border-radius: 50%;

    font-size: 45px;
}

.empty-cart h2 {
    font-family: 'Playfair Display', serif;
    font-size: 30px;
    color: var(--dark);
    margin-bottom: 12px;
}

.empty-cart p {
    max-width: 420px;
    margin: 0 auto 25px;

    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
}

.browse-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;

    background: var(--primary);
    color: white;

    padding: 15px 25px;
    border-radius: 10px;

    font-size: 12px;
    font-weight: 800;

    transition: .25s;
}

.browse-btn:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
}

/* ==============================
   FOOTER
============================== */

footer {
    background: var(--dark);
    color: white;
    padding: 45px 20px 25px;
    text-align: center;
}

footer h3 {
    font-family: 'Playfair Display', serif;
    font-size: 28px;
    margin-bottom: 10px;
}

footer h3 span {
    color: #ffb45c;
}

.footer-tagline {
    color: #e4d5ca;
    font-size: 12px;
    margin-bottom: 25px;
}

.footer-divider {
    max-width: 600px;
    margin: 0 auto 20px;
    border: none;
    border-top: 1px solid rgba(255,255,255,.12);
}

footer p:last-child {
    color: #a99b91;
    font-size: 11px;
}

/* ==============================
   RESPONSIVE DESIGN
============================== */

@media (max-width: 950px) {
    .cart-layout {
        grid-template-columns: 1fr;
    }

    .summary {
        position: static;
    }
}

@media (max-width: 700px) {
    .nav-container {
        flex-direction: column;
        gap: 15px;
        padding: 15px;
    }

    nav {
        width: 100%;
        justify-content: center;
        gap: 17px;
        flex-wrap: wrap;
    }

    nav a {
        font-size: 12px;
    }

    .page-heading {
        padding: 60px 15px;
    }

    .cart-section {
        padding: 45px 15px 65px;
    }

    .cart-title {
        align-items: flex-start;
        flex-direction: column;
        gap: 12px;
    }

    .cart-title h2 {
        font-size: 27px;
    }

    .cart-card {
        grid-template-columns: 100px minmax(0, 1fr);
        gap: 14px;
        padding: 13px;
    }

    .cart-image {
        width: 100px;
        height: 105px;
    }

    .cart-details h3 {
        font-size: 14px;
    }

    .cart-details p {
        font-size: 11px;
    }

    .cart-price {
        font-size: 15px;
    }

    .quantity {
        font-size: 10px;
        padding: 7px 10px;
    }

    .cart-action {
        grid-column: 1 / -1;

        display: flex;
        align-items: center;
        justify-content: space-between;

        text-align: left;

        border-top: 1px solid var(--border);
        padding-top: 12px;
    }

    .subtotal {
        margin: 0;
        font-size: 15px;
    }

    .subtotal-label {
        margin: 0 0 3px;
    }

    .summary {
        padding: 21px;
    }
}

@media (max-width: 380px) {
    .logo h2 {
        font-size: 21px;
    }

    nav {
        gap: 12px;
    }

    nav a {
        font-size: 11px;
    }

    .cart-image {
        width: 85px;
        height: 95px;
    }

    .cart-card {
        grid-template-columns: 85px minmax(0, 1fr);
    }

    .page-heading h1 {
        font-size: 34px;
    }
}
</style>

</head>

<body>

<!-- HEADER -->
<header>
    <div class="nav-container">

        <a href="index.php" class="logo">
            <div class="logo-icon">🍴</div>

            <h2>CRAVE <span>CORNER</span></h2>
        </a>

        <nav>
            <a href="index.php">Home</a>
            <a href="index.php#menu">Our Menu</a>
            <a href="index.php#location">Location</a>

            <a href="cart.php" class="cart-link">
                🛒 My Cart (<?= $cartCount ?>)
            </a>
        </nav>

    </div>
</header>

<!-- PAGE BANNER -->
<section class="page-heading">

    <div class="hero-content">

        <small>YOUR FOOD JOURNEY</small>

        <h1>Your Shopping Cart</h1>

        <p>
            Your favorite cravings are just one step away.
            Review your order and get ready to enjoy!
        </p>

    </div>

</section>

<!-- MAIN CART CONTENT -->
<main class="cart-section">

    <div class="cart-title">

        <div>
            <h2>Shopping Cart</h2>

            <p>
                Review your selected items before checkout.
            </p>
        </div>

        <?php if ($items): ?>
            <div class="cart-status">
                <span>●</span>
                <?= $cartCount ?> item(s) in your cart
            </div>
        <?php endif; ?>

    </div>

    <!-- NOTIFICATION -->
    <?php if ($message): ?>
        <div class="message">
            <span>ℹ️</span>
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if (!$items): ?>

        <!-- EMPTY CART -->
        <div class="empty-cart">

            <div class="empty-icon">🛒</div>

            <h2>Your Cart is Empty</h2>

            <p>
                You haven't added any delicious items yet.
                Explore our menu and discover something
                you'll love!
            </p>

            <a href="index.php#menu" class="browse-btn">
                Explore Our Menu <span>→</span>
            </a>

        </div>

    <?php else: ?>

        <div class="cart-layout">

            <!-- LEFT: CART ITEMS -->
            <div class="cart-items">

                <?php foreach ($items as $item): ?>

                    <?php
                    $image = !empty($item["image"])
                        ? $item["image"]
                        : "https://placehold.co/400x300?text=Crave+Corner";
                    ?>

                    <article class="cart-card">

                        <img
                            src="<?= e($image) ?>"
                            alt="<?= e($item["name"]) ?>"
                            class="cart-image"
                            onerror="this.onerror=null;this.src='https://placehold.co/400x300?text=Crave+Corner';"
                        >

                        <div class="cart-details">

                            <h3><?= e($item["name"]) ?></h3>

                            <p>
                                <?= e($item["description"]) ?>
                            </p>

                            <div class="cart-price">
                                ₱<?= number_format((float)$item["price"], 2) ?>
                            </div>

                            <span class="quantity">
                                Quantity: <?= (int)$item["quantity"] ?>
                            </span>

                        </div>

                        <div class="cart-action">

                            <div>
                                <span class="subtotal-label">
                                    Subtotal
                                </span>

                                <div class="subtotal">
                                    ₱<?= number_format((float)$item["subtotal"], 2) ?>
                                </div>
                            </div>

                            <a
                                href="cart.php?remove=<?= (int)$item["id"] ?>"
                                class="remove-btn"
                                onclick="return confirm('Are you sure you want to remove this item?');"
                            >
                                ✕ Remove
                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

                <a href="index.php#menu" class="continue-link">
                    ← Continue Shopping
                </a>

            </div>

            <!-- RIGHT: ORDER SUMMARY -->
            <aside class="summary">

                <div class="summary-heading">

                    <h3>Order Summary</h3>

                    <div class="summary-icon">🧾</div>

                </div>

                <div class="summary-row">
                    <span>Total Items</span>
                    <strong><?= $cartCount ?></strong>
                </div>

                <div class="summary-row">
                    <span>Subtotal</span>

                    <strong>
                        ₱<?= number_format($total, 2) ?>
                    </strong>
                </div>

                <hr class="summary-divider">

                <div class="total-row">

                    <span>Total Amount</span>

                    <strong>
                        ₱<?= number_format($total, 2) ?>
                    </strong>

                </div>

                <!-- PAYMENT METHOD -->
                <div class="payment-title">
                    Choose Payment Method
                </div>

                <p class="payment-subtitle">
                    Select how you would like to pay for your order.
                </p>

                <form method="POST" action="cart.php">

                    <label class="payment-option">

                        <input
                            type="radio"
                            name="payment_method"
                            value="Cash"
                            <?= $selectedPayment === "Cash" ? "checked" : "" ?>
                            required
                        >

                        <div class="payment-option-content">

                            <div class="payment-option-icon">
                                💵
                            </div>

                            <div>
                                <span>Cash Payment</span>

                                <small>
                                    Pay with cash when your order
                                    is delivered or collected.
                                </small>
                            </div>

                        </div>

                    </label>

                    <label class="payment-option">

                        <input
                            type="radio"
                            name="payment_method"
                            value="Bank Transfer"
                            <?= $selectedPayment === "Bank Transfer" ? "checked" : "" ?>
                            required
                        >

                        <div class="payment-option-content">

                            <div class="payment-option-icon">
                                🏦
                            </div>

                            <div>
                                <span>Bank Transfer</span>

                                <small>
                                    Pay through a bank transfer and
                                    provide your reference or receipt
                                    at checkout.
                                </small>
                            </div>

                        </div>

                    </label>

                    <button
                        type="submit"
                        name="save_payment_method"
                        class="save-payment-btn"
                    >
                        Save Payment Method
                    </button>

                </form>

                <!-- CHECKOUT -->
                <?php if (in_array($selectedPayment, ["Cash", "Bank Transfer"], true)): ?>

                    <a href="checkout.php" class="checkout-btn">
                        Proceed to Checkout <span>→</span>
                    </a>

                <?php else: ?>

                    <div class="checkout-disabled">
                        Select a Payment Method First
                    </div>

                <?php endif; ?>

                <a href="index.php#menu" class="continue-link">
                    ← Continue Shopping
                </a>

                <div class="summary-note">
                    <span>💛</span>

                    <span>
                        Thank you for choosing CRAVE CORNER!
                        We appreciate your order and look forward
                        to serving you.
                    </span>
                </div>

            </aside>

        </div>

    <?php endif; ?>

</main>

<!-- FOOTER -->
<footer>

    <h3>CRAVE <span>CORNER</span></h3>

    <p class="footer-tagline">
        Good Food. Great Cravings.
    </p>

    <hr class="footer-divider">

    <p>
        &copy; <?= date("Y") ?> CRAVE CORNER.
        All rights reserved.
    </p>

</footer>

</body>
</html>
