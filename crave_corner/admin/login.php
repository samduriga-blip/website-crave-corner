
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../config/database.php";

$error = "";

// Redirect if admin is already logged in
if (!empty($_SESSION['admin'])) {
    header("Location: dashboard.php");
    exit;
}

// Process login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === "admin" && $password === "admin123") {

        session_regenerate_id(true);

        $_SESSION['admin'] = true;

        header("Location: dashboard.php");
        exit;

    } else {
        $error = "Incorrect username or password. Please try again.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#21150f">

<title>CRAVE CORNER | Admin Portal</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --orange: #e87924;
    --orange-dark: #bd5c12;
    --dark: #21150f;
    --dark-soft: #302017;
    --cream: #fffaf4;
    --white: #ffffff;
    --gray: #95877e;
    --border: #eee3d8;
    --red: #b42318;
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
    min-height: 100vh;
    min-height: 100dvh;
    font-family: 'DM Sans', sans-serif;
    background: var(--dark);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 25px;
    overflow-x: hidden;
    position: relative;
}

/* ===================================
   BACKGROUND DESIGN
=================================== */

.background-glow {
    position: fixed;
    width: 480px;
    height: 480px;
    border-radius: 50%;
    filter: blur(110px);
    opacity: .25;
    pointer-events: none;
}

.glow-one {
    background: var(--orange);
    top: -220px;
    left: -150px;
}

.glow-two {
    background: #a94713;
    bottom: -250px;
    right: -150px;
}

