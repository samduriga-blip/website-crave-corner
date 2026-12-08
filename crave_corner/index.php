<?php
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

/* =========================================
   CUSTOMER SIGN OUT TOKEN
========================================= */

if (empty($_SESSION["customer_logout_token"])) {
    $_SESSION["customer_logout_token"] = bin2hex(random_bytes(32));
}

/* =========================================
   CUSTOMER SIGN OUT PROCESS
========================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["customer_logout"])
) {
    $logoutToken = $_POST["logout_token"] ?? "";

    if (
        !is_string($logoutToken) ||
        !hash_equals($_SESSION["customer_logout_token"], $logoutToken)
    ) {
        http_response_code(403);
        die("Invalid sign out request. Please refresh the page and try again.");
    }

    unset(
        $_SESSION["customer_id"],
        $_SESSION["customer_name"],
        $_SESSION["customer_phone"],
        $_SESSION["cart"],
        $_SESSION["chatbot_token"],
        $_SESSION["chatbot_context"],
        $_SESSION["customer_logout_token"],
        $_SESSION["customer_register_token"]
    );

    session_regenerate_id(true);

    $_SESSION["customer_register_token"] = bin2hex(random_bytes(32));
    $_SESSION["customer_logout_token"] = bin2hex(random_bytes(32));

    header("Location: index.php");
    exit;
}

/* =========================================
   HELPER FUNCTIONS
========================================= */

if (!function_exists("e")) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
    }
}

function formatMoney($amount) {
    return "₱" . number_format((float)$amount, 2);
}

function normalizeText($text) {
    $text = strtolower(trim((string)$text));
    $text = preg_replace('/[^a-z0-9\s]/', ' ', $text);
    return trim(preg_replace('/\s+/', ' ', $text));
}

function hasKeyword($text, $keywords) {
    $text = normalizeText($text);

    foreach ($keywords as $keyword) {
        $keyword = normalizeText($keyword);

        if (
            $keyword !== "" &&
            preg_match('/(^|\s)' . preg_quote($keyword, '/') . '($|\s)/', $text)
        ) {
            return true;
        }
    }

    return false;
}

