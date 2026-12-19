const T = function (text, vars) {
    const dict = window.APP_I18N || {};
    let out = Object.prototype.hasOwnProperty.call(dict, text) ? dict[text] : text;
    if (vars) {
        Object.keys(vars).forEach(function (key) {
            out = out.split('{' + key + '}').join(String(vars[key]));
        });
    }
    return out;
};
const IS_RTL = document.documentElement.getAttribute('dir') === 'rtl';

document.addEventListener('DOMContentLoaded', function () {
    const chartCanvases = document.querySelectorAll('[data-chart-type]');
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    const expensesPage = document.querySelector('[data-expenses-page]');
    const categoriesPage = document.querySelector('[data-categories-page]');
    const editModal = document.getElementById('categoryEditModal');
    const deleteModal = document.getElementById('categoryDeleteModal');
    const editButtons = document.querySelectorAll('[data-category-edit]');
    const deleteButtons = document.querySelectorAll('[data-category-delete]');
    const confirmDeleteButton = document.getElementById('confirmCategoryDelete');
    const editCategoryId = document.getElementById('editCategoryId');
    const editCategoryName = document.getElementById('editCategoryName');
    const editOriginalName = document.getElementById('editOriginalName');
    const deleteCategoryName = document.getElementById('deleteCategoryName');
    const settingsForms = document.querySelectorAll('[data-settings-form]');
    const themeOptions = document.querySelectorAll('[data-theme-option]');
    const openDeleteAccountModalButton = document.getElementById('openDeleteAccountModal');
    const confirmDeleteAccountButton = document.getElementById('confirmDeleteAccount');
    const deleteAccountModal = document.getElementById('deleteAccountModal');
    const deleteAccountForm = document.getElementById('deleteAccountForm');
    const expenseEditModal = document.getElementById('expenseEditModal');
    const expenseEditForm = document.querySelector('[data-expense-edit-form]');
    const quickAddModal = document.getElementById('quickAddModal');
    const openQuickAddButton = document.querySelector('[data-open-quick-add-modal]');
    let pendingDeleteForm = null;

    const bindSwipeCards = function () {
        document.querySelectorAll('[data-swipe-card]').forEach(function (card) {
            if (card.dataset.swipeBound) {
                return;
            }
            card.dataset.swipeBound = '1';
            let startX = 0;
            let moved = false;

            card.addEventListener('touchstart', function (event) {
                startX = event.touches[0].clientX;
                moved = false;
            }, { passive: true });

            card.addEventListener('touchmove', function (event) {
                const delta = event.touches[0].clientX - startX;
                if (Math.abs(delta) < 10) {
                    return;
                }

                moved = true;
                if (delta < -20) {
                    card.classList.add('swiped');
                } else if (delta > 20) {
                    card.classList.remove('swiped');
                }
            }, { passive: true });

            card.addEventListener('touchend', function () {
                if (!moved) {
                    card.classList.toggle('swiped');
                }
            });
        });
    };

    const closeSidebar = function () {
        if (!sidebar) {
            return;
        }

        sidebar.classList.remove('open');
        if (sidebarOverlay) {
            sidebarOverlay.classList.remove('open');
        }
        document.body.style.overflow = '';
    };

    const openSidebar = function () {
        if (!sidebar) {
            return;
        }

        sidebar.classList.add('open');
        if (sidebarOverlay) {
            sidebarOverlay.classList.add('open');
        }
        document.body.style.overflow = 'hidden';
    };

    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function () {
            if (sidebar.classList.contains('open')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });
    }

    document.querySelectorAll('[data-open-sidebar]').forEach(function (button) {
        button.addEventListener('click', function () {
            openSidebar();
        });
    });

    if (sidebarOverlay) {
        sidebarOverlay.addEventListener('click', function () {
            closeSidebar();
        });
    }

    if (sidebar) {
        sidebar.querySelectorAll('a.nav-item, a.sidebar-logout').forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth <= 900) {
                    closeSidebar();
                }
            });
        });
    }

    document.querySelectorAll('.mobile-bottom-nav a, .mobile-fab-add').forEach(function (link) {
        link.addEventListener('click', function () {
            document.body.classList.add('screen-transitioning');
        });
    });

    if (openQuickAddButton && quickAddModal) {
        const openQuickAdd = function (event) {
            if (event) {
                event.preventDefault();
            }
            openModal(quickAddModal);
            quickAddModal.dispatchEvent(new CustomEvent('quickadd:open'));
            const firstInput = quickAddModal.querySelector('input[type="text"], input:not([type="hidden"]), select, textarea');
            if (firstInput) {
                window.setTimeout(function () {
                    firstInput.focus();
                }, 80);
            }
        };

        document.querySelectorAll('[data-open-quick-add-modal]').forEach(function (button) {
            button.addEventListener('click', openQuickAdd);
        });

        if (new URLSearchParams(window.location.search).get('add') === '1') {
            window.history.replaceState(null, '', window.location.pathname);
            window.setTimeout(openQuickAdd, 0);
        }
    }

    /* A small popup at the top of the screen after anything is added, saved or removed. */
    const TOAST_ICONS = {
        success: '<svg viewBox="0 0 24 24"><path d="M5 12.5l4.2 4.2L19 7"/></svg>',
        error: '<svg viewBox="0 0 24 24"><path d="M7 7l10 10M17 7L7 17"/></svg>',
        warning: '<svg viewBox="0 0 24 24"><path d="M12 6.5v7M12 17.5h.01"/></svg>',
    };

    const showToast = function (message, type) {
        message = String(message || '').trim();
        if (!message) {
            return;
        }

        let stack = document.getElementById('toastStack');
        if (!stack) {
            stack = document.createElement('div');
            stack.className = 'toast-stack';
            stack.id = 'toastStack';
            stack.setAttribute('role', 'status');
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }

        const kind = Object.prototype.hasOwnProperty.call(TOAST_ICONS, type) ? type : 'success';
        const toast = document.createElement('div');
        toast.className = 'toast toast-' + kind;
        if (kind === 'error') {
            toast.setAttribute('role', 'alert');
        }

        const icon = document.createElement('span');
        icon.className = 'toast-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = TOAST_ICONS[kind];

        const text = document.createElement('span');
        text.className = 'toast-text';
        text.textContent = message;

        toast.appendChild(icon);
        toast.appendChild(text);

        while (stack.children.length >= 3) {
            stack.firstElementChild.remove();
        }
        stack.appendChild(toast);

        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                toast.classList.add('is-visible');
            });
        });

        let timer = null;
        const hide = function () {
            window.clearTimeout(timer);
            toast.classList.remove('is-visible');
            window.setTimeout(function () {
                toast.remove();
            }, 260);
        };
        timer = window.setTimeout(hide, kind === 'success' ? 3000 : 5500);
        toast.addEventListener('click', hide);
    };

    window.showToast = showToast;

    document.querySelectorAll('.toast-trigger').forEach(function (trigger) {
        showToast(trigger.dataset.toastMessage || '', trigger.dataset.toastType || 'success');
        trigger.remove();
    });

    let deferredInstallPrompt = null;
    const userAgent = window.navigator.userAgent || '';
    const platform = String(window.navigator.userAgentData?.platform || window.navigator.platform || '').toLowerCase();
    const isAndroid = /android/i.test(userAgent) || platform.includes('android');
    const installBannerEnabled = document.body.dataset.installBannerEnabled === '1';
    const isIos = !isAndroid && (
        /iphone|ipad|ipod/i.test(userAgent) ||
        (platform.includes('mac') && window.navigator.maxTouchPoints > 1)
    );

    const showInstallHelpModal = function (message) {
        let modal = document.querySelector('[data-install-help-modal]');

        if (!modal) {
            modal = document.createElement('div');
            modal.className = 'install-help-modal';
            modal.setAttribute('data-install-help-modal', 'true');
            modal.innerHTML = ''
                + '<div class="install-help-card" role="dialog" aria-modal="true" aria-label="Install App Help">'
                + '  <h3>' + T('Install Expense Tracker') + '</h3>'
                + '  <p class="install-help-message"></p>'
                + '  <div class="install-help-actions">'
                + '    <button type="button" class="button" data-install-help-close>' + T('OK') + '</button>'
                + '  </div>'
                + '</div>';
            document.body.appendChild(modal);

            const closeButton = modal.querySelector('[data-install-help-close]');
            if (closeButton) {
                closeButton.addEventListener('click', function () {
                    modal.classList.remove('is-visible');
                });
            }

            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    modal.classList.remove('is-visible');
                }
            });
        }

        const messageElement = modal.querySelector('.install-help-message');
        if (messageElement) {
            messageElement.textContent = message;
        }

        modal.classList.add('is-visible');
    };

    const showInstallBanner = function () {
        if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true) {
            return;
        }

        if (document.querySelector('[data-install-banner]')) {
            return;
        }

        const bannerMessage = isIos
            ? T('Install Expense Tracker. On iPhone: tap Share in Safari, then tap "Add to Home Screen".')
            : isAndroid
                ? T('Install Expense Tracker. On Android: open browser menu (⋮), then tap "Install app" or "Add to Home screen".')
                : T('Install Expense Tracker for faster access.');

        const banner = document.createElement('div');
        banner.className = 'install-banner';
        banner.setAttribute('data-install-banner', 'true');
        banner.innerHTML = ''
            + '<p class="install-banner-text">' + bannerMessage + '</p>'
            + '<div class="install-banner-actions">'
            + '  <button type="button" class="button" data-install-app-button>' + T('Install App') + '</button>'
            + '  <button type="button" class="button secondary" data-install-dismiss-button>' + T('Later') + '</button>'
            + '</div>';

        document.body.appendChild(banner);

        const installButton = banner.querySelector('[data-install-app-button]');
        const dismissButton = banner.querySelector('[data-install-dismiss-button]');

        if (installButton) {
            installButton.addEventListener('click', async function () {
                if (deferredInstallPrompt) {
                    deferredInstallPrompt.prompt();
                    await deferredInstallPrompt.userChoice;
                    deferredInstallPrompt = null;
                    banner.remove();
                    return;
                }

                if (isIos) {
                    showInstallHelpModal(T('On iPhone: tap Share in Safari, then tap "Add to Home Screen".'));
                    return;
                }

                if (isAndroid) {
                    showInstallHelpModal(T('On Android: open browser menu (⋮) and tap "Install app" or "Add to Home screen".'));
                    return;
                }

                showInstallHelpModal(T('Use your browser menu and choose "Install app" or "Add to Home Screen".'));
            });
        }

        if (dismissButton) {
            dismissButton.addEventListener('click', function () {
                banner.remove();
            });
        }
    };

    if (installBannerEnabled) {
        window.addEventListener('beforeinstallprompt', function (event) {
            event.preventDefault();
            deferredInstallPrompt = event;
            showInstallBanner();
        });

        window.addEventListener('appinstalled', function () {
            deferredInstallPrompt = null;
            const banner = document.querySelector('[data-install-banner]');
            if (banner) {
                banner.remove();
            }
        });

        window.setTimeout(showInstallBanner, 1200);
    }

    const getBasePath = function () {
        const path = window.location.pathname;
        const markers = ['/pages/', '/auth/', '/api/'];

        for (const marker of markers) {
            const index = path.indexOf(marker);
            if (index !== -1) {
                return path.slice(0, index);
            }
        }

        return path.replace(/\/+$/, '');
    };

    const basePath = getBasePath();

    const createFormData = function (form) {
        return new FormData(form);
    };

    const setLoadingState = function (button, isLoading) {
        if (!button) {
            return;
        }

        if (isLoading) {
            button.dataset.originalText = button.dataset.originalText || button.textContent;
            button.textContent = button.dataset.loadingText || T('Saving...');
            button.disabled = true;
            button.classList.add('is-loading');
            return;
        }

        button.textContent = button.dataset.originalText || button.textContent;
        button.disabled = false;
        button.classList.remove('is-loading');
    };

    const submitApiForm = async function (url, form) {
        const response = await fetch(url, {
            method: 'POST',
            body: createFormData(form),
            headers: {
                'X-Requested-With': 'fetch',
            },
        });

        if (response.status === 419) {
            // Session ended while the page was open: reload for a fresh one.
            window.location.reload();
            return new Promise(function () {});
        }

        const payload = await response.json();

        if (!response.ok || !payload.success) {
            throw new Error(payload.message || T('Request failed.'));
        }

        if (payload.data && payload.data.budget_warning) {
            const warning = payload.data.budget_warning;
            window.setTimeout(function () {
                showToast(warning, 'warning');
            }, 600);
        }

        return payload;
    };

    const fetchJson = async function (url) {
        const response = await fetch(url, {
            headers: {
                'X-Requested-With': 'fetch',
            },
        });
        const payload = await response.json();

        if (!response.ok || !payload.success) {
            throw new Error(payload.message || T('Request failed.'));
        }

        return payload;
    };

    const escapeHtml = function (value) {
        return String(value).replace(/[&<>"']/g, function (character) {
            return ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            })[character];
        });
    };

    const getCurrencySymbol = function () {
        const currencySelect = document.getElementById('settings-currency');
        const currency = currencySelect
            ? currencySelect.value
            : (document.body.dataset.userCurrency || 'USD');
        const symbols = {
            USD: '$',
            SAR: 'SAR ',
            PHP: 'PHP ',
            EUR: 'EUR ',
            GBP: 'GBP ',
        };

        return symbols[currency] || (currency + ' ');
    };

    const formatCurrency = function (amount) {
        const value = Number(amount || 0);
        // Same look as the server: 1,200.00 with a comma for thousands.
        const parts = Math.abs(value).toFixed(2).split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return (value < 0 ? '-' : '') + getCurrencySymbol() + parts.join('.');
    };

    const isDuplicateCategoryName = function (form) {
        const nameInput = form.querySelector('input[name="name"]');
        const originalNameInput = form.querySelector('input[name="original_name"]');

        if (!nameInput) {
            return false;
        }

        const normalizedName = nameInput.value.trim().replace(/\s+/g, ' ').toLowerCase();
        const originalName = originalNameInput ? originalNameInput.value.trim().toLowerCase() : '';
        const existingNames = JSON.parse(form.dataset.existingNames || '[]');

        if (!normalizedName) {
            showToast(T('Category name is required.'), 'error');
            nameInput.focus();
            return true;
        }

        if (existingNames.includes(normalizedName) && normalizedName !== originalName) {
            showToast(T('You already have a category with this name.'), 'error');
            nameInput.focus();
            return true;
        }

        return false;
    };

    const bindLoadingSubmitButtons = function (form) {
        form.querySelectorAll('[data-loading-button]').forEach(function (button) {
            if (button.type === 'submit') {
                setLoadingState(button, true);
            }
        });
    };

    const clearLoadingSubmitButtons = function (form) {
        form.querySelectorAll('[data-loading-button]').forEach(function (button) {
            setLoadingState(button, false);
        });
    };

    const closeModal = function (modal) {
        if (!modal) {
            return;
        }

        modal.hidden = true;
        document.body.style.overflow = '';
    };

    const openModal = function (modal) {
        if (!modal) {
            return;
        }

        modal.hidden = false;
        document.body.style.overflow = 'hidden';
    };

    document.querySelectorAll('[data-modal-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            closeModal(button.closest('.modal-backdrop'));
        });
    });

    [editModal, deleteModal, deleteAccountModal, quickAddModal, expenseEditModal].forEach(function (modal) {
        if (!modal) {
            return;
        }

        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                closeModal(modal);
            }
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
            closeModal(editModal);
            closeModal(deleteModal);
            closeModal(deleteAccountModal);
            closeModal(quickAddModal);
            closeModal(expenseEditModal);
        }
    });

    editButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            if (!editModal || !editCategoryId || !editCategoryName || !editOriginalName) {
                return;
            }

            editCategoryId.value = button.dataset.categoryId || '';
            editCategoryName.value = button.dataset.categoryName || '';
            editOriginalName.value = (button.dataset.categoryName || '').toLowerCase();
            openModal(editModal);
            editCategoryName.focus();
            editCategoryName.select();
        });
    });

    deleteButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            pendingDeleteForm = button.closest('form');

            if (!deleteModal || !deleteCategoryName) {
                if (pendingDeleteForm) {
                    pendingDeleteForm.submit();
                }

                return;
            }

            deleteCategoryName.textContent = button.dataset.categoryName || '';
            openModal(deleteModal);
        });
    });

    if (confirmDeleteButton) {
        confirmDeleteButton.addEventListener('click', function () {
            if (pendingDeleteForm) {
                pendingDeleteForm.submit();
            }
        });
    }

    document.querySelectorAll('[data-category-form]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            const nameInput = form.querySelector('input[name="name"]');
            const originalNameInput = form.querySelector('input[name="original_name"]');

            if (!nameInput) {
                return;
            }

            const normalizedName = nameInput.value.trim().replace(/\s+/g, ' ').toLowerCase();
            const originalName = originalNameInput ? originalNameInput.value.trim().toLowerCase() : '';
            const existingNames = JSON.parse(form.dataset.existingNames || '[]');

            if (!normalizedName) {
                event.preventDefault();
                showToast(T('Category name is required.'), 'error');
                nameInput.focus();
                return;
            }

            if (existingNames.includes(normalizedName) && normalizedName !== originalName) {
                event.preventDefault();
                showToast(T('You already have a category with this name.'), 'error');
                nameInput.focus();
            }
        });
    });

    const categoryIcon = function (name) {
        const key = String(name || '').trim().toLowerCase();

        if (key.includes('food')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M7 3v7M10 3v7M7 7h3M16 3v18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M16 3c2.2 1.4 3 3.3 3 5.4V11h-3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
        }

        if (key.includes('bill')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M7 3h8l4 4v14H7z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M15 3v4h4M10 12h4M10 16h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
        }

        if (key.includes('transport') || key.includes('taxi') || key.includes('bus')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M6 16V8a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M5 16h14M8 19h.01M16 19h.01M8 16v3M16 16v3M9 10h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
        }

        if (key.includes('shop')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M6 8h12l-1.2 10H7.2z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M9 8a3 3 0 1 1 6 0" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
        }

        if (key.includes('health') || key.includes('doctor') || key.includes('pharma')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><rect x="4" y="4" width="16" height="16" rx="4" stroke="currentColor" stroke-width="1.8"></rect></svg>';
        }

        if (key.includes('entertain')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M5 8.5 12 5l7 3.5v7L12 19l-7-3.5z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="m10 10 4 2-4 2z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
        }

        if (key.includes('education') || key.includes('course')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="m4 8 8-4 8 4-8 4z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M8 10v4c0 1.2 1.8 2 4 2s4-.8 4-2v-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M20 9v5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
        }

        if (key.includes('coffee')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M6 10h9v4a4 4 0 0 1-4 4H9a3 3 0 0 1-3-3z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M15 11h1a2 2 0 1 1 0 4h-1M8 6v2M11 5v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
        }

        if (key.includes('pet')) {
            return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M8.5 10.5c1.4-1 5.6-1 7 0 1.7 1.3 2.5 3.4 2 5.3-.4 1.7-1.7 2.7-3.3 2.7-.8 0-1.5-.3-2.2-.8-.7.5-1.4.8-2.2.8-1.6 0-2.9-1-3.3-2.7-.5-1.9.3-4 2-5.3Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M8 7.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0ZM13.5 6a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0ZM19 7.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
        }

        return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none"><path d="M11 4H6a2 2 0 0 0-2 2v5l8.5 8.5a2.1 2.1 0 0 0 3 0l4-4a2.1 2.1 0 0 0 0-3z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="M7.5 8.5h.01" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"></path></svg>';
    };

    const bindCategoryActionButtons = function () {
        document.querySelectorAll('[data-category-edit]').forEach(function (button) {
            button.onclick = function () {
                if (!editModal || !editCategoryId || !editCategoryName || !editOriginalName) {
                    return;
                }

                editCategoryId.value = button.dataset.categoryId || '';
                editCategoryName.value = button.dataset.categoryName || '';
                editOriginalName.value = (button.dataset.categoryName || '').toLowerCase();
                openModal(editModal);
                editCategoryName.focus();
                editCategoryName.select();
            };
        });

        document.querySelectorAll('[data-category-delete]').forEach(function (button) {
            button.onclick = function () {
                pendingDeleteForm = button.closest('form');

                if (!deleteModal || !deleteCategoryName) {
                    return;
                }

                deleteCategoryName.textContent = button.dataset.categoryName || '';
                openModal(deleteModal);
            };
        });
    };

    bindCategoryActionButtons();

    const renderCategories = function (categories) {
        const tableBody = document.querySelector('.categories-table tbody');
        if (!tableBody) {
            return;
        }

        tableBody.innerHTML = categories.map(function (category) {
            const isDefault = Number(category.is_default) === 1;
            const safeName = escapeHtml(category.name);

            return '<tr class="category-row">'
                + '<td class="category-icon-cell"><span class="category-icon">' + categoryIcon(category.name) + '</span></td>'
                + '<td><strong>' + safeName + '</strong></td>'
                + '<td>' + (isDefault
                    ? '<span class="badge badge-soft-green">' + T('Default') + '</span>'
                    : '<span class="badge badge-soft">' + T('Custom') + '</span>') + '</td>'
                + '<td class="category-actions">' + (isDefault
                    ? '<span class="muted">' + T('Protected') + '</span>'
                    : '<button class="icon-outline-button" type="button" data-category-edit data-category-id="' + escapeHtml(category.id) + '" data-category-name="' + safeName + '" aria-label="Edit ' + safeName + '" title="Edit"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 20h4l9.5-9.5-4-4L4.5 16V20Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><path d="m12.5 7.5 4 4 1.5-1.5a1.414 1.414 0 0 0 0-2l-2-2a1.414 1.414 0 0 0-2 0L12.5 7.5Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg></button>'
                        + '<form method="post" class="inline-form" data-category-delete-form><input type="hidden" name="csrf_token" value="' + escapeHtml(document.querySelector('input[name="csrf_token"]').value) + '"><input type="hidden" name="action" value="delete"><input type="hidden" name="category_id" value="' + escapeHtml(category.id) + '"><button class="icon-outline-button icon-outline-danger" type="button" data-category-delete data-category-id="' + escapeHtml(category.id) + '" data-category-name="' + safeName + '" aria-label="Delete ' + safeName + '" title="Delete"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 7h14M10 11v5M14 11v5M8 7l1-2h6l1 2M8 7v11a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2V7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path></svg></button></form>') + '</td>'
                + '</tr>';
        }).join('');

        const existingNames = JSON.stringify(categories.map(function (category) {
            return String(category.name).toLowerCase();
        }));

        document.querySelectorAll('[data-category-form]').forEach(function (form) {
            form.dataset.existingNames = existingNames;
        });

        bindCategoryActionButtons();
    };

    if (categoriesPage) {
        const categoriesApiUrl = categoriesPage.dataset.apiUrl;
        const createCategoryForm = document.querySelector('[data-category-create-form]');
        const editCategoryForm = document.querySelector('[data-category-edit-form]');

        const refreshCategories = async function () {
            const payload = await fetchJson(categoriesApiUrl);
            renderCategories(payload.data.categories || []);
        };

        if (createCategoryForm) {
            createCategoryForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (isDuplicateCategoryName(createCategoryForm)) {
                    return;
                }
                const submitButton = createCategoryForm.querySelector('[type="submit"]');
                setLoadingState(submitButton, true);

                try {
                    const payload = await submitApiForm(categoriesApiUrl, createCategoryForm);
                    createCategoryForm.reset();
                    showToast(payload.message, 'success');
                    await refreshCategories();
                } catch (error) {
                    showToast(error.message, 'error');
                } finally {
                    setLoadingState(submitButton, false);
                }
            });
        }

        if (editCategoryForm) {
            editCategoryForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (isDuplicateCategoryName(editCategoryForm)) {
                    return;
                }
                const submitButton = editCategoryForm.querySelector('[type="submit"]');
                setLoadingState(submitButton, true);

                try {
                    const payload = await submitApiForm(categoriesApiUrl, editCategoryForm);
                    showToast(payload.message, 'success');
                    closeModal(editModal);
                    editCategoryForm.reset();
                    await refreshCategories();
                } catch (error) {
                    showToast(error.message, 'error');
                } finally {
                    setLoadingState(submitButton, false);
                }
            });
        }

        if (confirmDeleteButton) {
            confirmDeleteButton.addEventListener('click', async function () {
                if (!pendingDeleteForm) {
                    return;
                }

                setLoadingState(confirmDeleteButton, true);

                try {
                    const payload = await submitApiForm(categoriesApiUrl, pendingDeleteForm);
                    showToast(payload.message, 'success');
                    closeModal(deleteModal);
                    await refreshCategories();
                } catch (error) {
                    showToast(error.message, 'error');
                } finally {
                    setLoadingState(confirmDeleteButton, false);
                    pendingDeleteForm = null;
                }
            });
        }
    }

    /* ---------- currency choice, receipt photos and the Download sheet ---------- */

    // Remember the last currency used in the add form, for people who spend in two currencies.
    document.querySelectorAll('select[data-remember-currency]').forEach(function (select) {
        try {
            const last = window.localStorage.getItem('lastCurrency');
            if (last && select.querySelector('option[value="' + last + '"]')) {
                select.value = last;
            }
        } catch (error) {
            // Private mode: keep the main currency.
        }
        select.addEventListener('change', function () {
            try {
                window.localStorage.setItem('lastCurrency', select.value);
            } catch (error) {
                // Nothing to do.
            }
        });
    });

    // Shrink big phone photos before upload, so receipts stay small and quick to send.
    const shrinkPhoto = function (file) {
        return new Promise(function (resolve) {
            if (!file || !/^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type || '') || !window.createImageBitmap) {
                resolve(file);
                return;
            }

            createImageBitmap(file).then(function (bitmap) {
                const longest = Math.max(bitmap.width, bitmap.height);
                if (longest <= 1600 && file.size <= 900 * 1024 && /jpeg|png|webp/i.test(file.type)) {
                    resolve(file);
                    return;
                }
                const scale = Math.min(1, 1600 / longest);
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(function (blob) {
                    if (!blob) {
                        resolve(file);
                        return;
                    }
                    const name = (file.name || 'receipt').replace(/\.[^.]+$/, '') + '.jpg';
                    resolve(new File([blob], name, { type: 'image/jpeg' }));
                }, 'image/jpeg', 0.82);
            }).catch(function () {
                resolve(file);
            });
        });
    };

    document.querySelectorAll('[data-receipt-picker]').forEach(function (picker) {
        const input = picker.querySelector('[data-receipt-input]');
        const label = picker.querySelector('[data-receipt-label]');
        const clear = picker.querySelector('[data-receipt-clear]');

        if (!input || !label) {
            return;
        }

        picker.resetReceipt = function () {
            input.value = '';
            label.textContent = label.dataset.emptyLabel || '';
            picker.classList.remove('has-file');
            if (clear) {
                clear.hidden = true;
            }
        };

        input.addEventListener('change', async function () {
            const original = input.files && input.files[0];
            if (!original) {
                picker.resetReceipt();
                return;
            }

            label.textContent = T('Preparing photo...');
            const file = await shrinkPhoto(original);

            if (file !== original && window.DataTransfer) {
                try {
                    const transfer = new DataTransfer();
                    transfer.items.add(file);
                    input.files = transfer.files;
                } catch (error) {
                    // Keep the original file; the server still checks its size.
                }
            }

            const chosen = input.files && input.files[0];
            if (chosen && chosen.size > 3 * 1024 * 1024) {
                showToast(T('The receipt photo is too large. Please use one under 3 MB.'), 'error');
                picker.resetReceipt();
                return;
            }

            label.textContent = T('Receipt photo added');
            picker.classList.add('has-file');
            if (clear) {
                clear.hidden = false;
            }
        });

        if (clear) {
            clear.addEventListener('click', function () {
                picker.resetReceipt();
            });
        }
    });

    const exportModal = document.getElementById('exportModal');
    if (exportModal) {
        const monthInput = exportModal.querySelector('[data-export-month]');
        const updateLinks = function () {
            const month = monthInput && /^\d{4}-\d{2}$/.test(monthInput.value) ? monthInput.value : '';
            exportModal.querySelectorAll('[data-export-link]').forEach(function (link) {
                if (month) {
                    link.href = link.dataset.exportLink + month;
                }
            });
        };

        if (monthInput) {
            monthInput.addEventListener('change', updateLinks);
            monthInput.addEventListener('input', updateLinks);
        }

        document.querySelectorAll('[data-open-export-modal]').forEach(function (button) {
            button.addEventListener('click', function () {
                updateLinks();
                openModal(exportModal);
            });
        });

        exportModal.addEventListener('click', function (event) {
            if (event.target === exportModal) {
                closeModal(exportModal);
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeModal(exportModal);
            }
        });
    }

    const renderExpenses = function (expenses, summary, append) {
        const tbody = document.querySelector('[data-expenses-tbody]');
        const mobileList = document.querySelector('[data-expense-mobile-list]');
        const totalSummary = document.querySelector('[data-expense-summary="total"]');
        const monthlySummary = document.querySelector('[data-expense-summary="monthly"]');
        const upcomingSummary = document.querySelector('[data-expense-summary="upcoming"]');

        if (totalSummary) {
            totalSummary.textContent = formatCurrency(summary.total_expenses || 0);
        }

        if (monthlySummary) {
            monthlySummary.textContent = formatCurrency(summary.monthly_expenses || 0);
        }

        if (upcomingSummary) {
            upcomingSummary.textContent = formatCurrency(summary.upcoming_deductions || 0);
        }

        if (!tbody) {
            if (!mobileList) {
                return;
            }
        }

        const rowsHtml = expenses.map(function (expense) {
            const isPaid = String(expense.payment_status) === 'paid';
            const safeTitle = escapeHtml(expense.title);
            const safeCategory = escapeHtml(T(expense.category_name || 'Uncategorized'));
            const safeDate = escapeHtml(expense.expense_date);
            const safeId = escapeHtml(expense.id);

            return '<tr data-expense-row="' + safeId + '">'
                + '<td data-label="Title"><strong>' + safeTitle + '</strong><div class="table-meta">' + (expense.status_badge_html || '') + '</div></td>'
                + '<td data-label="Category">' + safeCategory + '</td>'
                + '<td data-label="Date">' + escapeHtml(expense.display_date || expense.expense_date) + '</td>'
                + '<td data-label="Amount" data-status-amount class="' + (isPaid ? 'amount-positive' : 'amount-negative') + '">'
                + formatCurrency(expense.amount || 0)
                + (expense.extras_html || '')
                + '<div class="table-actions-inline">'
                + (expense.status_form_html || '')
                + '<button class="button secondary" type="button" data-expense-edit data-expense-id="' + safeId + '" data-expense-title="' + safeTitle + '"' + (expense.edit_attrs || (' data-expense-amount="' + escapeHtml(expense.amount || 0) + '"')) + ' data-expense-date="' + safeDate + '" data-expense-category-id="' + escapeHtml(expense.category_id || '') + '" data-expense-payment-status="' + escapeHtml(expense.payment_status || 'pending') + '">' + T('Edit') + '</button>'
                + '<form method="post" class="inline-form" data-expense-delete-form><input type="hidden" name="csrf_token" value="' + escapeHtml(document.querySelector('input[name="csrf_token"]').value) + '"><input type="hidden" name="action" value="delete"><input type="hidden" name="expense_id" value="' + safeId + '"><button class="danger" type="submit" data-loading-button data-loading-text="' + T('Deleting...') + '">' + T('Delete') + '</button></form>'
                + '</div></td></tr>';
        }).join('');

        if (tbody) {
            if (append) {
                tbody.insertAdjacentHTML('beforeend', rowsHtml);
            } else {
                tbody.innerHTML = rowsHtml || '<tr><td colspan="4" class="muted">' + T('No expenses found for the selected filters.') + '</td></tr>';
            }
        }

        if (mobileList) {
            const cardsHtml = expenses.map(function (expense) {
                const safeTitle = escapeHtml(expense.title);
                const safeCategory = escapeHtml(T(expense.category_name || 'Uncategorized'));
                const safeDate = escapeHtml(expense.expense_date);
                const safeId = escapeHtml(expense.id);
                const isPaid = String(expense.payment_status) === 'paid';

                return '<article class="expense-mobile-card" data-swipe-card data-expense-row="' + safeId + '">'
                    + '<div class="expense-mobile-main">'
                    + '<strong>' + safeTitle + '</strong>'
                    + '<span class="muted">' + safeCategory + ' • ' + escapeHtml(expense.display_date || expense.expense_date) + '</span>'
                    + '<div class="expense-amount-line"><div data-status-amount class="' + (isPaid ? 'amount-positive' : 'amount-negative') + '">' + formatCurrency(expense.amount || 0) + '</div>' + (expense.status_badge_html || '') + '</div>'
                    + (expense.extras_html || '')
                    + '</div>'
                    + '<div class="expense-mobile-actions">'
                    + (expense.status_form_html_sm || '')
                    + '<button class="button secondary button-sm" type="button" data-expense-edit data-expense-id="' + safeId + '" data-expense-title="' + safeTitle + '"' + (expense.edit_attrs || (' data-expense-amount="' + escapeHtml(expense.amount || 0) + '"')) + ' data-expense-date="' + safeDate + '" data-expense-category-id="' + escapeHtml(expense.category_id || '') + '" data-expense-payment-status="' + escapeHtml(expense.payment_status || 'pending') + '">' + T('Edit') + '</button>'
                    + '<form method="post" class="inline-form" data-expense-delete-form>'
                    + '<input type="hidden" name="csrf_token" value="' + escapeHtml(document.querySelector('input[name="csrf_token"]').value) + '">'
                    + '<input type="hidden" name="action" value="delete">'
                    + '<input type="hidden" name="expense_id" value="' + safeId + '">'
                    + '<button class="danger button-sm" type="submit" data-loading-button data-loading-text="' + T('Deleting...') + '">' + T('Delete') + '</button>'
                    + '</form>'
                    + '</div>'
                    + '</article>';
            }).join('');
            if (append) {
                mobileList.insertAdjacentHTML('beforeend', cardsHtml);
            } else {
                mobileList.innerHTML = cardsHtml;
            }
            bindSwipeCards();
        }
    };

    if (expensesPage) {
        const expensesApiUrl = expensesPage.dataset.apiUrl;
        const expenseForm = document.querySelector('[data-expense-form]');
        const expenseFilterForm = document.querySelector('[data-expense-filter-form]');

        const openExpenseEditModal = function (button) {
            if (!expenseEditModal || !expenseEditForm) {
                return;
            }

            const idInput = expenseEditForm.querySelector('[data-edit-expense-id]');
            const titleInput = expenseEditForm.querySelector('input[name="title"]');
            const amountInput = expenseEditForm.querySelector('input[name="amount"]');
            const dateInput = expenseEditForm.querySelector('input[name="expense_date"]');
            const categoryInput = expenseEditForm.querySelector('select[name="category_id"]');
            const paidInput = expenseEditForm.querySelector('input[name="payment_status"][value="paid"]');
            const pendingInput = expenseEditForm.querySelector('input[name="payment_status"][value="pending"]');
            const paymentStatus = button.dataset.expensePaymentStatus || 'pending';

            if (!idInput || !titleInput || !amountInput || !dateInput || !categoryInput || !paidInput || !pendingInput) {
                return;
            }

            idInput.value = button.dataset.expenseId || '0';
            titleInput.value = button.dataset.expenseTitle || '';
            amountInput.value = button.dataset.expenseAmount || '';
            dateInput.value = button.dataset.expenseDate || '';
            categoryInput.value = button.dataset.expenseCategoryId || '';
            paidInput.checked = paymentStatus === 'paid';
            pendingInput.checked = paymentStatus !== 'paid';

            const currencyInput = expenseEditForm.querySelector('select[name="currency"]');
            if (currencyInput) {
                currencyInput.value = button.dataset.expenseCurrency || currencyInput.dataset.mainCurrency || currencyInput.value;
            }

            const receiptBox = expenseEditForm.querySelector('[data-edit-receipt-current]');
            const receiptLink = expenseEditForm.querySelector('[data-edit-receipt-link]');
            const receiptRemove = expenseEditForm.querySelector('[data-edit-receipt-remove]');
            if (receiptBox && receiptLink) {
                receiptBox.hidden = !button.dataset.expenseReceipt;
                receiptLink.href = button.dataset.expenseReceipt || '#';
            }
            if (receiptRemove) {
                receiptRemove.checked = false;
            }
            const editPicker = expenseEditForm.querySelector('[data-receipt-picker]');
            if (editPicker && typeof editPicker.resetReceipt === 'function') {
                editPicker.resetReceipt();
            }

            openModal(expenseEditModal);
            window.setTimeout(function () {
                titleInput.focus();
                titleInput.select();
            }, 60);
        };

        // The list comes in batches: "Show more" adds the next one. A redraw after
        // a filter, an edit or a delete keeps as many rows as were showing.
        const moreButton = document.querySelector('[data-expenses-more]');
        const batchSize = moreButton ? Number(moreButton.dataset.batch || 50) : 50;
        let shownCount = document.querySelectorAll('[data-expense-mobile-list] [data-swipe-card]').length;
        let lastQuery = expenseFilterForm ? new URLSearchParams(new FormData(expenseFilterForm)).toString() : '';

        const withPaging = function (queryString, limit, offset) {
            const params = new URLSearchParams(queryString || '');
            params.set('limit', String(limit));
            params.set('offset', String(offset));
            return expensesApiUrl + '?' + params.toString();
        };

        const setHasMore = function (hasMore) {
            if (moreButton) {
                moreButton.hidden = !hasMore;
            }
        };

        const refreshExpenses = async function (queryString) {
            if (queryString !== lastQuery) {
                shownCount = 0;
                lastQuery = queryString;
            }
            const limit = Math.max(batchSize, shownCount);
            const payload = await fetchJson(withPaging(queryString, limit, 0));
            const expenses = payload.data.expenses || [];
            renderExpenses(expenses, payload.data.summary || {});
            shownCount = expenses.length;
            setHasMore(!!payload.data.has_more);
            return payload;
        };

        if (moreButton) {
            moreButton.addEventListener('click', async function () {
                moreButton.disabled = true;
                try {
                    const payload = await fetchJson(withPaging(lastQuery, batchSize, shownCount));
                    const expenses = payload.data.expenses || [];
                    renderExpenses(expenses, payload.data.summary || {}, true);
                    shownCount += expenses.length;
                    setHasMore(!!payload.data.has_more);
                } catch (error) {
                    showToast(error.message, 'error');
                } finally {
                    moreButton.disabled = false;
                }
            });
        }

        if (expenseForm) {
            expenseForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                bindLoadingSubmitButtons(expenseForm);
                const expenseIdField = expenseForm.querySelector('[data-expense-id]');
                const isUpdatingExpense = expenseIdField ? Number(expenseIdField.value || 0) > 0 : false;

                try {
                    const payload = await submitApiForm(expensesApiUrl, expenseForm);
                    showToast(
                        isUpdatingExpense
                            ? T('Expense updated successfully.')
                            : (payload.message || T('Expense added successfully.')),
                        'success'
                    );
                    expenseForm.reset();
                    if (expenseIdField) {
                        expenseIdField.value = '0';
                    }
                    const pendingOption = expenseForm.querySelector('input[name="payment_status"][value="pending"]');
                    if (pendingOption) {
                        pendingOption.checked = true;
                    }
                    await refreshExpenses(expenseFilterForm ? new URLSearchParams(new FormData(expenseFilterForm)).toString() : '');
                } catch (error) {
                    showToast(error.message, 'error');
                } finally {
                    clearLoadingSubmitButtons(expenseForm);
                }
            });
        }

        if (expenseFilterForm) {
            expenseFilterForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                bindLoadingSubmitButtons(expenseFilterForm);

                try {
                    const queryString = new URLSearchParams(new FormData(expenseFilterForm)).toString();
                    await refreshExpenses(queryString);
                    showToast(T('Expenses filtered successfully.'), 'success');
                } catch (error) {
                    showToast(error.message, 'error');
                } finally {
                    clearLoadingSubmitButtons(expenseFilterForm);
                }
            });
        }

        document.addEventListener('submit', async function (event) {
            const form = event.target;

            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            if (!form.matches('[data-expense-delete-form]')) {
                return;
            }

            event.preventDefault();
            bindLoadingSubmitButtons(form);

            try {
                const payload = await submitApiForm(expensesApiUrl, form);
                showToast(payload.message, 'success');
                await refreshExpenses(expenseFilterForm ? new URLSearchParams(new FormData(expenseFilterForm)).toString() : '');
            } catch (error) {
                showToast(error.message, 'error');
            } finally {
                clearLoadingSubmitButtons(form);
            }
        });

        // All / Paid / Not paid above the list.
        document.addEventListener('click', async function (event) {
            const chip = event.target instanceof Element ? event.target.closest('[data-status-chip]') : null;
            const statusInput = document.querySelector('[data-status-filter-input]');
            if (!chip || !statusInput || !expenseFilterForm) {
                return;
            }
            event.preventDefault();
            statusInput.value = chip.dataset.statusChip || '';
            document.querySelectorAll('[data-status-chip]').forEach(function (other) {
                const active = other === chip;
                other.classList.toggle('is-active', active);
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            try {
                await refreshExpenses(new URLSearchParams(new FormData(expenseFilterForm)).toString());
                window.history.replaceState(null, '', chip.getAttribute('href'));
            } catch (error) {
                showToast(error.message, 'error');
            }
        });

        if (expenseFilterForm) {
            expenseFilterForm.addEventListener('reset', function () {
                window.setTimeout(function () {
                    const statusInput = document.querySelector('[data-status-filter-input]');
                    if (statusInput) {
                        statusInput.value = '';
                    }
                    document.querySelectorAll('[data-status-chip]').forEach(function (chip) {
                        const active = (chip.dataset.statusChip || '') === '';
                        chip.classList.toggle('is-active', active);
                        chip.setAttribute('aria-pressed', active ? 'true' : 'false');
                    });
                }, 0);
            });
        }

        // One tap marks an expense paid or not paid, right in the list.
        const showExpenseStatus = function (expenseId, status) {
            const isPaid = status === 'paid';
            document.querySelectorAll('[data-expense-row="' + expenseId + '"]').forEach(function (row) {
                row.querySelectorAll('[data-status-badge]').forEach(function (badge) {
                    badge.classList.toggle('badge-success', isPaid);
                    badge.classList.toggle('badge-warning', !isPaid);
                    badge.textContent = isPaid ? T('Paid') : T('Not Paid');
                });
                row.querySelectorAll('[data-status-amount]').forEach(function (amount) {
                    amount.classList.toggle('amount-positive', isPaid);
                    amount.classList.toggle('amount-negative', !isPaid);
                });
                row.querySelectorAll('[data-status-toggle]').forEach(function (button) {
                    button.classList.toggle('secondary', isPaid);
                    button.textContent = isPaid ? T('Mark as not paid') : T('Mark as paid');
                });
                row.querySelectorAll('[data-expense-edit]').forEach(function (button) {
                    button.dataset.expensePaymentStatus = isPaid ? 'paid' : 'pending';
                });
            });
        };

        document.addEventListener('submit', async function (event) {
            const form = event.target;

            if (!(form instanceof HTMLFormElement) || !form.matches('[data-expense-status-form]')) {
                return;
            }

            event.preventDefault();
            const button = form.querySelector('[data-status-toggle]');
            if (!button || button.disabled) {
                return;
            }
            button.disabled = true;

            try {
                const payload = await submitApiForm(expensesApiUrl, form);
                const status = payload && payload.data ? payload.data.status : null;
                const expenseId = (form.querySelector('input[name="expense_id"]') || {}).value || '';
                const statusFilter = document.querySelector('[data-status-filter-input]');
                if (statusFilter && statusFilter.value) {
                    // A "Paid" or "Not paid" view: the expense now belongs to the other one.
                    await refreshExpenses(expenseFilterForm ? new URLSearchParams(new FormData(expenseFilterForm)).toString() : '');
                } else if (status && expenseId) {
                    showExpenseStatus(expenseId, status);
                }
                showToast(status === 'paid' ? T('Marked as paid.') : T('Marked as not paid.'), 'success');
            } catch (error) {
                showToast(error.message, 'error');
            } finally {
                button.disabled = false;
            }
        });

        document.addEventListener('click', function (event) {
            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }

            const editButton = target.closest('[data-expense-edit]');
            if (!editButton) {
                return;
            }

            openExpenseEditModal(editButton);
        });

        if (expenseEditForm) {
            expenseEditForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                bindLoadingSubmitButtons(expenseEditForm);
                const editedExpenseId = Number((expenseEditForm.querySelector('[data-edit-expense-id]') || {}).value || 0);

                try {
                    const editPayload = await submitApiForm(expensesApiUrl, expenseEditForm);
                    showToast(editPayload.message || T('Expense successfully edited.'), 'success');
                    closeModal(expenseEditModal);
                    const activeQuery = expenseFilterForm ? new URLSearchParams(new FormData(expenseFilterForm)).toString() : '';
                    const listPayload = await refreshExpenses(activeQuery);

                    const updatedStillVisible = ((listPayload && listPayload.data && listPayload.data.expenses) || []).some(function (expense) {
                        return Number(expense.id || 0) === editedExpenseId;
                    });

                    if (!updatedStillVisible && expenseFilterForm) {
                        expenseFilterForm.reset();
                        await refreshExpenses('');
                        showToast(T('Expense updated. Filters were reset so you can see it.'), 'warning');
                    }
                } catch (error) {
                    showToast(error.message, 'error');
                } finally {
                    clearLoadingSubmitButtons(expenseEditForm);
                }
            });
        }
    }

    const setTheme = function (theme) {
        document.body.setAttribute('data-theme-pref', theme);

        if (theme === 'system') {
            theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }

        document.body.classList.remove('theme-light', 'theme-dark');
        document.body.classList.add('theme-' + theme);
    };

    themeOptions.forEach(function (option) {
        option.addEventListener('change', function () {
            setTheme(['dark', 'light'].includes(option.value) ? option.value : 'system');
            showToast(T('Theme preview updated'), 'success');
        });
    });

    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = button.parentElement ? button.parentElement.querySelector('[data-password-input]') : null;

            if (!input) {
                return;
            }

            const isPassword = input.getAttribute('type') === 'password';
            input.setAttribute('type', isPassword ? 'text' : 'password');
            button.classList.toggle('is-visible', isPassword);
            button.setAttribute('aria-label', isPassword ? T('Hide password') : T('Show password'));
            button.setAttribute('title', isPassword ? T('Hide password') : T('Show password'));
        });
    });

    settingsForms.forEach(function (form) {
        form.addEventListener('submit', function (event) {
            const actionInput = form.querySelector('input[name="action"]');
            const action = actionInput ? actionInput.value : '';

            if (action === 'security') {
                const password = form.querySelector('input[name="password"]');
                const confirmPassword = form.querySelector('input[name="confirm_password"]');

                if (password && password.value.length < 8) {
                    event.preventDefault();
                    form.dataset.validationFailed = '1';
                    showToast(T('Password must be at least 8 characters.'), 'error');
                    password.focus();
                    return;
                }

                if (password && confirmPassword && password.value !== confirmPassword.value) {
                    event.preventDefault();
                    form.dataset.validationFailed = '1';
                    showToast(T('Passwords do not match.'), 'error');
                    confirmPassword.focus();
                    return;
                }
            }
        });
    });

    if (settingsForms.length > 0) {
        const settingsApiUrl = basePath + '/api/settings.php';

        settingsForms.forEach(function (form) {
            if (form.id === 'deleteAccountForm') {
                return;
            }

            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (event.defaultPrevented && form.dataset.validationFailed === '1') {
                    form.dataset.validationFailed = '0';
                    return;
                }

                if (form.querySelector('input[name="action"][value="security"]')) {
                    const password = form.querySelector('input[name="password"]');
                    const confirmPassword = form.querySelector('input[name="confirm_password"]');

                    if (password && password.value.length < 8) {
                        showToast(T('Password must be at least 8 characters.'), 'error');
                        password.focus();
                        return;
                    }

                    if (password && confirmPassword && password.value !== confirmPassword.value) {
                        showToast(T('Passwords do not match.'), 'error');
                        confirmPassword.focus();
                        return;
                    }
                }

                bindLoadingSubmitButtons(form);

                try {
                    const payload = await submitApiForm(settingsApiUrl, form);
                    showToast(payload.message, 'success');
                    if (form.querySelector('input[name="action"][value="security"]')) {
                        form.reset();
                    }
                } catch (error) {
                    showToast(error.message, 'error');
                } finally {
                    clearLoadingSubmitButtons(form);
                }
            });
        });
    }

    if (openDeleteAccountModalButton && deleteAccountModal) {
        openDeleteAccountModalButton.addEventListener('click', function () {
            openModal(deleteAccountModal);
        });
    }

    if (confirmDeleteAccountButton && deleteAccountForm) {
        confirmDeleteAccountButton.addEventListener('click', function () {
            const deleteConfirmation = deleteAccountForm.querySelector('input[name="delete_confirmation"]');
            const currentPassword = deleteAccountForm.querySelector('input[name="current_password"]');

            if (!deleteConfirmation || deleteConfirmation.value.trim().toUpperCase() !== 'DELETE') {
                showToast(T('Type DELETE to confirm account deletion.'), 'error');
                if (deleteConfirmation) {
                    deleteConfirmation.focus();
                }

                return;
            }

            if (!currentPassword || currentPassword.value.trim() === '') {
                showToast(T('Enter your current password to continue.'), 'error');
                if (currentPassword) {
                    currentPassword.focus();
                }

                return;
            }

            setLoadingState(confirmDeleteAccountButton, true);

            submitApiForm(basePath + '/api/settings.php', deleteAccountForm)
                .then(function (payload) {
                    showToast(payload.message, 'success');
                    window.location.href = basePath + '/auth/register.php';
                })
                .catch(function (error) {
                    showToast(error.message, 'error');
                    setLoadingState(confirmDeleteAccountButton, false);
                });
        });
    }

    bindSwipeCards();

    document.querySelectorAll('.mobile-tab, .mobile-fab-add, .button').forEach(function (item) {
        item.addEventListener('touchstart', function () {
            item.style.transform = 'scale(0.98)';
        }, { passive: true });
        item.addEventListener('touchend', function () {
            item.style.transform = '';
        }, { passive: true });
    });

    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        document.querySelectorAll('.card, .expense-mobile-card').forEach(function (element, index) {
            element.animate(
                [
                    { opacity: 0, transform: 'translateY(12px)' },
                    { opacity: 1, transform: 'translateY(0)' },
                ],
                {
                    duration: 260,
                    easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                    delay: Math.min(index * 35, 280),
                    fill: 'both',
                }
            );
        });
    }

    if (!window.Chart || chartCanvases.length === 0) {
        return;
    }

    const createChart = function (canvas) {
        if (canvas.dataset.chartReady === '1' || !canvas.dataset.labels || !canvas.dataset.values) {
            return;
        }

        const labels = JSON.parse(canvas.dataset.labels);
        const values = JSON.parse(canvas.dataset.values);
        const chartType = canvas.dataset.chartType;

        if (chartType === 'line') {
            new Chart(canvas, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: T('Monthly Expenses'),
                            data: values,
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16, 185, 129, 0.12)',
                            fill: true,
                            tension: 0.28,
                            pointRadius: 3,
                            pointHoverRadius: 4,
                            pointBackgroundColor: '#10b981',
                        },
                    ],
                },
                options: {
                    animation: false,
                    responsive: true,
                    maintainAspectRatio: false,
                    normalized: true,
                    resizeDelay: 180,
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: '#e2e8f0',
                            },
                        },
                        x: {
                            reverse: IS_RTL,
                            grid: {
                                display: false,
                            },
                        },
                    },
                    plugins: {
                        legend: {
                            display: false,
                        },
                        tooltip: { rtl: IS_RTL },
                    },
                },
            });
        }

        if (chartType === 'pie') {
            new Chart(canvas, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            data: values,
                            backgroundColor: ['#10b981', '#0f172a', '#059669', '#334155', '#6ee7b7'],
                            borderColor: '#ffffff',
                            borderWidth: 2,
                        },
                    ],
                },
                options: {
                    animation: false,
                    responsive: true,
                    maintainAspectRatio: false,
                    normalized: true,
                    resizeDelay: 180,
                    cutout: '62%',
                    plugins: {
                        tooltip: { rtl: IS_RTL },
                        legend: {
                            position: 'bottom',
                            rtl: IS_RTL,
                            labels: {
                                boxWidth: 12,
                                usePointStyle: true,
                            },
                        },
                    },
                },
            });
        }

        canvas.dataset.chartReady = '1';
    };

    if ('IntersectionObserver' in window) {
        const chartObserver = new IntersectionObserver(function (entries, observer) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    createChart(entry.target);
                    observer.unobserve(entry.target);
                }
            });
        }, {
            rootMargin: '140px 0px',
        });

        chartCanvases.forEach(function (canvas) {
            chartObserver.observe(canvas);
        });
    } else {
        chartCanvases.forEach(function (canvas) {
            createChart(canvas);
        });
    }
});

