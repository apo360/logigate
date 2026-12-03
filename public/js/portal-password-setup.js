document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-password-setup]');
    if (!form) return;
    const input = form.elements.namedItem('token');
    const token = new URLSearchParams(window.location.hash.slice(1)).get('token');
    if (token && /^[a-f0-9]{64}$/.test(token)) input.value = token;
    if (window.location.hash) window.history.replaceState(null, '', window.location.pathname);
    if (!/^[a-f0-9]{64}$/.test(input.value)) {
        document.getElementById('setup-link-error').hidden = false;
        form.querySelector('button[type="submit"]').disabled = true;
    }
});