function chatResponse($success, $reply, $status = 200) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status);
    header("Content-Type: application/json; charset=UTF-8");
    header("Cache-Control: no-store");

    echo json_encode([
        "success" => $success,
        "reply" => $reply
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/* =========================================
   CUSTOMER REGISTRATION DATABASE
========================================= */

$customersTable = $conn->query("
    CREATE TABLE IF NOT EXISTS customers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_name VARCHAR(100) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

if (!$customersTable) {
    die("Customer table error: " . e($conn->error));
}

/* =========================================
   CUSTOMER REGISTRATION TOKEN
========================================= */

if (empty($_SESSION["customer_register_token"])) {
    $_SESSION["customer_register_token"] = bin2hex(random_bytes(32));
}

/* =========================================
   CUSTOMER REGISTRATION PROCESS
========================================= */

$registrationError = "";

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["register_customer"])
) {
    $customerName = trim($_POST["customer_name"] ?? "");
    $customerPhone = trim($_POST["customer_phone"] ?? "");
    $registerToken = $_POST["register_token"] ?? "";

    if (
        !is_string($registerToken) ||
        !hash_equals($_SESSION["customer_register_token"], $registerToken)
    ) {
        $registrationError = "Your session expired. Please refresh and try again.";

    } elseif (
        $customerName === "" ||
        strlen($customerName) > 100 ||
        !preg_match('/^[\p{L}\s.\'-]+$/u', $customerName)
    ) {
        $registrationError = "Please enter a valid customer name.";

    } elseif (
        !preg_match('/^[0-9+\-\s]{7,20}$/', $customerPhone)
    ) {
        $registrationError = "Please enter a valid mobile number.";

    } else {
        $stmt = $conn->prepare("
            INSERT INTO customers (customer_name, phone)
            VALUES (?, ?)
        ");

        if ($stmt) {
            $stmt->bind_param("ss", $customerName, $customerPhone);

            if ($stmt->execute()) {
                $customerId = $stmt->insert_id;

                session_regenerate_id(true);

                $_SESSION["customer_id"] = $customerId;
                $_SESSION["customer_name"] = $customerName;
                $_SESSION["customer_phone"] = $customerPhone;

                unset($_SESSION["customer_register_token"]);

                header("Location: index.php");
                exit;

            } else {
                $registrationError = "Unable to register. Please try again.";
            }

            $stmt->close();

        } else {
            $registrationError = "Something went wrong. Please try again later.";
        }
    }
}

/* =========================================
   REQUIRE CUSTOMER REGISTRATION
========================================= */

if (empty($_SESSION["customer_id"])):

    $registerToken = $_SESSION["customer_register_token"];

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#21150f">

    <title>Customer Registration | CRAVE CORNER</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            font-family: 'DM Sans', sans-serif;
            background:
                linear-gradient(rgba(25,15,9,.82),rgba(25,15,9,.82)),
                url('https://images.unsplash.com/photo-1547592180-85f173990554?w=1600&q=85')
                center/cover no-repeat;
        }

        .register-container {
            width: 100%;
            max-width: 450px;
            background: #fffaf4;
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 25px 70px rgba(0,0,0,.3);
        }

        .register-logo {
            text-align: center;
            margin-bottom: 28px;
        }

        .register-logo .icon {
            width: 70px;
            height: 70px;
            display: grid;
            place-items: center;
            margin: 0 auto 15px;
            border-radius: 20px;
            background: linear-gradient(145deg,#f69a45,#bd5c12);
            color: white;
            font-size: 32px;
        }

        .register-logo h1 {
            font-family: 'Playfair Display',serif;
            font-size: 30px;
            color: #21150f;
        }

        .register-logo h1 span {
            color: #e87924;
        }

        .register-logo p {
            margin-top: 8px;
            color: #8d7767;
            font-size: 12px;
            letter-spacing: 2px;
            font-weight: 800;
        }

        .register-heading {
            text-align: center;
            margin-bottom: 25px;
        }

        .register-heading h2 {
            font-size: 23px;
            color: #21150f;
            margin-bottom: 8px;
        }

        .register-heading p {
            color: #77716c;
            font-size: 13px;
            line-height: 1.7;
        }

        .error-message {
            padding: 13px;
            margin-bottom: 18px;
            background: #ffe8e8;
            color: #b42318;
            border: 1px solid #ffcaca;
            border-radius: 10px;
            font-size: 13px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #39261b;
            font-size: 13px;
            font-weight: 800;
        }

        .form-group input {
            width: 100%;
            padding: 15px;
            border: 1px solid #eadccd;
            border-radius: 11px;
            background: white;
            outline: none;
            font-size: 15px;
            transition: .2s;
        }

        .form-group input:focus {
            border-color: #e87924;
            box-shadow: 0 0 0 4px rgba(232,121,36,.12);
        }

        .register-button {
            width: 100%;
            padding: 16px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(135deg,#f3943d,#d96c19);
            color: white;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            transition: .25s;
            box-shadow: 0 8px 22px rgba(190,92,18,.22);
        }

        .register-button:hover {
            transform: translateY(-3px);
            background: linear-gradient(135deg,#e87924,#a94d0e);
        }

        .register-note {
            text-align: center;
            margin-top: 20px;
            color: #8d7767;
            font-size: 11px;
            line-height: 1.7;
        }

        @media(max-width:480px) {
            .register-container {
                padding: 28px 22px;
            }
        }
    </style>
</head>

<body>

    <div class="register-container">

        <div class="register-logo">
            <div class="icon">🍴</div>
            <h1>CRAVE <span>CORNER</span></h1>
            <p>GOOD FOOD • GREAT CRAVINGS</p>
        </div>

        <div class="register-heading">
            <h2>Customer Registration</h2>
            <p>
                Welcome to CRAVE CORNER! Please register your
                information before exploring our menu.
            </p>
        </div>

        <?php if ($registrationError !== ""): ?>
            <div class="error-message">
                <?= e($registrationError) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php">

            <input
                type="hidden"
                name="register_token"
                value="<?= e($registerToken) ?>"
            >

            <div class="form-group">
                <label for="customer_name">Customer Full Name</label>

                <input
                    type="text"
                    id="customer_name"
                    name="customer_name"
                    placeholder="Enter your full name"
                    maxlength="100"
                    autocomplete="name"
                    required
                >
            </div>

            <div class="form-group">
                <label for="customer_phone">Mobile Number</label>

                <input
                    type="tel"
                    id="customer_phone"
                    name="customer_phone"
                    placeholder="Enter your mobile number"
                    maxlength="20"
                    autocomplete="tel"
                    required
                >
            </div>

            <button
                type="submit"
                name="register_customer"
                class="register-button"
            >
                Register and Enter Menu →
            </button>

        </form>

        <div class="register-note">
            Your information will be used for customer identification
            and order records at CRAVE CORNER.
        </div>

    </div>

</body>
</html>

<?php
    exit;
endif;

/* =========================================
   CHATBOT SESSION
========================================= */

if (empty($_SESSION["chatbot_token"])) {
    $_SESSION["chatbot_token"] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION["chatbot_context"])) {
    $_SESSION["chatbot_context"] = [];
}

/* =========================================
   MENU FUNCTIONS
========================================= */

function isDrink($item) {
    $text = normalizeText(
        ($item["category"] ?? "") . " " .
        ($item["name"] ?? "") . " " .
        ($item["description"] ?? "")
    );

    return hasKeyword($text, [
        "drink", "drinks", "beverage", "beverages",
        "coffee", "tea", "milk tea", "juice",
        "smoothie", "shake", "soda", "soft drink"
    ]);
}

function getAvailableItems($menu) {
    return array_values(array_filter($menu, function($item) {
        return (int)$item["stock"] > 0;
    }));
}

function formatItems($items, $title) {
    if (empty($items)) {
        return "I'm sorry! 😊 There are no matching menu items available right now.";
    }

    $reply = "Of course! Here is {$title} at CRAVE CORNER. 😋\n\n";

    foreach ($items as $item) {
        $reply .= "🍽️ " . $item["name"] . "\n";

        if (!empty($item["description"])) {
            $reply .= $item["description"] . "\n";
        }

        $reply .= "💰 Price: " . formatMoney($item["price"]) . "\n";

        $reply .= ((int)$item["stock"] > 0)
            ? "🟢 Availability: Available\n\n"
            : "🔴 Availability: Out of stock\n\n";
    }

    $reply .= "Would you like to know more about any of these items? ❤️";

    return trim($reply);
}

function findMenuItem($message, $menu) {
    $message = normalizeText($message);

    $bestItem = null;
    $bestLength = 0;

    foreach ($menu as $item) {
        $name = normalizeText($item["name"] ?? "");

        if ($name === "" || strlen($name) < 2) {
            continue;
        }

        $pattern = '/(^|\s)' . preg_quote($name, '/') . '($|\s)/';

        if (preg_match($pattern, $message) && strlen($name) > $bestLength) {
            $bestItem = $item;
            $bestLength = strlen($name);
        }
    }

    return $bestItem;
}

function itemReply($item, $message) {
    $name = $item["name"];
    $price = formatMoney($item["price"]);
    $available = (int)$item["stock"] > 0;

    $asksPrice = hasKeyword($message, [
        "price", "prices", "how much", "cost", "magkano", "presyo"
    ]);

    $asksAvailability = hasKeyword($message, [
        "available", "availability", "in stock",
        "do you have", "sold out", "stock"
    ]);

    $asksDescription = hasKeyword($message, [
        "what is", "tell me about", "describe",
        "details", "information", "ingredients"
    ]);

    $status = $available ? "Available ✅" : "Out of stock ❌";

    if ($asksPrice) {
        return "Of course! 😊 {$name} costs {$price}.\n\n" .
            ($available
                ? "It's currently available. You can add it to your cart whenever you're ready! ❤️"
                : "Unfortunately, this item is currently out of stock.");
    }

    if ($asksAvailability) {
        return $available
            ? "Yes! 😊 {$name} is currently available.\n\nPrice: {$price}\n\nWould you like to add it to your cart?"
            : "I'm sorry! 😔 {$name} is currently out of stock.";
    }

    if ($asksDescription) {
        $description = !empty($item["description"])
            ? $item["description"]
            : "We don't have a detailed description for this item yet.";

        return "Here's some information about {$name}. 😊\n\n" .
            $description .
            "\n\n💰 Price: {$price}\n📦 Availability: {$status}";
    }

    return "Great choice! 😋 Here's what you need to know about {$name}.\n\n" .
        ($item["description"] ?? "") .
        "\n\n💰 Price: {$price}\n📦 Availability: {$status}" .
        ($available
            ? "\n\nWould you like to add this to your cart?"
            : "\n\nFeel free to explore our other available selections.");
}

/* =========================================
   HANDLE CHATBOT REQUEST
========================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_GET["chatbot"])
) {
    try {
        $input = json_decode(file_get_contents("php://input"), true);

        if (!is_array($input)) {
            chatResponse(false, "I couldn't read your message. Please try again.", 400);
        }

        $message = trim($input["message"] ?? "");
        $token = $input["token"] ?? "";

        if ($message === "") {
            chatResponse(false, "Please type a message so I can help you.", 400);
        }

        if (strlen($message) > 1000) {
            chatResponse(false, "Your message is too long. Please shorten it.", 400);
        }

        if (
            !is_string($token) ||
            !hash_equals($_SESSION["chatbot_token"], $token)
        ) {
            chatResponse(false, "Your chat session has expired. Please refresh the page.", 403);
        }

        $msg = normalizeText($message);

        $result = $conn->query("
            SELECT id, name, description, category, price, stock
            FROM menu_items
            ORDER BY name ASC
        ");

        if (!$result) {
            throw new Exception($conn->error);
        }

        $menu = [];

        while ($row = $result->fetch_assoc()) {
            $menu[] = $row;
        }

        $result->free();

        $lastItem = $_SESSION["chatbot_context"]["last_item"] ?? null;

        if (preg_match(
            '/^(hi|hello|hey|good morning|good afternoon|good evening|good day|kumusta|maayong adlaw)(\s|$)/',
            $msg
        )) {
            chatResponse(true,
                "Good day! 👋 Welcome to CRAVE CORNER!\n\n" .
                "It's our pleasure to have you here. ❤️\n\n" .
                "I'm your virtual customer assistant. I can help you discover delicious food, refreshing drinks, check prices, and learn how to order.\n\n" .
                "What can I help you with today? 😊"
            );
        }

        if (hasKeyword($msg, [
            "thank you", "thanks", "thank u", "salamat"
        ])) {
            chatResponse(true,
                "You're very welcome! ❤️ Thank you for choosing CRAVE CORNER!\n\nIs there anything else I can help you with?"
            );
        }

        if (hasKeyword($msg, [
            "how are you", "who are you", "what is your name",
            "are you a robot", "are you human"
        ])) {
            chatResponse(true,
                "I'm doing great, thank you for asking! 😊\n\n" .
                "I'm the CRAVE CORNER virtual customer assistant. I'm here to help you explore our menu, prices, availability, and ordering process."
            );
        }

        if (hasKeyword($msg, [
            "human", "staff", "owner", "manager",
            "customer service", "talk to someone",
            "real person", "contact staff"
        ])) {
            chatResponse(true,
                "Of course! 😊\n\nYou can contact the CRAVE CORNER staff through our Contact section or official Facebook page for personal assistance. ❤️"
            );
        }

        if (hasKeyword($msg, [
            "complaint", "problem", "wrong order",
            "bad service", "unhappy", "refund",
            "missing order", "late order"
        ])) {
            chatResponse(true,
                "We're sorry to hear about your experience. 😔\n\n" .
                "Your satisfaction is important to us. Please contact our staff directly so they can review your concern and help you.\n\nThank you for giving us an opportunity to improve. ❤️"
            );
        }

        if (preg_match('/^(bye|goodbye|see you|see you later|good night)(\s|$)/', $msg)) {
            chatResponse(true,
                "Thank you for chatting with CRAVE CORNER! ❤️\n\nWe hope to serve you soon. Have a wonderful day!"
            );
        }

        if (empty($menu)) {
            chatResponse(true,
                "Our menu is currently being updated. Please check back soon or contact our staff."
            );
        }

        $matchedItem = findMenuItem($msg, $menu);

        if ($matchedItem !== null) {
            $_SESSION["chatbot_context"]["last_item"] = $matchedItem["id"];
            chatResponse(true, itemReply($matchedItem, $msg));
        }

        $followUp = strlen($msg) <= 60 && hasKeyword($msg, [
            "it", "this", "that", "its", "price",
            "how much", "available", "in stock",
            "tell me more", "what about"
        ]);

        if ($lastItem !== null && $followUp) {
            foreach ($menu as $item) {
                if ((string)$item["id"] === (string)$lastItem) {
                    chatResponse(true, itemReply($item, $msg));
                }
            }
        }

        if (
            $msg === "menu" ||
            hasKeyword($msg, [
                "show menu", "your menu", "all menu",
                "food menu", "list menu",
                "show me everything", "what do you offer",
                "what do you sell", "menu please"
            ])
        ) {
            chatResponse(true, formatItems($menu, "our complete menu"));
        }

        if (hasKeyword($msg, [
            "drink", "drinks", "beverage", "beverages",
            "coffee", "tea", "milk tea", "juice", "smoothie"
        ])) {
            $drinks = [];

            foreach ($menu as $item) {
                if (isDrink($item) && (int)$item["stock"] > 0) {
                    $drinks[] = $item;
                }
            }

            chatResponse(true, formatItems($drinks, "our available drinks"));
        }

        if (hasKeyword($msg, [
            "food", "foods", "meal", "meals",
            "snack", "snacks", "something to eat"
        ])) {
            $foods = [];

            foreach ($menu as $item) {
                if (!isDrink($item) && (int)$item["stock"] > 0) {
                    $foods[] = $item;
                }
            }

            chatResponse(true, formatItems($foods, "our available food"));
        }

        if (hasKeyword($msg, [
            "out of stock", "sold out",
            "unavailable items", "not available"
        ])) {
            $unavailable = array_values(array_filter($menu, function($item) {
                return (int)$item["stock"] <= 0;
            }));

            chatResponse(true, formatItems($unavailable, "our unavailable items"));
        }

        if (hasKeyword($msg, [
            "available items", "what is available",
            "what are available", "available menu",
            "what can i order", "show available items"
        ])) {
            chatResponse(true,
                formatItems(getAvailableItems($menu), "our available menu items")
            );
        }

        if (hasKeyword($msg, [
            "price", "prices", "how much",
            "cost", "presyo", "magkano"
        ])) {
            chatResponse(true, formatItems($menu, "our menu and prices"));
        }

        if (hasKeyword($msg, [
            "recommend", "recommendation", "suggest",
            "what should i eat", "what do you recommend",
            "best food", "something delicious",
            "unsa may lami", "surprise me"
        ])) {
            $available = getAvailableItems($menu);

            if (empty($available)) {
                chatResponse(true, "Sorry! There are no available menu items right now.");
            }

            shuffle($available);

            $suggestions = array_slice($available, 0, min(3, count($available)));

            chatResponse(true,
                "I'd be happy to help you decide! 😋❤️\n\n" .
                formatItems($suggestions, "my recommendations")
            );
        }

        if (hasKeyword($msg, [
            "order", "ordering", "buy",
            "purchase", "add to cart",
            "how to order", "how can i order"
        ])) {
            chatResponse(true,
                "Absolutely! 😊 Ordering from CRAVE CORNER is simple.\n\n" .
                "1. Browse our menu.\n" .
                "2. Choose your favorite food or drinks.\n" .
                "3. Click Add to Cart.\n" .
                "4. Open your shopping cart.\n" .
                "5. Review your order and proceed to checkout.\n\n" .
                "What would you like to order today? ❤️"
            );
        }

        if (hasKeyword($msg, [
            "location", "address", "where are you",
            "where is your restaurant", "directions",
            "how to get there"
        ])) {
            chatResponse(true,
                "We'd love to welcome you! 📍❤️\n\n" .
                "CRAVE CORNER is located in Tagbina, Surigao del Sur, Philippines.\n\n" .
                "Visit the Location section of our website to view the map and directions."
            );
        }

        if (hasKeyword($msg, [
            "opening hours", "business hours",
            "what time do you open", "closing time",
            "open today", "are you open"
        ])) {
            chatResponse(true,
                "Thank you for asking! 😊\n\nOur verified opening and closing hours are not currently available in my information. Please contact our staff for the latest schedule."
            );
        }

        if (hasKeyword($msg, [
            "delivery", "deliver", "home delivery",
            "delivery fee", "shipping"
        ])) {
            chatResponse(true,
                "Thank you for your interest! ❤️\n\nPlease contact our staff to confirm delivery availability, service areas, and delivery fees before placing your order."
            );
        }

        if (hasKeyword($msg, [
            "reservation", "reserve", "book a table",
            "table reservation", "booking"
        ])) {
            chatResponse(true,
                "We'd be delighted to welcome you! ❤️\n\nPlease contact our restaurant staff to confirm table availability and arrange your reservation."
            );
        }

        if (hasKeyword($msg, [
            "facebook", "social media",
            "follow", "share website", "instagram"
        ])) {
            chatResponse(true,
                "Stay connected with CRAVE CORNER! ❤️\n\nVisit our Social Media section to find our Facebook page and share our website with your friends."
            );
        }

        if (hasKeyword($msg, [
            "you are helpful", "you are nice",
            "good job", "great service",
            "i love this", "amazing"
        ])) {
            chatResponse(true,
                "That means a lot! 🥰 Thank you for your kind words.\n\nAt CRAVE CORNER, we're always happy to make your experience enjoyable!"
            );
        }

        chatResponse(true,
            "I'd be happy to help you! 😊❤️\n\n" .
            "You can ask me about:\n\n" .
            "🍔 Food and drinks\n" .
            "💰 Menu prices\n" .
            "📦 Product availability\n" .
            "😋 Food recommendations\n" .
            "🛒 Ordering instructions\n" .
            "📍 Restaurant location\n" .
            "📞 Customer assistance\n\n" .
            "What would you like to know?"
        );

    } catch (Throwable $error) {
        error_log("CRAVE CORNER CHAT ERROR: " . $error->getMessage());

        chatResponse(
            false,
            "I'm sorry! 😔 I'm having trouble accessing our information. Please try again.",
            500
        );
    }
}

/* =========================================
   HOMEPAGE DATA
========================================= */

$result = $conn->query("
    SELECT *
    FROM menu_items
    ORDER BY id DESC
");

if (!$result) {
    die("Menu query error: " . e($conn->error));
}

$categories = $conn->query("
    SELECT DISTINCT category
    FROM menu_items
    WHERE category IS NOT NULL
      AND TRIM(category) != ''
    ORDER BY category
");

if (!$categories) {
    die("Category query error: " . e($conn->error));
}

$cartCount = array_sum($_SESSION["cart"] ?? []);
$chatToken = $_SESSION["chatbot_token"];
$logoutToken = $_SESSION["customer_logout_token"];

$registeredCustomerName = $_SESSION["customer_name"] ?? "Customer";

/* =========================================
   BUSINESS SOCIAL MEDIA SETTINGS
========================================= */

$facebookPage = "https://www.facebook.com/YOUR_PAGE_USERNAME";

$websiteUrl = (
    (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        ? "https://"
        : "http://"
) . ($_SERVER["HTTP_HOST"] ?? "localhost") .
    strtok($_SERVER["REQUEST_URI"] ?? "/index.php", "?");

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0, viewport-fit=cover">

<meta name="theme-color" content="#21150f">

<meta name="description"
content="CRAVE CORNER - Good Food. Great Cravings. Discover delicious meals, tasty snacks, and refreshing drinks in Tagbina, Surigao del Sur.">

<title>CRAVE CORNER | Good Food. Great Cravings.</title>

<link rel="stylesheet" href="css/style.css">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

<style>

/* =====================================
   GLOBAL
===================================== */

:root {
    --orange: #e87924;
    --orange-dark: #bd5c12;
    --gold: #ffbd72;
    --dark: #21150f;
    --dark-soft: #39261b;
    --cream: #fffaf4;
    --light: #f8eee2;
    --gray: #77716c;
    --white: #fff;
    --green: #16834b;
    --red: #dc3545;
    --shadow: 0 15px 40px rgba(48,29,17,.09);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
    scroll-padding-top: 100px;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--cream);
    color: var(--dark);
    min-width: 320px;
    overflow-x: hidden;
}

a {
    text-decoration: none;
}

button,
input,
textarea,
select {
    font-family: inherit;
}

button,
a {
    -webkit-tap-highlight-color: transparent;
}

.section {
    max-width: 1380px;
    margin: auto;
    padding: 75px 30px 90px;
}

.section-heading {
    text-align: center;
    margin-bottom: 35px;
}

.section-heading small {
    color: var(--orange-dark);
    font-weight: 800;
    letter-spacing: 3px;
    font-size: 11px;
}

.section-heading h2 {
    font-family: 'Playfair Display', serif;
    font-size: clamp(32px, 4vw, 46px);
    margin: 13px 0;
}

.section-heading p {
    color: var(--gray);
    font-size: 14px;
    line-height: 1.8;
}

/* =====================================
   BUTTON
===================================== */

.primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 15px 25px;
    background: linear-gradient(135deg,#f3943d,#d96c19);
    color: white;
    border-radius: 50px;
    font-weight: 800;
    font-size: 13px;
    border: none;
    cursor: pointer;
    box-shadow: 0 8px 22px rgba(190,92,18,.22);
    transition: .25s;
}

.primary-btn:hover {
    background: linear-gradient(135deg,#e87924,#a94d0e);
    transform: translateY(-3px);
    box-shadow: 0 12px 25px rgba(190,92,18,.3);
}

/* =====================================
   NAVIGATION
===================================== */

header {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: rgba(255,250,244,.95);
    backdrop-filter: blur(18px);
    border-bottom: 1px solid rgba(222,202,183,.65);
    box-shadow: 0 5px 25px rgba(35,21,14,.045);
}

.nav-container {
    max-width: 1380px;
    min-height: 84px;
    margin: auto;
    padding: 12px 30px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.logo {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    color: var(--dark);
    flex-shrink: 0;
}

.logo-icon {
    width: 52px;
    height: 52px;
    position: relative;
    display: grid;
    place-items: center;
    border-radius: 17px;
    color: white;
    background: linear-gradient(145deg,#f69a45,#bd5c12);
    box-shadow: 0 8px 20px rgba(190,92,18,.25);
    overflow: hidden;
}

.logo-icon svg {
    width: 31px;
    height: 31px;
    animation: logoFloat 3s ease-in-out infinite;
}

.logo-copy {
    display: flex;
    flex-direction: column;
    line-height: 1;
}

.logo-copy strong {
    font-family: 'Playfair Display',serif;
    font-size: 25px;
    font-weight: 800;
}

.logo-copy strong span {
    color: var(--orange);
}

.logo-copy small {
    color: #8d7767;
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 2.2px;
    margin-top: 6px;
}

@keyframes logoFloat {
    0%,100% { transform: translateY(0) rotate(-3deg); }
    50% { transform: translateY(-3px) rotate(3deg); }
}

nav {
    display: flex;
    align-items: center;
    gap: 20px;
}

nav a {
    color: #49382d;
    font-size: 12px;
    font-weight: 800;
    transition: .2s;
}

nav a:hover {
    color: var(--orange-dark);
}

.customer-nav {
    color: var(--orange-dark) !important;
    font-weight: 800;
}

.cart-link {
    background: var(--dark);
    color: white !important;
    padding: 13px 20px;
    border-radius: 30px;
    box-shadow: 0 5px 15px rgba(33,21,15,.13);
}

.cart-link:hover {
    background: var(--orange-dark);
}

.signout-form {
    display: inline-flex;
    margin: 0;
}

.signout-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 13px 19px;
    background: #ffe8e8;
    color: #c62828;
    border: 1px solid #ffcaca;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    white-space: nowrap;
    transition: .25s;
}

.signout-btn:hover {
    background: #c62828;
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(198,40,40,.18);
}

.menu-toggle {
    display: none;
    width: 44px;
    height: 44px;
    border: none;
    background: var(--orange);
    color: white;
    border-radius: 12px;
    font-size: 23px;
    cursor: pointer;
}

/* =====================================
   HERO
===================================== */

.hero {
    min-height: 650px;
    display: flex;
    align-items: center;
    position: relative;
    overflow: hidden;
    background:
        linear-gradient(90deg,rgba(26,16,10,.94),rgba(26,16,10,.72),rgba(26,16,10,.18)),
        url('https://images.unsplash.com/photo-1547592180-85f173990554?w=1800&q=85')
        center/cover no-repeat;
    color: white;
}

.hero-content {
    max-width: 1380px;
    width: 100%;
    margin: auto;
    padding: 85px 35px;
    animation: heroEnter .9s ease both;
}

@keyframes heroEnter {
    from { opacity: 0; transform: translateY(22px); }
    to { opacity: 1; transform: translateY(0); }
}

.hero-tag {
    display: inline-block;
    background: rgba(232,121,36,.18);
    border: 1px solid rgba(255,189,114,.55);
    color: #ffca91;
    padding: 11px 18px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    margin-bottom: 28px;
}

.hero h1 {
    font-family: 'Playfair Display',serif;
    font-size: clamp(48px,7vw,88px);
    line-height: 1.06;
    letter-spacing: -2px;
    margin-bottom: 23px;
}

.hero h1 span {
    color: #ffb45c;
}

.hero p {
    max-width: 530px;
    line-height: 1.9;
    color: #eee2d8;
    font-size: 15px;
    margin-bottom: 34px;
}

/* =====================================
   FEATURES
===================================== */

.intro {
    max-width: 1380px;
    margin: auto;
    padding: 55px 30px;
    display: grid;
    grid-template-columns: repeat(3,1fr);
    gap: 20px;
}

.intro-item {
    display: flex;
    align-items: center;
    gap: 16px;
    background: white;
    padding: 24px;
    border-radius: 18px;
    border: 1px solid #f0e4d8;
    box-shadow: 0 7px 25px rgba(40,25,15,.045);
    transition: .25s;
}

.intro-item:hover {
    transform: translateY(-5px);
    box-shadow: var(--shadow);
}

.intro-icon {
    width: 52px;
    height: 52px;
    display: grid;
    place-items: center;
    background: #fff0df;
    border-radius: 15px;
    font-size: 24px;
    flex-shrink: 0;
}

.intro-item h3 {
    font-size: 14px;
    margin-bottom: 5px;
}

.intro-item p {
    color: var(--gray);
    font-size: 12px;
    line-height: 1.6;
}

/* =====================================
   MENU
===================================== */

.search-wrapper {
    max-width: 600px;
    margin: 32px auto;
    position: relative;
}

#search {
    width: 100%;
    padding: 17px 22px;
    border: 1px solid #eadccd;
    background: white;
    border-radius: 50px;
    outline: none;
    font-size: 15px;
    box-shadow: 0 6px 22px rgba(0,0,0,.035);
}

#search:focus {
    border-color: var(--orange);
    box-shadow: 0 0 0 4px rgba(228,123,32,.11);
}

.filters {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 38px;
}

.filters button {
    border: 1px solid #eee1d4;
    background: white;
    color: #554438;
    padding: 11px 22px;
    border-radius: 30px;
    cursor: pointer;
    font-weight: 800;
    font-size: 12px;
    transition: .2s;
}

.filters button.active,
.filters button:hover {
    background: var(--dark);
    color: white;
    border-color: var(--dark);
}

.menu-grid {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 24px;
}

.menu-card {
    display: flex;
    flex-direction: column;
    min-width: 0;
    background: white;
    border-radius: 20px;
    overflow: hidden;
    border: 1px solid #f0e5da;
    box-shadow: 0 7px 25px rgba(40,25,15,.055);
    transition: .3s;
}

.menu-card:hover {
    transform: translateY(-7px);
    box-shadow: 0 18px 38px rgba(40,25,15,.12);
}

.image-container {
    height: 230px;
    overflow: hidden;
    background: #f4e9de;
}

.menu-card img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .5s;
}

.menu-card:hover img {
    transform: scale(1.08);
}

.menu-info {
    display: flex;
    flex-direction: column;
    flex: 1;
    padding: 20px;
}

.menu-info h3 {
    font-family: 'Playfair Display',serif;
    font-size: 18px;
    margin-bottom: 9px;
}

.menu-info p {
    font-size: 12px;
    color: var(--gray);
    line-height: 1.7;
    min-height: 55px;
    overflow-wrap: anywhere;
}

.price-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: auto;
    padding-top: 16px;
}

.price {
    color: var(--orange-dark);
    font-size: 21px;
    font-weight: 800;
}

.available,
.unavailable {
    font-size: 10px;
    font-weight: 800;
    padding: 7px 10px;
    border-radius: 30px;
}

.available {
    background: #e2f8e9;
    color: var(--green);
}

.unavailable {
    background: #ffe6e6;
    color: var(--red);
}

.menu-info form {
    margin-top: 16px;
}

.menu-info .primary-btn {
    width: 100%;
    min-height: 46px;
    padding: 13px;
    font-size: 12px;
    border-radius: 11px;
}

.btn-disabled {
    background: #bcbcbc;
    color: white;
    cursor: not-allowed;
    width: 100%;
    min-height: 46px;
    border: none;
    border-radius: 11px;
    font-weight: 800;
    margin-top: 16px;
}

.empty-menu {
    grid-column: 1/-1;
    text-align: center;
    padding: 55px 20px;
    background: white;
    border: 1px solid #f0e5da;
    border-radius: 18px;
    color: var(--gray);
}

.empty-menu h3 {
    color: var(--dark);
    margin-bottom: 8px;
}

/* =====================================
   LOCATION
===================================== */

.location-section {
    background: linear-gradient(135deg,#f8eee2,#fff7ef);
    border-top: 1px solid #f0e2d4;
    border-bottom: 1px solid #f0e2d4;
}

.location-content {
    max-width: 1380px;
    margin: auto;
    padding: 85px 30px;
    display: grid;
    grid-template-columns: 1fr 1.2fr;
    gap: 55px;
    align-items: center;
}

.location-text small {
    color: var(--orange-dark);
    font-weight: 800;
    letter-spacing: 3px;
    font-size: 11px;
}

.location-text h2 {
    font-family: 'Playfair Display',serif;
    font-size: clamp(32px,4vw,45px);
    line-height: 1.2;
    margin: 17px 0;
}

.location-text p {
    color: var(--gray);
    line-height: 1.9;
    margin-bottom: 25px;
    font-size: 14px;
}

.location-map iframe {
    display: block;
    width: 100%;
    height: 370px;
    border: 0;
    border-radius: 20px;
    box-shadow: 0 15px 35px rgba(0,0,0,.12);
}

/* =====================================
   VIDEO SHOWCASE
===================================== */

.video-section {
    padding: 75px 20px;
    background: #fff;
}

.video-container {
    max-width: 950px;
    margin: auto;
}

.video-frame {
    margin-top: 30px;
    width: 100%;
    aspect-ratio: 16/9;
    border-radius: 20px;
    overflow: hidden;
    background: var(--dark);
    box-shadow: 0 15px 35px rgba(0,0,0,.12);
}

.video-frame iframe {
    width: 100%;
    height: 100%;
    border: 0;
}

/* =====================================
   SOCIAL MEDIA
===================================== */

.social-section {
    background: #f8eee2;
    padding: 65px 20px;
    text-align: center;
}

.social-links {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 12px;
    margin-top: 25px;
}

.social-links a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 13px 23px;
    border-radius: 30px;
    background: var(--dark);
    color: white;
    font-size: 13px;
    font-weight: 800;
    transition: .25s;
}

.social-links a:hover {
    background: var(--orange);
    transform: translateY(-3px);
}

/* =====================================
   FOOTER
===================================== */

footer {
    background:
        radial-gradient(circle at 50% 0%,rgba(232,121,36,.13),transparent 40%),
        #21150f;
    color: white;
    padding: 60px 30px 25px;
    text-align: center;
}

.footer-content {
    max-width: 900px;
    margin: auto;
}

.footer-brand {
    display: inline-flex;
    align-items: center;
    gap: 11px;
    margin-bottom: 18px;
}

.footer-brand-icon {
    width: 42px;
    height: 42px;
    border-radius: 13px;
    background: linear-gradient(145deg,#f69a45,#bd5c12);
    display: grid;
    place-items: center;
    font-size: 20px;
    animation: logoFloat 3s ease-in-out infinite;
}

.footer-logo {
    font-family: 'Playfair Display',serif;
    font-size: 29px;
    font-weight: 800;
}

.footer-logo span {
    color: #ffae59;
}

footer p {
    color: #c6b8ad;
    font-size: 13px;
    line-height: 1.8;
}

.footer-bottom {
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px solid #ffffff20;
}

/* =====================================
   CHAT BUTTON
===================================== */

#chat-button {
    position: fixed;
    right: 24px;
    bottom: 24px;
    width: 65px;
    height: 65px;
    border: 3px solid white;
    border-radius: 50%;
    background: linear-gradient(145deg,#f49a3d,#bd5c12);
    color: white;
    font-size: 27px;
    cursor: pointer;
    z-index: 9999;
    box-shadow: 0 9px 28px rgba(190,92,18,.35);
    animation: chatPulse 2.5s infinite;
}

@keyframes chatPulse {
    0%,100% {
        box-shadow: 0 9px 28px rgba(190,92,18,.35),0 0 0 0 rgba(232,121,36,.2);
    }
    50% {
        box-shadow: 0 9px 28px rgba(190,92,18,.25),0 0 0 10px rgba(232,121,36,.08);
    }
}

/* =====================================
   CHAT WINDOW
===================================== */

#chat-window {
    display: none;
    position: fixed;
    right: 25px;
    bottom: 105px;
    width: 390px;
    height: 560px;
    max-width: calc(100vw - 30px);
    max-height: calc(100dvh - 130px);
    background: white;
    border: 1px solid #f0e5da;
    border-radius: 22px;
    overflow: hidden;
    box-shadow: 0 20px 60px rgba(0,0,0,.2);
    z-index: 9998;
    flex-direction: column;
}

#chat-window.open {
    display: flex;
}

.chat-header {
    flex-shrink: 0;
    background: linear-gradient(125deg,#f18a2d,#a94d0e);
    color: white;
    padding: 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.chat-profile {
    display: flex;
    align-items: center;
    gap: 12px;
}

.chat-avatar {
    width: 45px;
    height: 45px;
    background: white;
    color: var(--orange);
    border-radius: 15px;
    display: grid;
    place-items: center;
    font-size: 23px;
}

.chat-header h3 {
    font-size: 15px;
}

.chat-header p {
    font-size: 11px;
    margin-top: 5px;
    color: #fff0df;
}

#chat-close {
    border: none;
    background: rgba(255,255,255,.15);
    color: white;
    font-size: 25px;
    cursor: pointer;
    width: 35px;
    height: 35px;
    border-radius: 50%;
}

#chat-messages {
    flex: 1;
    min-height: 0;
    padding: 16px;
    overflow-y: auto;
    background: #fffaf4;
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.chat-row {
    display: flex;
    align-items: flex-end;
    gap: 8px;
    max-width: 95%;
}

.user-row {
    align-self: flex-end;
    flex-direction: row-reverse;
}

.message-avatar {
    width: 29px;
    height: 29px;
    min-width: 29px;
    border-radius: 50%;
    background: #f5e2d0;
    display: grid;
    place-items: center;
    font-size: 13px;
}

.chat-message {
    padding: 12px 14px;
    border-radius: 16px;
    font-size: 13px;
    line-height: 1.65;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
    max-width: 285px;
}

.bot-message {
    background: white;
    color: var(--dark);
    border: 1px solid #f0e6dc;
    border-bottom-left-radius: 4px;
}

.user-message {
    background: linear-gradient(135deg,#f18a2d,#d96c19);
    color: white;
    border-bottom-right-radius: 4px;
}

.chat-time {
    display: block;
    font-size: 9px;
    opacity: .65;
    margin-top: 6px;
}

.chat-quick-replies {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    padding: 0 15px 12px;
    background: #fffaf4;
    flex-shrink: 0;
}

.chat-quick-replies button {
    background: white;
    border: 1px solid #e9d6c4;
    color: var(--orange-dark);
    padding: 8px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.chat-quick-replies button:hover {
    background: var(--orange);
    color: white;
}

.chat-typing {
    display: none;
    padding: 8px 15px;
    background: #fffaf4;
    color: #777;
    font-size: 11px;
}

.chat-input-area {
    display: flex;
    align-items: center;
    padding: 12px;
    gap: 9px;
    border-top: 1px solid #eee;
    background: white;
}

#chat-input {
    flex: 1;
    min-width: 0;
    min-height: 45px;
    padding: 13px 16px;
    border: 1px solid #e6ddd4;
    border-radius: 25px;
    outline: none;
    font-size: 16px;
}

#chat-input:focus {
    border-color: var(--orange);
}

#chat-send {
    width: 45px;
    height: 45px;
    border: none;
    border-radius: 50%;
    background: var(--orange);
    color: white;
    font-size: 19px;
    cursor: pointer;
}

#chat-send:disabled {
    opacity: .5;
    cursor: not-allowed;
}

/* =====================================
   RESPONSIVE
===================================== */

@media(max-width:1100px) {
    .menu-grid {
        grid-template-columns: repeat(3,minmax(0,1fr));
    }
}

@media(max-width:900px) {
    .nav-container {
        padding: 12px 20px;
    }

    nav {
        gap: 12px;
    }

    .intro {
        grid-template-columns: repeat(2,1fr);
    }

    .menu-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    .location-content {
        grid-template-columns: 1fr;
    }
}

@media(max-width:650px) {
    .nav-container {
        position: relative;
        min-height: 70px;
        padding: 10px 15px;
    }

    .logo-icon {
        width: 43px;
        height: 43px;
    }

    .logo-copy strong {
        font-size: 20px;
    }

    .logo-copy small {
        font-size: 7px;
    }

    .menu-toggle {
        display: grid;
        place-items: center;
    }

    nav {
        display: none;
        position: absolute;
        top: 100%;
        left: 0;
        width: 100%;
        padding: 18px;
        background: #fffaf4;
        border-top: 1px solid #eee0d1;
        box-shadow: 0 10px 20px rgba(0,0,0,.08);
        flex-direction: column;
        align-items: stretch;
        gap: 5px;
    }

    nav.active {
        display: flex;
    }

    nav a {
        padding: 13px;
        font-size: 14px;
    }

    nav .cart-link {
        text-align: center;
    }

    nav .signout-form {
        display: flex;
        width: 100%;
        margin-top: 5px;
    }

    nav .signout-btn {
        width: 100%;
        text-align: center;
        justify-content: center;
        padding: 14px;
    }

    .hero {
        min-height: 490px;
        background-position: 60% center;
    }

    .hero-content {
        padding: 60px 20px;
    }

    .hero h1 {
        font-size: clamp(38px,9vw,54px);
        letter-spacing: -1px;
    }

    .hero p {
        font-size: 14px;
    }

    .intro {
        grid-template-columns: 1fr;
        padding: 30px 15px;
    }

    .section {
        padding: 55px 14px;
    }

    .section-heading h2 {
        font-size: 32px;
    }

    .filters {
        justify-content: flex-start;
        flex-wrap: nowrap;
        overflow-x: auto;
        padding: 5px 2px 12px;
    }

    .filters button {
        flex-shrink: 0;
    }

    .menu-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 12px;
    }

    .image-container {
        height: clamp(120px,34vw,175px);
    }

    .menu-info {
        padding: 12px;
    }

    .menu-info h3 {
        font-size: 14px;
    }

    .menu-info p {
        font-size: 11px;
        min-height: 48px;
    }

    .price {
        font-size: 17px;
    }

    .location-content {
        padding: 55px 16px;
        gap: 25px;
    }

    .location-map iframe {
        height: 270px;
    }

    #chat-window {
        position: fixed;
        inset: 0;
        width: 100%;
        height: 100%;
        height: 100dvh;
        max-width: none;
        max-height: none;
        border-radius: 0;
        border: none;
        z-index: 10001;
        padding-bottom: env(safe-area-inset-bottom);
    }

    .chat-header {
        padding: calc(13px + env(safe-area-inset-top)) 15px 13px;
    }

    #chat-messages {
        padding: 15px 12px;
    }

    .chat-message {
        max-width: min(290px,calc(100vw - 90px));
    }

    .chat-quick-replies {
        max-height: 115px;
        overflow-y: auto;
        padding: 8px 12px 12px;
    }

    .chat-input-area {
        padding: 10px 12px;
        padding-bottom: max(10px,env(safe-area-inset-bottom));
    }

    #chat-button {
        width: 57px;
        height: 57px;
        right: 15px;
        bottom: max(15px,env(safe-area-inset-bottom));
    }

    body.chat-open #chat-button {
        display: none;
    }
}