/* ---------- Notifications: bell panel and device push ---------- */
document.addEventListener('DOMContentLoaded', function () {
    const apiUrl = document.body.dataset.apiNotifications;
    const csrf = document.body.dataset.csrf || '';
    const panel = document.querySelector('[data-notifications-panel]');
    const list = document.querySelector('[data-notifications-list]');
    const toggles = document.querySelectorAll('[data-notifications-toggle]');
    const dots = document.querySelectorAll('[data-notification-dot]');

    if (!apiUrl || !csrf) {
        return;
    }

    const post = function (payload) {
        return fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, 'Accept': 'application/json' },
            body: JSON.stringify(payload),
        }).then(function (response) {
            if (response.status === 419) {
                window.location.reload();
                return new Promise(function () {});
            }
            return response.json().catch(function () { return { success: false, message: T('Something went wrong.') }; });
        });
    };

    const load = function () {
        return fetch(apiUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); });
    };

    const setUnread = function (count) {
        dots.forEach(function (dot) {
            dot.hidden = count <= 0;
            dot.textContent = count > 9 ? '9+' : String(count);
        });
    };

    const escapeHtml = function (value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (character) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character];
        });
    };

    const renderList = function (items) {
        if (!list) {
            return;
        }

        if (!items || items.length === 0) {
            list.innerHTML = '<li class="notifications-empty muted">' + T('No notifications yet. Bill reminders, budget alerts and monthly summaries will show up here.') + '</li>';
            return;
        }

        list.innerHTML = items.map(function (item) {
            const inner = '<strong>' + escapeHtml(item.title) + '</strong>'
                + '<span>' + escapeHtml(item.body) + '</span>'
                + '<small>' + escapeHtml(item.when) + '</small>';
            const cls = 'notifications-item' + (item.read ? '' : ' is-unread');

            return item.url
                ? '<li class="' + cls + '"><a href="' + escapeHtml(item.url) + '">' + inner + '</a></li>'
                : '<li class="' + cls + '"><div>' + inner + '</div></li>';
        }).join('');
    };

    const closePanel = function () {
        if (panel) {
            panel.hidden = true;
        }

        toggles.forEach(function (toggle) { toggle.setAttribute('aria-expanded', 'false'); });
    };

    toggles.forEach(function (toggle) {
        toggle.addEventListener('click', function (event) {
            event.stopPropagation();

            if (!panel) {
                return;
            }

            if (!panel.hidden) {
                closePanel();
                return;
            }

            panel.hidden = false;
            panel.classList.toggle('is-mobile', toggle.classList.contains('mobile-bell'));
            toggle.setAttribute('aria-expanded', 'true');

            load().then(function (result) {
                renderList(result && result.data ? result.data.items : []);

                if (result && result.data && result.data.unread > 0) {
                    post({ action: 'read' }).then(function () { setUnread(0); });
                }
            }).catch(function () {
                renderList([]);
            });
        });
    });

    document.addEventListener('click', function (event) {
        if (panel && !panel.hidden && !panel.contains(event.target)) {
            closePanel();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closePanel();
        }
    });

    /* Device push (settings page) */
    const pushCard = document.querySelector('[data-push-card]');

    if (!pushCard) {
        return;
    }

    const statusText = pushCard.querySelector('[data-push-status]');
    const enableButton = pushCard.querySelector('[data-push-enable]');
    const testButton = pushCard.querySelector('[data-push-test]');
    const disableButton = pushCard.querySelector('[data-push-disable]');
    const iosHelp = pushCard.querySelector('[data-push-ios-help]');
    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    let publicKey = '';

    const setStatus = function (text, state) {
        statusText.textContent = text;
        enableButton.hidden = state !== 'off';
        testButton.hidden = state !== 'on';
        disableButton.hidden = state !== 'on';
    };

    const keyToBytes = function (base64Url) {
        const padding = '='.repeat((4 - (base64Url.length % 4)) % 4);
        const raw = atob((base64Url + padding).replace(/-/g, '+').replace(/_/g, '/'));
        const bytes = new Uint8Array(raw.length);

        for (let i = 0; i < raw.length; i++) {
            bytes[i] = raw.charCodeAt(i);
        }

        return bytes;
    };

    const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    const swUrl = document.body.dataset.swUrl || '/sw.js';

    /* Wait for the service worker, registering it if the page has not yet, and give up after 10 seconds. */
    const swReady = function () {
        const ready = navigator.serviceWorker.getRegistration().then(function (existing) {
            if (!existing) {
                return navigator.serviceWorker.register(swUrl).then(function () { return navigator.serviceWorker.ready; });
            }
            return navigator.serviceWorker.ready;
        });
        const timeout = new Promise(function (_, reject) {
            window.setTimeout(function () { reject(new Error('sw-timeout')); }, 10000);
        });

        return Promise.race([ready, timeout]);
    };

    const refresh = function () {
        if (!supported) {
            if (isIos && !isStandalone) {
                iosHelp.hidden = false;
                setStatus(T('Add the app to your Home Screen to get notifications on this device.'), 'none');
            } else {
                setStatus(T('This browser does not support notifications. Bill reminders still come by email.'), 'none');
            }
            return Promise.resolve();
        }

        if (Notification.permission === 'denied') {
            setStatus(T('Notifications are blocked for this site in your browser settings. Allow them there, then reload this page.'), 'none');
            return Promise.resolve();
        }

        return swReady().then(function (registration) {
            return registration.pushManager.getSubscription();
        }).then(function (subscription) {
            if (subscription && Notification.permission === 'granted') {
                setStatus(T('On. Bill reminders and budget alerts will pop up on this device.'), 'on');
            } else {
                setStatus(T('Off on this device.'), 'off');
            }
        }).catch(function () {
            setStatus(T('This browser could not start notifications for the site. Try reloading the page, or use Chrome, Edge, Firefox or the installed app.'), 'none');
        });
    };

    load().then(function (result) {
        const push = result && result.data ? result.data.push : null;

        if (!push || !push.configured || !push.public_key) {
            setStatus(T('Device notifications are not set up on the server yet. Bill reminders still come by email.'), 'none');
            return;
        }

        publicKey = push.public_key;
        return refresh();
    }).catch(function () {
        setStatus(T('Could not check notifications right now.'), 'none');
    });

    enableButton.addEventListener('click', function () {
        enableButton.disabled = true;
        statusText.textContent = T('Asking your browser for permission...');

        Notification.requestPermission().then(function (permission) {
            if (permission !== 'granted') {
                throw new Error('permission');
            }

            return swReady();
        }).then(function (registration) {
            return registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: keyToBytes(publicKey),
            });
        }).then(function (subscription) {
            return post({ action: 'subscribe', subscription: subscription.toJSON() });
        }).then(function (result) {
            if (!result.success) {
                throw new Error(result.message || 'save');
            }

            return refresh();
        }).catch(function (error) {
            if (error && error.message === 'permission') {
                setStatus('Permission was not given, so notifications stay off on this device.', Notification.permission === 'denied' ? 'none' : 'off');
            } else {
                setStatus(T('Could not turn notifications on. Please try again.'), 'off');
            }
        }).finally(function () {
            enableButton.disabled = false;
        });
    });

    testButton.addEventListener('click', function () {
        testButton.disabled = true;
        post({ action: 'test' }).then(function (result) {
            statusText.textContent = result.message || T('Test sent.');
            setUnread(0);
        }).finally(function () {
            testButton.disabled = false;
        });
    });

    disableButton.addEventListener('click', function () {
        disableButton.disabled = true;
        swReady().then(function (registration) {
            return registration.pushManager.getSubscription();
        }).then(function (subscription) {
            if (!subscription) {
                return null;
            }

            const endpoint = subscription.endpoint;
            return subscription.unsubscribe().then(function () {
                return post({ action: 'unsubscribe', endpoint: endpoint });
            });
        }).then(refresh).finally(function () {
            disableButton.disabled = false;
        });
    });
});