.background-pattern {
    position: fixed;
    inset: 0;
    pointer-events: none;
    opacity: .07;
    background-image:
        radial-gradient(#ffffff 1px, transparent 1px);
    background-size: 28px 28px;
}

/* ===================================
   MAIN LAYOUT
=================================== */

.login-wrapper {
    width: 100%;
    max-width: 1050px;
    min-height: 620px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    position: relative;
    z-index: 2;
    background: var(--white);
    border-radius: 25px;
    overflow: hidden;
    box-shadow: 0 30px 90px rgba(0,0,0,.35);
    animation: appear .8s ease both;
}

@keyframes appear {
    from {
        opacity: 0;
        transform: translateY(25px) scale(.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

/* ===================================
   LEFT BRAND PANEL
=================================== */

.brand-panel {
    position: relative;
    background:
        linear-gradient(145deg, rgba(33,21,15,.93), rgba(65,34,17,.96)),
        url('https://images.unsplash.com/photo-1559339352-11d035aa65de?w=1200');
    background-size: cover;
    background-position: center;
    padding: 55px 45px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    color: white;
    overflow: hidden;
}

.brand-panel::before {
    content: "";
    position: absolute;
    width: 330px;
    height: 330px;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 50%;
    right: -140px;
    top: -100px;
}

.brand-panel::after {
    content: "";
    position: absolute;
    width: 260px;
    height: 260px;
    border: 1px solid rgba(255,255,255,.10);
    border-radius: 50%;
    left: -130px;
    bottom: -110px;
}

.brand-content,
.brand-footer {
    position: relative;
    z-index: 2;
}

/* Animated logo */

.logo-area {
    display: flex;
    align-items: center;
    gap: 17px;
    margin-bottom: 65px;
}

.logo-animation {
    width: 75px;
    height: 75px;
    min-width: 75px;
    border-radius: 23px;
    background: linear-gradient(145deg, #ffae57, var(--orange-dark));
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    box-shadow: 0 10px 30px rgba(232,121,36,.35);
    animation: logoFloat 3s ease-in-out infinite;
}

.logo-animation::before {
    content: "";
    position: absolute;
    inset: -7px;
    border: 2px solid rgba(255,166,91,.5);
    border-radius: 28px;
    animation: logoPulse 2.5s ease-out infinite;
}

.logo-animation svg {
    width: 43px;
    height: 43px;
    stroke: white;
    stroke-width: 2;
    fill: none;
    stroke-linecap: round;
    stroke-linejoin: round;
    animation: logoRotate 8s ease-in-out infinite;
}

@keyframes logoFloat {
    0%, 100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-8px);
    }
}

@keyframes logoPulse {
    0% {
        transform: scale(1);
        opacity: .8;
    }
    100% {
        transform: scale(1.25);
        opacity: 0;
    }
}

@keyframes logoRotate {
    0%, 100% {
        transform: rotate(0deg);
    }
    50% {
        transform: rotate(8deg);
    }
}

.brand-name h1 {
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    letter-spacing: 1px;
    line-height: 1.1;
}

.brand-name span {
    display: block;
    color: #ffb36d;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 3px;
    margin-top: 7px;
}

.brand-heading {
    font-family: 'Playfair Display', serif;
    font-size: clamp(32px, 4vw, 43px);
    line-height: 1.2;
    margin-bottom: 20px;
}

.brand-heading span {
    color: #ffad62;
}

.brand-description {
    color: rgba(255,255,255,.72);
    line-height: 1.8;
    font-size: 14px;
    max-width: 350px;
}

.brand-features {
    margin-top: 35px;
    display: flex;
    flex-direction: column;
    gap: 17px;
}

.brand-feature {
    display: flex;
    align-items: center;
    gap: 12px;
    color: rgba(255,255,255,.88);
    font-size: 13px;
}

.feature-icon {
    width: 30px;
    height: 30px;
    border-radius: 9px;
    background: rgba(255,255,255,.12);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #ffb36d;
    font-weight: 800;
}

.brand-footer {
    color: rgba(255,255,255,.48);
    font-size: 11px;
    margin-top: 45px;
    border-top: 1px solid rgba(255,255,255,.12);
    padding-top: 20px;
}

/* ===================================
   RIGHT LOGIN PANEL
=================================== */

.login-panel {
    padding: 65px 55px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    background: #fff;
}

.login-top {
    margin-bottom: 35px;
}

.admin-label {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #fff2e7;
    color: var(--orange-dark);
    padding: 8px 13px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1px;
    margin-bottom: 20px;
}

.status-dot {
    width: 7px;
    height: 7px;
    background: #22a06b;
    border-radius: 50%;
    box-shadow: 0 0 0 4px rgba(34,160,107,.12);
}

.login-top h2 {
    color: var(--dark);
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    margin-bottom: 10px;
}

.login-top p {
    color: var(--gray);
    font-size: 13px;
    line-height: 1.7;
}

/* Error message */

.error-message {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    background: #fff0ef;
    border: 1px solid #ffd5d1;
    color: var(--red);
    padding: 13px 15px;
    border-radius: 12px;
    font-size: 12px;
    line-height: 1.5;
    margin-bottom: 22px;
    animation: shake .35s ease;
}

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
}

/* Form */

.form-group {
    margin-bottom: 22px;
}

.form-group label {
    display: block;
    color: #35271f;
    font-size: 12px;
    font-weight: 800;
    margin-bottom: 9px;
}

.input-wrapper {
    position: relative;
}

.input-wrapper input {
    width: 100%;
    height: 54px;
    border: 1px solid var(--border);
    background: #fffdfb;
    border-radius: 11px;
    padding: 0 45px 0 45px;
    outline: none;
    font-family: inherit;
    font-size: 14px;
    color: var(--dark);
    transition: .25s ease;
}

.input-wrapper input:focus {
    border-color: var(--orange);
    background: white;
    box-shadow: 0 0 0 4px rgba(232,121,36,.10);
}

.input-icon {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #a99a8e;
    width: 18px;
    height: 18px;
    pointer-events: none;
}

.toggle-password {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: #8f8177;
    cursor: pointer;
    padding: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 7px;
}

.toggle-password:hover {
    background: #fff1e5;
    color: var(--orange-dark);
}

.toggle-password svg {
    width: 19px;
    height: 19px;
}

/* Login button */

.login-button {
    width: 100%;
    min-height: 55px;
    border: none;
    border-radius: 11px;
    background: linear-gradient(110deg, var(--orange), var(--orange-dark));
    color: white;
    font-family: inherit;
    font-size: 14px;
    font-weight: 800;
    letter-spacing: .7px;
    cursor: pointer;
    margin-top: 5px;
    position: relative;
    overflow: hidden;
    transition: .3s ease;
    box-shadow: 0 8px 20px rgba(232,121,36,.23);
}

.login-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 25px rgba(232,121,36,.32);
}

.login-button:active {
    transform: translateY(0);
}

.login-button::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 60%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,.25), transparent);
    transform: skewX(-20deg);
    transition: .6s;
}

