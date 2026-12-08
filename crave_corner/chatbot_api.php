
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header("Content-Type: application/json; charset=UTF-8");

/* =========================================
   LOAD CONFIGURATION
========================================= */

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/openai.php";

/* =========================================
   JSON RESPONSE
========================================= */

function sendJson($success, $reply, $status = 200)
{
    http_response_code($status);

    echo json_encode([
        "success" => $success,
        "reply" => $reply
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/* =========================================
   VALIDATE REQUEST
========================================= */

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(false, "Invalid request method.", 405);
}

if (!function_exists("curl_init")) {
    sendJson(false, "PHP cURL is not enabled. Please enable the cURL extension in XAMPP.", 500);
}

if (!defined("OPENAI_API_KEY") || !defined("OPENAI_MODEL")) {
    sendJson(false, "The AI assistant is not configured. Check config/openai.php.", 500);
}

if (
    trim(OPENAI_API_KEY) === "" ||
    OPENAI_API_KEY === "YOUR_REAL_OPENAI_API_KEY" ||
    OPENAI_API_KEY === "YOUR_ACTUAL_OPENAI_API_KEY"
) {
    sendJson(false, "Please configure your actual OpenAI API key in config/openai.php.", 500);
}

/* =========================================
   READ JSON REQUEST
========================================= */

$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input)) {
    sendJson(false, "Invalid message format. Please refresh the page.", 400);
}

/* =========================================
   VALIDATE CHAT TOKEN
========================================= */

$token = $input["token"] ?? "";

if (
    empty($_SESSION["chatbot_token"]) ||
    !is_string($token) ||
    !hash_equals($_SESSION["chatbot_token"], $token)
) {
    sendJson(
        false,
        "Your chat session expired. Please refresh the page.",
        403
    );
}

/* =========================================
   READ CONVERSATION HISTORY
========================================= */

$messages = [];

if (
    isset($input["messages"]) &&
    is_array($input["messages"])
) {
    foreach ($input["messages"] as $msg) {

        if (!is_array($msg)) {
            continue;
        }

        $role = $msg["role"] ?? "";
        $content = trim((string)($msg["content"] ?? ""));

        if (
            in_array($role, ["user", "assistant"], true) &&
            $content !== ""
        ) {
            $messages[] = [
                "role" => $role,
                "content" => substr($content, 0, 1000)
            ];
        }
    }
}

/* =========================================
   FALLBACK MESSAGE
========================================= */

if (empty($messages) && isset($input["message"])) {

    $message = trim((string)$input["message"]);

    if ($message !== "") {
        $messages[] = [
            "role" => "user",
            "content" => substr($message, 0, 1000)
        ];
    }
}

/* =========================================
   VALIDATE CUSTOMER MESSAGE
========================================= */

if (
    empty($messages) ||
    end($messages)["role"] !== "user"
) {
    sendJson(false, "Please enter a message.", 400);
}

$message = trim(end($messages)["content"]);

if ($message === "") {
    sendJson(false, "Please enter a message.", 400);
}

if (
    function_exists("mb_strlen")
        ? mb_strlen($message) > 1000
        : strlen($message) > 1000
) {
    sendJson(
        false,
        "Please keep your message under 1,000 characters.",
        400
    );
}

$messages = array_slice($messages, -12);

/* =========================================
   GET RESTAURANT MENU FROM DATABASE
========================================= */

