(() => {
    'use strict';

    const onReady = (callback) => {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    };

    /* Mobile navigation */
    const initMobileNav = () => {
        const toggle = document.querySelector('[data-mobile-toggle]');
        const menu = document.getElementById('mobile-menu');
        if (!toggle || !menu) {
            return;
        }

        const openIcon = toggle.querySelector('[data-mobile-icon-open]');
        const closeIcon = toggle.querySelector('[data-mobile-icon-close]');

        const setOpen = (open) => {
            menu.classList.toggle('hidden', !open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            openIcon?.classList.toggle('hidden', open);
            closeIcon?.classList.toggle('hidden', !open);
        };

        toggle.addEventListener('click', () => setOpen(menu.classList.contains('hidden')));

        menu.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => setOpen(false));
        });
    };

    /* Account dropdown */
    const initDropdowns = () => {
        const dropdowns = Array.from(document.querySelectorAll('[data-dropdown]'));
        if (dropdowns.length === 0) {
            return;
        }

        const closeAll = (except = null) => {
            dropdowns.forEach((dropdown) => {
                if (dropdown === except) {
                    return;
                }
                dropdown.querySelector('[data-dropdown-menu]')?.classList.add('hidden');
                dropdown.querySelector('[data-dropdown-toggle]')?.setAttribute('aria-expanded', 'false');
            });
        };

        dropdowns.forEach((dropdown) => {
            const toggle = dropdown.querySelector('[data-dropdown-toggle]');
            const menu = dropdown.querySelector('[data-dropdown-menu]');
            if (!toggle || !menu) {
                return;
            }

            toggle.addEventListener('click', (event) => {
                event.stopPropagation();
                const willOpen = menu.classList.contains('hidden');
                closeAll(dropdown);
                menu.classList.toggle('hidden', !willOpen);
                toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            });

            menu.addEventListener('click', (event) => event.stopPropagation());
        });

        document.addEventListener('click', () => closeAll());
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeAll();
            }
        });
    };

    /* Flash messages */
    const initFlash = () => {
        document.querySelectorAll('[data-flash]').forEach((flash) => {
            const close = flash.querySelector('[data-flash-close]');
            const dismiss = () => {
                flash.classList.add('opacity-0', '-translate-y-1');
                window.setTimeout(() => flash.remove(), 300);
            };

            close?.addEventListener('click', dismiss);
            window.setTimeout(() => {
                if (flash.isConnected) {
                    dismiss();
                }
            }, 7000);
        });
    };

    /* Confirmation dialogs */
    const initConfirmations = () => {
        document.querySelectorAll('form[data-confirm]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (!window.confirm(form.dataset.confirm || 'Are you sure?')) {
                    event.preventDefault();
                }
            });
        });
    };

    /* AJAX favorites */
    const applyFavoriteState = (form, favorite) => {
        form.dataset.favorite = favorite ? '1' : '0';

        const button = form.querySelector('[data-favorite-button]');
        if (!button) {
            return;
        }

        button.setAttribute('aria-pressed', favorite ? 'true' : 'false');
        button.setAttribute('aria-label', favorite ? 'Remove from favorites' : 'Add to favorites');
        button.setAttribute('title', favorite ? 'Remove from favorites' : 'Add to favorites');

        form.querySelector('[data-favorite-on]')?.classList.toggle('hidden', !favorite);
        form.querySelector('[data-favorite-off]')?.classList.toggle('hidden', favorite);

        const label = form.querySelector('[data-favorite-label]');
        if (label) {
            label.textContent = favorite ? 'Saved to favorites' : 'Add to favorites';
        }

        if (button.classList.contains('w-full')) {
            const saved = ['border-secondary/30', 'bg-secondary-soft', 'text-secondary-dark', 'hover:bg-orange-100'];
            const idle = ['border-slate-200', 'bg-white', 'text-slate-700', 'hover:border-secondary/30', 'hover:bg-secondary-soft', 'hover:text-secondary-dark'];
            button.classList.remove(...(favorite ? idle : saved));
            button.classList.add(...(favorite ? saved : idle));
        } else if (form.dataset.favorite === '1') {
            form.querySelector('[data-favorite-on]')?.classList.add('text-secondary');
        }
    };

    const initFavorites = () => {
        document.querySelectorAll('form[data-favorite-form]').forEach((form) => {
            if (form.dataset.favoriteBound === '1') {
                return;
            }
            form.dataset.favoriteBound = '1';

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                event.stopPropagation();

                const button = form.querySelector('[data-favorite-button]');
                if (!button || button.disabled) {
                    return;
                }
                button.disabled = true;
                button.classList.add('opacity-70');

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        body: new FormData(form),
                        credentials: 'same-origin',
                    });

                    const payload = await response.json().catch(() => ({}));

                    if (response.status === 401) {
                        if (payload.loginUrl) {
                            window.location.href = payload.loginUrl;
                        }
                        return;
                    }

                    if (!response.ok || typeof payload.favorite !== 'boolean') {
                        window.alert(payload.message || 'We could not update your favorites. Please try again.');
                        return;
                    }

                    applyFavoriteState(form, payload.favorite);

                    if (!payload.favorite && button.dataset.reloadOnUnfavorite === '1') {
                        window.location.reload();
                    }
                } catch (error) {
                    window.alert('Network error while updating favorites. Please try again.');
                } finally {
                    button.disabled = false;
                    button.classList.remove('opacity-70');
                }
            });
        });
    };

    /* Image upload previews */
    const initPreviews = () => {
        document.querySelectorAll('input[type="file"][data-preview-target]').forEach((input) => {
            const target = document.getElementById(input.dataset.previewTarget);
            if (!target) {
                return;
            }

            const maxFiles = Number.parseInt(input.dataset.maxFiles || '0', 10) || 0;
            const multiple = input.multiple;

            input.addEventListener('change', () => {
                target.innerHTML = '';
                const files = Array.from(input.files || []);
                const allowed = multiple ? files : files.slice(0, 1);

                if (maxFiles > 0 && files.length > maxFiles) {
                    window.alert(`You can upload at most ${maxFiles} images at once.`);
                    input.value = '';
                    return;
                }

                allowed.forEach((file) => {
                    if (!file.type.startsWith('image/')) {
                        return;
                    }
                    const figure = document.createElement('figure');
                    figure.className = 'relative aspect-[4/3] overflow-hidden rounded-xl border border-slate-100 bg-slate-50';
                    const image = document.createElement('img');
                    image.className = 'h-full w-full object-cover';
                    image.alt = file.name;
                    image.src = URL.createObjectURL(file);
                    image.onload = () => URL.revokeObjectURL(image.src);
                    figure.appendChild(image);
                    target.appendChild(figure);
                });
            });
        });
    };

    /* Event gallery */
    const initGallery = () => {
        const main = document.querySelector('[data-gallery-main]');
        const thumbs = Array.from(document.querySelectorAll('[data-gallery-thumb]'));
        if (!main || thumbs.length === 0) {
            return;
        }

        thumbs.forEach((thumb) => {
            thumb.addEventListener('click', () => {
                main.src = thumb.dataset.src;
                main.alt = thumb.dataset.alt || main.alt;
                thumbs.forEach((other) => {
                    other.classList.toggle('ring-2', other === thumb);
                    other.classList.toggle('ring-primary', other === thumb);
                    other.classList.toggle('ring-offset-2', other === thumb);
                    other.classList.toggle('opacity-70', other !== thumb);
                });
            });
        });
    };

    onReady(() => {
        initMobileNav();
        initDropdowns();
        initFlash();
        initConfirmations();
        initFavorites();
        initPreviews();
        initGallery();
    });
})();