/* ---------- Analytics: charts built from data-chart-config ---------- */
document.addEventListener('DOMContentLoaded', function () {
    const canvases = document.querySelectorAll('canvas[data-chart-config]');

    if (!canvases.length || !window.Chart) {
        return;
    }

    const palette = ['#059669', '#3b82f6', '#f59e0b', '#8b5cf6', '#ec4899', '#14b8a6', '#ef4444', '#64748b'];
    const named = { income: '#3b82f6', spend: '#059669', muted: '#94a3b8' };
    const dark = document.body.classList.contains('theme-dark');
    const textColor = dark ? '#9aa4b5' : '#5b6576';
    const gridColor = dark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(15, 23, 42, 0.07)';
    const surface = dark ? '#111827' : '#ffffff';
    const money = function (value) {
        return Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
    };

    Chart.defaults.color = textColor;
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;

    canvases.forEach(function (canvas) {
        let config;
        try {
            config = JSON.parse(canvas.dataset.chartConfig);
        } catch (error) {
            return;
        }

        const isDoughnut = config.type === 'doughnut';
        const datasets = (config.datasets || []).map(function (set, index) {
            const color = set.color && named[set.color] ? named[set.color] : palette[index % palette.length];
            if (isDoughnut) {
                return {
                    label: set.label,
                    data: set.data,
                    backgroundColor: set.data.map(function (_, i) { return palette[i % palette.length]; }),
                    borderColor: surface,
                    borderWidth: 2,
                    hoverOffset: 6,
                };
            }
            return {
                label: set.label,
                data: set.data,
                backgroundColor: color,
                borderRadius: config.stacked ? 4 : 6,
                borderSkipped: false,
                maxBarThickness: 34,
            };
        });

        const options = {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 350 },
            plugins: {
                legend: {
                    display: !isDoughnut,
                    position: 'bottom',
                    rtl: IS_RTL,
                    labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8, padding: 14 },
                },
                tooltip: {
                    rtl: IS_RTL,
                    callbacks: {
                        label: function (context) {
                            const value = isDoughnut ? context.parsed : context.parsed.y;
                            return ' ' + (isDoughnut ? context.label : context.dataset.label) + ': ' + money(value);
                        },
                    },
                },
            },
        };

        if (isDoughnut) {
            options.cutout = '68%';
        } else {
            options.scales = {
                x: { reverse: IS_RTL, stacked: !!config.stacked, grid: { display: false }, border: { display: false } },
                y: {
                    stacked: !!config.stacked,
                    position: IS_RTL ? 'right' : 'left',
                    beginAtZero: true,
                    grid: { color: gridColor },
                    border: { display: false },
                    ticks: { maxTicksLimit: 5, callback: function (value) { return money(value); } },
                },
            };
            options.interaction = { mode: 'index', intersect: false };
        }

        new Chart(canvas, { type: config.type, data: { labels: config.labels, datasets: datasets }, options: options });
    });
});

