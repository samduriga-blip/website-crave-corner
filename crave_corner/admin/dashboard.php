
<?php
require_once __DIR__ . "/../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin'])) {
    header("Location: login.php");
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection failed. Check config/database.php.");
}

$conn->set_charset("utf8mb4");

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$menuCount = 0;
$orderCount = 0;
$sales = 0;
$messageCount = 0;

/* =====================================
   DASHBOARD STATISTICS
===================================== */

// Total menu items
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM menu_items
");

if ($result) {
    $menuCount = (int)$result->fetch_assoc()['total'];
}

// Active orders
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM orders
    WHERE LOWER(status) != 'cancelled'
");

if ($result) {
    $orderCount = (int)$result->fetch_assoc()['total'];
}

// Total sales
$result = $conn->query("
    SELECT COALESCE(SUM(total), 0) AS total
    FROM orders
    WHERE LOWER(status) != 'cancelled'
");

if ($result) {
    $sales = (float)$result->fetch_assoc()['total'];
}

// Unread messages
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM customer_messages
    WHERE is_read = 0
");

if ($result) {
    $messageCount = (int)$result->fetch_assoc()['total'];
}

// Recent orders
$recentOrders = $conn->query("
    SELECT *
    FROM orders
    WHERE LOWER(status) != 'cancelled'
    ORDER BY id DESC
    LIMIT 5
");

$adminName = "Administrator";
$adminInitial = "A";
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>CRAVE CORNER | Admin Dashboard</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

:root {
    --primary: #e87952;
    --primary-dark: #c95d3c;
    --primary-light: #fff0e9;

    --dark: #211b25;
    --dark-light: #302637;

    --background: #f7f7f9;
    --white: #ffffff;

    --text: #292530;
    --muted: #96919d;

    --border: #eeebf0;

    --green: #159b69;
    --blue: #3978d5;
    --red: #dc4545;

    --shadow: 0 8px 30px rgba(37,30,43,.045);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--background);
    color: var(--text);
}

a {
    text-decoration: none;
    color: inherit;
}

button {
    font-family: inherit;
}

/* =====================================
   ANIMATED BRAND LOGO
===================================== */

.brand-logo {
    width: 52px;
    height: 52px;
    min-width: 52px;

    position: relative;

    display: grid;
    place-items: center;

    border-radius: 17px;

    background: linear-gradient(
        145deg,
        #ffad7c,
        #e87952 50%,
        #b74734
    );

    box-shadow:
        0 8px 20px rgba(232,121,82,.30),
        inset 0 1px 2px rgba(255,255,255,.5);

    isolation: isolate;

    animation: logoFloat 3.5s ease-in-out infinite;
}

.brand-logo::before {
    content: "";

    position: absolute;
    inset: 4px;

    border: 1px solid rgba(255,255,255,.65);
    border-radius: 13px;
}

.brand-logo::after {
    content: "";

    position: absolute;

    width: 7px;
    height: 7px;

    top: 5px;
    right: 5px;

    background: #ffe5a6;
    border-radius: 50%;

    box-shadow: 0 0 12px #ffe5a6;

    animation: logoGlow 2s ease-in-out infinite;
}

.brand-logo svg {
    width: 33px;
    height: 33px;

    position: relative;
    z-index: 2;

    filter: drop-shadow(0 2px 3px rgba(0,0,0,.15));
}

.logo-orbit {
    position: absolute;

    inset: -6px;

    border: 1px dashed rgba(232,121,82,.65);
    border-radius: 21px;

    animation: logoRotate 12s linear infinite;
}

@keyframes logoFloat {
    0%, 100% {
        transform: translateY(0);
    }

    50% {
        transform: translateY(-5px);
    }
}

@keyframes logoRotate {
    to {
        transform: rotate(360deg);
    }
}

@keyframes logoGlow {
    0%, 100% {
        opacity: .7;
        transform: scale(.85);
    }

    50% {
        opacity: 1;
        transform: scale(1.2);
    }
}

@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(15px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes shimmer {
    0% {
        transform: translateX(-150%);
    }

    100% {
        transform: translateX(250%);
    }
}

.logo-text strong {
    display: block;

    font-family: 'Outfit', sans-serif;

    color: white;

    font-size: 17px;
    font-weight: 800;
    letter-spacing: 1.2px;
}

.logo-text small {
    display: block;

    margin-top: 5px;

    color: #b9acbd;

    font-size: 9px;
    letter-spacing: 2px;
    text-transform: uppercase;
}

/* =====================================
   SIDEBAR
===================================== */

.sidebar {
    width: 265px;
    height: 100vh;

    position: fixed;
    top: 0;
    left: 0;

    z-index: 100;

    display: flex;
    flex-direction: column;

    padding: 27px 19px;

    background: linear-gradient(
        180deg,
        #211b25,
        #302637 70%,
        #241e29
    );

    color: white;
}

.logo {
    display: flex;
    align-items: center;
    gap: 16px;

    padding: 0 8px 30px;

    border-bottom: 1px solid rgba(255,255,255,.09);
}

.sidebar-label {
    color: #8f8394;

    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.8px;

    margin: 30px 12px 13px;
}

.sidebar nav {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar nav a,
.logout {
    display: flex;
    align-items: center;
    gap: 13px;

    padding: 14px;

    border-radius: 11px;

    color: #c8bdca;

    font-size: 12px;
    font-weight: 600;

    transition: .25s ease;
}

.sidebar nav a:hover,
.sidebar nav a.active {
    background: linear-gradient(
        110deg,
        #e87952,
        #c95d3c
    );

    color: white;

    box-shadow: 0 6px 17px rgba(232,121,82,.22);

    transform: translateX(3px);
}

.nav-icon {
    width: 21px;
    min-width: 21px;

    text-align: center;

    font-size: 17px;
}

.nav-badge {
    margin-left: auto;

    background: #e84d3d;
    color: white;

    padding: 4px 8px;

    font-size: 10px;
    font-weight: 800;

    border-radius: 20px;
}

.sidebar-bottom {
    margin-top: auto;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 12px;

    padding: 17px 9px;

    margin-bottom: 12px;

    border-top: 1px solid rgba(255,255,255,.09);
}

.profile-avatar {
    width: 40px;
    height: 40px;
    min-width: 40px;

    display: grid;
    place-items: center;

    border-radius: 13px;

    background: linear-gradient(135deg,#ffad7c,#c95d3c);

    color: white;

    font-family: 'Outfit', sans-serif;
    font-weight: 800;
}

.profile-info strong {
    display: block;
    font-size: 12px;
    color: white;
}

.profile-info small {
    display: block;
    margin-top: 4px;

    color: #a99aaa;
    font-size: 10px;
}

.logout {
    background: rgba(255,255,255,.045);
    color: #ffaaaa;
}

.logout:hover {
    background: rgba(220,69,69,.15);
    color: #ffb0b0;
}

/* =====================================
   MAIN CONTENT
===================================== */

.main {
    margin-left: 265px;

    padding: 30px 38px 45px;

    min-height: 100vh;
    max-width: 1800px;

    animation: fadeUp .6s ease both;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 20px;

    margin-bottom: 30px;
}

.page-heading small {
    color: var(--primary-dark);

    font-size: 10px;
    font-weight: 800;

    letter-spacing: 2px;
}

.page-heading h1 {
    font-family: 'Outfit', sans-serif;

    font-size: 29px;
    font-weight: 800;

    margin-top: 5px;
}

.page-heading p {
    color: var(--muted);
    font-size: 12px;

    margin-top: 5px;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 14px;
}

.notification {
    width: 44px;
    height: 44px;

    display: grid;
    place-items: center;

    background: white;

    border: 1px solid var(--border);
    border-radius: 13px;

    color: #555;

    font-size: 20px;

    position: relative;

    transition: .25s;
}

.notification:hover {
    color: var(--primary-dark);
    border-color: var(--primary);
    transform: translateY(-2px);
}

.notification-count {
    position: absolute;
    top: -6px;
    right: -6px;

    min-width: 19px;
    height: 19px;

    display: grid;
    place-items: center;

    padding: 2px 5px;

    border-radius: 20px;

    background: #e74c3c;
    color: white;

    font-size: 10px;
    font-weight: 800;
}

.admin-label {
    display: flex;
    align-items: center;
    gap: 8px;

    background: white;

    border: 1px solid var(--border);
    border-radius: 30px;

    padding: 11px 16px;

    color: #555;

    font-size: 11px;
    font-weight: 800;
}

.admin-label span {
    width: 7px;
    height: 7px;

    background: #20b77b;
    border-radius: 50%;

    box-shadow: 0 0 0 4px rgba(32,183,123,.12);
}

/* =====================================
   WELCOME BANNER
===================================== */

.welcome {
    position: relative;
    overflow: hidden;

    min-height: 205px;

    display: flex;
    align-items: center;

    padding: 36px 40px;

    margin-bottom: 32px;

    border-radius: 19px;

    background: linear-gradient(
        115deg,
        #211b25,
        #453044 62%,
        #8a5044
    );

    color: white;

    box-shadow: 0 12px 30px rgba(37,30,43,.12);
}

.welcome::before {
    content: "";

    position: absolute;

    width: 350px;
    height: 350px;

    right: -80px;
    top: -190px;

    border: 1px solid rgba(255,255,255,.10);
    border-radius: 50%;
}

.welcome::after {
    content: "";

    position: absolute;

    width: 250px;
    height: 250px;

    right: 40px;
    bottom: -190px;

    border: 1px solid rgba(255,255,255,.12);
    border-radius: 50%;
}

.welcome-content {
    position: relative;
    z-index: 3;

    max-width: 600px;
}

.welcome-tag {
    display: inline-flex;
    align-items: center;
    gap: 8px;

    background: rgba(232,121,82,.17);

    border: 1px solid rgba(232,121,82,.3);

    color: #ffb395;

    padding: 7px 12px;

    border-radius: 30px;

    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;

    margin-bottom: 16px;
}

.welcome-tag::before {
    content: "";

    width: 6px;
    height: 6px;

    background: #ff9c76;
    border-radius: 50%;
}

.welcome h2 {
    font-family: 'Outfit', sans-serif;

    font-size: 31px;
    font-weight: 800;

    margin-bottom: 10px;
}

.welcome p {
    color: #d8cbd7;

    font-size: 12px;
    line-height: 1.9;

    max-width: 510px;
}

.welcome-decoration {
    position: absolute;

    right: 65px;
    top: 50%;

    transform: translateY(-50%);

    font-size: 125px;

    opacity: .16;

    animation: logoFloat 4s ease-in-out infinite;
}

/* =====================================
   SECTION HEADINGS
===================================== */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;

    margin-bottom: 17px;
}

.section-heading h3 {
    font-family: 'Outfit', sans-serif;

    font-size: 18px;
    font-weight: 800;
}

.section-heading p {
    color: var(--muted);

    font-size: 11px;

    margin-top: 5px;
}

/* =====================================
   STATISTICS CARDS
===================================== */

.stats {
    display: grid;

    grid-template-columns: repeat(3, minmax(0, 1fr));

    gap: 19px;

    margin-bottom: 33px;
}

.stat-card {
    position: relative;
    overflow: hidden;

    background: white;

    border: 1px solid var(--border);
    border-radius: 16px;

    padding: 24px;

    box-shadow: var(--shadow);

    transition: .3s ease;
}

.stat-card::after {
    content: "";

    position: absolute;

    width: 80px;
    height: 80px;

    right: -35px;
    bottom: -35px;

    background: var(--primary-light);

    border-radius: 50%;

    opacity: .65;
}

.stat-card:hover {
    transform: translateY(-5px);

    box-shadow: 0 14px 35px rgba(37,30,43,.09);

    border-color: #f2c8b7;
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;

    margin-bottom: 20px;
}

.stat-label {
    color: var(--muted);

    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1px;
}

.stat-icon {
    width: 46px;
    height: 46px;

    display: grid;
    place-items: center;

    border-radius: 13px;

    font-size: 21px;
}

.orange-icon {
    background: #fff0e9;
}

.blue-icon {
    background: #eaf2ff;
}

.green-icon {
    background: #e7f8f0;
}

.stat-card h2 {
    font-family: 'Outfit', sans-serif;

    font-size: 31px;
    font-weight: 800;

    margin-bottom: 6px;
}

.stat-description {
    color: #aaa;

    font-size: 10px;
}

/* =====================================
   QUICK MANAGEMENT
===================================== */

.actions {
    display: grid;

    grid-template-columns: repeat(3, minmax(0, 1fr));

    gap: 18px;

    margin-bottom: 33px;
}

.action-card {
    background: white;

    border: 1px solid var(--border);
    border-radius: 16px;

    padding: 23px;

    transition: .3s ease;
}

.action-card:hover {
    transform: translateY(-4px);

    border-color: #efc2ae;

    box-shadow: var(--shadow);
}

.action-icon {
    width: 46px;
    height: 46px;

    display: grid;
    place-items: center;

    background: var(--primary-light);

    border-radius: 13px;

    font-size: 21px;

    margin-bottom: 17px;
}

.action-card h3 {
    font-family: 'Outfit', sans-serif;

    font-size: 15px;
    font-weight: 800;

    margin-bottom: 9px;
}

.action-card p {
    color: var(--muted);

    font-size: 11px;
    line-height: 1.9;

    min-height: 42px;

    margin-bottom: 18px;
}

.btn {
    display: inline-flex;
    align-items: center;
    gap: 9px;

    padding: 11px 15px;

    background: linear-gradient(
        110deg,
        var(--primary),
        var(--primary-dark)
    );

    color: white;

    border-radius: 9px;

    font-size: 10px;
    font-weight: 800;

    transition: .25s;
}

.btn:hover {
    transform: translateX(3px);

    box-shadow: 0 5px 14px rgba(232,121,82,.25);
}

/* =====================================
   ORDERS TABLE
===================================== */

.table-box {
    background: white;

    border: 1px solid var(--border);
    border-radius: 17px;

    padding: 25px;

    box-shadow: var(--shadow);
}

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 12px;

    margin-bottom: 22px;
}

.table-header h3 {
    font-family: 'Outfit', sans-serif;

    font-size: 18px;
    font-weight: 800;
}

.table-header p {
    color: var(--muted);

    font-size: 11px;

    margin-top: 5px;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;

    border-collapse: collapse;

    min-width: 520px;
}

th {
    text-align: left;

    padding: 14px;

    background: #faf8f7;

    color: #8b8490;

    font-size: 10px;
    font-weight: 800;

    letter-spacing: .7px;
    text-transform: uppercase;
}

th:first-child {
    border-radius: 9px 0 0 9px;
}

th:last-child {
    border-radius: 0 9px 9px 0;
}

td {
    padding: 17px 14px;

    border-bottom: 1px solid #f0edf1;

    font-size: 12px;
}

tbody tr:last-child td {
    border-bottom: none;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: #fffaf7;
}

.order-id {
    color: var(--primary-dark);
    font-weight: 800;
}

.customer-name,
.amount {
    font-weight: 800;
}

.status {
    display: inline-flex;
    align-items: center;
    gap: 7px;

    padding: 7px 11px;

    border-radius: 30px;

    background: #fff5df;
    color: #b87914;

    font-size: 10px;
    font-weight: 800;

    text-transform: capitalize;
}

.status::before {
    content: "";

    width: 6px;
    height: 6px;

    background: currentColor;

    border-radius: 50%;
}

.status.Completed {
    background: #e7f8ef;
    color: #168653;
}

.status.Preparing {
    background: #eaf2ff;
    color: #3272cb;
}

.status.Pending {
    background: #fff5df;
    color: #b87914;
}

.status.Processing {
    background: #f0eaff;
    color: #8054bc;
}

.view-all {
    display: inline-flex;
    align-items: center;
    gap: 7px;

    margin-top: 19px;

    color: var(--primary-dark);

    font-size: 11px;
    font-weight: 800;

    transition: .2s;
}

.view-all:hover {
    gap: 11px;
    color: #ad4b0c;
}

.empty-state {
    text-align: center;

    padding: 38px 15px;

    color: var(--muted);

    font-size: 12px;
}

.empty-state span {
    display: block;

    font-size: 30px;

    margin-bottom: 10px;
}

/* =====================================
   FOOTER
===================================== */

.footer {
    margin-top: 30px;

    text-align: center;

    color: #aaa;

    font-size: 10px;
}

/* =====================================
   MOBILE HEADER
===================================== */

.mobile-menu {
    display: none;

    background: var(--dark);

    color: white;

    padding: 17px 19px;

    align-items: center;
    justify-content: space-between;
}

.mobile-brand {
    display: flex;
    align-items: center;
    gap: 13px;

    font-family: 'Outfit', sans-serif;

    font-size: 15px;
    font-weight: 800;
}

.menu-toggle {
    border: none;

    background: var(--primary);

    color: white;

    padding: 10px 13px;

    border-radius: 9px;

    font-size: 18px;

    cursor: pointer;
}

/* =====================================
   RESPONSIVE DESIGN
===================================== */

@media(max-width: 1150px) {

    .main {
        padding: 26px;
    }

    .stats {
        gap: 13px;
    }

    .actions {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media(max-width: 850px) {

    .sidebar {
        width: 225px;
    }

    .main {
        margin-left: 225px;
        padding: 23px 18px;
    }

    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .welcome-decoration {
        right: 15px;
        font-size: 90px;
    }

}

@media(max-width: 600px) {

    .mobile-menu {
        display: flex;
    }

    .sidebar {
        display: none;

        position: relative;

        width: 100%;
        height: auto;

        padding: 18px;
    }

    .sidebar.open {
        display: flex;
    }

    .sidebar .logo {
        display: none;
    }

    .sidebar-label {
        margin-top: 16px;
    }

    .sidebar-bottom {
        margin-top: 20px;
    }

    .main {
        margin-left: 0;

        padding: 21px 14px 35px;
    }

    .topbar {
        align-items: flex-start;
    }

    .page-heading h1 {
        font-size: 24px;
    }

    .page-heading p {
        max-width: 230px;
        line-height: 1.6;
    }

    .admin-label {
        display: none;
    }

    .welcome {
        min-height: 180px;

        padding: 27px 22px;
    }

    .welcome h2 {
        font-size: 24px;
    }

    .welcome p {
        max-width: 290px;
    }

    .welcome-decoration {
        right: -5px;
        font-size: 65px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .stat-card {
        padding: 21px;
    }

    .actions {
        grid-template-columns: 1fr;
    }

    .action-card {
        padding: 21px;
    }

    .action-card p {
        min-height: auto;
    }

    .table-box {
        padding: 18px 12px;
    }

    .table-header {
        align-items: flex-start;
    }

    .table-header h3 {
        font-size: 16px;
    }

}

@media(prefers-reduced-motion: reduce) {

    *,
    *::before,
    *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
        scroll-behavior: auto !important;
    }

}

</style>
</head>

<body>

<!-- =====================================
     MOBILE HEADER
===================================== -->

<header class="mobile-menu">

    <div class="mobile-brand">

        <div class="brand-logo">
            <div class="logo-orbit"></div>

            <svg viewBox="0 0 40 40" fill="none" aria-hidden="true">
                <circle cx="20" cy="21" r="12" stroke="white" stroke-width="2"/>
                <circle cx="20" cy="21" r="7.5" stroke="white" stroke-width="1.5"/>
                <path d="M7 7V15M4 7V12M10 7V12M7 15V32"
                    stroke="white" stroke-width="1.8" stroke-linecap="round"/>
                <path d="M32 7V32M32 7C28 11 28 17 32 19"
                    stroke="white" stroke-width="1.8" stroke-linecap="round"/>
            </svg>
        </div>

        <span>CRAVE CORNER</span>

    </div>

    <button
        class="menu-toggle"
        onclick="toggleSidebar()"
        aria-label="Toggle navigation"
        aria-expanded="false"
    >
        ☰
    </button>

</header>


<!-- =====================================
     SIDEBAR
===================================== -->

<aside class="sidebar" id="sidebar">

    <div class="logo">

        <div class="brand-logo">

            <div class="logo-orbit"></div>

            <svg viewBox="0 0 40 40" fill="none" aria-hidden="true">

                <circle cx="20" cy="21" r="12"
                    stroke="white" stroke-width="2"/>

                <circle cx="20" cy="21" r="7.5"
                    stroke="white" stroke-width="1.5"/>

                <path d="M7 7V15M4 7V12M10 7V12M7 15V32"
                    stroke="white" stroke-width="1.8"
                    stroke-linecap="round"/>

                <path d="M32 7V32M32 7C28 11 28 17 32 19"
                    stroke="white" stroke-width="1.8"
                    stroke-linecap="round"/>

            </svg>

        </div>

        <div class="logo-text">
            <strong>CRAVE CORNER</strong>
            <small>Restaurant Admin</small>
        </div>

    </div>


    <div class="sidebar-label">MAIN MENU</div>

    <nav>

        <a href="dashboard.php" class="active">
            <span class="nav-icon">▦</span>
            Dashboard
        </a>

        <a href="menu.php">
            <span class="nav-icon">🍽</span>
            Manage Menu
        </a>

        <a href="orders.php">
            <span class="nav-icon">▣</span>
            Customer Orders
        </a>

        <a href="messages.php">

            <span class="nav-icon">✉</span>

            Customer Messages

            <?php if ($messageCount > 0): ?>

                <span class="nav-badge" id="sidebarMessageCount">
                    <?= $messageCount ?>
                </span>

            <?php endif; ?>

        </a>

    </nav>


    <div class="sidebar-bottom">

        <div class="sidebar-label">ACCOUNT</div>

        <div class="admin-profile">

            <div class="profile-avatar">
                <?= e($adminInitial) ?>
            </div>

            <div class="profile-info">
                <strong><?= e($adminName) ?></strong>
                <small>Management Account</small>
            </div>

        </div>

        <a href="logout.php" class="logout">

            <span class="nav-icon">↪</span>

            Logout

        </a>

    </div>

</aside>


<!-- =====================================
     MAIN CONTENT
===================================== -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar">

        <div class="page-heading">

            <small>RESTAURANT MANAGEMENT</small>

            <h1>Dashboard</h1>

            <p>
                Monitor and manage your restaurant operations.
            </p>

        </div>


        <div class="topbar-right">

            <a href="messages.php"
               class="notification"
               title="Customer Messages"
               aria-label="Customer Messages">

                ♧

                <span
                    class="notification-count"
                    id="messageCount"
                    style="<?= $messageCount > 0 ? '' : 'display:none;' ?>"
                >
                    <?= $messageCount ?>
                </span>

            </a>

            <span class="admin-label">
                <span></span>
                Administrator
            </span>

        </div>

    </header>


    <!-- WELCOME BANNER -->

    <section class="welcome">

        <div class="welcome-content">

            <span class="welcome-tag">
                ADMINISTRATION PANEL
            </span>

            <h2>Welcome Back, Admin! 👋</h2>

            <p>
                Welcome to your restaurant management dashboard.
                Manage your menu, monitor customer orders, and keep
                track of your business performance in one place.
            </p>

        </div>

        <div class="welcome-decoration">
            🍔
        </div>

    </section>


    <!-- BUSINESS OVERVIEW -->

    <div class="section-heading">

        <div>
            <h3>Business Overview</h3>
            <p>Important statistics about your restaurant.</p>
        </div>

    </div>


    <section class="stats">

        <!-- MENU -->

        <div class="stat-card">

            <div class="stat-top">

                <span class="stat-label">
                    TOTAL MENU ITEMS
                </span>

                <div class="stat-icon orange-icon">
                    🍔
                </div>

            </div>

            <h2><?= number_format($menuCount) ?></h2>

            <p class="stat-description">
                Registered food and drinks
            </p>

        </div>


        <!-- ORDERS -->

        <div class="stat-card">

            <div class="stat-top">

                <span class="stat-label">
                    ACTIVE ORDERS
                </span>

                <div class="stat-icon blue-icon">
                    📦
                </div>

            </div>

            <h2><?= number_format($orderCount) ?></h2>

            <p class="stat-description">
                Excluding cancelled orders
            </p>

        </div>


        <!-- SALES -->

        <div class="stat-card">

            <div class="stat-top">

                <span class="stat-label">
                    TOTAL SALES
                </span>

                <div class="stat-icon green-icon">
                    ₱
                </div>

            </div>

            <h2>₱<?= number_format($sales, 2) ?></h2>

            <p class="stat-description">
                Excluding cancelled orders
            </p>

        </div>

    </section>


    <!-- QUICK MANAGEMENT -->

    <div class="section-heading">

        <div>
            <h3>Quick Management</h3>
            <p>Quickly access your restaurant management pages.</p>
        </div>

    </div>


    <section class="actions">

        <!-- MENU MANAGEMENT -->

        <div class="action-card">

            <div class="action-icon">
                🍽️
            </div>

            <h3>Manage Food & Drinks</h3>

            <p>
                Add new menu items, update food prices, edit
                descriptions, and manage available stock.
            </p>

            <a href="menu.php" class="btn">
                Manage Menu <span>→</span>
            </a>

        </div>


        <!-- ORDERS -->

        <div class="action-card">

            <div class="action-icon">
                📦
            </div>

            <h3>Customer Orders</h3>

            <p>
                Review customer orders, check order information,
                and monitor customer order status.
            </p>

            <a href="orders.php" class="btn">
                View Orders <span>→</span>
            </a>

        </div>


        <!-- MESSAGES -->

        <div class="action-card">

            <div class="action-icon">
                💬
            </div>

            <h3>Customer Messages</h3>

            <p>
                Read customer inquiries and respond to messages
                from your restaurant visitors.
            </p>

            <a href="messages.php" class="btn">
                View Messages <span>→</span>
            </a>

        </div>

    </section>


    <!-- RECENT ORDERS -->

    <section class="table-box">

        <div class="table-header">

            <div>

                <h3>Recent Active Orders</h3>

                <p>
                    Latest customer orders, excluding cancelled orders.
                </p>

            </div>

            <a href="orders.php" class="view-all">
                All Orders →
            </a>

        </div>


        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>Order ID</th>
                        <th>Customer Name</th>
                        <th>Total Amount</th>
                        <th>Order Status</th>
                    </tr>

                </thead>


                <tbody>

                <?php if ($recentOrders && $recentOrders->num_rows > 0): ?>

                    <?php while ($order = $recentOrders->fetch_assoc()): ?>

                        <?php

                        $status = $order['status'] ?? 'Pending';

                        $statusClass = preg_replace(
                            '/[^a-zA-Z0-9_-]/',
                            '',
                            $status
                        );

                        ?>

                        <tr>

                            <td>
                                <span class="order-id">
                                    #<?= (int)$order['id'] ?>
                                </span>
                            </td>

                            <td>
                                <span class="customer-name">
                                    <?= e($order['customer_name'] ?? 'Unknown Customer') ?>
                                </span>
                            </td>

                            <td>
                                <span class="amount">
                                    ₱<?= number_format(
                                        (float)($order['total'] ?? 0),
                                        2
                                    ) ?>
                                </span>
                            </td>

                            <td>

                                <span class="status <?= e($statusClass) ?>">
                                    <?= e($status) ?>
                                </span>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="4">

                            <div class="empty-state">

                                <span>📭</span>

                                No active orders available.

                            </div>

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>


        <a href="orders.php" class="view-all">
            View All Customer Orders →
        </a>

    </section>


    <!-- FOOTER -->

    <footer class="footer">

        © <?= date('Y') ?> CRAVE CORNER.

        All Rights Reserved.

        Restaurant Management System.

    </footer>

</main>


<!-- =====================================
     JAVASCRIPT
===================================== -->

<script>

// MOBILE SIDEBAR

function toggleSidebar() {

    const sidebar = document.getElementById("sidebar");

    const button = document.querySelector(".menu-toggle");

    sidebar.classList.toggle("open");

    button.setAttribute(
        "aria-expanded",
        sidebar.classList.contains("open") ? "true" : "false"
    );

}


// LIVE NOTIFICATIONS

function updateNotifications() {

    fetch("get_notifications.php", {
        headers: {
            "Accept": "application/json"
        }
    })

    .then(response => {

        if (!response.ok) {
            throw new Error("Notification request failed");
        }

        return response.json();

    })

    .then(data => {

        if (typeof data.unread === "undefined") {
            return;
        }

        const unread = Math.max(
            0,
            parseInt(data.unread, 10) || 0
        );

        const count = document.getElementById("messageCount");

        count.textContent = unread;

        count.style.display = unread > 0 ? "grid" : "none";


        let sidebarCount = document.getElementById(
            "sidebarMessageCount"
        );


        if (unread > 0) {

            if (!sidebarCount) {

                const messageLink = document.querySelector(
                    '.sidebar nav a[href="messages.php"]'
                );

                if (messageLink) {

                    sidebarCount = document.createElement("span");

                    sidebarCount.id = "sidebarMessageCount";

                    sidebarCount.className = "nav-badge";

                    messageLink.appendChild(sidebarCount);

                }

            }

            if (sidebarCount) {
                sidebarCount.textContent = unread;
            }

        } else if (sidebarCount) {

            sidebarCount.remove();

        }

    })

    .catch(error => {

        console.error("Notification error:", error);

    });

}


// INITIALIZE

updateNotifications();


// CHECK EVERY FIVE SECONDS

setInterval(updateNotifications, 5000);

</script>

</body>
</html>