@media(max-width:380px) {
    .menu-grid {
        grid-template-columns: 1fr;
    }

    .image-container {
        height: 210px;
    }

    .menu-info h3 {
        font-size: 16px;
    }

    .menu-info p {
        font-size: 12px;
        min-height: auto;
    }
}

button:focus-visible,
a:focus-visible,
input:focus-visible {
    outline: 3px solid rgba(228,123,32,.4);
    outline-offset: 3px;
}

@media(prefers-reduced-motion:reduce) {
    *,
    *::before,
    *::after {
        scroll-behavior: auto !important;
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }
}
</style>
</head>

<body>

<!-- =====================================
     NAVIGATION
===================================== -->

<header>

    <div class="nav-container">

        <a href="#home" class="logo">

            <div class="logo-icon">
                <svg viewBox="0 0 48 48" fill="none">
                    <circle cx="24" cy="25" r="15"
                        stroke="white" stroke-width="2.4"/>
                    <circle cx="24" cy="25" r="10.5"
                        stroke="white" stroke-width="1.4"/>
                    <path d="M9 7V17M5.5 7V12.5C5.5 15 7 17 9 17C11 17 12.5 15 12.5 12.5V7M9 17V39"
                        stroke="white" stroke-width="2"
                        stroke-linecap="round"/>
                    <path d="M36 7C32 11 32 17 36 20V39M36 7V20"
                        stroke="white" stroke-width="2"
                        stroke-linecap="round"/>
                </svg>
            </div>

            <span class="logo-copy">
                <strong>CRAVE <span>CORNER</span></strong>
                <small>GOOD FOOD • GREAT CRAVINGS</small>
            </span>

        </a>

        <button
            class="menu-toggle"
            id="menuToggle"
            type="button"
            aria-label="Open navigation menu"
            aria-expanded="false"
        >☰</button>

        <nav id="mainNavigation">

            <a href="#home">Home</a>
            <a href="#menu">Our Menu</a>
            <a href="#location">Location</a>
            <a href="#social">Social Media</a>

            <a href="#home" class="customer-nav">
                👤 <?= e($registeredCustomerName) ?>
            </a>

            <a href="cart.php" class="cart-link">
                🛒 Cart (<?= (int)$cartCount ?>)
            </a>

            <a href="customer_messages.php">💬 Messages</a>

            <form
                method="POST"
                action="index.php"
                class="signout-form"
                onsubmit="return confirm('Are you sure you want to sign out?');"
            >
                <input
                    type="hidden"
                    name="logout_token"
                    value="<?= e($logoutToken) ?>"
                >

                <button
                    type="submit"
                    name="customer_logout"
                    value="1"
                    class="signout-btn"
                >
                    🚪 Sign Out
                </button>
            </form>

        </nav>

    </div>