/* ---------- Sign in with face or fingerprint (WebAuthn passkeys) ---------- */
document.addEventListener('DOMContentLoaded', function () {
    const loginButton = document.querySelector('[data-biometric-login]');
    const setupButton = document.querySelector('[data-biometric-setup]');
    const removeButtons = document.querySelectorAll('[data-biometric-remove]');

    if (!loginButton && !setupButton && !removeButtons.length) {
        return;
    }

    const toBuffer = function (value) {
        const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
        const padded = base64 + '==='.slice((base64.length + 3) % 4);
        const binary = atob(padded);
        const bytes = new Uint8Array(binary.length);
        for (let i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }
        return bytes.buffer;
    };

    const fromBuffer = function (buffer) {
        const bytes = new Uint8Array(buffer);
        let binary = '';
        for (let i = 0; i < bytes.length; i++) {
            binary += String.fromCharCode(bytes[i]);
        }
        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    };

    const call = function (element, payload) {
        return fetch(element.dataset.api, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': element.dataset.csrf },
            body: JSON.stringify(payload),
        }).then(function (response) {
            if (response.status === 419) {
                window.location.reload();
                return new Promise(function () {});
            }
            return response.json().catch(function () { return { success: false, message: T('Something went wrong.') }; });
        }).then(function (result) {
            if (!result.success) {
                throw new Error(result.message || T('Something went wrong.'));
            }
            return result.data || {};
        });
    };

    const showMessage = function (element, text, isError) {
        const box = document.querySelector(element.dataset.messageTarget || '[data-biometric-message]');
        if (!box) {
            return;
        }
        box.textContent = text;
        box.hidden = text === '';
        box.classList.toggle('is-error', Boolean(isError));
    };

    const busy = function (button, state) {
        if (state) {
            button.dataset.originalHtml = button.innerHTML;
            button.disabled = true;
            button.classList.add('is-loading');
        } else {
            button.disabled = false;
            button.classList.remove('is-loading');
            if (button.dataset.originalHtml) {
                button.innerHTML = button.dataset.originalHtml;
            }
        }
    };

    const friendlyError = function (error) {
        if (error && (error.name === 'NotAllowedError' || error.name === 'AbortError')) {
            return T('Cancelled. You can try again or use your password.');
        }
        if (error && error.name === 'InvalidStateError') {
            return T('This device is already set up.');
        }
        return (error && error.message) || T('Something went wrong.');
    };

    const supported = window.PublicKeyCredential
        && typeof window.PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable === 'function'
        ? window.PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable().catch(function () { return false; })
        : Promise.resolve(false);

    supported.then(function (available) {
        document.querySelectorAll('[data-biometric-supported]').forEach(function (el) { el.hidden = !available; });
        document.querySelectorAll('[data-biometric-unsupported]').forEach(function (el) { el.hidden = available; });
    });

    if (loginButton) {
        loginButton.addEventListener('click', function () {
            showMessage(loginButton, '', false);
            busy(loginButton, true);
            call(loginButton, { action: 'login_options' }).then(function (data) {
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return null;
                }
                const options = data.options;
                options.challenge = toBuffer(options.challenge);
                options.allowCredentials = [];
                return navigator.credentials.get({ publicKey: options });
            }).then(function (credential) {
                if (!credential) {
                    return null;
                }
                return call(loginButton, {
                    action: 'login_verify',
                    id: credential.id,
                    clientDataJSON: fromBuffer(credential.response.clientDataJSON),
                    authenticatorData: fromBuffer(credential.response.authenticatorData),
                    signature: fromBuffer(credential.response.signature),
                });
            }).then(function (data) {
                if (data && data.redirect) {
                    window.location.href = data.redirect;
                }
            }).catch(function (error) {
                busy(loginButton, false);
                showMessage(loginButton, friendlyError(error), true);
            });
        });
    }

    if (setupButton) {
        setupButton.addEventListener('click', function () {
            showMessage(setupButton, '', false);
            busy(setupButton, true);
            call(setupButton, { action: 'register_options' }).then(function (data) {
                const options = data.options;
                options.challenge = toBuffer(options.challenge);
                options.user.id = toBuffer(options.user.id);
                options.excludeCredentials = (options.excludeCredentials || []).map(function (item) {
                    return { type: item.type, id: toBuffer(item.id) };
                });
                return navigator.credentials.create({ publicKey: options });
            }).then(function (credential) {
                const ua = navigator.userAgent;
                const label = /iPhone/.test(ua) ? 'iPhone'
                    : /iPad/.test(ua) ? 'iPad'
                    : /Android/.test(ua) ? 'Android'
                    : /Macintosh/.test(ua) ? 'Mac'
                    : /Windows/.test(ua) ? 'Windows'
                    : T('This device');
                return call(setupButton, {
                    action: 'register_verify',
                    label: label,
                    clientDataJSON: fromBuffer(credential.response.clientDataJSON),
                    attestationObject: fromBuffer(credential.response.attestationObject),
                });
            }).then(function () {
                window.location.reload();
            }).catch(function (error) {
                busy(setupButton, false);
                showMessage(setupButton, friendlyError(error), true);
            });
        });
    }

    removeButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            busy(button, true);
            call(button, { action: 'remove', id: Number(button.dataset.biometricRemove) }).then(function () {
                window.location.reload();
            }).catch(function (error) {
                busy(button, false);
                showMessage(button, friendlyError(error), true);
            });
        });
    });
});


