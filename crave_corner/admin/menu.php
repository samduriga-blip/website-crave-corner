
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
    die("Database connection failed. Please check config/database.php.");
}

$conn->set_charset("utf8mb4");

/* =========================================
   HELPER FUNCTIONS
========================================= */

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================================
   FETCH MENU ITEMS
========================================= */

$items = $conn->query("SELECT * FROM menu_items ORDER BY id DESC");

if (!$items) {
    die("Unable to load menu items. Please check your database.");
}

/* =========================================
   DASHBOARD STATISTICS
========================================= */

$totalItems = 0;
$availableItems = 0;
$unavailableItems = 0;
$totalStock = 0;

$result = $conn->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN stock > 0 THEN 1 ELSE 0 END), 0) AS available,
        COALESCE(SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END), 0) AS unavailable,
        COALESCE(SUM(stock), 0) AS total_stock
    FROM menu_items
");

if ($result) {
    $stats = $result->fetch_assoc();

    $totalItems = (int)$stats['total'];
    $availableItems = (int)$stats['available'];
    $unavailableItems = (int)$stats['unavailable'];
    $totalStock = (int)$stats['total_stock'];
}

$menuItems = [];

while ($item = $items->fetch_assoc()) {
    $menuItems[] = $item;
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
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Menu | CRAVE CORNER Admin</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

/* =========================================
   GLOBAL DESIGN
========================================= */

:root {
    --primary: #E87952;
    --primary-dark: #CC5C39;
    --primary-light: #FFF0E8;

    --dark: #201B26;
    --dark-2: #2C2533;
    --dark-3: #403548;

    --background: #F6F5F2;
    --white: #FFFFFF;

    --text: #29232F;
    --muted: #928B96;
    --border: #ECE8E4;

    --green: #29956B;
    --green-light: #E9F7EF;

    --red: #D45151;
    --red-light: #FCEDED;

    --blue: #507DB7;
    --blue-light: #EDF3FB;

    --gold: #C7984D;

    --shadow: 0 5px 25px rgba(35, 27, 42, .045);
    --radius: 17px;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--background);
    color: var(--text);
    min-height: 100vh;
}

button, input, select, textarea {
    font: inherit;
}

button {
    cursor: pointer;
}

a {
    color: inherit;
    text-decoration: none;
}

::-webkit-scrollbar {
    width: 7px;
    height: 7px;
}

::-webkit-scrollbar-thumb {
    background: #D7D0D7;
    border-radius: 20px;
}

/* =========================================
   ANIMATED BRAND LOGO
========================================= */

.brand {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 10px 8px 26px;
    border-bottom: 1px solid rgba(255,255,255,.09);
}

.brand-mark {
    width: 54px;
    height: 54px;
    position: relative;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border-radius: 17px;

    background: linear-gradient(
        145deg,
        #FFB98D,
        #E87952 55%,
        #B94D34
    );

    box-shadow:
        0 8px 25px rgba(232,121,82,.30),
        inset 0 1px 3px rgba(255,255,255,.5);

    animation: logoFloat 4s ease-in-out infinite;
    isolation: isolate;
}

.brand-mark::before {
    content: "";
    position: absolute;
    inset: -5px;
    border: 1px solid rgba(255,176,139,.65);
    border-radius: 21px;
    animation: logoRing 8s linear infinite;
}

.brand-mark::after {
    content: "";
    position: absolute;
    inset: -12px;
    border-radius: 25px;
    background: radial-gradient(
        circle,
        rgba(232,121,82,.27),
        transparent 70%
    );
    z-index: -1;
    animation: logoGlow 3s ease-in-out infinite;
}

.brand-mark svg {
    width: 35px;
    height: 35px;
    overflow: visible;
}

.logo-plate {
    transform-origin: center;
    animation: plateRotate 8s ease-in-out infinite;
}

.logo-utensils {
    transform-origin: center;
    animation: utensilMove 3s ease-in-out infinite;
}

.logo-spark {
    transform-origin: center;
    animation: sparkle 2s ease-in-out infinite;
}

.brand-name strong {
    display: block;
    font-family: 'Outfit', sans-serif;
    font-size: 17px;
    font-weight: 800;
    letter-spacing: .6px;
    color: white;
}

.brand-name small {
    display: block;
    margin-top: 5px;
    color: #F3AE91;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.8px;
}

@keyframes logoFloat {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-5px); }
}

@keyframes logoRing {
    from { transform: rotate(0); }
    to { transform: rotate(360deg); }
}

@keyframes logoGlow {
    0%, 100% { opacity: .4; transform: scale(.95); }
    50% { opacity: 1; transform: scale(1.08); }
}

@keyframes plateRotate {
    0%, 85%, 100% { transform: rotate(0); }
    92% { transform: rotate(8deg); }
}

@keyframes utensilMove {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-2px); }
}

@keyframes sparkle {
    0%, 100% { opacity: .5; transform: scale(.8); }
    50% { opacity: 1; transform: scale(1.2); }
}

