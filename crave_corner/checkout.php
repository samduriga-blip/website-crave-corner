
<?php
require "config/database.php";

if (empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checkout | CRAVE CORNER</title>

    <link rel="stylesheet" href="css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: #fffaf4;
            color: #261b16;
        }

        header {
            background: #fff;
            padding: 18px 8%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 3px 15px rgba(0,0,0,.06);
        }

        header h2 {
            color: #d96c16;
            font-size: 25px;
            font-weight: 800;
        }

        nav {
            display: flex;
            gap: 25px;
        }

        nav a {
            text-decoration: none;
            color: #34251e;
            font-weight: 600;
            transition: .3s;
        }

        nav a:hover {
            color: #e47b20;
        }

        .checkout-banner {
            background: linear-gradient(rgba(35,20,10,.65), rgba(35,20,10,.65)),
            url('https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=1600&q=80');
            background-size: cover;
            background-position: center;
            padding: 65px 20px;
            text-align: center;
            color: white;
        }

        .checkout-banner h1 {
            font-size: 38px;
            font-weight: 800;
            margin-bottom: 10px;
        }

        .checkout-banner p {
            color: #f5e5d5;
            font-size: 15px;
        }

        .checkout-container {
            max-width: 1100px;
            margin: 50px auto;
            padding: 0 20px;
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 30px;
            align-items: start;
        }

        .checkout-card,
        .info-card {
            background: white;
            padding: 35px;
            border-radius: 18px;
            box-shadow: 0 8px 30px rgba(50,30,15,.07);
        }

        .checkout-card h2 {
            font-size: 24px;
            margin-bottom: 8px;
        }

        .subtitle {
            color: #888;
            font-size: 13px;
            margin-bottom: 28px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        input,
        textarea {
            width: 100%;
            padding: 14px 16px;
            border: 1px solid #e8ded5;
            border-radius: 10px;
            outline: none;
            font-size: 14px;
            background: #fffdfb;
            transition: .3s;
        }

        input:focus,
        textarea:focus {
            border-color: #e47b20;
            box-shadow: 0 0 0 3px rgba(228,123,32,.12);
        }

        textarea {
            min-height: 120px;
            resize: vertical;
        }

        .place-order {
            width: 100%;
            padding: 16px;
            border: none;
            border-radius: 10px;
            background: #e47b20;
            color: white;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: .3s;
        }

        .place-order:hover {
            background: #bd5c12;
            transform: translateY(-2px);
        }

        .info-card {
            background: #2c1e17;
            color: white;
        }

        .info-icon {
            width: 55px;
            height: 55px;
            background: #e47b20;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 27px;
            margin-bottom: 20px;
        }

        .info-card h3 {
            font-size: 21px;
            margin-bottom: 12px;
        }

        .info-card p {
            color: #d6c8bd;
            font-size: 13px;
            line-height: 1.8;
        }

        .info-item {
            display: flex;
            gap: 12px;
            margin-top: 22px;
            font-size: 13px;
            color: #eee0d5;
        }

        .info-item span {
            color: #f59a45;
            font-size: 18px;
        }

        .back-link {
            display: inline-block;
            margin-top: 22px;
            color: #e47b20;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }

        footer {
            background: #261b16;
            color: #d6c8bd;
            text-align: center;
            padding: 22px;
            font-size: 13px;
            margin-top: 60px;
        }

        @media(max-width: 800px) {
            .checkout-container {
                grid-template-columns: 1fr;
            }

            .info-card {
                order: 2;
            }
        }

        @media(max-width: 500px) {
            header {
                padding: 16px 5%;
            }

            header h2 {
                font-size: 20px;
            }

            nav {
                gap: 15px;
            }

            nav a {
                font-size: 13px;
            }

            .checkout-banner h1 {
                font-size: 29px;
            }

            .checkout-card,
            .info-card {
                padding: 24px;
            }
        }
    </style>
</head>
<body>

<header>
    <h2>CRAVE CORNER</h2>
    <nav>
        <a href="index.php">Home</a>
        <a href="cart.php">Cart</a>
    </nav>
</header>

<section class="checkout-banner">
    <h1>Complete Your Order</h1>
    <p>Just a few more details before you enjoy your favorite food.</p>
</section>

<main class="checkout-container">

    <section class="checkout-card">
        <h2>Customer Information</h2>
        <p class="subtitle">Please provide your correct information for your order.</p>

        <form action="save_order.php" method="POST">

            <div class="form-group">
                <label for="customer_name">Full Name</label>
                <input
                    type="text"
                    id="customer_name"
                    name="customer_name"
                    placeholder="Enter your full name"
                    required
                    maxlength="100"
                >
            </div>

            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    placeholder="Enter your phone number"
                    required
                    maxlength="30"
                >
            </div>

            <div class="form-group">
                <label for="address">Delivery Address</label>
                <textarea
                    id="address"
                    name="address"
                    placeholder="Enter your complete delivery address"
                    required
                ></textarea>
            </div>

            <button class="place-order" type="submit">
                Place Order →
            </button>

            <a href="cart.php" class="back-link">← Back to Cart</a>

        </form>
    </section>

    <aside class="info-card">
        <div class="info-icon">🍽️</div>

        <h3>Almost There!</h3>
        <p>
            Thank you for choosing CRAVE CORNER.
            Make sure your contact details and delivery address are correct
            before placing your order.
        </p>

        <div class="info-item">
            <span>✓</span>
            <p>Provide accurate customer information.</p>
        </div>

        <div class="info-item">
            <span>✓</span>
            <p>Double-check your delivery address.</p>
        </div>

        <div class="info-item">
            <span>✓</span>
            <p>Enjoy delicious food from CRAVE CORNER!</p>
        </div>
    </aside>

</main>

<footer>
    © <?php echo date("Y"); ?> CRAVE CORNER. Good Food. Great Cravings.
</footer>

</body>
</html>