/* ---------- Quick add: one line ("coffee 15"), one-tap repeats, amount from a receipt photo ---------- */
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('quickAddModal');
    const form = modal ? modal.querySelector('[data-quick-add-form]') : null;

    if (!form) {
        return;
    }

    const line = form.querySelector('[data-quick-line]');
    const titleInput = form.querySelector('#quickAddTitle');
    const amountInput = form.querySelector('#quickAddAmount');
    const dateInput = form.querySelector('#quickAddDate');
    const categorySelect = form.querySelector('#quickAddCategory');
    const currencySelect = form.querySelector('#quickAddCurrency');
    const chipsBox = form.querySelector('[data-quick-chips]');
    const chipsList = form.querySelector('[data-quick-chips-list]');
    let history = {};
    let loaded = false;

    // Words that point to a default category, in English and Arabic.
    const KEYWORDS = {
        food: ['food', 'lunch', 'dinner', 'breakfast', 'coffee', 'cafe', 'café', 'restaurant', 'grocery', 'groceries', 'pizza', 'burger', 'snack', 'tea', 'meal', 'shawarma', 'juice', 'bakery', 'supermarket',
            'قهوة', 'قهوه', 'كوفي', 'كافيه', 'غداء', 'غدا', 'عشاء', 'عشا', 'فطور', 'مطعم', 'اكل', 'أكل', 'بقالة', 'بقاله', 'سوبرماركت', 'شاي', 'وجبة', 'مقاضي', 'شاورما', 'عصير', 'مخبز', 'حلويات'],
        transport: ['uber', 'taxi', 'careem', 'grab', 'fuel', 'gas', 'petrol', 'bus', 'train', 'metro', 'parking', 'toll', 'jeep', 'jeepney', 'tricycle', 'flight',
            'بنزين', 'وقود', 'تاكسي', 'اوبر', 'أوبر', 'كريم', 'مواصلات', 'باص', 'موقف', 'مترو', 'قطار', 'طيران'],
        bills: ['rent', 'electricity', 'electric', 'water', 'internet', 'phone', 'wifi', 'mobile', 'load', 'subscription', 'insurance',
            'ايجار', 'إيجار', 'كهرباء', 'ماء', 'مويه', 'انترنت', 'إنترنت', 'نت', 'جوال', 'فاتورة', 'فاتوره', 'اشتراك', 'شحن', 'تأمين'],
        shopping: ['clothes', 'shirt', 'shoes', 'amazon', 'noon', 'shopee', 'lazada', 'mall', 'shopping', 'gift',
            'ملابس', 'قميص', 'جزمة', 'حذاء', 'تسوق', 'امازون', 'أمازون', 'نون', 'هدية', 'مول'],
        health: ['pharmacy', 'doctor', 'medicine', 'hospital', 'clinic', 'gym', 'dentist', 'vitamins',
            'صيدلية', 'صيدليه', 'دكتور', 'دواء', 'علاج', 'مستشفى', 'عيادة', 'نادي', 'جيم', 'اسنان', 'أسنان'],
        entertainment: ['movie', 'cinema', 'game', 'games', 'netflix', 'spotify', 'concert', 'playstation',
            'سينما', 'فلم', 'فيلم', 'لعبة', 'العاب', 'ألعاب', 'نتفلكس', 'سبوتيفاي', 'طلعة'],
        education: ['course', 'book', 'books', 'school', 'university', 'tuition', 'class', 'udemy',
            'كورس', 'كتاب', 'كتب', 'دورة', 'جامعة', 'مدرسة', 'رسوم', 'دراسة'],
    };
    const CURRENCY_WORDS = {
        sar: 'SAR', 'ريال': 'SAR', 'ر.س': 'SAR', usd: 'USD', '$': 'USD', 'دولار': 'USD', php: 'PHP', peso: 'PHP', pesos: 'PHP', '₱': 'PHP', 'بيزو': 'PHP',
        eur: 'EUR', '€': 'EUR', 'يورو': 'EUR', gbp: 'GBP', '£': 'GBP', 'جنيه': 'GBP',
    };

    const normalizeDigits = function (text) {
        return String(text)
            .replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); })
            .replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
            .replace(/٫/g, '.')
            .replace(/٬/g, ',');
    };

    const parseLine = function (raw) {
        let text = normalizeDigits(raw).trim();
        let currency = '';
        // Amount: the last number in the line ("coffee 15", "15 coffee", "uber 120.50").
        const numbers = text.match(/\d[\d,]*(?:\.\d{1,2})?/g);
        let amount = '';
        if (numbers && numbers.length) {
            const last = numbers[numbers.length - 1];
            amount = last.replace(/,(?=\d{3}(\D|$))/g, '').replace(',', '.');
            const index = text.lastIndexOf(last);
            text = (text.slice(0, index) + ' ' + text.slice(index + last.length));
        }
        const words = text.split(/\s+/).filter(function (word) {
            const key = word.toLowerCase();
            if (Object.prototype.hasOwnProperty.call(CURRENCY_WORDS, key)) {
                currency = CURRENCY_WORDS[key];
                return false;
            }
            return word !== '' && word !== '-' && word !== ':';
        });
        return { title: words.join(' ').trim(), amount: amount, currency: currency };
    };

    const optionByName = function (name) {
        if (!categorySelect) {
            return null;
        }
        return Array.prototype.find.call(categorySelect.options, function (option) {
            return option.value !== '' && ((option.dataset.name || '') === name || option.textContent.trim().toLowerCase() === name);
        }) || null;
    };

    const guessCategory = function (title) {
        const lower = title.toLowerCase();
        if (Object.prototype.hasOwnProperty.call(history, lower)) {
            return String(history[lower]);
        }
        const words = lower.split(/\s+/);
        // A category of the user's own with the same name as a word ("coffee").
        for (let i = 0; i < words.length; i++) {
            const own = optionByName(words[i]);
            if (own) {
                return own.value;
            }
        }
        const keys = Object.keys(KEYWORDS);
        for (let k = 0; k < keys.length; k++) {
            const list = KEYWORDS[keys[k]];
            for (let i = 0; i < words.length; i++) {
                const word = words[i].replace(/^ال/, '');
                if (list.indexOf(words[i]) !== -1 || list.indexOf(word) !== -1) {
                    const option = optionByName(keys[k]);
                    if (option) {
                        return option.value;
                    }
                }
            }
        }
        // Same title typed before with different wording ("coffee" vs "coffee beans").
        const past = Object.keys(history).find(function (key) { return key.indexOf(lower) === 0 || lower.indexOf(key) === 0; });
        return past ? String(history[past]) : '';
    };

    // What the fields held before the line changed them, so a guess can be taken back.
    let baseCategory = null;
    let baseCurrency = null;

    const applyLine = function () {
        if (baseCategory === null) {
            baseCategory = categorySelect ? categorySelect.value : '';
            baseCurrency = currencySelect ? currencySelect.value : '';
        }
        const parsed = parseLine(line.value);
        titleInput.value = parsed.title ? parsed.title.charAt(0).toUpperCase() + parsed.title.slice(1) : '';
        amountInput.value = parsed.amount;
        if (categorySelect) {
            categorySelect.value = (parsed.title && guessCategory(parsed.title)) || baseCategory;
        }
        if (currencySelect) {
            const wanted = parsed.currency && currencySelect.querySelector('option[value="' + parsed.currency + '"]') ? parsed.currency : baseCurrency;
            if (currencySelect.value !== wanted) {
                currencySelect.value = wanted;
                currencySelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
        return parsed;
    };

    const submit = function () {
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    };

    if (line) {
        line.addEventListener('input', applyLine);
        line.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') {
                return;
            }
            event.preventDefault();
            applyLine();
            if (titleInput.value && amountInput.value && categorySelect && categorySelect.value) {
                submit();
            } else if (categorySelect && !categorySelect.value) {
                categorySelect.focus();
            } else if (!amountInput.value) {
                amountInput.focus();
            }
        });
    }

    const renderChips = function (items) {
        if (!chipsBox || !chipsList || !items.length) {
            return;
        }
        chipsList.innerHTML = '';
        items.forEach(function (item) {
            if (categorySelect && !categorySelect.querySelector('option[value="' + item.category_id + '"]')) {
                return;
            }
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'quick-chip';
            const name = document.createElement('span');
            name.textContent = item.title;
            const price = document.createElement('strong');
            const mainCurrency = currencySelect ? (currencySelect.dataset.mainCurrency || '') : '';
            price.textContent = Number(item.amount).toLocaleString(undefined, { minimumFractionDigits: Number(item.amount) % 1 ? 2 : 0, maximumFractionDigits: 2 })
                + (item.currency && item.currency !== mainCurrency ? ' ' + item.currency : '');
            chip.appendChild(name);
            chip.appendChild(price);
            chip.addEventListener('click', function () {
                titleInput.value = item.title;
                amountInput.value = item.amount;
                categorySelect.value = String(item.category_id);
                if (currencySelect && item.currency && currencySelect.querySelector('option[value="' + item.currency + '"]')) {
                    currencySelect.value = item.currency;
                }
                if (dateInput && !dateInput.value) {
                    dateInput.value = new Date().toISOString().slice(0, 10);
                }
                chip.disabled = true;
                chip.classList.add('is-loading');
                submit();
            });
            chipsList.appendChild(chip);
        });
        chipsBox.hidden = chipsList.children.length === 0;
    };

    modal.addEventListener('quickadd:open', function () {
        baseCategory = null;
        if (loaded || !form.dataset.quickApi) {
            return;
        }
        loaded = true;
        fetch(form.dataset.quickApi, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (result) {
                if (!result || !result.success) {
                    return;
                }
                history = result.data.history || {};
                renderChips(result.data.frequent || []);
            })
            .catch(function () {});
    });

    /* Receipt photo: read the total on the phone itself (Tesseract, no upload). */
    const readButton = form.querySelector('[data-receipt-read]');
    const readStatus = form.querySelector('[data-receipt-read-status]');
    const fileInput = form.querySelector('[data-receipt-input]');
    const TESSERACT = 'https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js';
    let tesseractLoading = null;

    const setStatus = function (text) {
        if (!readStatus) {
            return;
        }
        readStatus.textContent = text;
        readStatus.hidden = text === '';
    };

    const loadTesseract = function () {
        if (window.Tesseract) {
            return Promise.resolve(window.Tesseract);
        }
        if (!tesseractLoading) {
            tesseractLoading = new Promise(function (resolve, reject) {
                const script = document.createElement('script');
                script.src = TESSERACT;
                script.async = true;
                script.onload = function () { resolve(window.Tesseract); };
                script.onerror = function () { tesseractLoading = null; reject(new Error('load')); };
                document.head.appendChild(script);
            });
        }
        return tesseractLoading;
    };

    // Pick the total: a number on a line that says total, else the largest money-like number.
    const findTotal = function (text) {
        const rawLines = String(text).split(/\n+/);
        const lines = rawLines.map(normalizeDigits);
        const toNumber = function (value) {
            let v = value.replace(/\s/g, '');
            if (/,\d{2}$/.test(v) && v.indexOf('.') === -1) {
                v = v.replace(/\.(?=\d{3})/g, '').replace(',', '.');
            }
            return parseFloat(v.replace(/,/g, ''));
        };
        const numbersIn = function (lineText) {
            return (lineText.match(/\d{1,3}(?:[,\s]\d{3})*(?:[.,]\d{2})|\d+(?:[.,]\d{2})?/g) || [])
                .map(toNumber)
                .filter(function (n) { return isFinite(n) && n > 0 && n < 1000000; });
        };
        const totalWords = /(grand\s*total|total\s*due|amount\s*due|total|balance\s*due|net\s*amount|الإجمالي|الاجمالي|المجموع|الصافي|المبلغ)/i;
        const skipWords = /(subtotal|sub\s*total|vat\s*%|change|cash\s*tendered|tax\s*%|الفرعي|المتبقي|الباقي)/i;
        // Arabic-Indic digits (١٢٣) are read too unreliably by the free reader to trust.
        const hasArabicDigits = function (index) {
            return /[٠-٩۰-۹]/.test(rawLines[index] || '');
        };
        for (let i = lines.length - 1; i >= 0; i--) {
            if (totalWords.test(lines[i]) && !skipWords.test(lines[i])) {
                const found = numbersIn(lines[i]).concat(i + 1 < lines.length ? numbersIn(lines[i + 1]) : []);
                if (found.length || hasArabicDigits(i)) {
                    return { value: found[0] || null, arabicDigits: hasArabicDigits(i) || hasArabicDigits(i + 1) };
                }
            }
        }
        let best = null;
        let bestLine = -1;
        lines.forEach(function (lineText, index) {
            (lineText.match(/\d+[.,]\d{2}\b/g) || []).forEach(function (v) {
                const n = toNumber(v);
                if (best === null || n > best) {
                    best = n;
                    bestLine = index;
                }
            });
        });
        return { value: best, arabicDigits: bestLine >= 0 && hasArabicDigits(bestLine) };
    };

    if (fileInput && readButton) {
        fileInput.addEventListener('change', function () {
            readButton.hidden = !(fileInput.files && fileInput.files.length);
            setStatus('');
        });
        form.querySelectorAll('[data-receipt-clear]').forEach(function (clear) {
            clear.addEventListener('click', function () {
                readButton.hidden = true;
                setStatus('');
            });
        });

        readButton.addEventListener('click', function () {
            const file = fileInput.files && fileInput.files[0];
            if (!file) {
                return;
            }
            readButton.disabled = true;
            setStatus(T('Reading the receipt... The first time takes a few seconds.'));
            // English receipts are read with the English model. Arabic receipts need
            // the Arabic model too (it reads words like الإجمالي), so it is used first
            // when the app is in Arabic, and as a second try when the first read is unsure.
            const arabicFirst = (document.documentElement.lang || '').toLowerCase().indexOf('ar') === 0;
            const readWith = function (langs) {
                return loadTesseract().then(function (Tesseract) {
                    // No langPath: Tesseract takes each language from
                    // cdn.jsdelivr.net/npm/@tesseract.js-data/<lang>/4.0.0_best_int.
                    return Tesseract.recognize(file, langs, {
                        workerPath: 'https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/worker.min.js',
                        corePath: 'https://cdn.jsdelivr.net/npm/tesseract.js-core@5.1.1',
                    });
                }).then(function (result) {
                    const data = (result && result.data) || {};
                    const found = findTotal(data.text || '');
                    found.sure = (data.confidence || 0) >= 70;
                    return found;
                });
            };
            readWith(arabicFirst ? 'ara+eng' : 'eng').then(function (first) {
                if (arabicFirst || (first.value && first.sure && !first.arabicDigits)) {
                    return first;
                }
                return readWith('ara+eng').then(function (second) {
                    return (second.value || second.arabicDigits) ? second : first;
                });
            }).then(function (found) {
                const total = found.arabicDigits ? null : found.value;
                if (found.arabicDigits) {
                    setStatus(T('This receipt uses Arabic digits (١٢٣), which the reader cannot read reliably yet. Please type the amount.'));
                } else if (total) {
                    amountInput.value = total.toFixed(2);
                    amountInput.dispatchEvent(new Event('input', { bubbles: true }));
                    setStatus(T('Found {amount}. Please check it before saving.', { amount: total.toFixed(2) }));
                } else {
                    setStatus(T('Could not find the total on this photo. Please type the amount.'));
                }
            }).catch(function () {
                setStatus(T('Could not read the photo right now. Please type the amount.'));
            }).then(function () {
                readButton.disabled = false;
            });
        });
    }
});