/* =========================================
   SIDEBAR
========================================= */

.sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    width: 265px;
    background: linear-gradient(180deg, var(--dark), #29212E);
    color: white;
    z-index: 1000;
    display: flex;
    flex-direction: column;
    padding: 25px 18px 18px;
    transition: transform .3s ease;
}

.nav-heading {
    margin: 29px 12px 13px;
    color: #938898;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.8px;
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
    min-height: 47px;
    padding: 12px 14px;
    border-radius: 11px;
    color: #C5BBCB;
    font-size: 12px;
    font-weight: 700;
    transition: .25s ease;
}

.sidebar nav a:hover {
    color: white;
    background: rgba(255,255,255,.07);
    transform: translateX(3px);
}

.sidebar nav a.active {
    color: white;
    background: linear-gradient(110deg, #E87952, #C95A3B);
    box-shadow: 0 6px 17px rgba(232,121,82,.20);
}

.nav-icon {
    width: 23px;
    height: 23px;
    display: grid;
    place-items: center;
    font-size: 18px;
}

.sidebar-bottom {
    margin-top: auto;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 17px 8px;
    border-top: 1px solid rgba(255,255,255,.09);
}

.profile-avatar {
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    border-radius: 13px;
    display: grid;
    place-items: center;
    background: linear-gradient(145deg, #F29A72, #CC5B3A);
    color: white;
    font-family: 'Outfit', sans-serif;
    font-size: 16px;
    font-weight: 800;
}

.profile-info strong {
    display: block;
    color: white;
    font-size: 12px;
}

.profile-info small {
    display: block;
    margin-top: 5px;
    color: #A99EAF;
    font-size: 10px;
}

.logout {
    background: rgba(255,255,255,.045);
    color: #F3B2A0;
}

.logout:hover {
    background: rgba(232,121,82,.15);
    color: white;
}

/* =========================================
   MOBILE HEADER
========================================= */

.mobile-header {
    display: none;
    justify-content: space-between;
    align-items: center;
    padding: 13px 17px;
    background: var(--dark);
    color: white;
}

.mobile-brand {
    display: flex;
    align-items: center;
    gap: 12px;
    font-family: 'Outfit', sans-serif;
    font-weight: 800;
    font-size: 15px;
}

.mobile-brand .brand-mark {
    width: 43px;
    height: 43px;
    border-radius: 14px;
}

.mobile-brand .brand-mark svg {
    width: 28px;
    height: 28px;
}

.menu-toggle {
    width: 40px;
    height: 39px;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 10px;
    background: rgba(255,255,255,.08);
    color: white;
    font-size: 20px;
}

.sidebar-overlay {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 900;
    background: rgba(20,15,25,.6);
    backdrop-filter: blur(3px);
}

.sidebar-overlay.show {
    display: block;
}

/* =========================================
   MAIN CONTENT
========================================= */

.main {
    margin-left: 265px;
    padding: 32px 38px;
    min-height: 100vh;
    max-width: 1850px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 28px;
}

.breadcrumb {
    color: var(--muted);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.2px;
    text-transform: uppercase;
}

.page-title {
    margin-top: 7px;
    font-family: 'Outfit', sans-serif;
    font-size: 30px;
    font-weight: 800;
    letter-spacing: -.6px;
    color: var(--dark);
}

.page-description {
    margin-top: 7px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.6;
}

.admin-status {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 16px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 30px;
    box-shadow: var(--shadow);
    color: #625B69;
    font-size: 11px;
    font-weight: 800;
}

.status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #35A878;
    box-shadow: 0 0 0 4px #E6F5EC;
}

/* =========================================
   WELCOME BANNER
========================================= */

.welcome-banner {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    padding: 34px;
    margin-bottom: 32px;
    border-radius: 20px;
    color: white;

    background:
        radial-gradient(circle at 90% 15%, rgba(255,255,255,.12), transparent 23%),
        linear-gradient(115deg, #302633, #4A374C 65%, #704C4A);

    box-shadow: 0 12px 30px rgba(35,27,42,.12);
}

.welcome-banner::before {
    content: "";
    position: absolute;
    width: 280px;
    height: 280px;
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 50%;
    right: 5px;
    top: -170px;
}

.welcome-banner::after {
    content: "";
    position: absolute;
    width: 190px;
    height: 190px;
    border: 1px solid rgba(255,255,255,.07);
    border-radius: 50%;
    right: 85px;
    bottom: -135px;
}

.welcome-content {
    position: relative;
    z-index: 1;
}

.welcome-label {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    color: #FFB89A;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 13px;
}

.welcome-label::before {
    content: "";
    width: 20px;
    height: 2px;
    border-radius: 5px;
    background: var(--primary);
}

.welcome-banner h2 {
    font-family: 'Outfit', sans-serif;
    font-size: 25px;
    font-weight: 700;
    margin-bottom: 9px;
}

.welcome-banner p {
    max-width: 600px;
    color: #D9D0DC;
    font-size: 11px;
    line-height: 1.9;
}

.welcome-icon {
    position: relative;
    z-index: 1;
    width: 88px;
    height: 88px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border: 1px solid rgba(255,255,255,.15);
    border-radius: 25px;
    background: rgba(255,255,255,.09);
    font-size: 42px;
    animation: logoFloat 4s ease-in-out infinite;
}

/* =========================================
   SECTION HEADINGS
========================================= */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.section-heading h3 {
    font-family: 'Outfit', sans-serif;
    color: var(--dark);
    font-size: 18px;
}

.section-heading p {
    margin-top: 5px;
    color: var(--muted);
    font-size: 11px;
}

/* =========================================
   STATISTICS
========================================= */

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 31px;
}

.stat-card {
    position: relative;
    overflow: hidden;
    padding: 21px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    background: white;
    box-shadow: var(--shadow);
    transition: .25s ease;
}

.stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 13px 28px rgba(35,27,42,.09);
}