</header>

<!-- =====================================
     HERO
===================================== -->

<section class="hero" id="home">

    <div class="hero-content">

        <div class="hero-tag">
            ✨ FRESH FOOD. HAPPY MOMENTS.
        </div>

        <h1>
            GOOD FOOD.<br>
            <span>GREAT CRAVINGS.</span>
        </h1>

        <p>
            Welcome to CRAVE CORNER! Discover delicious meals,
            tasty snacks, and refreshing drinks made to satisfy
            every craving. Your next favorite bite is waiting.
        </p>

        <a href="#menu" class="primary-btn">
            Explore Our Menu →
        </a>

    </div>

</section>

<!-- =====================================
     FEATURES
===================================== -->

<section class="intro">

    <div class="intro-item">
        <div class="intro-icon">🍔</div>
        <div>
            <h3>Fresh and Delicious</h3>
            <p>Enjoy food made for your cravings.</p>
        </div>
    </div>

    <div class="intro-item">
        <div class="intro-icon">💛</div>
        <div>
            <h3>Customer Satisfaction</h3>
            <p>Your happiness is our priority.</p>
        </div>
    </div>

    <div class="intro-item">
        <div class="intro-icon">🥤</div>
        <div>
            <h3>Something for Everyone</h3>
            <p>Meals, snacks, and refreshing drinks.</p>
        </div>
    </div>