// Enhance the native profile form without changing its submit or validation flow.
document.addEventListener('DOMContentLoaded', () => {
    const section = document.querySelector('[data-profile-photo]');
    const input = section?.querySelector('#settings-avatar-file');
    const choose = section?.querySelector('[data-photo-choose]');
    if (!input || !choose) return;

    const label = section.querySelector('[data-photo-native]');
    const original = section.querySelector('.settings-avatar-preview > :first-child');
    const preview = section.querySelector('[data-photo-preview]');
    const filename = section.querySelector('[data-photo-filename]');
    const actions = section.querySelector('[data-photo-actions]');
    const cancel = section.querySelector('[data-photo-cancel]');
    const remove = section.querySelector('[data-photo-remove]');
    const form = input.form;
    let previewUrl = null;

    function renderSelection() {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        preview.removeAttribute('src');
        const file = input.files[0];
        if (file && /^image\/(jpeg|png|webp)$/.test(file.type) && file.size <= 2097152) {
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
        }
        preview.hidden = !previewUrl;
        original.hidden = Boolean(previewUrl);
        actions.hidden = !file;
        if (remove) remove.hidden = Boolean(file);
        filename.textContent = file?.name ?? '';
        filename.hidden = !file;
    }

    choose.addEventListener('click', () => input.click());
    input.addEventListener('change', renderSelection);
    cancel.addEventListener('click', () => {
        input.value = '';
        renderSelection();
        choose.focus();
    });
    preview.addEventListener('error', () => {
        preview.hidden = true;
        original.hidden = false;
    });
    form.addEventListener('submit', (event) => {
        if (!input.files.length) {
            event.preventDefault();
            choose.focus();
        }
    });

    // A hidden native control shouldn't trap focus on invalid submission.
    input.required = false;
    input.hidden = label.hidden = true;
    choose.hidden = cancel.hidden = false;
    renderSelection();
});

