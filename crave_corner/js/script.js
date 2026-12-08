
function filterMenu(category) {
    document.querySelectorAll(".menu-card").forEach(card => {
        const matches = category === "All" ||
            card.dataset.category === category;

        card.style.display = matches ? "block" : "none";
    });
}

document.getElementById("search")?.addEventListener("input", function () {
    const search = this.value.toLowerCase();

    document.querySelectorAll(".menu-card").forEach(card => {
        const name = card.dataset.name;
        const category = card.dataset.category.toLowerCase();

        card.style.display =
            name.includes(search) || category.includes(search)
            ? "block" : "none";
    });
});

function toggleChat() {
    const box = document.getElementById("chatBox");
    box.style.display = box.style.display === "block" ? "none" : "block";
}

document.getElementById("chatForm")?.addEventListener("submit", function (e) {
    e.preventDefault();

    const input = document.getElementById("chatInput");
    const messages = document.getElementById("messages");
    const message = input.value.trim();

    if (!message) return;

    messages.innerHTML += `<p class="user">${escapeHTML(message)}</p>`;

    const text = message.toLowerCase();
    let reply = "Thank you for messaging CRAVE CORNER! Please contact our staff for more information.";

    if (text.includes("menu") || text.includes("food")) {
        reply = "We offer Meals, Snacks, and Drinks. Please check our menu on the website!";
    } else if (text.includes("price") || text.includes("cost")) {
        reply = "Our menu prices are displayed below each food and drink item.";
    } else if (text.includes("available")) {
        reply = "You can check the Available and Unavailable labels in our menu.";
    } else if (text.includes("location") || text.includes("address")) {
        reply = "We are listed in Tagbina, Surigao del Sur. Please check our map section.";
    } else if (text.includes("order")) {
        reply = "Choose an available item, add it to your cart, and proceed to checkout.";
    } else if (text.includes("hello") || text.includes("hi") || text.includes("good day")) {
        reply = "Good day! Welcome to CRAVE CORNER. What would you like to order?";
    } else if (text.includes("thank")) {
        reply = "You're welcome! Thank you for choosing CRAVE CORNER!";
    }

    setTimeout(() => {
        messages.innerHTML += `<p class="bot">${escapeHTML(reply)}</p>`;
        messages.scrollTop = messages.scrollHeight;
    }, 400);

    input.value = "";
    messages.scrollTop = messages.scrollHeight;
});

function escapeHTML(value) {
    return value.replace(/[&<>"']/g, character => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
    })[character]);
}