</section>

<!-- =====================================
     MENU
===================================== -->

<section class="section" id="menu">

    <div class="section-heading">

        <small>OUR SPECIALTIES</small>

        <h2>Explore Our Menu</h2>

        <p>
            Discover your favorites and enjoy every bite.
        </p>

    </div>

    <div class="search-wrapper">

        <input
            type="text"
            id="search"
            placeholder="Search food or drinks..."
            autocomplete="off"
            aria-label="Search menu items"
        >

    </div>

    <div class="filters">

        <button
            class="active"
            type="button"
            onclick="filterMenu('All', this)"
        >
            All Items
        </button>

        <?php while ($cat = $categories->fetch_assoc()): ?>

            <button
                type="button"
                data-category="<?= e($cat["category"]) ?>"
            >
                <?= e($cat["category"]) ?>
            </button>

        <?php endwhile; ?>

    </div>

    <div class="menu-grid" id="menuGrid">

        <?php if ($result->num_rows > 0): ?>

            <?php while ($item = $result->fetch_assoc()): ?>

                <?php
                    $available = (int)$item["stock"] > 0;

                    $image = !empty($item["image"])
                        ? $item["image"]
                        : "https://placehold.co/600x400?text=Crave+Corner";
                ?>

                <div
                    class="menu-card"
                    data-category="<?= e($item["category"]) ?>"
                    data-name="<?= e(strtolower($item["name"])) ?>"
                >

                    <div class="image-container">

                        <img
                            src="<?= e($image) ?>"
                            alt="<?= e($item["name"]) ?>"
                            loading="lazy"
                            onerror="this.onerror=null;this.src='https://placehold.co/600x400?text=Crave+Corner';"
                        >

                    </div>

                    <div class="menu-info">

                        <h3><?= e($item["name"]) ?></h3>

                        <p><?= e($item["description"]) ?></p>

                        <div class="price-row">

                            <div class="price">
                                <?= formatMoney($item["price"]) ?>
                            </div>

                            <?php if ($available): ?>

                                <span class="available">
                                    ● Available
                                </span>

                            <?php else: ?>

                                <span class="unavailable">
                                    ● Out of Stock
                                </span>

                            <?php endif; ?>

                        </div>

                        <?php if ($available): ?>

                            <form action="cart.php" method="POST">

                                <input
                                    type="hidden"
                                    name="menu_id"
                                    value="<?= (int)$item["id"] ?>"
                                >

                                <button
                                    class="primary-btn"
                                    type="submit"
                                    name="add_to_cart"
                                >
                                    🛒 Add to Cart
                                </button>

                            </form>

                        <?php else: ?>

                            <button
                                class="btn-disabled"
                                type="button"
                                disabled
                            >
                                Currently Unavailable
                            </button>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty-menu">
                <h3>No menu items available.</h3>
                <p>Please check again later.</p>
            </div>

        <?php endif; ?>

        <div class="empty-menu" id="emptyMenu" style="display:none;">
            <h3>No menu items found.</h3>
            <p>Try searching for another food or drink.</p>
        </div>

    </div>

