<?php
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

/* =====================================
   HELPER FUNCTIONS
===================================== */

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function money($value) {
    return '₱' . number_format((float)$value, 2);
}

/* =====================================
   ORDER SETTINGS
===================================== */

$statuses = [
    'Pending',
    'Preparing',
    'Completed',
    'Cancelled'
];

$paymentStatuses = [
    'Pending Verification',
    'Paid',
    'Rejected',
    'Unpaid'
];

$filter = $_GET['status'] ?? 'Active';

if (!in_array($filter, array_merge(['Active'], $statuses), true)) {
    $filter = 'Active';
}

/* =====================================
   CSRF TOKEN
===================================== */

if (empty($_SESSION['orders_csrf'])) {
    $_SESSION['orders_csrf'] = bin2hex(random_bytes(32));
}

/* =====================================
   UPDATE ORDER
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['orders_csrf'], $token)) {
        http_response_code(403);
        die("Invalid request. Please refresh the page.");
    }

    $id = (int)($_POST['id'] ?? 0);

    if ($id > 0 && isset($_POST['update_order_status'])) {

        $newStatus = $_POST['status'] ?? '';

        if (in_array($newStatus, $statuses, true)) {

            if ($newStatus === 'Completed') {

                $stmt = $conn->prepare("
                    UPDATE orders
                    SET status = 'Completed',
                        payment_status = 'Paid'
                    WHERE id = ?
                ");

            } else {

                $stmt = $conn->prepare("
                    UPDATE orders
                    SET status = ?
                    WHERE id = ?
                ");
            }

            if ($stmt) {

                if ($newStatus === 'Completed') {
                    $stmt->bind_param("i", $id);
                } else {
                    $stmt->bind_param("si", $newStatus, $id);
                }

                $stmt->execute();
                $stmt->close();
            }
        }
    }

    /* MANUAL PAYMENT VERIFICATION */

    if ($id > 0 && isset($_POST['update_payment_status'])) {

        $paymentStatus = $_POST['payment_status'] ?? '';

        if (in_array($paymentStatus, $paymentStatuses, true)) {

            $stmt = $conn->prepare("
                UPDATE orders
                SET payment_status = ?
                WHERE id = ?
            ");

            if ($stmt) {
                $stmt->bind_param("si", $paymentStatus, $id);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    header("Location: orders.php?status=" . urlencode($filter));
    exit;
}

/* =====================================
   GET ORDER COUNTS
===================================== */

$counts = [
    'Pending' => 0,
    'Preparing' => 0,
    'Completed' => 0,
    'Cancelled' => 0
];

$result = $conn->query("
    SELECT status, COUNT(*) AS total
    FROM orders
    GROUP BY status
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if (isset($counts[$row['status']])) {
            $counts[$row['status']] = (int)$row['total'];
        }
    }
}

$totalOrders = array_sum($counts);
$activeOrders = $totalOrders - $counts['Cancelled'];

/* =====================================
   PAYMENT COUNTS
===================================== */

$paymentCounts = [
    'Pending Verification' => 0,
    'Paid' => 0,
    'Rejected' => 0,
    'Unpaid' => 0
];

$result = $conn->query("
    SELECT payment_status, COUNT(*) AS total
    FROM orders
    GROUP BY payment_status
");

if ($result) {
    while ($row = $result->fetch_assoc()) {

        $status = $row['payment_status'] ?? 'Unpaid';

        if (isset($paymentCounts[$status])) {
            $paymentCounts[$status] = (int)$row['total'];
        }
    }
}

/* =====================================
   GET ORDERS
===================================== */

if ($filter === 'Active') {

    $stmt = $conn->prepare("
        SELECT *
        FROM orders
        WHERE status != 'Cancelled'
        ORDER BY
            FIELD(status, 'Pending', 'Preparing', 'Completed'),
            created_at DESC
    ");

    $stmt->execute();
    $orders = $stmt->get_result();

} else {

    $stmt = $conn->prepare("
        SELECT *
        FROM orders
        WHERE status = ?
        ORDER BY created_at DESC
    ");

    $stmt->bind_param("s", $filter);
    $stmt->execute();
    $orders = $stmt->get_result();
}

if (!$orders) {
    die("Unable to retrieve orders.");
}

$adminName = $_SESSION['admin']['name']
    ?? $_SESSION['admin']['username']
    ?? 'Administrator';

$adminInitial = strtoupper(substr($adminName, 0, 1));

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Order Management | CRAVE CORNER</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800;900&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>

/* =====================================
   GLOBAL DESIGN
===================================== */

:root {
    --orange: #D97932;
    --orange-dark: #B85F22;
    --orange-light: #FFF0E3;

    --dark: #211C19;
    --dark-soft: #302923;

    --background: #F7F6F3;
    --white: #FFFFFF;

    --text: #302820;
    --muted: #898078;

    --border: #ECE7E0;

    --green: #27835B;
    --blue: #3973B9;
    --yellow: #A97924;
    --red: #C45C55;

    --shadow: 0 8px 30px rgba(45, 34, 25, .045);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: var(--background);
    color: var(--text);
    font-family: 'DM Sans', sans-serif;
    font-size: 13px;
    overflow-x: hidden;
}

button,
input,
select {
    font-family: inherit;
}

a {
    color: inherit;
    text-decoration: none;
}

button {
    cursor: pointer;
}

/* =====================================
   SIDEBAR
===================================== */

.sidebar {
    width: 265px;
    height: 100vh;
    position: fixed;
    left: 0;
    top: 0;

    background:
        radial-gradient(circle at top left, #493326 0%, transparent 35%),
        linear-gradient(160deg, #28211C, #1D1916);

    padding: 25px 19px;

    display: flex;
    flex-direction: column;

    z-index: 1000;

    transition: .35s ease;

    box-shadow: 8px 0 30px rgba(0,0,0,.06);
}

/* =====================================
   ANIMATED BRAND LOGO
===================================== */

.brand {
    display: flex;
    align-items: center;
    gap: 13px;

    padding: 10px 5px 27px;

    border-bottom: 1px solid rgba(255,255,255,.09);

    overflow: hidden;
}

.logo-animation {
    width: 53px;
    height: 53px;
    min-width: 53px;

    position: relative;

    display: grid;
    place-items: center;
}

.logo-ring {
    position: absolute;
    inset: 1px;

    border: 2px solid transparent;
    border-top-color: #F5A76F;
    border-right-color: #D97932;

    border-radius: 50%;

    animation: logoSpin 5s linear infinite;
}

.logo-ring.ring-two {
    inset: 7px;

    border-top-color: #FFE0C3;
    border-right-color: transparent;
    border-bottom-color: #D97932;

    animation: logoSpinReverse 4s linear infinite;
}

.logo-core {
    width: 34px;
    height: 34px;

    display: grid;
    place-items: center;

    border-radius: 11px;

    background: linear-gradient(145deg, #F5A76F, #B85F22);

    color: white;

    font-family: 'Playfair Display', serif;
    font-size: 19px;
    font-weight: 800;

    box-shadow: 0 0 18px rgba(217,121,50,.4);

    animation: logoPulse 2.5s ease-in-out infinite;
}

@keyframes logoSpin {
    to {
        transform: rotate(360deg);
    }
}

@keyframes logoSpinReverse {
    to {
        transform: rotate(-360deg);
    }
}

@keyframes logoPulse {
    0%, 100% {
        transform: scale(1);
        box-shadow: 0 0 12px rgba(217,121,50,.3);
    }

    50% {
        transform: scale(1.08);
        box-shadow: 0 0 24px rgba(217,121,50,.65);
    }
}

.brand-text h2 {
    color: white;
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    letter-spacing: .5px;
    line-height: 1.2;
}

.brand-text h2 span {
    color: #F3A46C;
}

.brand-text p {
    color: #A99B90;
    font-size: 8px;
    letter-spacing: 2px;
    font-weight: 800;
    margin-top: 6px;
}

/* =====================================
   NAVIGATION
===================================== */

.nav-title {
    color: #8E8075;
    font-size: 9px;
    font-weight: 900;
    letter-spacing: 1.8px;

    margin: 29px 11px 13px;
}

.sidebar nav {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar nav a {
    display: flex;
    align-items: center;
    gap: 13px;

    color: #C9BFB6;

    padding: 13px 14px;

    border-radius: 10px;

    font-size: 12px;
    font-weight: 700;

    transition: .25s ease;

    position: relative;
}

.sidebar nav a i {
    width: 19px;
    text-align: center;
    font-size: 15px;
}

.sidebar nav a:hover {
    background: rgba(255,255,255,.07);
    color: white;
    transform: translateX(3px);
}

.sidebar nav a.active {
    background: linear-gradient(110deg, #D97932, #B85F22);
    color: white;

    box-shadow: 0 5px 17px rgba(217,121,50,.2);
}

.sidebar nav a.active i {
    color: white;
}

.sidebar-footer {
    margin-top: auto;
}

.sidebar-status {
    padding: 14px;

    border-radius: 11px;

    background: rgba(255,255,255,.055);

    border: 1px solid rgba(255,255,255,.07);

    margin-bottom: 15px;
}

.status-indicator {
    display: flex;
    align-items: center;
    gap: 9px;

    color: #D8CEC5;
    font-size: 10px;
    font-weight: 700;
}

.status-dot {
    width: 8px;
    height: 8px;

    border-radius: 50%;

    background: #51C58A;

    box-shadow: 0 0 10px #51C58A;

    animation: statusPulse 2s infinite;
}

@keyframes statusPulse {
    50% {
        opacity: .45;
        transform: scale(.8);
    }
}

.sidebar-status p {
    color: #8F8176;
    font-size: 9px;
    margin-top: 7px;
}

.logout {
    display: flex;
    align-items: center;
    gap: 12px;

    padding: 13px 14px;

    color: #E49A8F;
    font-weight: 800;
    font-size: 12px;

    border-radius: 9px;

    transition: .2s;
}

.logout:hover {
    background: rgba(196,92,85,.13);
    color: #FFB5AA;
}

/* =====================================
   MAIN CONTENT
===================================== */

.main {
    margin-left: 265px;
    min-height: 100vh;
}

.topbar {
    height: 76px;

    background: rgba(255,255,255,.94);
    backdrop-filter: blur(15px);

    border-bottom: 1px solid var(--border);

    padding: 0 35px;

    display: flex;
    justify-content: space-between;
    align-items: center;

    position: sticky;
    top: 0;

    z-index: 100;

    box-shadow: 0 3px 15px rgba(0,0,0,.018);
}

.topbar-title strong {
    font-size: 13px;
    font-weight: 900;
}

.topbar-title small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 4px;
}

.admin {
    display: flex;
    align-items: center;
    gap: 12px;
}

.avatar {
    width: 42px;
    height: 42px;

    border-radius: 13px;

    display: grid;
    place-items: center;

    background: linear-gradient(145deg, #FFE4CD, #F7C49D);

    color: var(--orange-dark);

    font-size: 16px;
    font-weight: 900;

    border: 2px solid white;

    box-shadow: 0 3px 12px rgba(217,121,50,.13);
}

.admin-name {
    font-size: 12px;
    font-weight: 900;
}

.admin-role {
    color: var(--muted);
    font-size: 10px;
    margin-top: 3px;
}

.mobile-menu {
    display: none;

    background: var(--dark);
    color: white;

    border: none;
    border-radius: 9px;

    padding: 10px 12px;

    font-size: 15px;
}

.content {
    max-width: 1600px;
    padding: 33px 35px;
    margin: auto;
}

/* =====================================
   PAGE HEADER
===================================== */

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;

    flex-wrap: wrap;
    gap: 18px;

    margin-bottom: 27px;
}

.breadcrumb {
    color: var(--orange-dark);
    font-size: 9px;
    font-weight: 900;
    letter-spacing: 2px;
}

.page-header h1 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    margin-top: 8px;
    letter-spacing: -.5px;
}

.page-header p {
    color: var(--muted);
    margin-top: 7px;
    font-size: 12px;
}

.date {
    display: flex;
    align-items: center;
    gap: 10px;

    background: white;

    border: 1px solid var(--border);
    border-radius: 11px;

    padding: 13px 17px;

    color: var(--text);
    font-size: 11px;
    font-weight: 800;

    box-shadow: var(--shadow);
}

.date i {
    color: var(--orange);
    font-size: 15px;
}

/* =====================================
   STATISTICS
===================================== */

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 18px;
}

.stat {
    background: white;

    border: 1px solid var(--border);
    border-radius: 14px;

    padding: 20px;

    position: relative;
    overflow: hidden;

    box-shadow: var(--shadow);

    transition: .3s ease;
}

.stat:hover {
    transform: translateY(-4px);
    box-shadow: 0 13px 30px rgba(45,34,25,.08);
    border-color: #E6C7AD;
}

.stat::after {
    content: "";

    position: absolute;

    width: 85px;
    height: 85px;

    right: -28px;
    top: -30px;

    border-radius: 50%;

    background: rgba(217,121,50,.055);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat p {
    color: var(--muted);

    font-size: 9px;
    font-weight: 900;
    letter-spacing: 1.1px;
}

.stat-icon {
    width: 37px;
    height: 37px;

    display: grid;
    place-items: center;

    border-radius: 11px;

    background: var(--orange-light);
    color: var(--orange-dark);

    font-size: 15px;
}

.stat h2 {
    font-size: 29px;
    font-weight: 900;
    margin-top: 14px;
    letter-spacing: -1px;
}

.stat small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

/* STAT COLORS */

.stat.pending .stat-icon {
    background: #FFF4DE;
    color: #B37A21;
}

.stat.preparing .stat-icon {
    background: #EAF2FF;
    color: #3973B9;
}

.stat.completed .stat-icon {
    background: #E8F6ED;
    color: #27835B;
}

.stat.cancelled .stat-icon {
    background: #FCECEC;
    color: #C45C55;
}

/* =====================================
   PANELS
===================================== */

.panel {
    background: white;

    border: 1px solid var(--border);
    border-radius: 14px;

    padding: 21px;

    margin-bottom: 18px;

    box-shadow: var(--shadow);
}

.panel-heading {
    display: flex;
    align-items: center;
    gap: 11px;
}

.panel-heading i {
    width: 36px;
    height: 36px;

    display: grid;
    place-items: center;

    border-radius: 10px;

    background: var(--orange-light);
    color: var(--orange-dark);

    font-size: 14px;
}

.panel h3 {
    font-size: 13px;
    font-weight: 900;
}

.panel p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

/* =====================================
   FILTERS
===================================== */

.filters {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
    margin-top: 19px;
}

.filter {
    display: inline-flex;
    align-items: center;
    gap: 7px;

    padding: 10px 15px;

    border: 1px solid var(--border);
    border-radius: 9px;

    background: #FFFEFC;

    color: #766C63;

    font-weight: 800;
    font-size: 10px;

    transition: .25s;
}

.filter:hover {
    border-color: var(--orange);
    color: var(--orange-dark);
    background: #FFF8F1;
}

.filter.active {
    background: linear-gradient(110deg, #D97932, #B85F22);
    border-color: transparent;
    color: white;

    box-shadow: 0 4px 12px rgba(217,121,50,.18);
}

/* =====================================
   SEARCH
===================================== */

.search-area {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 17px;
}

.search-box {
    position: relative;
    flex: 1;
    min-width: 230px;
}

.search-box i {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #A69B91;
    font-size: 13px;
}

.search-area input {
    width: 100%;
    height: 45px;

    border: 1px solid var(--border);
    border-radius: 9px;

    padding: 0 15px 0 42px;

    font-size: 11px;
    outline: none;

    background: #FFFEFC;

    transition: .2s;
}

.search-area input:focus {
    border-color: var(--orange);
    box-shadow: 0 0 0 3px rgba(217,121,50,.09);
}

.print-btn {
    display: flex;
    align-items: center;
    gap: 9px;

    background: var(--dark);
    color: white;

    border: none;
    border-radius: 9px;

    padding: 0 18px;

    font-weight: 800;
    font-size: 10px;

    transition: .2s;
}

.print-btn:hover {
    background: var(--orange-dark);
    transform: translateY(-2px);
}

/* =====================================
   ORDER CARD
===================================== */

.order-card {
    background: white;

    border: 1px solid var(--border);
    border-radius: 15px;

    padding: 23px;

    margin-bottom: 17px;

    box-shadow: var(--shadow);

    transition: .25s;
    animation: cardAppear .4s ease both;
}

@keyframes cardAppear {
    from {
        opacity: 0;
        transform: translateY(10px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.order-card:hover {
    border-color: #E5C8B0;
    box-shadow: 0 12px 30px rgba(45,34,25,.07);
}

.order-top {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 12px;
    flex-wrap: wrap;

    padding-bottom: 17px;
    border-bottom: 1px solid var(--border);

    margin-bottom: 18px;
}

.order-number {
    display: flex;
    align-items: center;
    gap: 12px;
}

.order-icon {
    width: 42px;
    height: 42px;

    display: grid;
    place-items: center;

    background: var(--orange-light);
    color: var(--orange-dark);

    border-radius: 12px;

    font-size: 16px;
}

.order-top h2 {
    font-size: 17px;
    font-weight: 900;
}

.order-top small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

/* =====================================
   BADGES
===================================== */

.badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;

    padding: 7px 11px;

    border-radius: 7px;

    font-size: 9px;
    font-weight: 900;
    white-space: nowrap;
}

.badge i {
    font-size: 8px;
}

.badge.Pending {
    background: #FFF4DE;
    color: #A97924;
}

.badge.Preparing {
    background: #EAF2FF;
    color: #3973B9;
}

.badge.Completed,
.badge.Paid {
    background: #E8F6ED;
    color: #27835B;
}

.badge.Cancelled,
.badge.Rejected {
    background: #FCECEC;
    color: #C45C55;
}

.badge.Unpaid {
    background: #FFF4DE;
    color: #A97924;
}

.badge.pending-verification {
    background: #EAF2FF;
    color: #3973B9;
}

/* =====================================
   ORDER DETAILS
===================================== */

.section-label {
    color: #A3988E;
    font-size: 9px;
    font-weight: 900;
    letter-spacing: 1.2px;
    margin-bottom: 10px;
}

.details {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 11px;
    margin-bottom: 17px;
}

.detail {
    background: #FBFAF8;

    border: 1px solid #F0ECE6;
    border-radius: 10px;

    padding: 13px;

    overflow-wrap: anywhere;

    transition: .2s;
}

.detail:hover {
    background: #FFF9F3;
    border-color: #F0D6C0;
}

.detail label {
    display: block;

    color: #9B9188;

    font-size: 8px;
    font-weight: 900;
    letter-spacing: .8px;

    margin-bottom: 8px;
}

.detail strong {
    font-size: 11px;
    line-height: 1.6;
    font-weight: 800;
}

/* =====================================
   ORDER ITEMS
===================================== */

.items {
    background: #FCFAF6;

    border: 1px solid #EEE7DD;
    border-radius: 11px;

    padding: 17px;

    margin-bottom: 17px;
}

.items h4 {
    font-size: 11px;
    font-weight: 900;
    margin-bottom: 10px;
}

.item-row {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 12px;

    padding: 10px 0;

    border-bottom: 1px solid #EEE9E1;

    font-size: 11px;
}

.item-row:last-of-type {
    border-bottom: none;
}

.item-row strong {
    white-space: nowrap;
}

.total {
    display: flex;
    justify-content: space-between;
    align-items: center;

    border-top: 1px solid #E8DFD3;

    padding-top: 14px;
    margin-top: 11px;

    font-weight: 900;
    font-size: 11px;
}

.total strong {
    font-size: 21px;
    color: var(--orange-dark);
}

/* =====================================
   PAYMENT MANAGEMENT
===================================== */

.payment-section {
    background: #FBFAF8;

    border: 1px solid var(--border);
    border-radius: 11px;

    padding: 17px;

    margin-bottom: 17px;
}

.payment-section h4 {
    font-size: 11px;
    font-weight: 900;
    margin-bottom: 13px;
}

.payment-controls {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

select {
    height: 41px;

    padding: 0 13px;

    border: 1px solid var(--border);
    border-radius: 8px;

    background: white;

    font-size: 10px;
    font-weight: 800;

    min-width: 175px;

    outline: none;
}

select:focus {
    border-color: var(--orange);
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;

    min-height: 40px;

    padding: 0 16px;

    border: none;
    border-radius: 8px;

    color: white;
    background: var(--dark);

    font-size: 10px;
    font-weight: 900;

    transition: .2s;
}

.btn:hover {
    transform: translateY(-2px);
    filter: brightness(1.08);
}

.btn-green {
    background: var(--green);
}

.btn-blue {
    background: var(--blue);
}

.btn-red {
    background: var(--red);
}

.btn-orange {
    background: var(--orange);
}

.paid-note {
    display: inline-flex;
    align-items: center;
    gap: 7px;

    color: var(--green);
    font-weight: 900;
    font-size: 10px;
}

/* =====================================
   ORDER ACTIONS
===================================== */

.actions {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 12px;
    flex-wrap: wrap;

    padding-top: 2px;
}

.actions > strong {
    font-size: 11px;
    font-weight: 900;
}

.action-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.action-form {
    display: inline;
}

/* =====================================
   EMPTY STATE
===================================== */

.empty {
    background: white;

    border: 1px solid var(--border);
    border-radius: 14px;

    padding: 65px 20px;

    text-align: center;

    box-shadow: var(--shadow);
}

.empty-icon {
    width: 60px;
    height: 60px;

    display: grid;
    place-items: center;

    margin: 0 auto 16px;

    border-radius: 18px;

    background: var(--orange-light);
    color: var(--orange-dark);

    font-size: 23px;
}

.empty h2 {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    margin-bottom: 8px;
}

.empty p {
    color: var(--muted);
    font-size: 11px;
}

/* =====================================
   SIDEBAR OVERLAY
===================================== */

.overlay {
    display: none;
}

/* =====================================
   RESPONSIVE DESIGN
===================================== */

@media(max-width:1200px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .details {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width:850px) {

    .sidebar {
        transform: translateX(-100%);
    }

    .sidebar.show {
        transform: translateX(0);
    }

    .overlay.show {
        display: block;

        position: fixed;
        inset: 0;

        background: rgba(0,0,0,.55);

        backdrop-filter: blur(3px);

        z-index: 999;
    }

    .main {
        margin-left: 0;
    }

    .mobile-menu {
        display: block;
    }

    .topbar {
        padding: 0 18px;
    }

    .content {
        padding: 25px 18px;
    }
}

@media(max-width:550px) {

    .topbar {
        height: 67px;
    }

    .admin > div:last-child {
        display: none;
    }

    .content {
        padding: 20px 13px;
    }

    .page-header h1 {
        font-size: 27px;
    }

    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }

    .stat {
        padding: 14px;
    }

    .stat h2 {
        font-size: 24px;
    }

    .stat p {
        font-size: 8px;
    }

    .stat-icon {
        width: 32px;
        height: 32px;
        font-size: 12px;
    }

    .details {
        grid-template-columns: 1fr 1fr;
        gap: 7px;
    }

    .detail {
        padding: 10px;
    }

    .order-card {
        padding: 14px;
    }

    .order-top h2 {
        font-size: 15px;
    }

    .payment-controls {
        flex-direction: column;
        align-items: stretch;
    }

    .payment-controls select,
    .payment-controls button {
        width: 100%;
    }

    .actions {
        align-items: flex-start;
        flex-direction: column;
    }

    .action-buttons {
        width: 100%;
    }

    .action-buttons form {
        flex: 1;
    }

    .action-buttons .btn {
        width: 100%;
    }

    .search-area {
        flex-direction: column;
    }

    .search-box {
        width: 100%;
    }

    .print-btn {
        height: 42px;
        justify-content: center;
    }

    .filter {
        padding: 9px 11px;
        font-size: 9px;
    }

    .panel {
        padding: 15px;
    }
}

/* =====================================
   PRINT DESIGN
===================================== */

@media print {

    body {
        background: white;
    }

    .sidebar,
    .topbar,
    .filters,
    .search-area,
    .payment-controls,
    .actions,
    .date,
    .overlay {
        display: none !important;
    }

    .main {
        margin: 0;
    }

    .content {
        padding: 0;
        max-width: none;
    }

    .order-card {
        break-inside: avoid;
        box-shadow: none;
        border: 1px solid #ddd;
    }

    .stats {
        grid-template-columns: repeat(4, 1fr);
    }

    .panel {
        box-shadow: none;
    }
}

</style>
</head>

<body>

<div class="overlay" id="overlay" onclick="toggleSidebar()"></div>

<!-- =====================================
     SIDEBAR
===================================== -->

<aside class="sidebar" id="sidebar">

    <a href="dashboard.php" class="brand">

        <div class="logo-animation">
            <div class="logo-ring"></div>
            <div class="logo-ring ring-two"></div>
            <div class="logo-core">C</div>
        </div>

        <div class="brand-text">
            <h2>CRAVE <span>CORNER</span></h2>
            <p>RESTAURANT MANAGEMENT</p>
        </div>

    </a>

    <div class="nav-title">MAIN MENU</div>

    <nav>

        <a href="dashboard.php">
            <i class="fa-solid fa-chart-pie"></i>
            Dashboard
        </a>

        <a href="menu.php">
            <i class="fa-solid fa-utensils"></i>
            Manage Menu
        </a>

        <a href="orders.php" class="active">
            <i class="fa-solid fa-bag-shopping"></i>
            Order Management
        </a>

        <a href="messages.php">
            <i class="fa-solid fa-message"></i>
            Messages
        </a>

    </nav>

    <div class="sidebar-footer">

        <div class="sidebar-status">

            <div class="status-indicator">
                <span class="status-dot"></span>
                System Operational
            </div>

            <p>CRAVE CORNER Administration</p>

        </div>

        <a href="logout.php" class="logout">
            <i class="fa-solid fa-right-from-bracket"></i>
            Sign Out
        </a>

    </div>

</aside>

<!-- =====================================
     MAIN CONTENT
===================================== -->

<main class="main">

<header class="topbar">

    <div style="display:flex;align-items:center;gap:14px;">

        <button class="mobile-menu" onclick="toggleSidebar()">
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="topbar-title">
            <strong>Restaurant Management</strong>
            <small>CRAVE CORNER Administration</small>
        </div>

    </div>

    <div class="admin">

        <div class="avatar">
            <?= e($adminInitial) ?>
        </div>

        <div>
            <div class="admin-name">
                <?= e($adminName) ?>
            </div>

            <div class="admin-role">
                <i class="fa-solid fa-shield-halved"></i>
                Administrator
            </div>
        </div>

    </div>

</header>

<div class="content">

    <!-- PAGE HEADER -->

    <section class="page-header">

        <div>

            <div class="breadcrumb">
                WORKSPACE / ORDER MANAGEMENT
            </div>

            <h1>Order Management</h1>

            <p>
                Manage customer orders, payments, and order progress.
            </p>

        </div>

        <div class="date">
            <i class="fa-regular fa-calendar"></i>
            <?= date('F d, Y') ?>
        </div>

    </section>

    <!-- ORDER STATISTICS -->

    <section class="stats">

        <div class="stat">

            <div class="stat-top">
                <p>TOTAL ORDERS</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-cart-shopping"></i>
                </div>
            </div>

            <h2><?= $totalOrders ?></h2>
            <small>All customer orders</small>

        </div>

        <div class="stat pending">

            <div class="stat-top">
                <p>PENDING</p>
                <div class="stat-icon">
                    <i class="fa-regular fa-clock"></i>
                </div>
            </div>

            <h2><?= $counts['Pending'] ?></h2>
            <small>Waiting for action</small>

        </div>

        <div class="stat preparing">

            <div class="stat-top">
                <p>PREPARING</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-fire-burner"></i>
                </div>
            </div>

            <h2><?= $counts['Preparing'] ?></h2>
            <small>Being prepared</small>

        </div>

        <div class="stat completed">

            <div class="stat-top">
                <p>COMPLETED</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
            </div>

            <h2><?= $counts['Completed'] ?></h2>
            <small>Successfully completed</small>

        </div>

    </section>

    <!-- PAYMENT STATISTICS -->

    <section class="stats">

        <div class="stat completed">

            <div class="stat-top">
                <p>PAID ORDERS</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-money-bill-wave"></i>
                </div>
            </div>

            <h2><?= $paymentCounts['Paid'] ?></h2>
            <small>Confirmed payments</small>

        </div>

        <div class="stat pending">

            <div class="stat-top">
                <p>UNPAID</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>

            <h2><?= $paymentCounts['Unpaid'] ?></h2>
            <small>Awaiting payment</small>

        </div>

        <div class="stat preparing">

            <div class="stat-top">
                <p>FOR VERIFICATION</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-receipt"></i>
                </div>
            </div>

            <h2><?= $paymentCounts['Pending Verification'] ?></h2>
            <small>Check payment receipt</small>

        </div>

        <div class="stat cancelled">

            <div class="stat-top">
                <p>CANCELLED</p>
                <div class="stat-icon">
                    <i class="fa-solid fa-ban"></i>
                </div>
            </div>

            <h2><?= $counts['Cancelled'] ?></h2>
            <small>Cancelled orders</small>

        </div>

    </section>

    <!-- FILTER ORDERS -->

    <section class="panel">

        <div class="panel-heading">

            <i class="fa-solid fa-filter"></i>

            <div>
                <h3>Order Categories</h3>
                <p>Choose which orders you want to manage.</p>
            </div>

        </div>

        <div class="filters">

            <a href="orders.php?status=Active"
               class="filter <?= $filter === 'Active' ? 'active' : '' ?>">

                <i class="fa-solid fa-layer-group"></i>
                All Active (<?= $activeOrders ?>)

            </a>

            <a href="orders.php?status=Pending"
               class="filter <?= $filter === 'Pending' ? 'active' : '' ?>">

                <i class="fa-regular fa-clock"></i>
                Pending (<?= $counts['Pending'] ?>)

            </a>

            <a href="orders.php?status=Preparing"
               class="filter <?= $filter === 'Preparing' ? 'active' : '' ?>">

                <i class="fa-solid fa-fire-burner"></i>
                Preparing (<?= $counts['Preparing'] ?>)

            </a>

            <a href="orders.php?status=Completed"
               class="filter <?= $filter === 'Completed' ? 'active' : '' ?>">

                <i class="fa-solid fa-circle-check"></i>
                Completed (<?= $counts['Completed'] ?>)

            </a>

            <a href="orders.php?status=Cancelled"
               class="filter <?= $filter === 'Cancelled' ? 'active' : '' ?>">

                <i class="fa-solid fa-ban"></i>
                Cancelled (<?= $counts['Cancelled'] ?>)

            </a>

        </div>

    </section>

    <!-- SEARCH -->

    <section class="panel">

        <div class="panel-heading">

            <i class="fa-solid fa-magnifying-glass"></i>

            <div>
                <h3>Find Customer Order</h3>
                <p>Search using customer name, phone number, or order number.</p>
            </div>

        </div>

        <div class="search-area">

            <div class="search-box">

                <i class="fa-solid fa-search"></i>

                <input
                    type="search"
                    id="searchOrder"
                    placeholder="Search order ID, customer name, phone, or reference..."
                >

            </div>

            <button class="print-btn" onclick="window.print()">
                <i class="fa-solid fa-print"></i>
                Print Orders
            </button>

        </div>

    </section>

    <!-- ORDERS LIST -->

    <?php if ($orders->num_rows > 0): ?>

        <?php while ($order = $orders->fetch_assoc()): ?>

            <?php

            $id = (int)$order['id'];

            $currentStatus = $order['status'] ?? 'Pending';
            $paymentStatus = $order['payment_status'] ?? 'Unpaid';
            $paymentMethod = $order['payment_method'] ?? 'Cash';

            $reference = $order['payment_reference'] ?? '';
            $proof = $order['payment_proof'] ?? '';

            $paymentBadgeClass = match ($paymentStatus) {
                'Paid' => 'Paid',
                'Rejected' => 'Rejected',
                'Pending Verification' => 'pending-verification',
                default => 'Unpaid'
            };

            $stmtItems = $conn->prepare("
                SELECT item_name, quantity, price
                FROM order_items
                WHERE order_id = ?
            ");

            $orderItems = false;

            if ($stmtItems) {
                $stmtItems->bind_param("i", $id);
                $stmtItems->execute();
                $orderItems = $stmtItems->get_result();
            }

            ?>

            <article
                class="order-card"
                data-search="<?= e(strtolower(
                    $id . ' ' .
                    ($order['customer_name'] ?? '') . ' ' .
                    ($order['phone'] ?? '') . ' ' .
                    $reference
                )) ?>"
            >

                <!-- ORDER HEADER -->

                <div class="order-top">

                    <div class="order-number">

                        <div class="order-icon">
                            <i class="fa-solid fa-receipt"></i>
                        </div>

                        <div>
                            <h2>Order #<?= $id ?></h2>

                            <small>
                                <i class="fa-regular fa-calendar"></i>
                                <?= e($order['created_at'] ?? '') ?>
                            </small>
                        </div>

                    </div>

                    <span class="badge <?= e($currentStatus) ?>">

                        <i class="fa-solid fa-circle"></i>

                        <?= e($currentStatus) ?>

                    </span>

                </div>

                <!-- CUSTOMER INFORMATION -->

                <div class="section-label">
                    CUSTOMER INFORMATION
                </div>

                <div class="details">

                    <div class="detail">
                        <label>CUSTOMER NAME</label>
                        <strong>
                            <?= e($order['customer_name'] ?? '') ?>
                        </strong>
                    </div>

                    <div class="detail">
                        <label>PHONE NUMBER</label>
                        <strong>
                            <?= e($order['phone'] ?? '') ?>
                        </strong>
                    </div>

                    <div class="detail">
                        <label>DELIVERY ADDRESS</label>
                        <strong>
                            <?= nl2br(e($order['address'] ?? '')) ?>
                        </strong>
                    </div>

                    <div class="detail">
                        <label>ORDER DATE</label>
                        <strong>
                            <?= e($order['created_at'] ?? '') ?>
                        </strong>
                    </div>

                </div>

                <!-- PAYMENT INFORMATION -->

                <div class="section-label">
                    PAYMENT INFORMATION
                </div>

                <div class="details">

                    <div class="detail">
                        <label>PAYMENT METHOD</label>
                        <strong>
                            <?= e($paymentMethod) ?>
                        </strong>
                    </div>

                    <div class="detail">
                        <label>PAYMENT STATUS</label>

                        <strong>
                            <span class="badge <?= e($paymentBadgeClass) ?>">
                                <?= e($paymentStatus) ?>
                            </span>
                        </strong>
                    </div>

                    <div class="detail">
                        <label>REFERENCE NUMBER</label>

                        <strong>
                            <?= $reference !== ''
                                ? e($reference)
                                : 'Not provided' ?>
                        </strong>
                    </div>

                    <div class="detail">
                        <label>PAYMENT RECEIPT</label>

                        <strong>

                            <?php if ($proof !== ''): ?>

                                <a
                                    href="../<?= e(ltrim($proof, '/')) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    style="color:#B85F22;"
                                >
                                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                    View Receipt
                                </a>

                            <?php else: ?>

                                No receipt uploaded

                            <?php endif; ?>

                        </strong>
                    </div>

                </div>

                <!-- ORDERED ITEMS -->

                <div class="items">

                    <h4>
                        <i class="fa-solid fa-utensils"
                           style="color:#B85F22;"></i>
                        Ordered Items
                    </h4>

                    <?php if ($orderItems && $orderItems->num_rows > 0): ?>

                        <?php while ($item = $orderItems->fetch_assoc()): ?>

                            <div class="item-row">

                                <span>
                                    <?= e($item['item_name']) ?>
                                    × <?= (int)$item['quantity'] ?>
                                </span>

                                <strong>
                                    <?= money(
                                        (float)$item['price'] *
                                        (int)$item['quantity']
                                    ) ?>
                                </strong>

                            </div>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <p>No ordered items found.</p>

                    <?php endif; ?>

                    <div class="total">
                        <span>TOTAL AMOUNT</span>
                        <strong>
                            <?= money($order['total'] ?? 0) ?>
                        </strong>
                    </div>

                </div>

                <!-- PAYMENT MANAGEMENT -->

                <div class="payment-section">

                    <h4>
                        <i class="fa-solid fa-credit-card"
                           style="color:#B85F22;"></i>
                        Payment Management
                    </h4>

                    <?php if ($currentStatus === 'Completed'): ?>

                        <span class="paid-note">
                            <i class="fa-solid fa-circle-check"></i>
                            Completed order — Payment automatically marked as Paid.
                        </span>

                    <?php elseif ($paymentStatus === 'Paid'): ?>

                        <span class="paid-note">
                            <i class="fa-solid fa-circle-check"></i>
                            Payment has been confirmed.
                        </span>

                    <?php else: ?>

                        <form
                            method="POST"
                            action="orders.php?status=<?= e($filter) ?>"
                            class="payment-controls"
                            onsubmit="return confirm('Update payment status?');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['orders_csrf']) ?>"
                            >

                            <input
                                type="hidden"
                                name="id"
                                value="<?= $id ?>"
                            >

                            <select name="payment_status" required>

                                <?php foreach ($paymentStatuses as $option): ?>

                                    <option
                                        value="<?= e($option) ?>"
                                        <?= $paymentStatus === $option ? 'selected' : '' ?>
                                    >
                                        <?= e($option) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <button
                                type="submit"
                                name="update_payment_status"
                                value="1"
                                class="btn"
                            >
                                <i class="fa-solid fa-floppy-disk"></i>
                                Update Payment
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <!-- ORDER ACTIONS -->

                <div class="actions">

                    <strong>
                        <i class="fa-solid fa-gear"
                           style="color:#B85F22;"></i>
                        Manage Order Status
                    </strong>

                    <div class="action-buttons">

                        <?php if ($currentStatus === 'Pending'): ?>

                            <form
                                method="POST"
                                class="action-form"
                                onsubmit="return confirm('Start preparing this order?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['orders_csrf']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= $id ?>"
                                >

                                <input
                                    type="hidden"
                                    name="status"
                                    value="Preparing"
                                >

                                <button
                                    type="submit"
                                    name="update_order_status"
                                    value="1"
                                    class="btn btn-blue"
                                >
                                    <i class="fa-solid fa-fire-burner"></i>
                                    Start Preparing
                                </button>

                            </form>

                        <?php endif; ?>

                        <?php if ($currentStatus === 'Preparing'): ?>

                            <form
                                method="POST"
                                class="action-form"
                                onsubmit="return confirm('Complete this order and automatically mark it as Paid?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['orders_csrf']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= $id ?>"
                                >

                                <input
                                    type="hidden"
                                    name="status"
                                    value="Completed"
                                >

                                <button
                                    type="submit"
                                    name="update_order_status"
                                    value="1"
                                    class="btn btn-green"
                                >
                                    <i class="fa-solid fa-check"></i>
                                    Complete & Paid
                                </button>

                            </form>

                        <?php endif; ?>

                        <?php if (
                            $currentStatus === 'Pending' ||
                            $currentStatus === 'Preparing'
                        ): ?>

                            <form
                                method="POST"
                                class="action-form"
                                onsubmit="return confirm('Are you sure you want to cancel this order?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['orders_csrf']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= $id ?>"
                                >

                                <input
                                    type="hidden"
                                    name="status"
                                    value="Cancelled"
                                >

                                <button
                                    type="submit"
                                    name="update_order_status"
                                    value="1"
                                    class="btn btn-red"
                                >
                                    <i class="fa-solid fa-xmark"></i>
                                    Cancel Order
                                </button>

                            </form>

                        <?php elseif ($currentStatus === 'Completed'): ?>

                            <span class="paid-note">
                                <i class="fa-solid fa-circle-check"></i>
                                Order completed
                            </span>

                        <?php elseif ($currentStatus === 'Cancelled'): ?>

                            <span style="color:#C45C55;font-weight:900;">
                                <i class="fa-solid fa-circle-xmark"></i>
                                Order cancelled
                            </span>

                        <?php endif; ?>

                    </div>

                </div>

            </article>

            <?php

            if ($stmtItems) {
                $stmtItems->close();
            }

            ?>

        <?php endwhile; ?>

        <div class="empty" id="emptyOrders" style="display:none;">

            <div class="empty-icon">
                <i class="fa-solid fa-magnifying-glass"></i>
            </div>

            <h2>No Matching Orders</h2>

            <p>
                Try searching with another customer name or order number.
            </p>

        </div>

    <?php else: ?>

        <div class="empty">

            <div class="empty-icon">
                <i class="fa-solid fa-bag-shopping"></i>
            </div>

            <h2>No Orders Found</h2>

            <p>
                There are currently no orders under this category.
            </p>

        </div>

    <?php endif; ?>

</div>
</main>

<script>

/* =====================================
   SIDEBAR
===================================== */

function toggleSidebar() {

    document.getElementById("sidebar").classList.toggle("show");

    document.getElementById("overlay").classList.toggle("show");
}

/* =====================================
   SEARCH ORDERS
===================================== */

const searchInput = document.getElementById("searchOrder");

if (searchInput) {

    searchInput.addEventListener("input", function() {

        const keyword = this.value.toLowerCase().trim();

        const cards = document.querySelectorAll(".order-card");

        let visible = 0;

        cards.forEach(card => {

            const data = card.dataset.search || "";

            const matches = data.includes(keyword);

            card.style.display = matches ? "" : "none";

            if (matches) {
                visible++;
            }

        });

        const empty = document.getElementById("emptyOrders");

        if (empty) {
            empty.style.display = visible === 0 ? "block" : "none";
        }

    });

}

/* =====================================
   ESCAPE TO CLOSE SIDEBAR
===================================== */

document.addEventListener("keydown", function(event) {

    if (event.key === "Escape") {

        document.getElementById("sidebar").classList.remove("show");

        document.getElementById("overlay").classList.remove("show");

    }

});

/* =====================================
   CLOSE SIDEBAR AFTER NAVIGATION
===================================== */

document.querySelectorAll(".sidebar nav a").forEach(link => {

    link.addEventListener("click", function() {

        document.getElementById("sidebar").classList.remove("show");

        document.getElementById("overlay").classList.remove("show");

    });

});

</script>

</body>
</html>