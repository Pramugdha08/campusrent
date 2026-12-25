/**
 * CampusRent Shared Client-Side Utilities (Vanilla JS)
 * Minimal progressive enhancements: mobile nav toggle, uppercase code input,
 * copy handover code button, and basic handover form validation.
 */
document.addEventListener('DOMContentLoaded', () => {
    // Mobile sidebar navigation toggle
    const navToggle = document.getElementById('cr-mobile-nav-toggle');
    const sidebar = document.getElementById('cr-sidebar');
    if (navToggle && sidebar) {
        navToggle.addEventListener('click', () => {
            const open = sidebar.classList.toggle('is-open');
            navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // Format handover code input automatically (uppercase alphanumeric, max 6 chars)
    const codeInput = document.getElementById('handover-code-input');
    if (codeInput) {
        codeInput.addEventListener('input', () => {
            const cleaned = codeInput.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6);
            if (codeInput.value !== cleaned) {
                codeInput.value = cleaned;
            }
        });
    }

    // Copy handover code button
    const copyBtn = document.getElementById('copy-handover-code');
    if (copyBtn) {
        copyBtn.addEventListener('click', async () => {
            const targetId = copyBtn.getAttribute('data-copy-target');
            const sourceEl = targetId ? document.getElementById(targetId) : null;
            const text = sourceEl ? sourceEl.textContent.trim() : '';
            if (!text) return;

            const originalLabel = copyBtn.textContent;
            try {
                await navigator.clipboard.writeText(text);
                copyBtn.textContent = 'Copied';
            } catch {
                // Fallback for non-HTTPS local origins
                const temp = document.createElement('textarea');
                temp.value = text;
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                document.body.removeChild(temp);
                copyBtn.textContent = 'Copied';
            }
            window.setTimeout(() => {
                copyBtn.textContent = originalLabel;
            }, 1800);
        });
    }

    // Set minimum date to today on handover scheduling form if not already set
    const dateInput = document.getElementById('handover-date');
    if (dateInput && !dateInput.getAttribute('min')) {
        const now = new Date();
        const yyyy = now.getFullYear();
        const mm = String(now.getMonth() + 1).padStart(2, '0');
        const dd = String(now.getDate()).padStart(2, '0');
        dateInput.setAttribute('min', `${yyyy}-${mm}-${dd}`);
    }
});