</section>

<!-- =====================================
     LOCATION
===================================== -->

<section class="location-section" id="location">

    <div class="location-content">

        <div class="location-text">

            <small>COME VISIT US</small>

            <h2>Find Your Way to CRAVE CORNER</h2>

            <p>
                Looking for delicious food and a place to satisfy
                your cravings? Visit us in Tagbina, Surigao del Sur,
                Philippines. We look forward to serving you!
            </p>

            <a
                href="https://www.google.com/maps/search/?api=1&query=Tagbina+Surigao+del+Sur"
                target="_blank"
                rel="noopener noreferrer"
                class="primary-btn"
            >
                View on Google Maps →
            </a>

        </div>

        <div class="location-map">

            <iframe
                src="https://maps.google.com/maps?q=Tagbina%20Surigao%20del%20Sur&t=&z=16&ie=UTF8&iwloc=&output=embed"
                loading="lazy"
                title="CRAVE CORNER Location"
                allowfullscreen
            ></iframe>

        </div>

    </div>

</section>

<!-- =====================================
     FOOD VIDEO SHOWCASE
===================================== -->

<section class="video-section" id="showcase">

    <div class="video-container">

        <div class="section-heading">

            <small>DISCOVER OUR FOOD</small>

            <h2>A Taste of CRAVE CORNER</h2>

            <p>
                Explore our food, drinks, and the experience
                waiting for you at CRAVE CORNER.
            </p>

        </div>

        <div class="video-frame">

            <iframe
                src="https://www.youtube.com/embed/REPLACE_WITH_YOUR_VIDEO_ID"
                title="CRAVE CORNER Food Showcase"
                loading="lazy"
                allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                allowfullscreen
                referrerpolicy="strict-origin-when-cross-origin"
            ></iframe>

        </div>

    </div>