.login-button:hover::before {
    left: 150%;
}

.button-content {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}

.login-button svg {
    width: 18px;
    height: 18px;
}

/* Back link */

.back-link {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    color: #8b7c71;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    margin-top: 27px;
    transition: .2s;
}

.back-link:hover {
    color: var(--orange-dark);
}

.back-link svg {
    width: 16px;
    height: 16px;
}

.security-note {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    margin-top: 35px;
    color: #a99d94;
    font-size: 10px;
}

.security-note svg {
    width: 14px;
    height: 14px;
    color: #22a06b;
}

/* ===================================
   RESPONSIVE DESIGN
=================================== */

@media (max-width: 850px) {
    body {
        padding: 20px;
    }

    .login-wrapper {
        max-width: 520px;
        grid-template-columns: 1fr;
        min-height: auto;
    }

    .brand-panel {
        padding: 35px;
        min-height: 300px;
    }

    .logo-area {
        margin-bottom: 35px;
    }

    .brand-heading {
        font-size: 32px;
    }

    .brand-features {
        display: none;
    }

    .brand-footer {
        margin-top: 30px;
    }

    .login-panel {
        padding: 45px 40px;
    }
}

@media (max-width: 480px) {
    body {
        padding: 12px;
        align-items: flex-start;
    }

    .login-wrapper {
        border-radius: 18px;
        margin: auto 0;
    }

    .brand-panel {
        min-height: 235px;
        padding: 25px;
    }

    .logo-area {
        gap: 13px;
        margin-bottom: 28px;
    }

    .logo-animation {
        width: 58px;
        height: 58px;
        min-width: 58px;
        border-radius: 17px;
    }

    .logo-animation svg {
        width: 34px;
        height: 34px;
    }

    .logo-animation::before {
        border-radius: 21px;
    }

    .brand-name h1 {
        font-size: 23px;
    }

    .brand-heading {
        font-size: 27px;
        margin-bottom: 10px;
    }

    .brand-description {
        font-size: 12px;
    }

    .brand-footer {
        font-size: 10px;
        margin-top: 20px;
        padding-top: 13px;
    }

    .login-panel {
        padding: 35px 25px;
    }

    .login-top {
        margin-bottom: 25px;
    }

    .login-top h2 {
        font-size: 29px;
    }

    .login-top p {
        font-size: 12px;
    }

    .form-group {
        margin-bottom: 18px;
    }

    .security-note {
        margin-top: 25px;
        font-size: 9px;
    }
}

@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
    }
}
</style>
</head>

<body>

<div class="background-glow glow-one"></div>
<div class="background-glow glow-two"></div>
<div class="background-pattern"></div>

