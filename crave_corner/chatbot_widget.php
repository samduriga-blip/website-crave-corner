
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["chatbot_token"])) {
    $_SESSION["chatbot_token"] = bin2hex(random_bytes(32));
}

$chatMenuItems = [];

$chatResult = $conn->query("
    SELECT name, price
    FROM menu_items
    WHERE stock > 0
    AND id IN (
        SELECT MIN(id)
        FROM menu_items
        GROUP BY LOWER(TRIM(name))
    )
    ORDER BY name
    LIMIT 8
");

if ($chatResult) {
    while ($item = $chatResult->fetch_assoc()) {
        $chatMenuItems[] = [
            "name" => $item["name"],
            "price" => number_format((float)$item["price"], 2)
        ];
    }
}
?>

<style>
.ai-chat-button {
    position: fixed;
    right: 25px;
    bottom: 25px;
    z-index: 999;
    background: #e47b20;
    color: white;
    border: none;
    border-radius: 40px;
    padding: 16px 23px;
    font-weight: 800;
    cursor: pointer;
    box-shadow: 0 7px 25px rgba(228,123,32,.35);
}

.ai-chat-window {
    display: none;
    position: fixed;
    right: 25px;
    bottom: 90px;
    width: 370px;
    max-width: calc(100% - 30px);
    height: 540px;
    max-height: calc(100vh - 120px);
    background: white;
    border-radius: 18px;
    overflow: hidden;
    z-index: 999;
    flex-direction: column;
    box-shadow: 0 10px 40px rgba(0,0,0,.22);
}

.ai-chat-header {
    background: #261b16;
    color: white;
    padding: 17px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.ai-chat-header strong {
    font-size: 15px;
}

.ai-chat-header small {
    display: block;
    color: #ffb45c;
    margin-top: 5px;
    font-size: 11px;
}

.ai-chat-actions {
    display: flex;
    gap: 10px;
    align-items: center;
}

.ai-chat-actions button {
    background: transparent;
    border: none;
    color: white;
    font-size: 22px;
    cursor: pointer;
}

.ai-chat-messages {
    flex: 1;
    padding: 16px;
    overflow-y: auto;
    background: #fffaf4;
}

.ai-message {
    max-width: 88%;
    padding: 11px 13px;
    border-radius: 13px;
    margin-bottom: 12px;
    font-size: 13px;
    line-height: 1.6;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.ai-message.bot {
    background: white;
    color: #261b16;
    border: 1px solid #f0e5d9;
    border-bottom-left-radius: 3px;
}

.ai-message.customer {
    background: #e47b20;
    color: white;
    margin-left: auto;
    border-bottom-right-radius: 3px;
}

.ai-menu-title {
    font-size: 12px;
    font-weight: 800;
    color: #261b16;
    margin: 14px 0 9px;
}

.ai-menu-choices {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-bottom: 15px;
}

.ai-menu-choice {
    background: white;
    border: 1px solid #f0dfce;
    border-radius: 10px;
    padding: 10px;
    color: #261b16;
    text-align: left;
    font-family: inherit;
    cursor: pointer;
}

.ai-menu-choice:hover {
    border-color: #e47b20;
    background: #fff0df;
}

.ai-menu-choice strong {
    display: block;
    font-size: 11px;
    margin-bottom: 4px;
}

.ai-menu-choice span {
    color: #bd5c12;
    font-size: 11px;
    font-weight: 800;
}

.ai-quick-choices {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    margin: 10px 0;
}

.ai-quick-choice {
    border: 1px solid #e47b20;
    background: #fff0df;
    color: #bd5c12;
    padding: 9px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.ai-quick-choice:hover {
    background: #e47b20;
    color: white;
}

.ai-chat-input {
    display: flex;
    gap: 8px;
    padding: 12px;
    border-top: 1px solid #eee3d8;
    background: white;
}

.ai-chat-input input {
    flex: 1;
    min-width: 0;
    padding: 12px;
    border: 1px solid #e9ded4;
    border-radius: 25px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
}

.ai-chat-input input:focus {
    border-color: #e47b20;
}

.ai-chat-input button {
    width: 43px;
    height: 43px;
    border: none;
    border-radius: 50%;
    background: #e47b20;
    color: white;
    font-size: 18px;
    cursor: pointer;
}

.ai-chat-input button:disabled {
    background: #aaa;
    cursor: not-allowed;
}

.ai-typing {
    color: #77716c;
    font-size: 12px;
    margin: 5px 0 12px;
}

.ai-chat-status {
    font-size: 10px;
    color: #aaa;
    text-align: center;
    padding: 5px;
}

@media(max-width: 600px) {
    .ai-chat-button {
        right: 15px;
        bottom: 15px;
    }

    .ai-chat-window {
        right: 15px;
        bottom: 78px;
        height: min(540px, calc(100vh - 100px));
    }
}
</style>

<button type="button" class="ai-chat-button" id="aiOpen">
    💬 Chat with AI
</button>

<div class="ai-chat-window" id="aiChatWindow">

    <div class="ai-chat-header">
        <div>
            <strong>🍴 CRAVE CORNER AI</strong>
            <small>● Online Assistant</small>
        </div>

        <div class="ai-chat-actions">
            <button type="button" id="aiNewChat" title="New Chat">↻</button>
            <button type="button" id="aiClose" title="Close">&times;</button>
        </div>
    </div>

    <div class="ai-chat-messages" id="aiMessages">

        <div class="ai-message bot" id="aiWelcome">
            Hello! Welcome to CRAVE CORNER! 👋

            I'm your AI customer assistant.

            You can ask me anything about our food, prices, availability, ordering, and other customer questions.

            How can I help you today?
        </div>

        <div class="ai-menu-title">🍔 AVAILABLE MENU</div>

        <div class="ai-menu-choices" id="aiMenuChoices"></div>

        <div class="ai-menu-title">💬 QUICK QUESTIONS</div>

        <div class="ai-quick-choices">
            <button class="ai-quick-choice" type="button"
                data-message="Can you recommend food for me?">
                ⭐ Recommend Food
            </button>

            <button class="ai-quick-choice" type="button"
                data-message="How can I order?">
                🛒 How to Order
            </button>

            <button class="ai-quick-choice" type="button"
                data-message="Where are you located?">
                📍 Location
            </button>

            <button class="ai-quick-choice" type="button"
                data-message="What food is currently available?">
                🍔 Available Food
            </button>
        </div>

        <div class="ai-chat-status">
            CRAVE CORNER AI CUSTOMER SUPPORT
        </div>

    </div>

    <form class="ai-chat-input" id="aiChatForm">
        <input
            type="text"
            id="aiMessageInput"
            placeholder="Ask anything..."
            maxlength="1000"
            autocomplete="off"
            required
        >

        <button type="submit" id="aiSendButton">➤</button>
    </form>

</div>

<script>
const aiMenuItems = <?= json_encode(
    $chatMenuItems,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const aiChatToken = <?= json_encode($_SESSION["chatbot_token"]) ?>;

const aiWindow = document.getElementById("aiChatWindow");
const aiMessages = document.getElementById("aiMessages");
const aiInput = document.getElementById("aiMessageInput");
const aiSendButton = document.getElementById("aiSendButton");
const aiMenuChoices = document.getElementById("aiMenuChoices");

let aiWaiting = false;

// Open chat
document.getElementById("aiOpen").addEventListener("click", function() {
    aiWindow.style.display = "flex";
    aiInput.focus();
});

// Close chat
document.getElementById("aiClose").addEventListener("click", function() {
    aiWindow.style.display = "none";
});

// Add message
function addAIMessage(message, sender) {
    const div = document.createElement("div");

    div.className = "ai-message " + sender;
    div.textContent = message;

    aiMessages.appendChild(div);
    aiMessages.scrollTop = aiMessages.scrollHeight;
}

// Display available menu
function loadMenuChoices() {
    aiMenuChoices.innerHTML = "";

    if (!aiMenuItems.length) {
        aiMenuChoices.textContent = "No available menu items right now.";
        return;
    }

    aiMenuItems.forEach(item => {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "ai-menu-choice";

        const name = document.createElement("strong");
        name.textContent = item.name;

        const price = document.createElement("span");
        price.textContent = "₱" + item.price;

        button.append(name, price);

        button.addEventListener("click", function() {
            sendAIMessage(
                "Can you tell me more about " + item.name + " and its price?"
            );
        });

        aiMenuChoices.appendChild(button);
    });
}

loadMenuChoices();

// Send customer message to AI
async function sendAIMessage(message) {
    message = message.trim();

    if (!message || aiWaiting) return;

    aiWaiting = true;
    aiSendButton.disabled = true;

    addAIMessage(message, "customer");
    aiInput.value = "";

    const typing = document.createElement("div");
    typing.className = "ai-typing";
    typing.textContent = "CRAVE CORNER AI is typing...";

    aiMessages.appendChild(typing);
    aiMessages.scrollTop = aiMessages.scrollHeight;

    try {
        const response = await fetch("chatbot_api.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-Chat-Token": aiChatToken
            },
            body: JSON.stringify({
                message: message
            })
        });

        const data = await response.json();

        typing.remove();

        if (!response.ok || !data.success) {
            addAIMessage(
                data.reply || "Sorry, something went wrong. Please try again.",
                "bot"
            );
        } else {
            addAIMessage(data.reply, "bot");
        }

    } catch (error) {
        typing.remove();

        addAIMessage(
            "Unable to connect to the AI assistant. Please check your connection and try again.",
            "bot"
        );

        console.error("Chatbot error:", error);

    } finally {
        aiWaiting = false;
        aiSendButton.disabled = false;
        aiInput.focus();
    }
}

// Submit customer message
document.getElementById("aiChatForm").addEventListener("submit", function(event) {
    event.preventDefault();
    sendAIMessage(aiInput.value);
});

// Quick questions
document.querySelectorAll(".ai-quick-choice").forEach(button => {
    button.addEventListener("click", function() {
        sendAIMessage(this.dataset.message);
    });
});

// Start new conversation
document.getElementById("aiNewChat").addEventListener("click", async function() {
    if (aiWaiting) return;

    if (!confirm("Start a new conversation?")) return;

    aiWaiting = true;
    aiSendButton.disabled = true;

    try {
        const response = await fetch("chatbot_api.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-Chat-Token": aiChatToken
            },
            body: JSON.stringify({
                action: "reset"
            })
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            addAIMessage(data.reply || "Unable to start a new chat.", "bot");
            return;
        }

        // Restore the original welcome screen
        aiMessages.innerHTML = `
            <div class="ai-message bot">
                Hello! Welcome to CRAVE CORNER! 👋

                I'm your AI customer assistant.

                You can ask me anything about our food, prices, availability, ordering, and other customer questions.

                How can I help you today?
            </div>

            <div class="ai-menu-title">🍔 AVAILABLE MENU</div>
        `;

        aiMessages.appendChild(aiMenuChoices);

        const quickTitle = document.createElement("div");
        quickTitle.className = "ai-menu-title";
        quickTitle.textContent = "💬 QUICK QUESTIONS";
        aiMessages.appendChild(quickTitle);

        const quickChoices = document.createElement("div");
        quickChoices.className = "ai-quick-choices";

        const questions = [
            ["⭐ Recommend Food", "Can you recommend food for me?"],
            ["🛒 How to Order", "How can I order?"],
            ["📍 Location", "Where are you located?"],
            ["🍔 Available Food", "What food is currently available?"]
        ];

        questions.forEach(item => {
            const button = document.createElement("button");

            button.type = "button";
            button.className = "ai-quick-choice";
            button.textContent = item[0];

            button.addEventListener("click", function() {
                sendAIMessage(item[1]);
            });

            quickChoices.appendChild(button);
        });

        aiMessages.appendChild(quickChoices);

        const status = document.createElement("div");
        status.className = "ai-chat-status";
        status.textContent = "CRAVE CORNER AI CUSTOMER SUPPORT";
        aiMessages.appendChild(status);

        aiMessages.scrollTop = 0;

    } catch (error) {
        addAIMessage("Unable to reset the conversation.", "bot");
        console.error("Reset error:", error);

    } finally {
        aiWaiting = false;
        aiSendButton.disabled = false;
    }
});
</script>