</section>

<!-- =====================================
     SOCIAL MEDIA
===================================== -->

<section class="social-section" id="social">

    <div class="section-heading">

        <small>STAY CONNECTED</small>

        <h2>Follow CRAVE CORNER</h2>

        <p>
            Discover our delicious offerings and share
            your favorite food moments with friends.
        </p>

    </div>

    <div class="social-links">

        <a
            href="<?= e($facebookPage) ?>"
            target="_blank"
            rel="noopener noreferrer"
        >
            f Facebook
        </a>

        <a
            href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($websiteUrl) ?>"
            target="_blank"
            rel="noopener noreferrer"
        >
            ↗ Share Our Website
        </a>

        <a href="mailto:?subject=Visit%20CRAVE%20CORNER">
            ✉ Email Us
        </a>

        <button
            type="button"
            class="primary-btn"
            id="shareWebsite"
        >
            📲 Share with Friends
        </button>

    </div>

</section>

<!-- =====================================
     FOOTER
===================================== -->

<footer>

    <div class="footer-content">

        <div class="footer-brand">

            <div class="footer-brand-icon">🍴</div>

            <div class="footer-logo">
                CRAVE <span>CORNER</span>
            </div>

        </div>

        <p>Good Food. Great Cravings.</p>

        <p>
            Delicious meals, tasty snacks, and refreshing drinks.
        </p>

        <p>
            Tagbina, Surigao del Sur, Philippines.
        </p>

        <div class="footer-bottom">

            <p>
                &copy; <?= date("Y") ?> CRAVE CORNER.
                All rights reserved.
            </p>

        </div>

    </div>

</footer>

<!-- =====================================
     CHAT BUTTON
===================================== -->

<button
    id="chat-button"
    type="button"
    aria-label="Open customer chat"
    aria-expanded="false"
>
    💬
</button>

<!-- =====================================
     CHAT WINDOW
===================================== -->

<div id="chat-window" aria-label="CRAVE CORNER customer chat">

    <div class="chat-header">

        <div class="chat-profile">

            <div class="chat-avatar">🍴</div>

            <div>
                <h3>CRAVE CORNER</h3>
                <p>● Customer Assistant Online</p>
            </div>

        </div>

        <button
            id="chat-close"
            type="button"
            aria-label="Close chat"
        >
            &times;
        </button>

    </div>

    <div id="chat-messages" aria-live="polite">

        <div class="chat-row">

            <div class="message-avatar">🍴</div>

            <div class="chat-message bot-message">Good day! 👋 Welcome to CRAVE CORNER!

It's our pleasure to have you here. ❤️

I'm your virtual customer assistant. I'm happy to help you discover delicious food, refreshing drinks, and great menu selections.

You can ask me about our menu, prices, availability, recommendations, and ordering process.

What can I help you with today? 😊

                <span class="chat-time">
                    CRAVE CORNER · Just now
                </span>

            </div>

        </div>

    </div>

    <div class="chat-quick-replies" id="chat-quick-replies">

        <button type="button" data-message="Show me your menu">
            🍔 Our Menu
        </button>

        <button type="button" data-message="Show me available drinks">
            🥤 Drinks
        </button>

        <button type="button" data-message="What do you recommend?">
            😋 Recommendations
        </button>

        <button type="button" data-message="How can I place an order?">
            🛒 How to Order
        </button>

        <button type="button" data-message="Where are you located?">
            📍 Location
        </button>

    </div>

    <div class="chat-typing" id="chat-typing">
        CRAVE CORNER is typing... 😊
    </div>

    <form class="chat-input-area" id="chat-form">

        <input
            type="text"
            id="chat-input"
            placeholder="Type your message..."
            autocomplete="off"
            maxlength="1000"
            required
        >

        <button
            type="submit"
            id="chat-send"
            aria-label="Send message"
        >
            ➤
        </button>

    </form>

