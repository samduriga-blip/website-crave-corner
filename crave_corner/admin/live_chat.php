
<?php

ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/config/database.php";

/* =========================================
   SEND JSON RESPONSE
========================================= */

function chatResponse($success, $reply, $status = 200)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status);

    echo json_encode([
        "success" => $success,
        "reply" => $reply
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/* =========================================
   TEXT HELPERS
========================================= */

function normalizeText($text)
{
    $text = trim((string)$text);

    if (function_exists("mb_strtolower")) {
        $text = mb_strtolower($text, "UTF-8");
    } else {
        $text = strtolower($text);
    }

    $text = preg_replace('/[^a-z0-9\s]/i', ' ', $text);

    return trim(preg_replace('/\s+/', ' ', $text));
}

function hasKeyword($text, $keywords)
{
    $text = normalizeText($text);

    foreach ($keywords as $keyword) {
        $keyword = normalizeText($keyword);

        if ($keyword === "") {
            continue;
        }

        $pattern = '/(^|\s)' . preg_quote($keyword, '/') . '($|\s)/i';

        if (preg_match($pattern, $text)) {
            return true;
        }
    }

    return false;
}

function formatMoney($amount)
{
    return "₱" . number_format((float)$amount, 2);
}

/* =========================================
   DETECT DRINKS
========================================= */

function isDrink($item)
{
    $category = normalizeText($item["category"] ?? "");
    $name = normalizeText($item["name"] ?? "");
    $description = normalizeText($item["description"] ?? "");

    $drinkWords = [
        "drink",
        "drinks",
        "beverage",
        "beverages",
        "coffee",
        "tea",
        "milk tea",
        "juice",
        "smoothie",
        "shake",
        "soda",
        "soft drink",
        "refreshment",
        "refreshments"
    ];

    return hasKeyword($category, $drinkWords)
        || hasKeyword($name, $drinkWords)
        || hasKeyword($description, $drinkWords);
}

/* =========================================
   DETECT SNACKS
========================================= */

function isSnack($item)
{
    $category = normalizeText($item["category"] ?? "");
    $name = normalizeText($item["name"] ?? "");
    $description = normalizeText($item["description"] ?? "");

    $snackWords = [
        "snack",
        "snacks",
        "appetizer",
        "appetizers",
        "fries",
        "sandwich",
        "burger",
        "dessert",
        "desserts",
        "pastry",
        "pastries",
        "side dish",
        "finger food"
    ];

    return hasKeyword($category, $snackWords)
        || hasKeyword($name, $snackWords)
        || hasKeyword($description, $snackWords);
}

/* =========================================
   FORMAT MENU ITEMS
========================================= */

function formatItems($items, $title)
{
    if (empty($items)) {
        return "Sorry, we couldn't find any matching menu items. 😊";
    }

    $reply = "🍴 " . $title . "\n\n";

    foreach ($items as $item) {

        $reply .= "🍽️ " . $item["name"] . "\n";

        if (!empty($item["description"])) {
            $reply .= $item["description"] . "\n";
        }

        $reply .= "Price: " . formatMoney($item["price"]) . "\n";

        $stock = (int)$item["stock"];

        if ($stock > 0) {
            $reply .= "Availability: ✅ Available\n";
            $reply .= "Stock: " . $stock . "\n";
        } else {
            $reply .= "Availability: ❌ Out of stock\n";
        }

        $reply .= "\n";
    }

    $reply .= "Would you like to know more about any of these items? 😊";

    return trim($reply);
}

/* =========================================
   MAIN CHATBOT
========================================= */

try {

    /* DATABASE CHECK */

    if (!isset($conn) || !($conn instanceof mysqli)) {
        throw new Exception("Invalid database connection.");
    }

    /* REQUEST CHECK */

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        chatResponse(false, "Invalid request method.", 405);
    }

    $input = json_decode(file_get_contents("php://input"), true);

    if (!is_array($input)) {
        chatResponse(false, "Invalid message request.", 400);
    }

    $message = trim($input["message"] ?? "");
    $token = $input["token"] ?? "";

    if ($message === "") {
        chatResponse(false, "Please enter a message.", 400);
    }

    if (strlen($message) > 1000) {
        chatResponse(false, "Your message is too long.", 400);
    }

    /* SESSION TOKEN CHECK */

    $sessionToken = $_SESSION["chatbot_token"] ?? "";

    if (
        $sessionToken === "" ||
        !is_string($token) ||
        $token === "" ||
        !hash_equals($sessionToken, $token)
    ) {
        chatResponse(
            false,
            "Your chat session has expired. Please refresh the page.",
            403
        );
    }

    $msg = normalizeText($message);

    /* =====================================
       LOAD MENU FROM DATABASE
    ===================================== */

    $sql = "
        SELECT
            id,
            name,
            description,
            category,
            price,
            stock
        FROM menu_items
        WHERE id IN (
            SELECT MIN(id)
            FROM menu_items
            GROUP BY LOWER(TRIM(name))
        )
        ORDER BY category ASC, name ASC
    ";

    $result = $conn->query($sql);

    if (!$result) {
        throw new Exception("Menu query failed: " . $conn->error);
    }

    $menu = [];

    while ($row = $result->fetch_assoc()) {
        $menu[] = $row;
    }

    if (empty($menu)) {
        chatResponse(
            true,
            "Welcome to CRAVE CORNER! 😊 Our menu is currently being updated."
        );
    }

    /* =====================================
       FIND SPECIFIC MENU ITEM
    ===================================== */

    $matchedItem = null;
    $longestMatch = 0;

    foreach ($menu as $item) {

        $itemName = normalizeText($item["name"]);

        if ($itemName === "") {
            continue;
        }

        $searchText = " " . $msg . " ";

        if (strpos($searchText, " " . $itemName . " ") !== false) {

            if (strlen($itemName) > $longestMatch) {
                $matchedItem = $item;
                $longestMatch = strlen($itemName);
            }
        }
    }

    /* =====================================
       GREETINGS
    ===================================== */

    if (preg_match(
        '/^(hi|hello|hey|good morning|good afternoon|good evening|kumusta|maayong adlaw)(\s|$)/',
        $msg
    )) {

        chatResponse(
            true,
            "Hello! 👋 Welcome to CRAVE CORNER!\n\n" .
            "Thank you for visiting us. I'm happy to help you today. 😊\n\n" .
            "You can ask me about our menu, available drinks, food prices, recommendations, and ordering.\n\n" .
            "What would you like to know?"
        );
    }

    /* =====================================
       THANK YOU
    ===================================== */

    if (hasKeyword($msg, [
        "thank you",
        "thanks",
        "thank u",
        "salamat"
    ])) {

        chatResponse(
            true,
            "You're very welcome! ❤️ Thank you for choosing CRAVE CORNER. We hope to serve you again!"
        );
    }

    /* =====================================
       SHOW AVAILABLE DRINKS
    ===================================== */

    if (
        hasKeyword($msg, [
            "drink",
            "drinks",
            "beverage",
            "beverages",
            "coffee",
            "tea",
            "juice",
            "milk tea",
            "smoothie"
        ])
        &&
        hasKeyword($msg, [
            "available",
            "show",
            "list",
            "menu",
            "have",
            "what",
            "your",
            "display"
        ])
    ) {

        $drinks = [];

        foreach ($menu as $item) {

            if (
                isDrink($item) &&
                (int)$item["stock"] > 0
            ) {
                $drinks[] = $item;
            }
        }

        if (!empty($drinks)) {

            chatResponse(
                true,
                formatItems($drinks, "OUR AVAILABLE DRINKS 🥤")
            );

        }

        /* Check whether drink items exist but are out of stock */

        $outOfStockDrinks = [];

        foreach ($menu as $item) {

            if (isDrink($item)) {
                $outOfStockDrinks[] = $item;
            }
        }

        if (!empty($outOfStockDrinks)) {

            chatResponse(
                true,
                "Sorry! All our listed drinks are currently out of stock. 😔\n\n" .
                formatItems($outOfStockDrinks, "DRINK MENU")
            );
        }

        /* Show actual categories if no drink category was identified */

        $categoryNames = [];

        foreach ($menu as $item) {
            $category = trim($item["category"] ?? "");

            if ($category !== "") {
                $categoryNames[] = $category;
            }
        }

        $categoryNames = array_unique($categoryNames);

        chatResponse(
            true,
            "I'd be happy to show you our drinks! 😊 However, I couldn't identify a drinks category in our menu database.\n\n" .
            "Our current menu categories are: " .
            (empty($categoryNames) ? "Not specified" : implode(", ", $categoryNames)) .
            "."
        );
    }

    /* =====================================
       SPECIFIC MENU ITEM
    ===================================== */

    if ($matchedItem !== null) {

        $reply = "🍽️ " . $matchedItem["name"] . "\n\n";

        if (!empty($matchedItem["description"])) {
            $reply .= $matchedItem["description"] . "\n\n";
        }

        $reply .= "Category: " .
            ($matchedItem["category"] ?: "Not specified") . "\n";

        $reply .= "Price: " .
            formatMoney($matchedItem["price"]) . "\n";

        if ((int)$matchedItem["stock"] > 0) {

            $reply .= "Availability: ✅ Available\n";
            $reply .= "Stock: " . (int)$matchedItem["stock"] . "\n\n";
            $reply .= "You can select this item from our menu and add it to your cart. 😊";

        } else {

            $reply .= "Availability: ❌ Out of stock\n\n";
            $reply .= "Please check our other available items.";

        }

        chatResponse(true, $reply);
    }

    /* =====================================
       SHOW ALL MENU ITEMS
    ===================================== */

    if (
        $msg === "menu" ||
        hasKeyword($msg, [
            "show menu",
            "show me your menu",
            "your menu",
            "all menu",
            "food menu",
            "what do you have",
            "what food do you have",
            "list menu"
        ])
    ) {

        chatResponse(
            true,
            formatItems($menu, "CRAVE CORNER MENU")
        );
    }

    /* =====================================
       AVAILABLE FOOD
    ===================================== */

    if (
        hasKeyword($msg, ["food", "foods", "meal", "meals"]) &&
        hasKeyword($msg, ["available", "show", "list", "what", "have"])
    ) {

        $availableFood = [];

        foreach ($menu as $item) {

            if (
                !isDrink($item) &&
                (int)$item["stock"] > 0
            ) {
                $availableFood[] = $item;
            }
        }

        chatResponse(
            true,
            formatItems($availableFood, "AVAILABLE FOOD ITEMS 🍔")
        );
    }

    /* =====================================
       SHOW ALL AVAILABLE ITEMS
    ===================================== */

    if (hasKeyword($msg, [
        "available items",
        "what is available",
        "what are available",
        "in stock",
        "available menu"
    ])) {

        $availableItems = [];

        foreach ($menu as $item) {

            if ((int)$item["stock"] > 0) {
                $availableItems[] = $item;
            }
        }

        chatResponse(
            true,
            formatItems($availableItems, "AVAILABLE MENU ITEMS")
        );
    }

    /* =====================================
       OUT OF STOCK ITEMS
    ===================================== */

    if (hasKeyword($msg, [
        "out of stock",
        "sold out",
        "unavailable items"
    ])) {

        $unavailable = [];

        foreach ($menu as $item) {

            if ((int)$item["stock"] <= 0) {
                $unavailable[] = $item;
            }
        }

        if (empty($unavailable)) {

            chatResponse(
                true,
                "Good news! All our listed menu items currently have stock. 😊"
            );

        }

        chatResponse(
            true,
            formatItems($unavailable, "CURRENTLY OUT OF STOCK")
        );
    }

    /* =====================================
       PRICES
    ===================================== */

    if (hasKeyword($msg, [
        "price",
        "prices",
        "how much",
        "cost",
        "presyo",
        "magkano"
    ])) {

        chatResponse(
            true,
            formatItems($menu, "OUR MENU AND PRICES")
        );
    }

    /* =====================================
       RECOMMENDATIONS
    ===================================== */

    if (hasKeyword($msg, [
        "recommend",
        "recommendation",
        "suggest",
        "suggestion",
        "what should i eat",
        "what do you recommend",
        "unsa may lami"
    ])) {

        $available = array_values(array_filter($menu, function ($item) {
            return (int)$item["stock"] > 0;
        }));

        if (empty($available)) {
            chatResponse(true, "Sorry! We currently have no available menu items.");
        }

        shuffle($available);

        chatResponse(
            true,
            formatItems(
                array_slice($available, 0, 3),
                "OUR RECOMMENDATIONS 😋"
            )
        );
    }

    /* =====================================
       ORDERING
    ===================================== */

    if (hasKeyword($msg, [
        "order",
        "ordering",
        "buy",
        "purchase",
        "add to cart",
        "how to order",
        "place an order"
    ])) {

        chatResponse(
            true,
            "Ordering from CRAVE CORNER is easy! 😊\n\n" .
            "1. Browse our menu.\n" .
            "2. Choose your favorite food or drink.\n" .
            "3. Click Add to Cart.\n" .
            "4. Open your cart.\n" .
            "5. Review your order and continue to checkout.\n\n" .
            "What would you like to order today?"
        );
    }

    /* =====================================
       LOCATION
    ===================================== */

    if (hasKeyword($msg, [
        "location",
        "address",
        "where are you",
        "where is your restaurant",
        "where are you located"
    ])) {

        chatResponse(
            true,
            "📍 CRAVE CORNER is located in Tagbina, Surigao del Sur, Philippines.\n\n" .
            "You can also check the Location section on our website for directions. 😊"
        );
    }

    /* =====================================
       OPENING HOURS
    ===================================== */

    if (hasKeyword($msg, [
        "opening hours",
        "business hours",
        "what time do you open",
        "closing time",
        "open today",
        "what time are you open"
    ])) {

        chatResponse(
            true,
            "Thank you for asking! 😊 Our opening hours are not currently listed in the chatbot database. Please contact our staff to confirm our schedule."
        );
    }

    /* =====================================
       DELIVERY
    ===================================== */

    if (hasKeyword($msg, [
        "delivery",
        "deliver",
        "home delivery",
        "do you deliver"
    ])) {

        chatResponse(
            true,
            "Thank you for your interest in CRAVE CORNER! 😊 Please contact our staff to confirm delivery availability and fees."
        );
    }

    /* =====================================
       PAYMENT
    ===================================== */

    if (hasKeyword($msg, [
        "payment",
        "gcash",
        "cash",
        "payment method",
        "how can i pay"
    ])) {

        chatResponse(
            true,
            "For payment information, please contact CRAVE CORNER staff to confirm the available payment methods. 😊"
        );
    }

    /* =====================================
       RESERVATION
    ===================================== */

    if (hasKeyword($msg, [
        "reservation",
        "reserve",
        "book a table",
        "table reservation"
    ])) {

        chatResponse(
            true,
            "We'd be happy to help with your reservation! 😊 Please contact our staff to confirm table availability."
        );
    }

    /* =====================================
       HUMAN SUPPORT
    ===================================== */

    if (hasKeyword($msg, [
        "human",
        "staff",
        "owner",
        "manager",
        "customer service",
        "talk to someone"
    ])) {

        chatResponse(
            true,
            "Of course! 😊 Please contact CRAVE CORNER staff directly for personal assistance."
        );
    }

    /* =====================================
       GOODBYE
    ===================================== */

    if (hasKeyword($msg, ["bye", "goodbye", "see you"])) {

        chatResponse(
            true,
            "Thank you for visiting CRAVE CORNER! ❤️ We hope to see you again. Have a wonderful day!"
        );
    }

    /* =====================================
       DEFAULT RESPONSE
    ===================================== */

    chatResponse(
        true,
        "I'd be happy to help you! 😊\n\n" .
        "You can ask me questions like:\n\n" .
        "• Show me your menu\n" .
        "• Show me available drinks\n" .
        "• What food is available?\n" .
        "• How much is this item?\n" .
        "• What do you recommend?\n" .
        "• How can I place an order?\n" .
        "• Where are you located?\n\n" .
        "What would you like to know?"
    );

} catch (Throwable $error) {

    error_log(
        "CRAVE CORNER CHAT ERROR: " . $error->getMessage()
    );

    chatResponse(
        false,
        "The chatbot encountered a database or server error. Please check your PHP error log.",
        500
    );
}
