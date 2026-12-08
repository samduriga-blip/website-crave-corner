
<?php
session_start();

if (empty($_SESSION['customer_chat_token'])) {
    $_SESSION['customer_chat_token'] = bin2hex(random_bytes(32));
}

$token = $_SESSION['customer_chat_token'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Customer Support | CRAVE CORNER</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    background:#f7f5f1;
    font-family:Arial,sans-serif;
    color:#302820;
}
.wrapper{max-width:650px;margin:40px auto;padding:15px}
.chat{
    background:white;
    border-radius:16px;
    overflow:hidden;
    box-shadow:0 10px 35px #00000012;
}
.header{
    background:#29231e;
    color:white;
    padding:24px;
}
.header h2{margin:0 0 7px}
.header p{margin:0;color:#e7c6a9;font-size:12px}
.body{padding:20px}
input,textarea{
    width:100%;
    padding:13px;
    border:1px solid #e8e1d9;
    border-radius:9px;
    margin-bottom:10px;
    font-size:13px;
    outline:none;
}
input:focus,textarea:focus{border-color:#d97932}
#messages{
    height:350px;
    overflow-y:auto;
    background:#faf8f5;
    border-radius:10px;
    border:1px solid #eee8df;
    padding:15px;
    margin:10px 0;
}
.message{
    max-width:85%;
    padding:11px 13px;
    margin-bottom:12px;
    border-radius:12px;
    font-size:13px;
    line-height:1.6;
    overflow-wrap:anywhere;
}
.customer{background:#fff0e3;margin-left:auto}
.admin{background:#eaf5ee;margin-right:auto}
.message small{
    display:block;
    margin-top:6px;
    font-size:10px;
    color:#81776d;
}
textarea{height:85px;resize:vertical}
button{
    width:100%;
    background:#d97932;
    color:white;
    border:0;
    padding:14px;
    border-radius:9px;
    font-weight:bold;
    cursor:pointer;
}
button:hover{background:#b85f22}
#status{font-size:12px;margin-bottom:10px}
@media(max-width:600px){
    .wrapper{margin:10px auto;padding:10px}
    #messages{height:55vh}
}
</style>
</head>

<body>

<div class="wrapper">
<div class="chat">

    <div class="header">
        <h2>CRAVE CORNER</h2>
        <p>Customer Support · We're happy to help!</p>
    </div>

    <div class="body">

        <input type="text" id="name"
               placeholder="Your full name" maxlength="100">

        <input type="email" id="email"
               placeholder="Your email address" maxlength="150">

        <div id="messages">
            <p style="text-align:center;color:#81776d">
                Good day! Welcome to CRAVE CORNER.
                How can we help you today?
            </p>
        </div>

        <div id="status"></div>

        <form id="chatForm">
            <textarea id="message"
                      placeholder="Type your message..."
                      maxlength="3000"
                      required></textarea>

            <button type="submit">Send Message →</button>
        </form>

    </div>
</div>
</div>

<script>
const messagesBox = document.getElementById("messages");
const statusBox = document.getElementById("status");
const form = document.getElementById("chatForm");

function displayMessage(item) {
    const div = document.createElement("div");
    div.className = "message " +
        (item.sender === "admin" ? "admin" : "customer");

    const content = document.createElement("div");
    content.textContent = item.message;

    const time = document.createElement("small");
    time.textContent =
        (item.sender === "admin" ? "CRAVE CORNER · " : "You · ") +
        item.created_at;

    div.appendChild(content);
    div.appendChild(time);
    messagesBox.appendChild(div);
}

async function loadMessages() {
    try {
        const response = await fetch("submit_message.php?action=load");
        const data = await response.json();

        if (!data.success) return;

        messagesBox.innerHTML = "";

        if (data.messages.length === 0) {
            messagesBox.textContent =
                "Welcome to CRAVE CORNER! How can we help you?";
        }

        data.messages.forEach(displayMessage);
        messagesBox.scrollTop = messagesBox.scrollHeight;

    } catch (error) {
        console.error(error);
    }
}

form.addEventListener("submit", async function(e) {
    e.preventDefault();

    const name = document.getElementById("name").value.trim();
    const email = document.getElementById("email").value.trim();
    const message = document.getElementById("message").value.trim();

    if (!name || !email || !message) {
        statusBox.textContent = "Please complete all fields.";
        return;
    }

    const formData = new FormData();
    formData.append("customer_name", name);
    formData.append("customer_email", email);
    formData.append("message", message);

    statusBox.textContent = "Sending message...";

    try {
        const response = await fetch("submit_message.php", {
            method: "POST",
            body: formData
        });

        const data = await response.json();
        statusBox.textContent = data.message;

        if (data.success) {
            document.getElementById("message").value = "";
            await loadMessages();
        }

    } catch (error) {
        statusBox.textContent = "Unable to send your message.";
    }
});

loadMessages();
setInterval(loadMessages, 5000);
</script>

</body>
</html>
