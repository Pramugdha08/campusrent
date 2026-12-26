/**
 * CampusRent Marketplace Module Utilities (Vanilla JS)
 * Minimal progressive enhancements for Add/Edit Item and My Listings:
 *   - Toggles rent/buy price inputs based on listing type
 *   - Shows client-side preview & basic validation for item image uploads
 *   - Accessible delete confirmation modal for My Listings
 */
document.addEventListener('DOMContentLoaded', () => {
    // 1. Dynamic Rent / Buy price field visibility on Add/Edit form
    const listingTypeSelect = document.getElementById('listing-type');
    const rentGroup = document.getElementById('rent-price-group');
    const buyGroup = document.getElementById('buy-price-group');
    const rentInput = document.getElementById('rent-price');
    const buyInput = document.getElementById('buy-price');

    if (listingTypeSelect && rentGroup && buyGroup && rentInput && buyInput) {
        const syncPriceFields = () => {
            const type = listingTypeSelect.value;
            const showRent = type === 'Rent' || type === 'Both';
            const showBuy = type === 'Buy' || type === 'Both';

            rentGroup.hidden = !showRent;
            rentInput.required = showRent;
            rentInput.disabled = !showRent;

            buyGroup.hidden = !showBuy;
            buyInput.required = showBuy;
            buyInput.disabled = !showBuy;
        };

        listingTypeSelect.addEventListener('change', syncPriceFields);
        syncPriceFields();
    }

    // 2. Live image preview and quick client-side check on Add/Edit form
    const imageInput = document.getElementById('item-image');
    const previewWrap = document.getElementById('item-image-preview-wrap');
    const previewImg = document.getElementById('item-image-preview');
    const clientError = document.getElementById('item-image-client-error');
    const removeCheckbox = document.getElementById('remove-existing-image');

    if (imageInput && previewWrap && previewImg) {
        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        const maxBytes = Number(imageInput.getAttribute('data-max-bytes') || 2 * 1024 * 1024);
        const initialSrc = previewImg.getAttribute('src') || '';

        const setImageError = (message) => {
            if (!clientError) return;
            if (message) {
                clientError.textContent = message;
                clientError.hidden = false;
                imageInput.classList.add('is-invalid');
            } else {
                clientError.textContent = '';
                clientError.hidden = true;
                imageInput.classList.remove('is-invalid');
            }
        };

        imageInput.addEventListener('change', () => {
            const file = imageInput.files && imageInput.files[0];
            if (!file) {
                setImageError('');
                if (initialSrc && !(removeCheckbox && removeCheckbox.checked)) {
                    previewImg.src = initialSrc;
                    previewWrap.hidden = false;
                } else {
                    previewWrap.hidden = true;
                }
                return;
            }

            if (!allowedTypes.includes(file.type)) {
                setImageError('Only JPG, PNG, and WebP images are allowed.');
                imageInput.value = '';
                return;
            }

            if (file.size > maxBytes) {
                const maxMb = (maxBytes / (1024 * 1024)).toFixed(1);
                setImageError(`Image file must be ${maxMb} MB or smaller.`);
                imageInput.value = '';
                return;
            }

            setImageError('');
            previewImg.style.opacity = '1';
            if (removeCheckbox) {
                removeCheckbox.checked = false;
            }

            const reader = new FileReader();
            reader.onload = (event) => {
                if (event.target && typeof event.target.result === 'string') {
                    previewImg.src = event.target.result;
                    previewWrap.hidden = false;
                }
            };
            reader.readAsDataURL(file);
        });

        if (removeCheckbox) {
            removeCheckbox.addEventListener('change', () => {
                if (removeCheckbox.checked && !(imageInput.files && imageInput.files[0])) {
                    previewImg.style.opacity = '0.35';
                } else {
                    previewImg.style.opacity = '1';
                }
            });
        }
    }

    // 3. Delete listing confirmation modal on My Listings
    const deleteModal = document.getElementById('mp-delete-modal');
    const deleteNameEl = document.getElementById('mp-delete-item-name');
    const deleteIdInput = document.getElementById('mp-delete-item-id');
    const cancelDeleteBtn = document.getElementById('mp-delete-cancel');
    const deleteButtons = document.querySelectorAll('.js-delete-listing');

    if (deleteModal && deleteNameEl && deleteIdInput && cancelDeleteBtn && deleteButtons.length > 0) {
        let lastTrigger = null;

        const closeModal = () => {
            deleteModal.hidden = true;
            if (lastTrigger && typeof lastTrigger.focus === 'function') {
                lastTrigger.focus();
            }
        };

        deleteButtons.forEach((button) => {
            button.addEventListener('click', () => {
                lastTrigger = button;
                deleteIdInput.value = button.getAttribute('data-item-id') || '';
                deleteNameEl.textContent = button.getAttribute('data-item-name') || 'this item';
                deleteModal.hidden = false;
                cancelDeleteBtn.focus();
            });
        });

        cancelDeleteBtn.addEventListener('click', closeModal);

        deleteModal.addEventListener('click', (event) => {
            if (event.target === deleteModal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !deleteModal.hidden) {
                closeModal();
            }
        });
    }
});
