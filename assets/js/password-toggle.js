// Quizora - Reusable Show/Hide Password Toggle
document.addEventListener("DOMContentLoaded", () => {
    const eyeIcon = `
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"></path>
            <circle cx="12" cy="12" r="3"></circle>
        </svg>
    `;

    const eyeOffIcon = `
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a21.77 21.77 0 0 1 5.06-5.94"></path>
            <path d="M9.9 4.24A10.8 10.8 0 0 1 12 4c7 0 11 7 11 7a21.8 21.8 0 0 1-2.16 3.19"></path>
            <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"></path>
            <line x1="1" y1="1" x2="23" y2="23"></line>
        </svg>
    `;

    document.querySelectorAll('input[type="password"]').forEach((input) => {
        // Avoid duplicating toggle buttons if already enhanced
        if (input.parentElement && input.parentElement.classList.contains("password-wrapper")) {
            return;
        }

        const wrapper = document.createElement("div");
        wrapper.className = "password-wrapper";
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        const toggleBtn = document.createElement("button");
        toggleBtn.type = "button";
        toggleBtn.className = "password-toggle";
        toggleBtn.setAttribute("aria-label", "Show password");
        toggleBtn.setAttribute("aria-pressed", "false");
        toggleBtn.innerHTML = eyeIcon;

        toggleBtn.addEventListener("click", () => {
            const isHidden = input.type === "password";
            input.type = isHidden ? "text" : "password";
            toggleBtn.innerHTML = isHidden ? eyeOffIcon : eyeIcon;
            toggleBtn.setAttribute("aria-label", isHidden ? "Hide password" : "Show password");
            toggleBtn.setAttribute("aria-pressed", isHidden ? "true" : "false");
        });

        wrapper.appendChild(toggleBtn);
    });
});
