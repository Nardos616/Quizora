// Quizora - Dynamic Time-Based Greeting (uses visitor's local time)
document.addEventListener("DOMContentLoaded", () => {
    const greetingEl = document.getElementById("dynamicGreeting");
    if (!greetingEl) return;

    const username = greetingEl.getAttribute("data-username") || "Player";
    const hour = new Date().getHours();

    let greeting = "Good Evening";
    if (hour >= 5 && hour < 12) {
        greeting = "Good Morning";
    } else if (hour >= 12 && hour < 18) {
        greeting = "Good Afternoon";
    }

    // Build DOM safely so the username is never interpreted as HTML
    greetingEl.textContent = "";
    greetingEl.appendChild(document.createTextNode(`${greeting}, `));

    const nameSpan = document.createElement("span");
    nameSpan.textContent = username;
    greetingEl.appendChild(nameSpan);

    greetingEl.appendChild(document.createTextNode("!"));
});
