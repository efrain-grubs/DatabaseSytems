// Shared by every page: highlights the current page in the nav and handles logout.
// Load this before a page's own script so actionButton() is available to it.

function actionButton(label, onClick) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'small';
    button.textContent = label;
    button.addEventListener('click', onClick);
    return button;
}

// Shows the Logout button only while someone is logged in.
async function refreshSession() {
    const logout = document.querySelector('#logout');
    try {
        const response = await fetch('/backend/session.php');
        logout.hidden = !(await response.json()).loggedIn;
    } catch {
        logout.hidden = true;
    }
}

(() => {
    const page = location.pathname.split('/').pop() || 'index.html';
    for (const link of document.querySelectorAll('nav a')) {
        if (link.getAttribute('href') === page) {
            link.setAttribute('aria-current', 'page');
        }
    }

    const logout = document.querySelector('#logout');
    logout?.addEventListener('click', async () => {
        try {
            await fetch('/backend/logout.php', {method: 'POST'});
        } finally {
            location.href = 'login.html';
        }
    });
    refreshSession();
})();