</div>

<!-- =====================================
     JAVASCRIPT
===================================== -->

<script>

/* =====================================
   MOBILE NAVIGATION
===================================== */

const menuToggle = document.getElementById("menuToggle");
const mainNavigation = document.getElementById("mainNavigation");

menuToggle.addEventListener("click", function() {

    const isOpen = mainNavigation.classList.toggle("active");

    menuToggle.textContent = isOpen ? "✕" : "☰";

    menuToggle.setAttribute("aria-expanded", String(isOpen));

    menuToggle.setAttribute(
        "aria-label",
        isOpen ? "Close navigation menu" : "Open navigation menu"
    );

});

mainNavigation.querySelectorAll("a").forEach(link => {

    link.addEventListener("click", function() {

        mainNavigation.classList.remove("active");

        menuToggle.textContent = "☰";

        menuToggle.setAttribute("aria-expanded", "false");

    });

});

/* =====================================
   MENU SEARCH AND FILTER
===================================== */

let selectedCategory = "All";

function filterMenu(category, button) {

    selectedCategory = category;

    document.querySelectorAll(".filters button").forEach(btn => {
        btn.classList.remove("active");
    });

    button.classList.add("active");

    searchMenu();

}

document.querySelectorAll(".filters button[data-category]").forEach(button => {

    button.addEventListener("click", function() {

        filterMenu(this.dataset.category, this);

    });

});

function searchMenu() {

    const search = document
        .getElementById("search")
        .value
        .toLowerCase()
        .trim();

    const cards = document.querySelectorAll(".menu-card");

    let visible = 0;

    cards.forEach(card => {

        const matchesSearch =
            card.dataset.name.includes(search);

        const matchesCategory =
            selectedCategory === "All" ||
            card.dataset.category === selectedCategory;

        const show = matchesSearch && matchesCategory;

        card.style.display = show ? "" : "none";

        if (show) {
            visible++;
        }

    });

    document.getElementById("emptyMenu").style.display =
        visible === 0 ? "block" : "none";

}

document.getElementById("search").addEventListener("input", searchMenu);

/* =====================================
   WEBSITE SHARING
===================================== */

const shareButton = document.getElementById("shareWebsite");

if (shareButton) {

    shareButton.addEventListener("click", async function() {

        const shareData = {
            title: "CRAVE CORNER",
            text: "Good Food. Great Cravings! Discover delicious food and refreshing drinks at CRAVE CORNER.",
            url: window.location.href
        };

        try {

            if (navigator.share) {

                await navigator.share(shareData);

            } else if (
                navigator.clipboard &&
                window.isSecureContext
            ) {

                await navigator.clipboard.writeText(window.location.href);

                alert("Website link copied! Share CRAVE CORNER with your friends.");

            } else {

                prompt(
                    "Copy and share this website link:",
                    window.location.href
                );

            }

        } catch (error) {

            if (error.name !== "AbortError") {
                console.error("Sharing failed:", error);
                alert("Unable to share right now. Please try again.");
            }

        }

    });

}

/* =====================================
   CHAT ELEMENTS
===================================== */

const chatButton = document.getElementById("chat-button");
const chatWindow = document.getElementById("chat-window");
const chatClose = document.getElementById("chat-close");
const chatForm = document.getElementById("chat-form");
const chatInput = document.getElementById("chat-input");
const chatMessages = document.getElementById("chat-messages");
const chatTyping = document.getElementById("chat-typing");
const chatSend = document.getElementById("chat-send");
const quickReplies = document.getElementById("chat-quick-replies");

const chatToken = <?= json_encode($chatToken) ?>;

let isSending = false;

/* =====================================
   OPEN AND CLOSE CHAT
===================================== */

function openChat() {

    chatWindow.classList.add("open");

    document.body.classList.add("chat-open");

    chatMessages.scrollTop = chatMessages.scrollHeight;

    chatButton.setAttribute("aria-expanded", "true");

    setTimeout(() => {
        chatInput.focus();
    }, 100);

}

function closeChat() {

    chatWindow.classList.remove("open");

    document.body.classList.remove("chat-open");

    chatButton.setAttribute("aria-expanded", "false");

}

chatButton.addEventListener("click", function() {

    if (chatWindow.classList.contains("open")) {
        closeChat();
    } else {
        openChat();
    }

});

chatClose.addEventListener("click", closeChat);

/* =====================================
   ESCAPE KEY
===================================== */

document.addEventListener("keydown", function(event) {

    if (
        event.key === "Escape" &&
        chatWindow.classList.contains("open")
    ) {
        closeChat();
    }

});

/* =====================================
   MESSAGE TIME
===================================== */

function getChatTime() {

    return new Date().toLocaleTimeString([], {
        hour: "2-digit",
        minute: "2-digit"
    });

}

/* =====================================
   ADD MESSAGE
===================================== */

function addMessage(message, sender) {

    const row = document.createElement("div");

    row.className =
        "chat-row " +
        (sender === "user" ? "user-row" : "");

    const avatar = document.createElement("div");

    avatar.className = "message-avatar";

    avatar.textContent =
        sender === "user" ? "👤" : "🍴";

    const bubble = document.createElement("div");

    bubble.className =
        "chat-message " +
        (sender === "user" ? "user-message" : "bot-message");

    bubble.appendChild(
        document.createTextNode(message)
    );

    const time = document.createElement("span");

    time.className = "chat-time";

    time.textContent =
        sender === "user"
            ? "You · " + getChatTime()
            : "CRAVE CORNER · " + getChatTime();

    bubble.appendChild(time);

    row.appendChild(avatar);
    row.appendChild(bubble);

    chatMessages.appendChild(row);

    chatMessages.scrollTop = chatMessages.scrollHeight;

}

/* =====================================
   TYPING INDICATOR
===================================== */

function showTyping(show) {

    chatTyping.style.display =
        show ? "block" : "none";

    chatMessages.scrollTop =
        chatMessages.scrollHeight;

}

/* =====================================
   SEND CHAT MESSAGE
===================================== */

async function sendChatMessage(message) {

    message = String(message || "").trim();

    if (!message || isSending) {
        return;
    }

    isSending = true;

    addMessage(message, "user");

    chatInput.value = "";

    chatSend.disabled = true;
    chatInput.disabled = true;

    showTyping(true);

    try {

        const response = await fetch("./index.php?chatbot=1", {

            method: "POST",

            headers: {
                "Content-Type": "application/json",
                "Accept": "application/json"
            },

            credentials: "same-origin",

            body: JSON.stringify({
                token: chatToken,
                message: message
            })

        });

        const responseText = await response.text();

        let data;

        try {

            data = JSON.parse(responseText);

        } catch (error) {

            console.error("Invalid server response:", responseText);

            throw new Error("Invalid server response.");

        }

        if (!response.ok || data.success !== true) {

            throw new Error(
                data.reply || "Unable to process your message."
            );

        }

        addMessage(data.reply, "bot");

    } catch (error) {

        console.error("CRAVE CORNER Chat Error:", error);

        addMessage(
            "I'm sorry! 😔 I'm having trouble responding right now. Please try again in a moment. Thank you for your patience! ❤️",
            "bot"
        );

    } finally {

        showTyping(false);

        isSending = false;

        chatSend.disabled = false;
        chatInput.disabled = false;

        if (chatWindow.classList.contains("open")) {
            chatInput.focus();
        }

    }

}

/* =====================================
   CHAT FORM
===================================== */

chatForm.addEventListener("submit", function(event) {

    event.preventDefault();

    sendChatMessage(chatInput.value);

});

/* =====================================
   QUICK REPLIES
===================================== */

quickReplies.addEventListener("click", function(event) {

    const button = event.target.closest("button");

    if (!button || isSending) {
        return;
    }

    const message = button.dataset.message;

    if (message) {
        sendChatMessage(message);
    }

});

/* =====================================
   ENTER KEY
===================================== */

chatInput.addEventListener("keydown", function(event) {

    if (event.key === "Enter" && !event.shiftKey) {

        event.preventDefault();

        chatForm.requestSubmit();

    }

});

/* =====================================
   INITIAL CHAT STATE
===================================== */

document.body.classList.remove("chat-open");

chatWindow.classList.remove("open");

</script>

</body>
</html>