$result = $conn->query("
    SELECT *
    FROM menu_items
    ORDER BY name ASC
");

if (!$result) {

    error_log("CRAVE CORNER DATABASE ERROR: " . $conn->error);

    sendJson(
        false,
        "Sorry, I cannot access our restaurant menu right now.",
        500
    );
}

$menuItems = [];
$availableItems = [];
$unavailableItems = [];

while ($row = $result->fetch_assoc()) {

    $name = trim((string)($row["name"] ?? ""));

    if ($name === "") {
        continue;
    }

    $price = (float)($row["price"] ?? 0);
    $stock = (int)($row["stock"] ?? 0);

    $item = [
        "name" => $name,
        "description" => trim((string)($row["description"] ?? "")),
        "category" => trim((string)($row["category"] ?? "")),
        "price" => number_format($price, 2, ".", ""),
        "stock" => $stock,
        "availability" => $stock > 0 ? "Available" : "Out of stock"
    ];

    $menuItems[] = $item;

    if ($stock > 0) {
        $availableItems[] = $item;
    } else {
        $unavailableItems[] = $item;
    }
}

/* =========================================
   CONVERT MENU TO JSON
========================================= */

$menuJson = json_encode(
    $menuItems,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
);

$availableJson = json_encode(
    $availableItems,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
);

$unavailableJson = json_encode(
    $unavailableItems,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
);

if (
    $menuJson === false ||
    $availableJson === false ||
    $unavailableJson === false
) {
    sendJson(
        false,
        "Unable to read the restaurant menu.",
        500
    );
}

/* =========================================
   AI CUSTOMER SERVICE INSTRUCTIONS
========================================= */

$instructions = <<<PROMPT

You are the official AI customer service assistant of CRAVE CORNER.

You must communicate like a friendly and helpful restaurant employee.

RESTAURANT INFORMATION:

Restaurant Name: CRAVE CORNER
Location: Tagbina, Surigao del Sur, Philippines.

PERSONALITY:

- Friendly, polite, and welcoming.
- Natural and conversational.
- Professional but not overly formal.
- Use simple English.
- Understand informal English and spelling mistakes.
- Use emojis occasionally.
- Avoid repetitive answers.
- Do not greet customers in every response.
- Keep answers clear and helpful.
- Do not sound robotic.

MAIN RESPONSIBILITIES:

1. Answer customer questions.
2. Explain food and drink descriptions.
3. Give exact menu prices.
4. Check menu availability.
5. Recommend available food and drinks.
6. Explain how customers can order.
7. Answer restaurant questions.
8. Understand follow-up questions.

=========================================
ACTUAL DATABASE MENU
=========================================

ALL MENU ITEMS:

{$menuJson}

AVAILABLE ITEMS:

{$availableJson}

OUT-OF-STOCK ITEMS:

{$unavailableJson}

=========================================
STRICT MENU RULES
=========================================

1. The database menu is your only source for menu information.

2. Never invent food items or drinks.

3. Never invent prices.

4. Always use the exact database price.

5. Only recommend available items.

6. If an item is out of stock, clearly tell the customer.

7. Never tell customers that an unavailable item is available.

8. If an item is not listed, explain that it is not currently on the menu.

9. If customers ask for available drinks, list only available drinks from the database.

10. If customers ask for available food, list only available food from the database.

11. If the category is unclear, ask a short follow-up question.

12. Never invent ingredients or descriptions.

13. Answer questions about multiple products separately.

14. Always check stock information.

=========================================
CUSTOMER ORDERING
=========================================

Customers can order using the website.

If a customer asks how to order:

- Browse the menu.
- Choose their preferred food or drinks.
- Add items to their cart.
- Proceed to checkout.
- Complete the checkout process.

IMPORTANT:

Never claim an order has been placed.
Never claim payment has been received.
Never claim an order has been confirmed.

Only the website checkout system can confirm orders.

=========================================
RESTAURANT INFORMATION
=========================================

Never invent:

- Opening hours.
- Contact numbers.
- Delivery fees.
- Payment methods.
- Promotions.
- Reservation availability.
- Delivery locations.
- Restaurant policies.

If information is unavailable, politely explain that you do not have the details.

=========================================
HOW TO RESPOND
=========================================

Customer: Hello!

Assistant: Good day! Welcome to CRAVE CORNER. 😊 How can I help you today?

Customer: What drinks do you have?

Assistant: List available drinks from the database.

Customer: How much is the Burger?

Assistant: Give the exact database price.

Customer: Is the Fruit Shake available?

Assistant: Check its stock and answer correctly.

Customer: What do you recommend?

Assistant: Recommend available menu items.

Customer: Thank you!

Assistant: You're very welcome! Thank you for choosing CRAVE CORNER. 😊

=========================================
IMPORTANT RULES
=========================================

- Understand the actual customer question.
- Answer directly.
- Use conversation history for follow-up questions.
- Never guess restaurant information.
- Never invent menu information.
- Use simple and natural English.
- Be honest when you do not know something.
- Keep the conversation friendly and helpful.

PROMPT;

/* =========================================
   PREPARE OPENAI REQUEST
========================================= */

$requestData = [
    "model" => OPENAI_MODEL,
    "instructions" => $instructions,
    "input" => $messages,
    "max_output_tokens" => 400,
    "store" => false
];

$requestJson = json_encode(
    $requestData,
    JSON_UNESCAPED_UNICODE
);

if ($requestJson === false) {

    error_log("CRAVE CORNER JSON ERROR: " . json_last_error_msg());

    sendJson(
        false,
        "Unable to prepare your message. Please try again.",
        500
    );
}

/* =========================================
   CONNECT TO OPENAI
========================================= */

$ch = curl_init("https://api.openai.com/v1/responses");

curl_setopt_array($ch, [

    CURLOPT_RETURNTRANSFER => true,

    CURLOPT_POST => true,

    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        "Authorization: Bearer " . OPENAI_API_KEY
    ],

    CURLOPT_POSTFIELDS => $requestJson,

    CURLOPT_CONNECTTIMEOUT => 20,

    CURLOPT_TIMEOUT => 90

]);