// Receipts open in a viewer inside the app. A new tab would leave an app
// added to the home screen and open a browser that isn't signed in.
document.addEventListener('DOMContentLoaded', function () {
    let viewer = null;
    let lastFocus = null;

    const close = function () {
        if (!viewer || viewer.hidden) {
            return;
        }
        viewer.hidden = true;
        viewer.querySelector('img').removeAttribute('src');
        document.documentElement.classList.remove('receipt-viewer-open');
        if (lastFocus && typeof lastFocus.focus === 'function') {
            lastFocus.focus();
        }
    };

    const build = function () {
        viewer = document.createElement('div');
        viewer.className = 'receipt-viewer';
        viewer.hidden = true;
        viewer.setAttribute('role', 'dialog');
        viewer.setAttribute('aria-modal', 'true');
        viewer.setAttribute('aria-label', T('Receipt'));

        const bar = document.createElement('div');
        bar.className = 'receipt-viewer-bar';
        const title = document.createElement('strong');
        title.textContent = T('Receipt');
        const closeButton = document.createElement('button');
        closeButton.type = 'button';
        closeButton.className = 'receipt-viewer-close';
        closeButton.setAttribute('aria-label', T('Close'));
        closeButton.textContent = '\u00d7';
        closeButton.addEventListener('click', close);
        bar.appendChild(title);
        bar.appendChild(closeButton);

        const stage = document.createElement('div');
        stage.className = 'receipt-viewer-stage';
        const img = document.createElement('img');
        img.alt = T('Receipt');
        const message = document.createElement('p');
        message.className = 'receipt-viewer-message';
        message.hidden = true;
        img.addEventListener('load', function () {
            viewer.classList.remove('is-loading');
        });
        img.addEventListener('error', function () {
            if (!img.getAttribute('src')) {
                return;
            }
            viewer.classList.remove('is-loading');
            img.hidden = true;
            message.textContent = T('Could not load the receipt. Please try again.');
            message.hidden = false;
        });
        stage.appendChild(img);
        stage.appendChild(message);
        stage.addEventListener('click', function (event) {
            if (event.target === stage) {
                close();
            }
        });

        viewer.appendChild(bar);
        viewer.appendChild(stage);
        document.body.appendChild(viewer);
    };

    const open = function (href, opener) {
        if (!viewer) {
            build();
        }
        lastFocus = opener;
        const img = viewer.querySelector('img');
        const message = viewer.querySelector('.receipt-viewer-message');
        img.hidden = false;
        message.hidden = true;
        viewer.classList.add('is-loading');
        img.src = href;
        viewer.hidden = false;
        document.documentElement.classList.add('receipt-viewer-open');
        viewer.querySelector('.receipt-viewer-close').focus();
    };

    document.addEventListener('click', function (event) {
        const link = event.target.closest ? event.target.closest('a.receipt-link') : null;
        if (!link) {
            return;
        }
        const href = link.getAttribute('href') || '';
        if (!href || href === '#') {
            event.preventDefault();
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        open(link.href, link);
    }, true);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && viewer && !viewer.hidden) {
            event.stopPropagation();
            close();
        }
    }, true);
});


