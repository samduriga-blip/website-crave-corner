
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$success = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["customer_name"] ?? "");
    $email = trim($_POST["customer_email"] ?? "");
    $message = trim($_POST["message"] ?? "");

    if ($name === "" || $email === "" || $message === "") {
        $error = "Please complete all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($message) > 5000) {
        $error = "Your message is too long. Maximum is 5,000 characters.";
    } else {

        $stmt = $conn->prepare("
            INSERT INTO customer_messages
            (customer_name, customer_email, message, is_read, created_at)
            VALUES (?, ?, ?, 0, NOW())
        ");

        if (!$stmt) {
            $error = "Unable to prepare your message. Please try again.";
        } else {

            $stmt->bind_param("sss", $name, $email, $message);

            if ($stmt->execute()) {
                $success = "Your message has been sent successfully! Our team will review your inquiry.";
                $_POST = [];
            } else {
                $error = "Unable to send your message. Please try again.";
            }

            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Contact Us | CRAVE CORNER</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Outfit:wght@500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: #F8F5F0;
    color: #292331;
    min-height: 100vh;
}

.container {
    max-width: 1050px;
    margin: auto;
    padding: 35px 20px;
}

.header {
    text-align: center;
    margin-bottom: 30px;
}

.header small {
    color: #C95D3C;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
}

.header h1 {
    font-family: 'Outfit', sans-serif;
    color: #211B2B;
    font-size: 34px;
    margin: 10px 0;
}

.header p {
    color: #918997;
    font-size: 14px;
}

.content {
    display: grid;
    grid-template-columns: 1fr 1.2fr;
    background: white;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 10px 35px rgba(33,27,43,.07);
}

.info {
    padding: 45px 35px;
    background: linear-gradient(145deg, #30263A, #68474B);
    color: white;
}

.info h2 {
    font-family: 'Outfit', sans-serif;
    font-size: 25px;
    margin-bottom: 15px;
}

.info p {
    color: #E1D8E3;
    font-size: 13px;
    line-height: 1.8;
}

.info-item {
    margin-top: 28px;
    padding-top: 20px;
    border-top: 1px solid rgba(255,255,255,.15);
}

.info-item strong {
    display: block;
    font-size: 13px;
    margin-bottom: 6px;
}

.info-item span {
    color: #E1D8E3;
    font-size: 12px;
}

.form-area {
    padding: 40px;
}

.form-area h2 {
    font-family: 'Outfit', sans-serif;
    font-size: 23px;
    color: #211B2B;
    margin-bottom: 8px;
}

.form-area > p {
    font-size: 12px;
    color: #918997;
    margin-bottom: 25px;
}

.form-group {
    margin-bottom: 18px;
}

label {
    display: block;
    margin-bottom: 8px;
    font-size: 12px;
    font-weight: 700;
    color: #30283B;
}

input,
textarea {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #ECE7E1;
    border-radius: 10px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
    background: #FCFAF8;
}

input:focus,
textarea:focus {
    border-color: #E87855;
    box-shadow: 0 0 0 3px rgba(232,120,85,.10);
}

textarea {
    min-height: 150px;
    resize: vertical;
}

.send-button {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 10px;
    background: #E87855;
    color: white;
    font-weight: 800;
    font-size: 13px;
    cursor: pointer;
    transition: .2s;
}

.send-button:hover {
    background: #C95D3C;
}

.alert {
    padding: 13px 15px;
    margin-bottom: 20px;
    border-radius: 9px;
    font-size: 12px;
    line-height: 1.5;
}

.success {
    background: #E9F5EF;
    color: #39866B;
    border: 1px solid #CDE8D9;
}

.error {
    background: #FCEEEE;
    color: #C65353;
    border: 1px solid #F2D1D1;
}

.back-link {
    display: inline-block;
    margin-top: 22px;
    color: #C95D3C;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

.footer {
    text-align: center;
    padding: 25px 10px;
    color: #918997;
    font-size: 11px;
}

@media(max-width: 750px) {
    .content {
        grid-template-columns: 1fr;
    }

    .info {
        padding: 30px 25px;
    }

    .form-area {
        padding: 28px 22px;
    }

    .header h1 {
        font-size: 27px;
    }
}
</style>
</head>

<body>

<div class="container">

    <header class="header">
        <small>CRAVE CORNER</small>
        <h1>Contact Us</h1>
        <p>We would love to hear from you. Send us your questions and concerns.</p>
    </header>

    <div class="content">

        <section class="info">
            <h2>Let's Talk!</h2>

            <p>
                Have a question about our food, orders, or services?
                Send us a message. Our team will review your inquiry
                through our customer communication system.
            </p>

            <div class="info-item">
                <strong>💬 Customer Support</strong>
                <span>Send your questions and concerns.</span>
            </div>

            <div class="info-item">
                <strong>📩 Message Confirmation</strong>
                <span>You will receive a confirmation after submitting your message.</span>
            </div>

            <div class="info-item">
                <strong>❤️ CRAVE CORNER</strong>
                <span>Thank you for choosing us!</span>
            </div>
        </section>

        <section class="form-area">

            <h2>Send a Message</h2>
            <p>Complete the form below to contact our team.</p>

            <?php if ($success): ?>
                <div class="alert success">
                    ✓ <?= e($success) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="contact.php">

                <div class="form-group">
                    <label for="customer_name">Your Name</label>
                    <input
                        type="text"
                        id="customer_name"
                        name="customer_name"
                        placeholder="Enter your full name"
                        maxlength="150"
                        value="<?= e($_POST['customer_name'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="customer_email">Email Address</label>
                    <input
                        type="email"
                        id="customer_email"
                        name="customer_email"
                        placeholder="Enter your email address"
                        maxlength="150"
                        value="<?= e($_POST['customer_email'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="message">Your Message</label>
                    <textarea
                        id="message"
                        name="message"
                        placeholder="Write your message here..."
                        maxlength="5000"
                        required
                    ><?= e($_POST['message'] ?? '') ?></textarea>
                </div>

                <button type="submit" class="send-button">
                    Send Message →
                </button>

            </form>

            <a href="index.php" class="back-link">← Back to Home</a>

        </section>

    </div>

    <footer class="footer">
        © <?= date('Y') ?> CRAVE CORNER. All Rights Reserved.
    </footer>

</div>

</body>
</html>