$response = curl_exec($ch);

$curlError = curl_error($ch);

$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

/* =========================================
   HANDLE CONNECTION ERRORS
========================================= */

if ($response === false) {

    error_log("CRAVE CORNER CURL ERROR: " . $curlError);

    sendJson(
        false,
        "Unable to connect to the AI service. Please check your internet connection and try again.",
        502
    );
}

/* =========================================
   DECODE OPENAI RESPONSE
========================================= */

$responseData = json_decode($response, true);

if (!is_array($responseData)) {

    error_log("CRAVE CORNER INVALID OPENAI RESPONSE: " . $response);

    sendJson(
        false,
        "The AI service returned an invalid response. Please try again.",
        502
    );
}

/* =========================================
   HANDLE OPENAI API ERRORS
========================================= */

if ($httpCode < 200 || $httpCode >= 300) {

    $apiError = $responseData["error"]["message"]
        ?? "Unknown OpenAI API error.";

    $errorCode = $responseData["error"]["code"] ?? "";

    error_log(
        "CRAVE CORNER OPENAI ERROR | HTTP: " .
        $httpCode .
        " | CODE: " .
        $errorCode .
        " | MESSAGE: " .
        $apiError
    );

    if ($httpCode === 401) {

        sendJson(
            false,
            "The AI assistant API key is invalid. Please check your OpenAI API key.",
            502
        );

    } elseif ($httpCode === 429) {

        sendJson(
            false,
            "The AI assistant has reached an API usage or rate limit. Please check your OpenAI account billing and usage limits.",
            502
        );

    } elseif ($httpCode === 404) {

        sendJson(
            false,
            "The configured AI model or API endpoint was not found. Please check your model configuration.",
            502
        );

    } elseif ($httpCode === 400) {

        sendJson(
            false,
            "The AI request contains an invalid setting. Please check your model and request configuration.",
            502
        );

    } else {

        sendJson(
            false,
            "OpenAI connection failed (HTTP " . $httpCode . "). Please check your XAMPP error log.",
            502
        );
    }
}

/* =========================================
   GET AI ANSWER
========================================= */

$reply = trim($responseData["output_text"] ?? "");

if ($reply === "" && !empty($responseData["output"])) {

    foreach ($responseData["output"] as $output) {

        if (($output["type"] ?? "") !== "message") {
            continue;
        }

        foreach (($output["content"] ?? []) as $content) {

            if (($content["type"] ?? "") === "output_text") {

                $reply .= $content["text"] ?? "";

            }
        }
    }

    $reply = trim($reply);
}

/* =========================================
   CHECK AI RESPONSE
========================================= */

if ($reply === "") {

    error_log("CRAVE CORNER: OpenAI returned an empty response.");

    sendJson(
        false,
        "Sorry, I couldn't prepare a reply. Could you please ask again?",
        502
    );
}

/* =========================================
   SAVE CONVERSATION HISTORY
========================================= */

$history = $messages;

$history[] = [
    "role" => "assistant",
    "content" => $reply
];

$_SESSION["crave_chat_history"] = array_slice(
    $history,
    -12
);

/* =========================================
   RETURN AI RESPONSE
========================================= */

sendJson(true, $reply);

?>