<main class="login-wrapper">

    <!-- BRAND PANEL -->
    <section class="brand-panel">

        <div class="brand-content">

            <div class="logo-area">

                <div class="logo-animation">
                    <!-- Animated restaurant logo -->
                    <svg viewBox="0 0 48 48" aria-hidden="true">
                        <path d="M9 21h30"/>
                        <path d="M12 21c0-8 5-13 12-13s12 5 12 13"/>
                        <path d="M12 25h24l-3 13H15z"/>
                        <path d="M19 29h10"/>
                        <path d="M24 3v3"/>
                        <path d="M8 13l-3-2"/>
                        <path d="M40 13l3-2"/>
                    </svg>
                </div>

                <div class="brand-name">
                    <h1>CRAVE CORNER</h1>
                    <span>FOOD • FLAVOR • EXPERIENCE</span>
                </div>

            </div>

            <h2 class="brand-heading">
                Welcome to your
                <span>admin workspace.</span>
            </h2>

            <p class="brand-description">
                Manage your restaurant operations with confidence.
                Access your dashboard, organize your menu, and keep
                your business running smoothly.
            </p>

            <div class="brand-features">

                <div class="brand-feature">
                    <div class="feature-icon">✓</div>
                    <span>Manage your restaurant menu</span>
                </div>

                <div class="brand-feature">
                    <div class="feature-icon">✓</div>
                    <span>Monitor customer orders</span>
                </div>

                <div class="brand-feature">
                    <div class="feature-icon">✓</div>
                    <span>Organize your restaurant operations</span>
                </div>

            </div>

        </div>

        <div class="brand-footer">
            © <?php echo date('Y'); ?> CRAVE CORNER. All rights reserved.
        </div>

    </section>


    <!-- LOGIN PANEL -->
    <section class="login-panel">

        <div class="login-top">

            <div class="admin-label">
                <span class="status-dot"></span>
                ADMINISTRATOR PORTAL
            </div>

            <h2>Sign in</h2>

            <p>
                Enter your administrator credentials to access
                the CRAVE CORNER management system.
            </p>

        </div>


        <?php if (!empty($error)): ?>
            <div class="error-message" role="alert">
                <span>⚠</span>
                <span>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>
        <?php endif; ?>


        <form method="POST" action="login.php">

            <!-- USERNAME -->
            <div class="form-group">

                <label for="username">Username</label>

                <div class="input-wrapper">

                    <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M5 21a7 7 0 0 1 14 0"/>
                    </svg>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Enter your username"
                        autocomplete="username"
                        required
                        autofocus
                    >

                </div>

            </div>


            <!-- PASSWORD -->
            <div class="form-group">

                <label for="password">Password</label>

                <div class="input-wrapper">

                    <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <rect x="3" y="10" width="18" height="11" rx="2"/>
                        <path d="M7 10V7a5 5 0 0 1 10 0v3"/>
                    </svg>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-password"
                        id="togglePassword"
                        aria-label="Show password"
                        aria-pressed="false"
                    >
                        <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>

                </div>

            </div>


            <!-- LOGIN BUTTON -->
            <button type="submit" class="login-button">

                <span class="button-content">
                    Sign In to Dashboard

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M5 12h14"/>
                        <path d="m13 6 6 6-6 6"/>
                    </svg>
                </span>

            </button>

        </form>


        <a href="../index.php" class="back-link">

            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="m15 18-6-6 6-6"/>
                <path d="M9 12h12"/>
            </svg>

            Back to Restaurant Website

        </a>


        <div class="security-note">

            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>
                <path d="m9 12 2 2 4-4"/>
            </svg>

            Secure Administrator Access

        </div>

    </section>

</main>


<script>
/* ===================================
   SHOW / HIDE PASSWORD
=================================== */

const passwordInput = document.getElementById("password");
const togglePassword = document.getElementById("togglePassword");
const eyeIcon = document.getElementById("eyeIcon");

togglePassword.addEventListener("click", function () {

    const isPassword = passwordInput.type === "password";

    passwordInput.type = isPassword ? "text" : "password";

    togglePassword.setAttribute(
        "aria-label",
        isPassword ? "Hide password" : "Show password"
    );

    togglePassword.setAttribute(
        "aria-pressed",
        isPassword ? "true" : "false"
    );

    eyeIcon.innerHTML = isPassword
        ? '<path d="M3 3l18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a15 15 0 0 1-3.1 3.9"/><path d="M6.2 6.2C3.5 8 2 12 2 12s3.5 7 10 7c1.3 0 2.5-.3 3.6-.8"/>'
        : '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>';
});
</script>

</body>
</html>