.stat-card::after {
    content: "";
    position: absolute;
    width: 75px;
    height: 75px;
    right: -30px;
    bottom: -40px;
    border-radius: 50%;
    background: rgba(232,121,82,.045);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 18px;
}

.stat-label {
    color: #89808D;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .8px;
}

.stat-icon {
    width: 42px;
    height: 42px;
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 19px;
}

.orange-icon {
    background: #FFF0E8;
    color: var(--primary-dark);
}

.green-icon {
    background: var(--green-light);
    color: var(--green);
}

.red-icon {
    background: var(--red-light);
    color: var(--red);
}

.blue-icon {
    background: var(--blue-light);
    color: var(--blue);
}

.stat-card h2 {
    font-family: 'Outfit', sans-serif;
    font-size: 30px;
    font-weight: 800;
    color: var(--dark);
}

.stat-card p {
    margin-top: 5px;
    color: var(--muted);
    font-size: 10px;
}

/* =========================================
   PANELS
========================================= */

.panel {
    padding: 26px;
    margin-bottom: 24px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    background: white;
    box-shadow: var(--shadow);
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 23px;
}

.panel-heading h2 {
    font-family: 'Outfit', sans-serif;
    font-size: 19px;
    color: var(--dark);
}

.panel-heading p {
    margin-top: 6px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.6;
}

.product-count {
    padding: 9px 13px;
    border-radius: 9px;
    border: 1px solid #F4DDD3;
    background: var(--primary-light);
    color: var(--primary-dark);
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

/* =========================================
   FORM DESIGN
========================================= */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    color: #5F5665;
    font-size: 11px;
    font-weight: 800;
}

input, select, textarea {
    width: 100%;
    min-width: 0;
    padding: 13px 14px;
    border: 1px solid #E8E2DC;
    border-radius: 10px;
    background: #FCFBFA;
    color: var(--text);
    font-size: 12px;
    outline: none;
    transition: .2s ease;
}

input:focus,
select:focus,
textarea:focus {
    border-color: var(--primary);
    background: white;
    box-shadow: 0 0 0 4px rgba(232,121,82,.11);
}

input::placeholder,
textarea::placeholder {
    color: #AAA2AC;
}

textarea {
    min-height: 100px;
    resize: vertical;
    line-height: 1.7;
}

.form-help {
    color: var(--muted);
    font-size: 10px;
    line-height: 1.5;
}

/* =========================================
   BUTTONS
========================================= */

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 11px 18px;
    border: none;
    border-radius: 10px;
    background: linear-gradient(110deg, #E87952, #CE5D3D);
    color: white;
    font-size: 11px;
    font-weight: 800;
    box-shadow: 0 5px 13px rgba(201,93,60,.14);
    transition: .2s ease;
}

.btn:hover {
    transform: translateY(-2px);
    background: linear-gradient(110deg, #D96A46, #B94E32);
    box-shadow: 0 7px 17px rgba(201,93,60,.22);
}

.btn-secondary {
    background: #F0ECE9;
    color: #625968;
    box-shadow: none;
}

.btn-secondary:hover {
    background: #E5DFD9;
    color: var(--dark);
    box-shadow: none;
}

.btn-blue {
    background: var(--blue);
    box-shadow: none;
}

.btn-blue:hover {
    background: #3E699F;
    box-shadow: none;
}

/* =========================================
   SEARCH AND FILTER
========================================= */

.toolbar {
    display: flex;
    align-items: center;
    gap: 11px;
    margin-bottom: 19px;
}

.search-box {
    position: relative;
    flex: 1;
    min-width: 180px;
}

.search-box input {
    height: 44px;
    padding-left: 42px;
    background: #FCFAF8;
}

.search-icon {
    position: absolute;
    top: 50%;
    left: 14px;
    transform: translateY(-50%);
    color: #968C99;
    font-size: 20px;
    pointer-events: none;
}

.toolbar select {
    width: 180px;
    height: 44px;
    background: #FCFAF8;
}

/* =========================================
   INVENTORY TABLE
========================================= */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
    border: 1px solid var(--border);
    border-radius: 13px;
}