// Date boxes: a calendar icon and a light "Select date" hint while empty, the same on
// every phone and computer (iPhone shows an empty box otherwise).
document.addEventListener('DOMContentLoaded', function () {
    const T = function (text) {
        return (window.APP_I18N && window.APP_I18N[text]) || text;
    };

    document.querySelectorAll('input[type="date"]').forEach(function (input) {
        if (input.closest('.date-field')) {
            return;
        }
        const wrap = document.createElement('span');
        wrap.className = 'date-field';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        const hint = document.createElement('span');
        hint.className = 'date-field-hint';
        hint.setAttribute('aria-hidden', 'true');
        hint.textContent = input.getAttribute('placeholder') || T('Select date');
        wrap.appendChild(hint);

        const icon = document.createElement('span');
        icon.className = 'date-field-icon';
        icon.setAttribute('aria-hidden', 'true');
        wrap.appendChild(icon);

        const sync = function () {
            wrap.classList.toggle('is-empty', !input.value);
        };
        ['input', 'change', 'blur'].forEach(function (name) {
            input.addEventListener(name, sync);
        });
        if (input.form) {
            input.form.addEventListener('reset', function () {
                setTimeout(sync, 0);
            });
        }
        // Scripts that fill the date (edit form, quick add) update the hint too.
        const valueProp = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        if (valueProp && valueProp.get && valueProp.set) {
            Object.defineProperty(input, 'value', {
                configurable: true,
                get: function () { return valueProp.get.call(this); },
                set: function (next) { valueProp.set.call(this, next); sync(); }
            });
        }
        sync();
    });
});

// The short welcome for a new account: any button or link closes it for good.
document.addEventListener('DOMContentLoaded', function () {
    const sheet = document.querySelector('[data-welcome]');
    if (!sheet) {
        return;
    }
    let sent = false;
    const markSeen = function () {
        if (sent) {
            return;
        }
        sent = true;
        const body = new FormData();
        const token = sheet.querySelector('input[name="csrf_token"]');
        body.append('csrf_token', token ? token.value : '');
        try {
            fetch(sheet.dataset.welcomeUrl, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true, headers: { 'X-Requested-With': 'fetch' } });
        } catch (error) {
            // Shown again next time; nothing else to do.
        }
    };
    const close = function () {
        markSeen();
        sheet.hidden = true;
        document.documentElement.classList.remove('welcome-open');
    };
    document.documentElement.classList.add('welcome-open');
    sheet.querySelectorAll('[data-welcome-done]').forEach(function (control) {
        control.addEventListener('click', close);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !sheet.hidden) {
            close();
        }
    });
});
