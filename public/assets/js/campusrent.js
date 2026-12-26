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

    // Normalize USN input on registration form (uppercase alphanumeric, max 20 chars)
    const usnInput = document.getElementById('register-usn');
    if (usnInput) {
        usnInput.addEventListener('input', () => {
            const cleaned = usnInput.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 20);
            if (usnInput.value !== cleaned) {
                usnInput.value = cleaned;
            }
        });
    }

    // Show / hide password toggle buttons
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const isHidden = input.getAttribute('type') === 'password';
            input.setAttribute('type', isHidden ? 'text' : 'password');
            btn.textContent = isHidden ? 'Hide' : 'Show';
            btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    });

    // Live non-blocking password confirmation hint on registration form
    const regPassword = document.getElementById('register-password');
    const regConfirm = document.getElementById('register-confirm-password');
    const matchHint = document.getElementById('password-match-hint');
    if (regPassword && regConfirm && matchHint) {
        const updateMatchHint = () => {
            const mismatch = regConfirm.value.length > 0 && regPassword.value !== regConfirm.value;
            matchHint.hidden = !mismatch;
            regConfirm.classList.toggle('is-invalid', mismatch);
        };
        regPassword.addEventListener('input', updateMatchHint);
        regConfirm.addEventListener('input', updateMatchHint);
    }

    // Focus the first server-flagged invalid input for quick keyboard recovery
    const firstInvalid = document.querySelector('form .is-invalid');
    if (firstInvalid instanceof HTMLElement && firstInvalid.id !== 'register-confirm-password') {
        firstInvalid.focus();
    }
});