table {
    width: 100%;
    min-width: 970px;
    border-collapse: collapse;
}

thead {
    background: #F8F5F2;
}

th {
    padding: 16px 13px;
    color: #827987;
    font-size: 9px;
    font-weight: 800;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: .8px;
    white-space: nowrap;
}

td {
    padding: 14px 13px;
    border-top: 1px solid #F0ECE7;
    font-size: 11px;
    vertical-align: middle;
}

tbody tr {
    transition: background .2s ease;
}

tbody tr:hover {
    background: #FFFAF7;
}

.item-cell {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 190px;
}

.item-image,
.item-placeholder {
    width: 49px;
    height: 49px;
    flex-shrink: 0;
    border: 1px solid #EEE8E2;
    border-radius: 12px;
    object-fit: cover;
    background: #F6F1EB;
}

.item-placeholder {
    display: grid;
    place-items: center;
    font-size: 20px;
}

.item-name {
    color: var(--dark);
    font-size: 11px;
    font-weight: 800;
}

.item-description {
    max-width: 180px;
    margin-top: 4px;
    color: #99909B;
    font-size: 10px;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.category-tag {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 7px;
    background: #F2EEF3;
    color: #6F6377;
    font-size: 10px;
    font-weight: 800;
}

.price {
    color: var(--dark);
    font-weight: 800;
    white-space: nowrap;
}

.stock-number {
    color: #5B5262;
    font-weight: 800;
}

.available,
.unavailable {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

.available {
    background: var(--green-light);
    color: var(--green);
}

.unavailable {
    background: var(--red-light);
    color: var(--red);
}

.available::before,
.unavailable::before {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

/* =========================================
   STOCK UPDATE
========================================= */

.stock-form {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 150px;
}

.stock-form input {
    width: 65px;
    height: 35px;
    padding: 6px 8px;
}

.stock-form .btn {
    min-height: 35px;
    padding: 7px 10px;
    font-size: 10px;
}

/* =========================================
   ACTION BUTTONS
========================================= */

.action-buttons {
    display: flex;
    align-items: center;
    gap: 6px;
}

.action-buttons form {
    margin: 0;
}

.edit-btn,
.delete-btn {
    padding: 8px 11px;
    border: 0;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 800;
    transition: .2s ease;
}

.edit-btn {
    background: var(--blue-light);
    color: var(--blue);
}

.edit-btn:hover {
    background: var(--blue);
    color: white;
}

.delete-btn {
    background: var(--red-light);
    color: var(--red);
}

.delete-btn:hover {
    background: var(--red);
    color: white;
}

/* =========================================
   EMPTY STATE
========================================= */

.empty {
    text-align: center;
    padding: 45px 20px;
}

.empty-icon {
    width: 60px;
    height: 60px;
    margin: 0 auto 14px;
    display: grid;
    place-items: center;
    border-radius: 18px;
    background: var(--primary-light);
    color: var(--primary-dark);
    font-size: 26px;
}

.empty h3 {
    font-family: 'Outfit', sans-serif;
    color: var(--dark);
    font-size: 18px;
    margin-bottom: 7px;
}

.empty p {
    color: var(--muted);
    font-size: 11px;
}

/* =========================================
   EDIT MODAL
========================================= */

.modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 2000;
    padding: 20px;
    overflow-y: auto;
    background: rgba(27,21,35,.65);
    backdrop-filter: blur(5px);
}

.modal.show {
    display: block;
}

.modal-content {
    width: 100%;
    max-width: 630px;
    margin: 45px auto;
    padding: 28px;
    border-radius: 19px;
    background: white;
    box-shadow: 0 22px 65px rgba(0,0,0,.22);
    animation: modalIn .25s ease;
}

@keyframes modalIn {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    margin-bottom: 25px;
}

.modal-header h2 {
    font-family: 'Outfit', sans-serif;
    color: var(--dark);
    font-size: 22px;
}

.modal-header p {
    margin-top: 5px;
    color: var(--muted);
    font-size: 11px;
}

.close-btn {
    width: 37px;
    height: 37px;
    flex-shrink: 0;
    border: none;
    border-radius: 10px;
    background: #F2EEEB;
    color: #655B69;
    font-size: 23px;
    transition: .2s;
}

.close-btn:hover {
    background: var(--red-light);
    color: var(--red);
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 8px;
}

/* =========================================
   FOOTER
========================================= */

.footer {
    padding: 23px 5px 5px;
    color: #A39AA4;
    font-size: 10px;
    text-align: center;
}

/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 1250px) {
    .main {
        padding: 28px 24px;
    }

    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 950px) {
    .sidebar {
        width: 245px;
    }

    .main {
        margin-left: 245px;
        padding: 25px 18px;
    }

    .welcome-banner {
        padding: 27px;
    }
}

@media (max-width: 680px) {
    .mobile-header {
        display: flex;
    }

    .sidebar {
        width: 275px;
        max-width: 86%;
        transform: translateX(-105%);
        box-shadow: 12px 0 35px rgba(0,0,0,.2);
    }

    .sidebar.open {
        transform: translateX(0);
    }

    .main {
        margin-left: 0;
        padding: 22px 13px 28px;
    }

    .topbar {
        align-items: flex-start;
        margin-bottom: 20px;
    }

    .page-title {
        font-size: 25px;
    }

    .admin-status {
        display: none;
    }

    .welcome-banner {
        padding: 23px 19px;
        border-radius: 16px;
    }

    .welcome-banner h2 {
        font-size: 20px;
    }

    .welcome-banner p {
        font-size: 10px;
    }

    .welcome-icon {
        width: 59px;
        height: 59px;
        border-radius: 17px;
        font-size: 28px;
    }

    .stats {
        gap: 10px;
        margin-bottom: 23px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-card h2 {
        font-size: 25px;
    }

    .stat-icon {
        width: 36px;
        height: 36px;
        font-size: 16px;
    }

    .panel {
        padding: 19px 14px;
        margin-bottom: 17px;
    }

    .panel-heading {
        align-items: flex-start;
    }

    .panel-heading h2 {
        font-size: 16px;
    }

    .form-grid {
        grid-template-columns: 1fr;
        gap: 15px;
    }

    .form-group.full {
        grid-column: auto;
    }

    .toolbar {
        flex-direction: column;
        align-items: stretch;
    }

    .search-box,
    .toolbar select {
        width: 100%;
    }

    .modal {
        padding: 12px;
    }

    .modal-content {
        padding: 21px 15px;
        margin: 18px auto;
    }
}

@media (max-width: 390px) {
    .main {
        padding-left: 10px;
        padding-right: 10px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .welcome-icon {
        display: none;
    }

    .welcome-banner {
        padding: 21px 17px;
    }

    .panel-heading {
        flex-wrap: wrap;
    }

    .page-title {
        font-size: 23px;
    }
}

/* =========================================
   ACCESSIBILITY
========================================= */

@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation-duration: .01ms !important;
        transition-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}

</style>
</head>

<body>

<!-- =========================================
     REUSABLE BRAND LOGO
========================================= -->

<?php
$brandLogo = '
<span class="brand-mark">
    <svg viewBox="0 0 48 48" fill="none"
         xmlns="http://www.w3.org/2000/svg">

        <g class="logo-plate">
            <circle cx="24" cy="24" r="18"
                    stroke="white" stroke-width="1.8"/>
            <circle cx="24" cy="24" r="14"
                    stroke="white" stroke-width="1.2"
                    opacity=".65"/>
            <circle cx="24" cy="24" r="2" fill="white"/>
        </g>

        <g class="logo-utensils"
           stroke="white" stroke-width="2"
           stroke-linecap="round" stroke-linejoin="round">

            <path d="M15 9V18"/>
            <path d="M11.5 9V14"/>
            <path d="M18.5 9V14"/>
            <path d="M11.5 14C11.5 17 13 18.5 15 18.5"/>
            <path d="M15 18.5V31"/>
            <path d="M33 9C29 9 28 13 28 17C28 20 30 22 33 22C36 22 38 20 38 17C38 13 37 9 33 9Z"/>
            <path d="M33 22V36"/>
        </g>

        <path class="logo-spark"
              d="M37 5V9M35 7H39"
              stroke="#FFF4D8"
              stroke-width="1.7"
              stroke-linecap="round"/>
    </svg>
</span>
';
?>

<!-- =========================================
     MOBILE HEADER
========================================= -->

<header class="mobile-header">

    <div class="mobile-brand">

        <?= $brandLogo ?>

        CRAVE CORNER

    </div>

    <button
        class="menu-toggle"
        id="menuToggle"
        onclick="toggleSidebar()"
        aria-label="Toggle navigation"
        aria-expanded="false"
    >
        ☰
    </button>

</header>

<div
    class="sidebar-overlay"
    id="sidebarOverlay"
    onclick="closeSidebar()"
></div>

<!-- =========================================
     SIDEBAR
========================================= -->

<aside class="sidebar" id="sidebar">

    <div class="brand">

        <?= $brandLogo ?>

        <div class="brand-name">
            <strong>CRAVE CORNER</strong>
            <small>Restaurant Admin</small>
        </div>

    </div>

    <div class="nav-heading">MAIN MENU</div>

    <nav>

        <a href="dashboard.php">
            <span class="nav-icon">▦</span>
            Dashboard
        </a>

        <a href="menu.php" class="active" aria-current="page">
            <span class="nav-icon">♨</span>
            Manage Menu
        </a>

        <a href="orders.php">
            <span class="nav-icon">▣</span>
            Customer Orders
        </a>

        <a href="messages.php">
            <span class="nav-icon">✉</span>
            Customer Messages
        </a>

    </nav>

    <div class="sidebar-bottom">

        <div class="nav-heading">ACCOUNT</div>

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

<!-- =========================================
     MAIN CONTENT
========================================= -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar">

        <div>

            <div class="breadcrumb">
                Restaurant Management / Menu
            </div>

            <h1 class="page-title">
                Manage Menu
            </h1>

            <p class="page-description">
                Organize your products, manage prices, and monitor inventory.
            </p>

        </div>

        <div class="admin-status">
            <span class="status-dot"></span>
            Administrator
        </div>

    </header>

    <!-- WELCOME BANNER -->

    <section class="welcome-banner">

        <div class="welcome-content">

            <span class="welcome-label">
                MENU MANAGEMENT CENTER
            </span>

            <h2>
                Welcome to Your Menu Workspace!
            </h2>

            <p>
                Manage your restaurant products with ease.
                Add new food and drinks, update prices, monitor inventory,
                and keep your customer menu organized and accurate.
            </p>

        </div>

        <div class="welcome-icon">
            🍽️
        </div>

    </section>

    <!-- STATISTICS -->

    <div class="section-heading">

        <div>
            <h3>Inventory Overview</h3>
            <p>Monitor your restaurant products and stock.</p>
        </div>

    </div>

    <section class="stats">

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">TOTAL MENU ITEMS</span>
                <div class="stat-icon orange-icon">🍔</div>
            </div>

            <h2><?= number_format($totalItems) ?></h2>

            <p>All registered products</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">AVAILABLE ITEMS</span>
                <div class="stat-icon green-icon">✓</div>
            </div>

            <h2><?= number_format($availableItems) ?></h2>

            <p>Products currently in stock</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">OUT OF STOCK</span>
                <div class="stat-icon red-icon">!</div>
            </div>

            <h2><?= number_format($unavailableItems) ?></h2>

            <p>Products needing restocking</p>

        </div>

        <div class="stat-card">

            <div class="stat-top">
                <span class="stat-label">TOTAL STOCK</span>
                <div class="stat-icon blue-icon">▣</div>
            </div>

            <h2><?= number_format($totalStock) ?></h2>

            <p>Total product quantities</p>

        </div>

    </section>

    <!-- ADD MENU ITEM -->

    <section class="panel" id="addProduct">

        <div class="panel-heading">

            <div>
                <h2>＋ Add New Menu Item</h2>
                <p>
                    Add a new food or drink product to your restaurant.
                </p>
            </div>

        </div>

        <form action="save_menu.php" method="POST">

            <input type="hidden" name="action" value="add">

            <div class="form-grid">

                <div class="form-group">

                    <label for="productName">
                        Food or Drink Name *
                    </label>

                    <input
                        type="text"
                        id="productName"
                        name="name"
                        placeholder="Example: Chicken Burger"
                        maxlength="150"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="productCategory">
                        Product Category *
                    </label>

                    <select
                        id="productCategory"
                        name="category"
                        required
                    >
                        <option value="Meals">Meals</option>
                        <option value="Snacks">Snacks</option>
                        <option value="Drinks">Drinks</option>
                    </select>

                </div>

                <div class="form-group">

                    <label for="productPrice">
                        Price (₱) *
                    </label>

                    <input
                        type="number"
                        id="productPrice"
                        name="price"
                        placeholder="0.00"
                        min="0.01"
                        step="0.01"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="productStock">
                        Initial Stock Quantity *
                    </label>

                    <input
                        type="number"
                        id="productStock"
                        name="stock"
                        min="0"
                        value="10"
                        required
                    >

                </div>

                <div class="form-group full">

                    <label for="productDescription">
                        Product Description
                    </label>

                    <textarea
                        id="productDescription"
                        name="description"
                        placeholder="Write a short and attractive product description..."
                    ></textarea>

                </div>

                <div class="form-group full">

                    <label for="productImage">
                        Product Image URL
                    </label>

                    <input
                        type="url"
                        id="productImage"
                        name="image"
                        placeholder="https://example.com/image.jpg"
                    >

                    <span class="form-help">
                        Paste the online image URL of your product.
                    </span>

                </div>

                <div class="form-group full">

                    <button type="submit" class="btn">
                        ＋ Add Menu Item
                    </button>

                </div>

            </div>

        </form>

    </section>

    <!-- MENU INVENTORY -->

    <section class="panel">

        <div class="panel-heading">

            <div>
                <h2>Menu Inventory</h2>
                <p>
                    Search, filter, edit, delete, and update your products.
                </p>
            </div>

            <span class="product-count">
                <?= number_format($totalItems) ?> Products
            </span>

        </div>

        <!-- SEARCH AND FILTER -->

        <div class="toolbar">

            <div class="search-box">

                <span class="search-icon">⌕</span>

                <input
                    type="search"
                    id="search"
                    placeholder="Search product name..."
                    aria-label="Search menu items"
                >

            </div>

            <select id="categoryFilter" aria-label="Filter by category">

                <option value="">All Categories</option>
                <option value="Meals">Meals</option>
                <option value="Snacks">Snacks</option>
                <option value="Drinks">Drinks</option>

            </select>

            <select id="stockFilter" aria-label="Filter by availability">

                <option value="">All Availability</option>
                <option value="available">Available</option>
                <option value="unavailable">Out of Stock</option>

            </select>

        </div>

        <!-- INVENTORY TABLE -->

        <div class="table-wrapper">

            <table id="menuTable">

                <thead>

                    <tr>
                        <th>Product</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Availability</th>
                        <th>Update Stock</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($menuItems as $item): ?>

                    <?php

                    $isAvailable = (int)$item['stock'] > 0;
                    $image = trim((string)($item['image'] ?? ''));

                    $itemData = [
                        "id" => (int)$item["id"],
                        "name" => $item["name"],
                        "description" => $item["description"] ?? "",
                        "category" => $item["category"],
                        "price" => $item["price"],
                        "image" => $item["image"] ?? ""
                    ];

                    $jsonItem = htmlspecialchars(
                        json_encode(
                            $itemData,
                            JSON_HEX_APOS |
                            JSON_HEX_QUOT |
                            JSON_HEX_TAG |
                            JSON_HEX_AMP
                        ),
                        ENT_QUOTES,
                        'UTF-8'
                    );

                    ?>

                    <tr
                        data-name="<?= e(strtolower($item['name'])) ?>"
                        data-category="<?= e($item['category']) ?>"
                        data-stock="<?= $isAvailable ? 'available' : 'unavailable' ?>"
                    >

                        <td>

                            <div class="item-cell">

                                <?php if ($image !== ''): ?>

                                    <img
                                        src="<?= e($image) ?>"
                                        alt="<?= e($item['name']) ?>"
                                        class="item-image"
                                        loading="lazy"
                                        onerror="this.style.display='none';this.nextElementSibling.style.display='grid';"
                                    >

                                    <div
                                        class="item-placeholder"
                                        style="display:none;"
                                    >
                                        🍽️
                                    </div>

                                <?php else: ?>

                                    <div class="item-placeholder">
                                        🍽️
                                    </div>

                                <?php endif; ?>

                                <div>

                                    <div class="item-name">
                                        <?= e($item['name']) ?>
                                    </div>

                                    <div class="item-description">
                                        <?= e($item['description'] ?? 'No description') ?>
                                    </div>

                                </div>

                            </div>

                        </td>

                        <td>
                            <span class="category-tag">
                                <?= e($item['category']) ?>
                            </span>
                        </td>

                        <td>
                            <span class="price">
                                ₱<?= number_format((float)$item['price'], 2) ?>
                            </span>
                        </td>

                        <td>
                            <span class="stock-number">
                                <?= number_format((int)$item['stock']) ?>
                            </span>
                        </td>

                        <td>

                            <?php if ($isAvailable): ?>

                                <span class="available">
                                    Available
                                </span>

                            <?php else: ?>

                                <span class="unavailable">
                                    Out of Stock
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>

                            <form
                                action="save_menu.php"
                                method="POST"
                                class="stock-form"
                            >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int)$item['id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="update_stock"
                                >

                                <input
                                    type="number"
                                    name="stock"
                                    min="0"
                                    value="<?= (int)$item['stock'] ?>"
                                    required
                                    aria-label="Stock quantity"
                                >

                                <button type="submit" class="btn btn-blue">
                                    Update
                                </button>

                            </form>

                        </td>

                        <td>

                            <div class="action-buttons">

                                <button
                                    type="button"
                                    class="edit-btn"
                                    onclick="editItem(<?= $jsonItem ?>)"
                                >
                                    Edit
                                </button>

                                <form
                                    action="save_menu.php"
                                    method="POST"
                                    data-confirm="Are you sure you want to delete <?= e($item['name']) ?>?"
                                    onsubmit="return confirm(this.dataset.confirm);"
                                >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$item['id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete"
                                    >

                                    <button
                                        type="submit"
                                        class="delete-btn"
                                    >
                                        Delete
                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <!-- EMPTY SEARCH RESULT -->

        <div
            class="empty"
            id="emptyMessage"
            style="display:none;"
        >

            <div class="empty-icon">⌕</div>

            <h3>No Menu Items Found</h3>

            <p>
                Try another product name or change your filters.
            </p>

        </div>

    </section>

    <!-- FOOTER -->

    <footer class="footer">
        © <?= date('Y') ?> CRAVE CORNER. All Rights Reserved.
        <br>
        <span style="display:inline-block;margin-top:5px;">
            Restaurant Management System
        </span>
    </footer>

</main>

<!-- =========================================
     EDIT MENU MODAL
========================================= -->

<div
    class="modal"
    id="editModal"
    aria-hidden="true"
>

    <div class="modal-content">

        <div class="modal-header">

            <div>
                <h2>Edit Menu Item</h2>
                <p>Update your product information below.</p>
            </div>

            <button
                type="button"
                class="close-btn"
                onclick="closeModal()"
                aria-label="Close edit window"
            >
                &times;
            </button>

        </div>

        <form action="save_menu.php" method="POST">

            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="editId">

            <div class="form-grid">

                <div class="form-group">

                    <label for="editName">
                        Product Name *
                    </label>

                    <input
                        type="text"
                        name="name"
                        id="editName"
                        maxlength="150"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="editCategory">
                        Category *
                    </label>

                    <select
                        name="category"
                        id="editCategory"
                        required
                    >
                        <option value="Meals">Meals</option>
                        <option value="Snacks">Snacks</option>
                        <option value="Drinks">Drinks</option>
                    </select>

                </div>

                <div class="form-group">

                    <label for="editPrice">
                        Price (₱) *
                    </label>

                    <input
                        type="number"
                        name="price"
                        id="editPrice"
                        min="0.01"
                        step="0.01"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="editImage">
                        Image URL
                    </label>

                    <input
                        type="url"
                        name="image"
                        id="editImage"
                    >

                </div>

                <div class="form-group full">

                    <label for="editDescription">
                        Description
                    </label>

                    <textarea
                        name="description"
                        id="editDescription"
                    ></textarea>

                </div>

                <div class="form-group full">

                    <div class="modal-actions">

                        <button
                            type="button"
                            class="btn btn-secondary"
                            onclick="closeModal()"
                        >
                            Cancel
                        </button>

                        <button type="submit" class="btn">
                            Save Changes
                        </button>

                    </div>

                </div>

            </div>

        </form>

    </div>

</div>

<!-- =========================================
     JAVASCRIPT
========================================= -->

<script>

/* =========================================
   MOBILE SIDEBAR
========================================= */

const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('sidebarOverlay');
const menuToggle = document.getElementById('menuToggle');

function toggleSidebar() {

    const isOpen = sidebar.classList.contains('open');

    if (isOpen) {
        closeSidebar();
    } else {

        sidebar.classList.add('open');
        overlay.classList.add('show');

        menuToggle.setAttribute('aria-expanded', 'true');

        document.body.style.overflow = 'hidden';

    }

}

function closeSidebar() {

    sidebar.classList.remove('open');
    overlay.classList.remove('show');

    menuToggle.setAttribute('aria-expanded', 'false');

    document.body.style.overflow = '';

}

document.querySelectorAll(
    '.sidebar nav a, .sidebar .logout'
).forEach(link => {

    link.addEventListener('click', closeSidebar);

});

/* =========================================
   SEARCH AND FILTER
========================================= */

const search = document.getElementById('search');
const categoryFilter = document.getElementById('categoryFilter');
const stockFilter = document.getElementById('stockFilter');

const rows = document.querySelectorAll('#menuTable tbody tr');

const emptyMessage = document.getElementById('emptyMessage');

function filterItems() {

    const searchValue = search.value.toLowerCase().trim();
    const categoryValue = categoryFilter.value;
    const stockValue = stockFilter.value;

    let visible = 0;

    rows.forEach(row => {

        const name = row.dataset.name || '';
        const category = row.dataset.category || '';
        const stock = row.dataset.stock || '';

        const matches =
            name.includes(searchValue) &&
            (!categoryValue || category === categoryValue) &&
            (!stockValue || stock === stockValue);

        row.style.display = matches ? '' : 'none';

        if (matches) {
            visible++;
        }

    });

    emptyMessage.style.display = visible === 0 ? 'block' : 'none';

}

search.addEventListener('input', filterItems);

categoryFilter.addEventListener('change', filterItems);

stockFilter.addEventListener('change', filterItems);

/* =========================================
   EDIT MENU ITEM
========================================= */

function editItem(item) {

    document.getElementById('editId').value = item.id;

    document.getElementById('editName').value =
        item.name || '';

    document.getElementById('editDescription').value =
        item.description || '';

    document.getElementById('editCategory').value =
        item.category || 'Meals';

    document.getElementById('editPrice').value =
        item.price || '';

    document.getElementById('editImage').value =
        item.image || '';

    const modal = document.getElementById('editModal');

    modal.classList.add('show');

    modal.setAttribute('aria-hidden', 'false');

    document.body.style.overflow = 'hidden';

    document.getElementById('editName').focus();

}

/* =========================================
   CLOSE EDIT MODAL
========================================= */

function closeModal() {

    const modal = document.getElementById('editModal');

    modal.classList.remove('show');

    modal.setAttribute('aria-hidden', 'true');

    document.body.style.overflow = '';

}

/* CLOSE WHEN CLICKING OUTSIDE */

document.getElementById('editModal').addEventListener(
    'click',
    function(event) {

        if (event.target === this) {
            closeModal();
        }

    }
);

/* =========================================
   KEYBOARD CONTROLS
========================================= */

document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {

        closeModal();
        closeSidebar();

    }

});

</script>

</body>
</html>
