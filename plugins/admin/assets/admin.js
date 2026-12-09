(function () {
    let nextIndex = 0;
    document.querySelectorAll('[name]').forEach(function (element) {
        for (const match of (element.getAttribute('name') || '').matchAll(/\[(\d+)\]/g)) {
            nextIndex = Math.max(nextIndex, Number(match[1]) + 1);
        }
    });

    // Template contents are document fragments. Walk them recursively for the record
    // index, but leave row placeholders of nested templates untouched: each added row
    // needs a fresh index of its own.
    function replacePlaceholders(root, placeholder, value, recurse = true) {
        const elements = root.querySelectorAll
            ? [root, ...root.querySelectorAll('*')]
            : [root];
        for (const element of elements) {
            for (const attribute of [...(element.attributes || [])]) {
                if (attribute.value.includes(placeholder)) {
                    element.setAttribute(attribute.name, attribute.value.replaceAll(placeholder, value));
                }
            }
            if (recurse && element.content instanceof DocumentFragment) {
                replacePlaceholders(element.content, placeholder, value, recurse);
            }
        }
        for (const node of [...root.childNodes]) {
            if (node.nodeType === Node.TEXT_NODE && node.nodeValue.includes(placeholder)) {
                node.nodeValue = node.nodeValue.replaceAll(placeholder, value);
            }
        }
    }

    function syncSchemaRows(root) {
        root.querySelectorAll('[data-admin-schema-row]').forEach(function (row) {
            const select = row.querySelector('[data-admin-field-type]');
            if (!select) return;
            const type = select.value;
            const options = row.querySelector('[data-admin-options]');
            const matrix = row.querySelector('[data-admin-matrix]');
            if (options) options.hidden = !['dropdownlist', 'radiolist', 'checkboxlist'].includes(type);
            if (matrix) matrix.hidden = type !== 'matrix';
        });
    }

    syncSchemaRows(document);

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-admin-field-type]')) {
            syncSchemaRows(event.target.closest('[data-admin-schema-row]') || document);
        }
    });

    document.querySelectorAll('[data-admin-language-select]').forEach(function (select) {
        select.addEventListener('change', function () {
            select.form?.requestSubmit();
        });
    });

    // Re-render the page form server-side for the newly selected layout.
    // submit() bypasses required-field validation: previewing the segment
    // set must also work before the form is filled in completely.
    document.addEventListener('change', function (event) {
        if (!event.target.matches('select[name="data[layout]"]')) {
            return;
        }
        const form = event.target.form;
        if (!form) {
            return;
        }
        const flag = form.querySelector('input[name="layout_preview"]');
        if (flag) {
            flag.value = '1';
        }
        form.submit();
    });

    document.querySelectorAll('[data-admin-back]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            const referrer = document.referrer;
            try {
                if (!referrer || new URL(referrer).origin !== location.origin || !referrer.includes('/admin/')) return;
            } catch (error) {
                return;
            }
            event.preventDefault();
            history.back();
        });
    });

    document.querySelectorAll('[data-admin-theme-toggle]').forEach(function (themeToggle) {
        themeToggle.addEventListener('click', function () {
            const theme = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', theme);
            try {
                localStorage.setItem('herbie-admin-theme', theme);
            } catch (error) {
                // Storage can be unavailable; the theme still changes for this page.
            }
        });
    });

    // Media upload modal dropzone (same affordance as the picker
    // dropzones): dropping or clicking fills the modal's file input;
    // the modal's Upload button submits it (fetch handled below, like
    // the pickers). The page-wide preventDefault keeps a missed drop
    // from navigating to the file instead of losing the module page.
    const uploadDropzones = document.querySelectorAll('[data-admin-upload-dropzone]');
    if (uploadDropzones.length) {
        ['dragover', 'drop'].forEach(function (type) {
            document.addEventListener(type, function (event) {
                event.preventDefault();
            });
        });
    }
    uploadDropzones.forEach(function (dropzone) {
        const input = dropzone.closest('form')?.querySelector('input[type="file"]')
            || document.querySelector('[data-admin-upload-input]');
        if (!input) return;
        dropzone.addEventListener('click', function () {
            input.click();
        });
        dropzone.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                input.click();
            }
        });
        ['dragover', 'dragenter'].forEach(function (type) {
            dropzone.addEventListener(type, function (event) {
                event.preventDefault();
                dropzone.classList.add('is-dragover');
            });
        });
        dropzone.addEventListener('dragleave', function (event) {
            if (dropzone.contains(event.relatedTarget)) return;
            dropzone.classList.remove('is-dragover');
        });
        dropzone.addEventListener('drop', function (event) {
            event.preventDefault();
            dropzone.classList.remove('is-dragover');
            const files = event.dataTransfer?.files;
            if (!files?.length) return;
            try {
                const transfer = new DataTransfer();
                for (const file of files) transfer.items.add(file);
                input.files = transfer.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            } catch {
                // Without DataTransfer support the input cannot be filled.
            }
        });
    });

    // Media modal upload like the pickers: confirm uploads via fetch,
    // server errors stay inline in the modal (selection preserved), a
    // fully successful upload reloads so the listing shows the files.
    const mediaUploadForm = document.querySelector('form.admin-upload[data-error-label]');
    if (mediaUploadForm) {
        const uploadInput = mediaUploadForm.querySelector('input[type="file"]');
        const uploadSubmit = mediaUploadForm.querySelector('button[type="submit"]');
        const uploadErrors = mediaUploadForm.querySelector('[data-admin-upload-errors]');
        const refreshUploadSubmit = function () {
            if (uploadSubmit) uploadSubmit.disabled = !uploadInput?.files?.length;
        };
        const fallbackText = function (status) {
            if (status === 413) {
                const sizeText = mediaUploadForm.getAttribute('data-error-size-label');
                if (sizeText) return sizeText + ' (' + status + ')';
            }
            const text = mediaUploadForm.getAttribute('data-error-fallback-label')
                || mediaUploadForm.getAttribute('data-error-label') || '';
            return status ? text + ' (' + status + ')' : text;
        };
        const uploadSelected = mediaUploadForm.querySelector('[data-admin-upload-selected]');
        const formatUploadSize = function (bytes) {
            if (typeof bytes !== 'number' || !Number.isFinite(bytes) || bytes < 0) return '';
            if (bytes < 1024) return `${bytes} B`;
            if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
            return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
        };
        const renderUploadSelection = function () {
            if (!uploadSelected) return;
            const files = uploadInput?.files ? [...uploadInput.files] : [];
            uploadSelected.replaceChildren(...files.map(function (file) {
                const item = document.createElement('li');
                const size = formatUploadSize(file.size);
                item.textContent = size ? `${file.name} (${size})` : file.name;
                return item;
            }));
            uploadSelected.hidden = files.length === 0;
        };
        uploadInput?.addEventListener('change', function () {
            if (uploadErrors) uploadErrors.textContent = '';
            renderUploadSelection();
            refreshUploadSubmit();
        });
        renderUploadSelection();
        refreshUploadSubmit();
        const uploadModal = mediaUploadForm.closest('.admin-modal');
        if (uploadModal) {
            new MutationObserver(function () {
                if (!uploadModal.hidden) return;
                if (uploadInput) uploadInput.value = '';
                if (uploadErrors) uploadErrors.textContent = '';
                renderUploadSelection();
                refreshUploadSubmit();
            }).observe(uploadModal, { attributes: true, attributeFilter: ['hidden'] });
        }
        mediaUploadForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (uploadSubmit) uploadSubmit.disabled = true;
            if (uploadErrors) uploadErrors.textContent = '';
            try {
                const response = await fetch(mediaUploadForm.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: new FormData(mediaUploadForm),
                    credentials: 'same-origin',
                });
                const json = await response.json().catch(function () { return null; });
                const errors = json?.errors || [];
                const paths = (json?.files || []).map(function (file) { return file.path; });
                if (errors.length || !paths.length) {
                    if (uploadErrors) {
                        uploadErrors.textContent = errors.length
                            ? errors.join(' ')
                            : fallbackText(response.status);
                    }
                    refreshUploadSubmit();
                    return;
                }
                window.location.reload();
            } catch {
                if (uploadErrors) {
                    uploadErrors.textContent = fallbackText();
                }
                refreshUploadSubmit();
            }
        });
    }

    // Tabler's collapse and dropdown behavior without loading Bootstrap's JS.
    document.querySelectorAll('[data-bs-toggle="collapse"][data-bs-target]').forEach(function (button) {
        const target = document.querySelector(button.getAttribute('data-bs-target'));
        if (!target) return;
        button.addEventListener('click', function () {
            const shown = target.classList.toggle('show');
            button.setAttribute('aria-expanded', String(shown));
        });
    });

    function clearDropdownPosition(menu) {
        menu.style.position = '';
        menu.style.top = '';
        menu.style.left = '';
        menu.style.right = '';
        menu.style.margin = '';
    }

    // Dropdowns inside tables live in an overflow container that clips
    // absolutely positioned menus, so position them fixed at the toggle.
    function positionDropdown(menu, toggle) {
        if (!toggle.closest('.admin-table')) return;
        const rect = toggle.getBoundingClientRect();
        menu.style.position = 'fixed';
        menu.style.margin = '0';
        if (menu.classList.contains('dropdown-menu-end')) {
            menu.style.left = 'auto';
            menu.style.right = Math.max(0, window.innerWidth - rect.right) + 'px';
        } else {
            menu.style.right = 'auto';
            menu.style.left = rect.left + 'px';
        }
        menu.style.top = rect.bottom + 2 + 'px';
        if (rect.bottom + 2 + menu.offsetHeight > window.innerHeight - 8) {
            menu.style.top = Math.max(8, rect.top - menu.offsetHeight - 2) + 'px';
        }
    }

    function closeDropdowns(except) {
        document.querySelectorAll('.dropdown-menu.show').forEach(function (menu) {
            if (menu === except) return;
            menu.classList.remove('show');
            clearDropdownPosition(menu);
            const toggle = menu.parentElement.querySelector('[data-bs-toggle="dropdown"]');
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
        });
    }

    function closeHints() {
        document.querySelectorAll('.admin-hint-toggle[open]').forEach(function (hint) {
            hint.open = false;
        });
    }

    document.querySelectorAll('[data-bs-toggle="dropdown"]').forEach(function (toggle) {
        const menu = toggle.parentElement.querySelector('.dropdown-menu');
        if (!menu) return;
        toggle.addEventListener('click', function (event) {
            event.preventDefault();
            const shown = !menu.classList.contains('show');
            closeDropdowns(menu);
            menu.classList.toggle('show', shown);
            toggle.setAttribute('aria-expanded', String(shown));
            if (shown) {
                positionDropdown(menu, toggle);
            } else {
                clearDropdownPosition(menu);
            }
        });
    });

    window.addEventListener('scroll', function (event) {
        document.querySelectorAll('.dropdown-menu.show').forEach(function (menu) {
            if (!menu.contains(event.target)) closeDropdowns();
        });
    }, true);

    window.addEventListener('resize', function () {
        closeDropdowns();
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.dropdown, .dropup')) closeDropdowns();
        if (!event.target.closest('.admin-hint-toggle')) closeHints();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeDropdowns();
    });

    const adminContent = document.getElementById('admin-content');
    function syncToasts() {
        const root = document.documentElement;
        if (adminContent) {
            const rect = adminContent.getBoundingClientRect();
            const style = getComputedStyle(adminContent);
            const paddingLeft = parseFloat(style.paddingLeft) || 0;
            const paddingRight = parseFloat(style.paddingRight) || 0;
            const width = rect.width - paddingLeft - paddingRight;
            root.style.setProperty('--admin-toast-width', `${width}px`);
            root.style.setProperty('--admin-toast-left', `${rect.left + paddingLeft + width / 2}px`);
            document.querySelector('.admin-toasts')?.classList.add('is-positioned');
        }
    }
    syncToasts();
    window.addEventListener('resize', syncToasts);

    const toastKey = 'herbie-admin-toasts';
    const toastContainer = document.querySelector('.admin-toasts');
    function toastDelay(alert) {
        return alert.classList.contains('alert-danger') ? 5000 : 3000;
    }
    function readToasts() {
        try {
            const stored = JSON.parse(sessionStorage.getItem(toastKey) || '[]');
            return Array.isArray(stored) ? stored : [];
        } catch (error) {
            return [];
        }
    }
    function writeToasts() {
        const now = Date.now();
        const alerts = toastContainer ? [...toastContainer.querySelectorAll('.alert')] : [];
        const items = alerts.map(function (alert) {
            return {
                html: alert.outerHTML.replace(' is-closing', ''),
                createdAt: Number(alert.dataset.adminCreated) || now,
            };
        });
        try {
            sessionStorage.setItem(toastKey, JSON.stringify(items));
        } catch (error) {
            // Storage can be unavailable; the current page still shows the toasts.
        }
    }
    function dismissToast(alert) {
        alert.classList.add('is-closing');
        setTimeout(function () {
            alert.remove();
            writeToasts();
            if (toastContainer && !toastContainer.querySelector('.alert')) {
                toastContainer.remove();
            }
        }, 200);
    }
    function scheduleToast(alert) {
        const createdAt = Number(alert.dataset.adminCreated) || Date.now();
        const remaining = toastDelay(alert) - (Date.now() - createdAt);
        setTimeout(function () {
            dismissToast(alert);
        }, Math.max(remaining, 0));
    }

    // Every alert carries a close button: dismissing on click instead
    // of waiting for the auto-dismiss timer (toasts and inline alerts).
    document.addEventListener('click', function (event) {
        const closeButton = event.target instanceof Element
            ? event.target.closest('.alert .btn-close')
            : null;
        if (closeButton) {
            const alert = closeButton.closest('.alert');
            if (alert) dismissToast(alert);
        }
    });

    if (toastContainer) {
        readToasts().filter(function (item) {
            return typeof item.html === 'string' && Date.now() - Number(item.createdAt || 0) < 5000;
        }).forEach(function (item) {
            toastContainer.insertAdjacentHTML('beforeend', item.html);
            toastContainer.lastElementChild.dataset.adminCreated = String(item.createdAt);
        });
        toastContainer.querySelectorAll('.alert').forEach(function (alert) {
            if (!alert.dataset.adminCreated) {
                alert.dataset.adminCreated = String(Date.now());
            }
            scheduleToast(alert);
        });
    }
    writeToasts();

    let modalTrigger = null;

    function openModal(modal, trigger) {
        modalTrigger = trigger instanceof HTMLElement ? trigger : null;
        modal.hidden = false;
        modal.querySelector('[data-admin-modal-close]')?.focus();
    }

    function closeModal(modal) {
        modal.hidden = true;
        if (modalTrigger) {
            modalTrigger.focus();
            modalTrigger = null;
        }
    }

    document.querySelectorAll('.admin-modal').forEach(function (modal) {
        let downTarget = null;
        modal.addEventListener('mousedown', function (event) {
            downTarget = event.target;
        });
        modal.addEventListener('click', function (event) {
            // Only a genuine backdrop click closes the modal. A drag that
            // starts inside the dialog (e.g. selecting text in an input) and
            // ends on the backdrop reports the backdrop as the click target.
            const backdropClick = event.target === modal && downTarget === modal;
            downTarget = null;
            if (backdropClick || event.target.closest('[data-admin-modal-close]')) {
                closeModal(modal);
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !modal.hidden) {
                closeModal(modal);
            }
        });
    });

    document.querySelectorAll('[data-admin-modal-open]').forEach(function (button) {
        const modal = document.querySelector(button.getAttribute('data-admin-modal-open'));
        if (!modal) return;
        button.addEventListener('click', function () {
            openModal(modal, button);
        });
    });

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-admin-lightbox]');
        if (!trigger) return;
        // Keep modified clicks and middle clicks working like normal links.
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const modal = document.querySelector('#admin-media-lightbox');
        if (!modal) return;
        const src = trigger.getAttribute('data-admin-lightbox') || '';
        if (src === '') return;
        event.preventDefault();
        const name = trigger.getAttribute('data-admin-lightbox-name') || '';
        const download = trigger.getAttribute('data-admin-lightbox-download') || src;
        const image = modal.querySelector('[data-admin-lightbox-image]');
        if (image) {
            image.src = src;
            image.alt = name;
        }
        const title = modal.querySelector('[data-admin-lightbox-title]');
        if (title) {
            title.textContent = name;
        }
        const open = modal.querySelector('[data-admin-lightbox-open]');
        if (open) {
            open.href = src;
        }
        const save = modal.querySelector('[data-admin-lightbox-download]');
        if (save) {
            save.href = download;
        }
        openModal(modal, trigger);
    });

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-admin-rename-path]');
        if (!trigger) return;
        // Keep modified clicks and middle clicks working like normal links
        // (they open the standalone rename page as the no-JS fallback).
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const modal = document.querySelector('#admin-media-rename-modal');
        if (!modal) return;
        event.preventDefault();
        const path = trigger.getAttribute('data-admin-rename-path') || '';
        const name = trigger.getAttribute('data-admin-rename-name') || '';
        const dirInput = modal.querySelector('[data-admin-rename-dir]');
        if (dirInput) {
            dirInput.value = trigger.getAttribute('data-admin-rename-dir') || '';
        }
        const nameInput = modal.querySelector('[data-admin-rename-name]');
        if (nameInput) {
            nameInput.value = name;
        }
        const current = modal.querySelector('[data-admin-rename-current]');
        if (current) {
            current.textContent = path;
        }
        const label = modal.querySelector('[data-admin-rename-label]');
        if (label) {
            label.textContent = trigger.getAttribute('data-admin-rename-label') || label.textContent;
        }
        const target = modal.querySelector('[data-admin-rename-target]');
        if (target) {
            target.value = name;
        }
        openModal(modal, trigger);
        if (target) {
            target.focus();
            target.select();
        }
    });

    document.addEventListener('click', function (event) {
        const openButton = event.target.closest('[data-admin-media-picker-open]');
        if (openButton) {
            const modal = document.querySelector(openButton.getAttribute('data-admin-modal-open'));
            const field = modal ? document.getElementById(modal.getAttribute('data-admin-media-picker-target')) : null;
            const current = field?.querySelector('[data-admin-media-picker-value]')?.value || '';
            modal?.querySelectorAll('[data-admin-media-picker-option]').forEach(function (option) {
                const selected = option.getAttribute('data-value') === current;
                option.classList.toggle('is-selected', selected);
                option.setAttribute('aria-current', selected ? 'true' : 'false');
            });
            const search = modal?.querySelector('[data-admin-media-picker-search]');
            if (search) {
                search.focus();
            }
            return;
        }

        const removeButton = event.target.closest('[data-admin-media-picker-remove]');
        if (removeButton) {
            const field = removeButton.closest('[data-admin-media-picker]');
            const input = field?.querySelector('[data-admin-media-picker-value]');
            if (input) {
                input.value = '';
            }
            const nameElement = field?.querySelector('[data-admin-media-picker-name]');
            if (nameElement) {
                nameElement.textContent = field.getAttribute('data-admin-media-picker-empty-label') || '';
            }
            const preview = field?.querySelector('[data-admin-media-picker-preview]');
            const emptyTemplate = field?.querySelector('[data-admin-media-picker-empty]');
            if (preview && emptyTemplate) {
                preview.replaceChildren(emptyTemplate.content.cloneNode(true));
            }
            removeButton.hidden = true;
            return;
        }

        const option = event.target.closest('[data-admin-media-picker-option]');
        if (!option) return;
        const modal = option.closest('.admin-modal');
        const field = modal ? document.getElementById(modal.getAttribute('data-admin-media-picker-target')) : null;
        if (!field || !modal) return;
        const value = option.getAttribute('data-value') || '';
        const label = option.getAttribute('data-label') || '';
        const input = field.querySelector('[data-admin-media-picker-value]');
        if (input) {
            input.value = value;
        }
        const nameElement = field.querySelector('[data-admin-media-picker-name]');
        if (nameElement) {
            nameElement.textContent = label;
        }
        const preview = field.querySelector('[data-admin-media-picker-preview]');
        if (preview) {
            preview.replaceChildren();
            const thumb = option.getAttribute('data-thumb') || '';
            if (thumb) {
                const image = document.createElement('img');
                image.className = 'img-thumbnail admin-preview';
                image.src = thumb;
                image.alt = label;
                image.height = 100;
                preview.appendChild(image);
            }
        }
        const mediaRemoveButton = field.querySelector('[data-admin-media-picker-remove]');
        if (mediaRemoveButton) {
            mediaRemoveButton.hidden = value === '';
        }
        closeModal(modal);
    });

    document.addEventListener('input', function (event) {
        const search = event.target.closest('[data-admin-media-picker-search]');
        if (!search) return;
        const query = search.value.toLowerCase();
        search.closest('.admin-modal')?.querySelectorAll('[data-admin-media-picker-option]').forEach(function (option) {
            option.hidden = !(option.getAttribute('data-label') || '').toLowerCase().includes(query);
        });
    });

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-admin-content-fullscreen]');
        if (!button) return;
        const editor = button.closest('.admin-content-editor');
        const textarea = editor?.querySelector('textarea.admin-page-content');
        if (!editor || !textarea) return;
        const active = editor.classList.toggle('is-fullscreen');
        document.documentElement.classList.toggle('admin-content-fullscreen', active);
        button.setAttribute('aria-pressed', String(active));
        const text = active ? button.getAttribute('data-admin-label-leave') : button.getAttribute('data-admin-label-enter');
        const label = button.querySelector('.admin-action-label');
        if (label && text) {
            label.textContent = text;
        }
        if (text) {
            button.setAttribute('aria-label', text);
            button.setAttribute('title', text);
        }
        const enterIcon = button.querySelector('[data-admin-icon-enter]');
        const leaveIcon = button.querySelector('[data-admin-icon-leave]');
        if (enterIcon) enterIcon.hidden = active;
        if (leaveIcon) leaveIcon.hidden = !active;
        if (active) {
            const proseMirror = editor.querySelector('[data-milkdown-editor] .ProseMirror');
            (proseMirror || textarea).focus();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        document.querySelector('.admin-content-editor.is-fullscreen [data-admin-content-fullscreen]')?.click();
    });

    function copyToClipboard(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.top = '-9999px';
        document.body.appendChild(textarea);
        textarea.select();
        let copied = false;
        try {
            copied = document.execCommand('copy');
        } catch (error) {
            copied = false;
        }
        textarea.remove();
        return copied ? Promise.resolve() : Promise.reject(new Error('copy failed'));
    }

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-admin-copy]');
        if (!button) return;
        const text = button.getAttribute('data-admin-copy') || '';
        if (text === '') return;
        copyToClipboard(text).then(function () {
            button.classList.add('is-copied');
            window.setTimeout(function () {
                button.classList.remove('is-copied');
            }, 1500);
        }).catch(function () {
            window.prompt(button.getAttribute('data-admin-copy-label') || '', text);
        });
    });

    document.addEventListener('click', function (event) {
        const add = event.target.closest('[data-admin-add]');
        if (add) {
            const list = add.closest('[data-admin-list]') ?? add.closest('form')?.querySelector('[data-admin-list]');
            const template = list?.querySelector(':scope > template[data-admin-template]');
            if (!template) return;
            const index = String(nextIndex++);
            const fragment = template.content.cloneNode(true);
            replacePlaceholders(fragment, '__INDEX__', index);
            replacePlaceholders(fragment, '__ROW_INDEX__', index, false);
            template.parentNode.insertBefore(fragment, template);
            syncSchemaRows(template.parentNode);
            return;
        }
        const remove = event.target.closest('[data-admin-remove]');
        if (remove) {
            remove.closest('.admin-repeat')?.remove();
        }
    });

    // Autosave for the page form: keep a local draft so a closed tab or an
    // expired session does not lose typed content. The layout select is not
    // restored from a draft, because the segment editors on the page belong
    // to the layout the server rendered.
    const autosaveForm = document.querySelector('form.admin-form[data-admin-autosave]');
    if (autosaveForm) {
        const autosaveKey = 'herbie-admin-autosave:' + window.location.pathname + window.location.search;
        const skippedNames = new Set(['_csrf', 'layout_preview', 'data[layout]']);
        let submitted = false;
        let suppressUnloadWarning = false;

        function autosaveEntries() {
            return [...new FormData(autosaveForm).entries()].filter(([name]) => !skippedNames.has(name));
        }

        function autosaveSnapshot() {
            return JSON.stringify(autosaveEntries());
        }

        const initialSnapshot = autosaveSnapshot();
        let saveTimer = null;

        function autosaveStore() {
            try {
                if (autosaveSnapshot() === initialSnapshot) {
                    localStorage.removeItem(autosaveKey);
                } else {
                    localStorage.setItem(autosaveKey, JSON.stringify({at: Date.now(), fields: autosaveEntries()}));
                }
            } catch (error) {
                // Storage can be full or unavailable; the draft is best-effort.
            }
        }

        function autosaveApply(fields) {
            const byName = new Map();
            fields.forEach(([name, value]) => {
                if (!byName.has(name)) {
                    byName.set(name, []);
                }
                byName.get(name).push(value);
            });
            autosaveForm.querySelectorAll('input, textarea, select').forEach((element) => {
                if (!element.name || skippedNames.has(element.name)) {
                    return;
                }
                const values = byName.get(element.name) || [];
                if (element.type === 'checkbox' || element.type === 'radio') {
                    element.checked = values.includes(element.value || 'on');
                } else if (element.multiple) {
                    [...element.options].forEach((option) => {
                        option.selected = values.includes(option.value);
                    });
                } else if (values.length) {
                    element.value = values[0];
                }
                // Notify listeners (dirty tracking, Milkdown sync) about the
                // restored value instead of only setting it silently.
                element.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        let savedDraft = null;
        try {
            savedDraft = JSON.parse(localStorage.getItem(autosaveKey) || 'null');
        } catch (error) {
            savedDraft = null;
        }
        if (savedDraft && Array.isArray(savedDraft.fields) && JSON.stringify(savedDraft.fields) !== initialSnapshot) {
            const time = new Intl.DateTimeFormat(undefined, {hour: '2-digit', minute: '2-digit'}).format(new Date(savedDraft.at || Date.now()));
            const banner = document.createElement('div');
            banner.className = 'alert alert-warning admin-autosave';
            banner.setAttribute('role', 'status');
            const text = document.createElement('span');
            text.textContent = (autosaveForm.dataset.adminAutosaveFound || '').replace('{time}', time);
            banner.appendChild(text);
            const restoreButton = document.createElement('button');
            restoreButton.type = 'button';
            restoreButton.className = 'btn btn-sm btn-outline-primary ms-2';
            restoreButton.textContent = autosaveForm.dataset.adminAutosaveRestore || '';
            restoreButton.addEventListener('click', function () {
                autosaveApply(savedDraft.fields);
                try {
                    localStorage.removeItem(autosaveKey);
                } catch (error) {}
                banner.remove();
                autosaveForm.querySelector('textarea')?.focus();
            });
            const discardButton = document.createElement('button');
            discardButton.type = 'button';
            discardButton.className = 'btn btn-sm btn-outline-secondary ms-1';
            discardButton.textContent = autosaveForm.dataset.adminAutosaveDiscard || '';
            discardButton.addEventListener('click', function () {
                try {
                    localStorage.removeItem(autosaveKey);
                } catch (error) {}
                banner.remove();
            });
            banner.append(restoreButton, discardButton);
            autosaveForm.prepend(banner);
        }

        autosaveForm.addEventListener('input', function () {
            suppressUnloadWarning = false;
            clearTimeout(saveTimer);
            saveTimer = setTimeout(autosaveStore, 800);
        });
        // The layout change re-renders the form via a programmatic submit;
        // store the draft first and do not warn about leaving the page.
        document.addEventListener('change', function (event) {
            if (event.target.matches('select[name="data[layout]"]')) {
                autosaveStore();
                suppressUnloadWarning = true;
            }
        }, true);
        autosaveForm.addEventListener('submit', function () {
            submitted = true;
            try {
                localStorage.removeItem(autosaveKey);
            } catch (error) {}
        });
        window.addEventListener('beforeunload', function (event) {
            if (!submitted && !suppressUnloadWarning && autosaveSnapshot() !== initialSnapshot) {
                event.preventDefault();
            }
        });
    }

    // Milkdown progressive enhancement for page content editors. The
    // textarea remains the form field (and the no-JS fallback); the editor
    // mirrors its content back into the textarea on every change.
    if (window.HerbieMilkdown && typeof window.HerbieMilkdown.create === 'function') {
        document.querySelectorAll('.admin-content-editor').forEach(function (editor) {
            const textarea = editor.querySelector('textarea.admin-page-content');
            const container = editor.querySelector('[data-milkdown-editor]');
            const toggle = editor.querySelector('[data-admin-source-toggle]');
            if (!textarea || !container) return;

            let instance = null;
            let lastSynced = textarea.value;
            let syncing = false;
            let sourceMode = false;

            textarea.addEventListener('input', function () {
                if (syncing || !instance || sourceMode || textarea.value === lastSynced) return;
                const markdown = textarea.value;
                instance.setMarkdown(markdown);
                lastSynced = markdown;
            });

            // Toggle between the Milkdown editor and the Markdown source
            // in the textarea (the form field behind the editor). While
            // the source is shown, edits are not mirrored into the editor;
            // switching back applies them via setMarkdown.
            if (toggle) {
                toggle.addEventListener('click', function () {
                    if (!instance) return;
                    sourceMode = !sourceMode;
                    if (sourceMode) {
                        instance.closePopovers?.();
                    }
                    if (sourceMode) {
                        textarea.value = instance.getMarkdown();
                        lastSynced = textarea.value;
                    } else {
                        instance.setMarkdown(textarea.value);
                    }
                    container.hidden = sourceMode;
                    editor.classList.toggle('is-source-mode', sourceMode);
                    textarea.classList.toggle('d-none', !sourceMode);
                    toggle.setAttribute('aria-pressed', String(sourceMode));
                    const text = sourceMode
                        ? toggle.getAttribute('data-admin-label-leave')
                        : toggle.getAttribute('data-admin-label-enter');
                    const label = toggle.querySelector('.admin-action-label');
                    if (label && text) {
                        label.textContent = text;
                    }
                    if (text) {
                        toggle.setAttribute('aria-label', text);
                        toggle.setAttribute('title', text);
                    }
                    const enterIcon = toggle.querySelector('[data-admin-icon-enter]');
                    const leaveIcon = toggle.querySelector('[data-admin-icon-leave]');
                    if (enterIcon) enterIcon.hidden = sourceMode;
                    if (leaveIcon) leaveIcon.hidden = !sourceMode;
                    if (sourceMode) {
                        textarea.focus();
                    } else {
                        container.querySelector('.ProseMirror')?.focus();
                    }
                });
            }

            // Insert images and links via pickers. Inserted references use
            // the canonical media/route paths; no Twig helpers are needed
            // in the source, and the editor previews them natively.
            const mediaPathBase = container.dataset.milkdownMediaPathBase || '/media/';
            const routePathBase = container.dataset.milkdownRoutePathBase || '/';
            const imageButton = editor.querySelector('[data-editor-image-insert]');
            const linkButton = editor.querySelector('[data-editor-link-insert]');
            const imageModal = imageButton ? document.querySelector(imageButton.getAttribute('data-admin-modal-open')) : null;
            const linkModal = linkButton ? document.querySelector(linkButton.getAttribute('data-admin-modal-open')) : null;
            let capturedSelection = '';
            // Position of the image whose popover Replace button opened
            // the picker; null while picking for a plain insertion.
            let pendingReplacePos = null;

            // Two-step picker: choosing a thumbnail, entering a URL or
            // picking a file only selects and previews; the footer
            // confirm button applies the selection.
            let selectedImage = null; // {type:'library',path} | {type:'url',url} | {type:'file',file}
            let previewObjectUrl = null;

            function refreshImagePickerConfirm() {
                const confirmButton = imageModal?.querySelector('[data-editor-image-confirm]');
                if (confirmButton) confirmButton.disabled = !selectedImage;
                const resetButton = imageModal?.querySelector('[data-editor-image-alt-reset]');
                if (resetButton) resetButton.disabled = !selectedImageAltFallback();
            }

            // Alt text derived from the current selection's file name
            // (empty when the selection has no usable file name).
            function selectedImageAltFallback() {
                if (!selectedImage) return '';
                const value = selectedImage.type === 'library'
                    ? selectedImage.path
                    : selectedImage.type === 'file'
                        ? selectedImage.file.name
                        : selectedImage.url;
                return imageAltText(value, '');
            }

            function showImagePreview(src, name, isObjectUrl = false) {
                if (previewObjectUrl) {
                    URL.revokeObjectURL(previewObjectUrl);
                    previewObjectUrl = null;
                }
                const img = imageModal?.querySelector('[data-editor-image-preview-img]');
                const empty = imageModal?.querySelector('[data-editor-image-preview-empty]');
                const nameEl = imageModal?.querySelector('[data-editor-image-selected-name]');
                if (img) {
                    if (src) {
                        if (isObjectUrl) previewObjectUrl = src;
                        img.src = src;
                        img.hidden = false;
                    } else {
                        img.hidden = true;
                        img.removeAttribute('src');
                    }
                }
                if (empty) empty.hidden = !!src;
                if (nameEl) nameEl.textContent = name || '';
                updateImageInfo();
            }

            function formatImageFileSize(bytes) {
                if (typeof bytes !== 'number' || !Number.isFinite(bytes) || bytes < 0) return '';
                if (bytes < 1024) return `${bytes} B`;
                if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
                return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
            }

            // Dimensions/format/size line under the preview name:
            // dimensions come from the loaded preview image, the size
            // from the library entry or a locally chosen upload file
            // (external URLs have no size).
            function updateImageInfo() {
                const infoEl = imageModal?.querySelector('[data-editor-image-selected-info]');
                if (!infoEl) return;
                if (!selectedImage) {
                    infoEl.textContent = '';
                    return;
                }
                const parts = [];
                const img = imageModal.querySelector('[data-editor-image-preview-img]');
                if (img && img.naturalWidth > 0 && img.naturalHeight > 0) {
                    parts.push(`${img.naturalWidth} × ${img.naturalHeight}`);
                }
                const source = selectedImage.type === 'library'
                    ? selectedImage.path
                    : selectedImage.type === 'file'
                        ? selectedImage.file.name
                        : selectedImage.url;
                const fileName = source.split(/[?#]/)[0].split('/').pop() || '';
                const extMatch = fileName.match(/\.([a-z0-9]+)$/i);
                if (extMatch) {
                    parts.push(extMatch[1].toUpperCase());
                } else if (selectedImage.type === 'file' && selectedImage.file.type) {
                    parts.push(selectedImage.file.type.split('/').pop().toUpperCase());
                }
                if (selectedImage.type === 'file') {
                    const size = formatImageFileSize(selectedImage.file.size);
                    if (size) parts.push(size);
                } else if (selectedImage.type === 'library' && selectedImage.size) {
                    const size = formatImageFileSize(selectedImage.size);
                    if (size) parts.push(size);
                }
                infoEl.textContent = parts.join(' · ');
            }

            function refreshMediaEmptyHint() {
                const emptyEl = imageModal?.querySelector('[data-editor-media-empty]');
                if (!emptyEl) return;
                const anyVisible = [...imageModal.querySelectorAll('[data-editor-media-option]')]
                    .some(function (option) { return !option.hidden; });
                emptyEl.hidden = anyVisible;
            }

            function clearImageSelection() {
                selectedImage = null;
                imageModal?.querySelectorAll('[data-editor-media-option]').forEach(function (option) {
                    option.classList.remove('is-selected');
                    option.removeAttribute('aria-current');
                });
                showImagePreview(null);
                refreshImagePickerConfirm();
            }

            function selectLibraryImage(path, option) {
                const size = Number(option?.dataset?.size) || null;
                selectedImage = path ? { type: 'library', path, size } : null;
                imageModal?.querySelectorAll('[data-editor-media-option]').forEach(function (other) {
                    const active = other === option;
                    other.classList.toggle('is-selected', active);
                    if (active) other.setAttribute('aria-current', 'true');
                    else other.removeAttribute('aria-current');
                });
                showImagePreview(path ? imageSrc(path) : null, path);
                refreshImagePickerConfirm();
            }

            function selectExternalImage(url) {
                selectedImage = isExternalImageUrl(url) ? { type: 'url', url } : null;
                showImagePreview(selectedImage ? url : null, selectedImage ? url : '');
                refreshImagePickerConfirm();
            }

            function selectUploadFile(file) {
                if (!file) {
                    selectedImage = null;
                    showImagePreview(null);
                    refreshImagePickerConfirm();
                    return;
                }
                selectedImage = { type: 'file', file };
                showImagePreview(URL.createObjectURL(file), file.name, true);
                refreshImagePickerConfirm();
            }

            // Start a replace from the current image: preview it and,
            // where it belongs to a source, preselect it there (library
            // selection or prefilled URL tab) so confirming without a
            // change simply keeps the image with the edited fields.
            function initReplaceImageSelection(src) {
                if (!src) return;
                let localPath = null;
                if (src.startsWith(mediaPathBase)) {
                    const relative = src.slice(mediaPathBase.length);
                    try {
                        localPath = relative.split('/').map(decodeURIComponent).join('/');
                    } catch {
                        localPath = relative;
                    }
                }
                let found = null;
                if (localPath) {
                    imageModal?.querySelectorAll('[data-editor-media-option]').forEach(function (option) {
                        if (option.getAttribute('data-path') === localPath) found = option;
                    });
                }
                if (found) {
                    showImagePane('library');
                    selectLibraryImage(localPath, found);
                } else if (isExternalImageUrl(src)) {
                    showImagePane('url');
                    const urlInput = imageModal.querySelector('[data-editor-image-url]');
                    if (urlInput) urlInput.value = src;
                    selectExternalImage(src);
                } else {
                    // Not in the picker (e.g. a manually typed path):
                    // preview only, no selection to confirm yet.
                    showImagePane('library');
                    showImagePreview(src, src);
                    refreshImagePickerConfirm();
                }
            }

            function showImagePane(name) {
                if (!imageModal) return;
                imageModal.querySelectorAll('[data-editor-image-tab]').forEach(function (tab) {
                    const active = tab.dataset.editorImageTab === name;
                    tab.classList.toggle('active', active);
                    tab.setAttribute('aria-selected', String(active));
                });
                imageModal.querySelectorAll('[data-editor-image-pane]').forEach(function (pane) {
                    pane.hidden = pane.dataset.editorImagePane !== name;
                });
            }

            // In replace mode the picker is honest about what happens:
            // the title switches and the confirm button is labeled
            // accordingly. The Alt/Title fields stay visible (prefilled
            // with the current image's values by the replace handler)
            // and apply to the new image. Closing resets to insert mode.
            function setImagePickerReplaceMode(replace) {
                if (!imageModal) return;
                const title = imageModal.querySelector('.modal-title');
                if (title) {
                    const label = replace ? title.dataset.replaceLabel : title.dataset.selectLabel;
                    if (label) title.textContent = label;
                }
                const confirmLabel = imageModal.querySelector('[data-editor-image-confirm] .admin-action-label');
                if (confirmLabel) {
                    const label = replace ? confirmLabel.dataset.replaceLabel : confirmLabel.dataset.insertLabel;
                    if (label) confirmLabel.textContent = label;
                }
            }

            if (imageModal) {
                // Closing the picker without a choice (close button,
                // backdrop, Escape) cancels a pending replace and clears
                // the selection, too.
                new MutationObserver(function () {
                    if (imageModal.hidden) {
                        pendingReplacePos = null;
                        setImagePickerReplaceMode(false);
                        clearImageSelection();
                        showImagePane('library');
                        const urlInput = imageModal.querySelector('[data-editor-image-url]');
                        if (urlInput) urlInput.value = '';
                        const fileInput = imageModal.querySelector('[data-editor-upload-input]');
                        if (fileInput) fileInput.value = '';
                        const altInput = imageModal.querySelector('[data-editor-image-alt]');
                        if (altInput) altInput.value = '';
                        const captionInput = imageModal.querySelector('[data-editor-image-caption]');
                        if (captionInput) captionInput.value = '';
                    }
                }).observe(imageModal, { attributes: true, attributeFilter: ['hidden'] });
            }

            [imageButton, linkButton].forEach(function (button) {
                button?.addEventListener('mousedown', function () {
                    capturedSelection = window.getSelection()?.toString() || '';
                });
            });

            function encodeSegments(path) {
                return path.split('/').filter(function (segment) { return segment !== ''; })
                    .map(encodeURIComponent).join('/');
            }

            function insertSourceText(text) {
                const start = textarea.selectionStart ?? textarea.value.length;
                const end = textarea.selectionEnd ?? start;
                textarea.setRangeText(text, start, end, 'end');
                textarea.dispatchEvent(new Event('input', { bubbles: true }));
                textarea.focus();
            }

            // Absolute or protocol-relative URLs are used as the image src
            // verbatim; everything else is a local media path below the
            // media base. Inline data: URIs are intentionally not accepted.
            function isExternalImageUrl(value) {
                return /^(?:https?:)?\/\/\S+$/i.test(value);
            }

            function imageSrc(value) {
                return isExternalImageUrl(value) ? value : mediaPathBase + encodeSegments(value);
            }

            // Fall back to the file name as alt text only when the last
            // segment looks like a file name (has an extension).
            // External URLs often end in an id/size segment
            // (e.g. https://picsum.photos/200), which is not alt text.
            function imageAltText(path, alt) {
                const fileName = path.split(/[?#]/)[0].split('/').pop() || '';
                return (alt || '').trim()
                    || (/\.[a-z0-9]+$/i.test(fileName) ? fileName.replace(/\.[^.]+$/, '') : '');
            }

            function insertImage(path, alt, caption) {
                const src = imageSrc(path);
                const altText = imageAltText(path, alt);
                const captionText = (caption || '').trim();
                if (sourceMode || !instance || typeof instance.insertImage !== 'function') {
                    const title = captionText ? ' "' + captionText.replace(/"/g, '\\"') + '"' : '';
                    insertSourceText('![' + altText + '](' + src + title + ')');
                } else {
                    instance.insertImage(src, altText, captionText);
                }
            }

            // Picker choice: replace the whole pending image (src, alt
            // and title from the new image — the picker's Alt/Title
            // fields, prefilled with the current values in replace mode,
            // win; an empty alt falls back to the new file name) or
            // insert a new image, as requested.
            function chooseImage(path, alt, caption) {
                if (pendingReplacePos !== null && !sourceMode && instance && typeof instance.replaceImage === 'function') {
                    const pos = pendingReplacePos;
                    pendingReplacePos = null;
                    instance.replaceImage(pos, imageSrc(path), imageAltText(path, alt), (caption || '').trim());
                    return;
                }
                pendingReplacePos = null;
                insertImage(path, alt, caption);
            }

            function insertLink(url, fallbackText, title, explicitText) {
                const explicit = (explicitText || '').trim();
                const selected = explicit || (sourceMode
                    ? textarea.value.slice(textarea.selectionStart, textarea.selectionEnd)
                    : capturedSelection);
                const text = (selected || '').trim() || fallbackText;
                const linkTitle = (title || '').trim();
                if (sourceMode || !instance || typeof instance.insertLink !== 'function') {
                    const titlePart = linkTitle ? ' "' + linkTitle.replace(/"/g, '\\"') + '"' : '';
                    insertSourceText('[' + text + '](' + url + titlePart + ')');
                } else {
                    instance.insertLink(url, text, linkTitle || null);
                }
            }

            imageModal?.querySelectorAll('[data-editor-media-option]').forEach(function (option) {
                option.addEventListener('click', function () {
                    selectLibraryImage(option.getAttribute('data-path') || '', option);
                });
                option.addEventListener('dblclick', function () {
                    selectLibraryImage(option.getAttribute('data-path') || '', option);
                    confirmImagePicker();
                });
            });

            // Link picker (pages/files/external URL/upload), two-step
            // like the image picker: selecting only previews, the footer
            // confirm inserts. The link text field is prefilled with the
            // editor selection (if any) or the target's default and can
            // be reset to that default; the title field is optional.
            let selectedLink = null; // {type:'page',route,title} | {type:'file',path} | {type:'url',url} | {type:'upload',file}
            let pendingLinkEdit = null; // {from,to} while picking a replacement target for an existing link
            let linkTextTouched = false;
            let linkPreviewObjectUrl = null;
            const linkTextInput = linkModal?.querySelector('[data-editor-link-text]');
            const linkTitleInput = linkModal?.querySelector('[data-editor-link-title]');
            const linkUrlInput = linkModal?.querySelector('[data-editor-link-url]');
            const linkUploadInput = linkModal?.querySelector('[data-editor-link-upload-input]');
            const linkPreviewEmptyDefault = linkModal?.querySelector('[data-editor-link-preview-empty]')?.textContent || '';
            const linkModalTitle = linkModal?.querySelector('.modal-title');
            const linkModalTitleDefault = linkModalTitle?.textContent || '';

            function linkDefaultText() {
                if (!selectedLink) return '';
                if (selectedLink.type === 'page') return selectedLink.title || selectedLink.route;
                if (selectedLink.type === 'url') return selectedLink.url;
                if (selectedLink.type === 'upload') return selectedLink.file.name;
                return selectedLink.path.split('/').pop() || selectedLink.path;
            }

            function isImageLinkPath(value) {
                return /\.(jpe?g|png|gif|webp|avif|svg)(\?|#|$)/i.test(value);
            }

            function refreshLinkConfirm() {
                const confirmButton = linkModal?.querySelector('[data-editor-link-confirm]');
                if (confirmButton) confirmButton.disabled = !selectedLink;
                const resetButton = linkModal?.querySelector('[data-editor-link-text-reset]');
                if (resetButton) resetButton.disabled = !linkDefaultText();
            }

            function showLinkPreview(imgSrc, placeholderText, isObjectUrl = false) {
                if (linkPreviewObjectUrl) {
                    URL.revokeObjectURL(linkPreviewObjectUrl);
                    linkPreviewObjectUrl = null;
                }
                const img = linkModal?.querySelector('[data-editor-link-preview-img]');
                const empty = linkModal?.querySelector('[data-editor-link-preview-empty]');
                if (img) {
                    if (imgSrc) {
                        if (isObjectUrl) linkPreviewObjectUrl = imgSrc;
                        img.src = imgSrc;
                        img.hidden = false;
                    } else {
                        img.hidden = true;
                        img.removeAttribute('src');
                    }
                }
                if (empty) {
                    empty.hidden = !!imgSrc;
                    empty.textContent = placeholderText || linkPreviewEmptyDefault;
                }
            }

            function updateLinkInfo() {
                const nameEl = linkModal?.querySelector('[data-editor-link-selected-name]');
                const infoEl = linkModal?.querySelector('[data-editor-link-selected-info]');
                if (!nameEl || !infoEl) return;
                if (!selectedLink) {
                    nameEl.textContent = '';
                    infoEl.textContent = '';
                    return;
                }
                const parts = [];
                if (selectedLink.type === 'page') {
                    nameEl.textContent = selectedLink.title || selectedLink.route;
                    parts.push('/' + selectedLink.route);
                } else if (selectedLink.type === 'url') {
                    nameEl.textContent = selectedLink.url;
                } else {
                    const source = selectedLink.type === 'upload' ? selectedLink.file.name : selectedLink.path;
                    nameEl.textContent = source;
                    const fileName = source.split(/[?#]/)[0].split('/').pop() || '';
                    const extMatch = fileName.match(/\.([a-z0-9]+)$/i);
                    if (extMatch) parts.push(extMatch[1].toUpperCase());
                    if (selectedLink.type === 'upload') {
                        const size = formatImageFileSize(selectedLink.file.size);
                        if (size) parts.push(size);
                    } else if (selectedLink.type === 'file' && selectedLink.size) {
                        const size = formatImageFileSize(selectedLink.size);
                        if (size) parts.push(size);
                    }
                }
                infoEl.textContent = parts.join(' · ');
            }

            function markLinkOption(option) {
                linkModal?.querySelectorAll('[data-editor-page-option], [data-editor-media-link-option]').forEach(function (other) {
                    const active = other === option;
                    other.classList.toggle('is-selected', active);
                    if (active) other.setAttribute('aria-current', 'true');
                    else other.removeAttribute('aria-current');
                });
            }

            function applyLinkDefaultTextIfUntouched() {
                if (!linkTextTouched && linkTextInput) {
                    linkTextInput.value = linkDefaultText();
                }
            }

            function afterLinkSelection() {
                updateLinkInfo();
                applyLinkDefaultTextIfUntouched();
                refreshLinkConfirm();
            }

            function selectLinkPage(route, title, option) {
                selectedLink = route ? { type: 'page', route, title } : null;
                markLinkOption(option);
                showLinkPreview(null, route ? '/' + route : '');
                afterLinkSelection();
            }

            function selectLinkFile(path, option) {
                const size = Number(option?.dataset?.size) || null;
                selectedLink = path ? { type: 'file', path, size } : null;
                markLinkOption(option);
                if (path && isImageLinkPath(path)) {
                    showLinkPreview(mediaPathBase + encodeSegments(path), '');
                } else {
                    const ext = (path.split('.').pop() || '').toUpperCase();
                    showLinkPreview(null, ext || path);
                }
                afterLinkSelection();
            }

            function selectLinkUrl(url) {
                selectedLink = url && !/\s/.test(url) ? { type: 'url', url } : null;
                markLinkOption(null);
                if (selectedLink && isImageLinkPath(url)) {
                    showLinkPreview(url, '');
                } else {
                    showLinkPreview(null, selectedLink ? url : '');
                }
                afterLinkSelection();
            }

            function selectLinkUploadFile(file) {
                if (!file) {
                    selectedLink = null;
                    markLinkOption(null);
                    showLinkPreview(null);
                    afterLinkSelection();
                    return;
                }
                selectedLink = { type: 'upload', file };
                markLinkOption(null);
                if (file.type.startsWith('image/') || isImageLinkPath(file.name)) {
                    showLinkPreview(URL.createObjectURL(file), '', true);
                } else {
                    const ext = (file.name.split('.').pop() || file.type.split('/').pop() || '').toUpperCase();
                    showLinkPreview(null, ext);
                }
                afterLinkSelection();
            }

            function clearLinkSelection() {
                selectedLink = null;
                markLinkOption(null);
                showLinkPreview(null);
                updateLinkInfo();
                refreshLinkConfirm();
            }

            function resetLinkPicker() {
                pendingLinkEdit = null;
                if (linkModalTitle) linkModalTitle.textContent = linkModalTitleDefault;
                clearLinkSelection();
                linkTextTouched = false;
                if (linkTextInput) linkTextInput.value = '';
                if (linkTitleInput) linkTitleInput.value = '';
                if (linkUrlInput) linkUrlInput.value = '';
                if (linkUploadInput) linkUploadInput.value = '';
                const errorsEl = linkModal?.querySelector('[data-editor-link-upload-errors]');
                if (errorsEl) errorsEl.textContent = '';
                showLinkPane('pages');
            }

            function showLinkPane(name) {
                if (!linkModal) return;
                linkModal.querySelectorAll('[data-editor-link-tab]').forEach(function (tab) {
                    const active = tab.dataset.editorLinkTab === name;
                    tab.classList.toggle('active', active);
                    tab.setAttribute('aria-selected', String(active));
                });
                linkModal.querySelectorAll('[data-editor-link-pane]').forEach(function (pane) {
                    pane.hidden = pane.dataset.editorLinkPane !== name;
                });
                const searchWrap = linkModal.querySelector('[data-editor-link-search-wrap]');
                if (searchWrap) searchWrap.hidden = name === 'url' || name === 'upload';
            }

            function refreshLinkEmptyHints() {
                if (!linkModal) return;
                const pagesEmpty = linkModal.querySelector('[data-editor-link-pages-empty]');
                if (pagesEmpty) {
                    pagesEmpty.hidden = [...linkModal.querySelectorAll('[data-editor-page-option]')].some(function (option) { return !option.hidden; });
                }
                const filesEmpty = linkModal.querySelector('[data-editor-link-files-empty]');
                if (filesEmpty) {
                    filesEmpty.hidden = [...linkModal.querySelectorAll('[data-editor-media-link-option]')].some(function (option) { return !option.hidden; });
                }
            }

            function prependLinkMediaOption(path, size, iconHtml) {
                const list = linkModal?.querySelector('[data-editor-link-files-list]');
                if (!list) return;
                const exists = [...list.querySelectorAll('[data-editor-media-link-option]')]
                    .some(function (option) { return option.getAttribute('data-path') === path; });
                if (exists) {
                    refreshLinkEmptyHints();
                    return;
                }
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'admin-link-picker-option';
                button.dataset.editorMediaLinkOption = '';
                button.dataset.path = path;
                if (size) button.dataset.size = size;
                button.dataset.label = path;
                if (iconHtml) {
                    const icon = document.createElement('span');
                    icon.innerHTML = iconHtml;
                    button.append(icon);
                }
                button.append(document.createTextNode(path));
                button.addEventListener('click', function () {
                    selectLinkFile(path, button);
                });
                button.addEventListener('dblclick', function () {
                    selectLinkFile(path, button);
                    confirmLinkPicker();
                });
                list.prepend(button);
                refreshLinkEmptyHints();
            }

            async function uploadLinkFile(file) {
                const form = linkModal?.querySelector('[data-editor-upload-form]');
                const errorsEl = linkModal?.querySelector('[data-editor-link-upload-errors]');
                if (errorsEl) errorsEl.textContent = '';
                if (!form || !file) return null;
                const fallbackText = function (status) {
                    if (status === 413) {
                        const sizeText = form.getAttribute('data-error-size-label');
                        if (sizeText) return sizeText + ' (' + status + ')';
                    }
                    const text = form.getAttribute('data-error-fallback-label')
                        || form.getAttribute('data-error-label') || '';
                    return status ? text + ' (' + status + ')' : text;
                };
                const data = new FormData();
                data.append('files[]', file);
                const csrf = editor.closest('form')?.querySelector('input[name="_csrf"]')?.value;
                if (csrf) data.append('_csrf', csrf);
                try {
                    const response = await fetch(form.dataset.editorUploadUrl, {
                        method: 'POST',
                        headers: { Accept: 'application/json' },
                        body: data,
                        credentials: 'same-origin',
                    });
                    const json = await response.json().catch(function () { return null; });
                    const errors = json?.errors || [];
                    if (errorsEl && errors.length) errorsEl.textContent = errors.join(' ');
                    const paths = (json?.files || []).map(function (uploaded) { return uploaded.path; });
                    if (!paths.length) {
                        if (errorsEl && !errorsEl.textContent) {
                            errorsEl.textContent = fallbackText(response.status);
                        }
                        return null;
                    }
                    prependLinkMediaOption(paths[0], file.size, json?.files?.[0]?.icon);
                    return paths[0];
                } catch {
                    if (errorsEl) errorsEl.textContent = fallbackText();
                    return null;
                }
            }

            async function confirmLinkPicker() {
                if (!selectedLink || !linkModal) return;
                const explicitText = linkTextInput?.value || '';
                const title = linkTitleInput?.value || '';
                let targetUrl = null;
                let defaultText = '';
                if (selectedLink.type === 'upload') {
                    const path = await uploadLinkFile(selectedLink.file);
                    if (!path) return;
                    targetUrl = mediaPathBase + encodeSegments(path);
                    defaultText = selectedLink.file.name;
                } else if (selectedLink.type === 'page') {
                    targetUrl = routePathBase + encodeSegments(selectedLink.route);
                    defaultText = selectedLink.title || selectedLink.route;
                } else if (selectedLink.type === 'url') {
                    targetUrl = selectedLink.url;
                    defaultText = selectedLink.url;
                } else {
                    targetUrl = mediaPathBase + encodeSegments(selectedLink.path);
                    defaultText = selectedLink.path.split('/').pop() || selectedLink.path;
                }
                if (pendingLinkEdit && instance && typeof instance.replaceLink === 'function') {
                    const edit = pendingLinkEdit;
                    pendingLinkEdit = null;
                    const finalText = explicitText.trim() || defaultText;
                    instance.replaceLink(edit.from, edit.to, targetUrl, finalText, title.trim() || null);
                } else {
                    insertLink(targetUrl, defaultText, title, explicitText);
                }
                closeModal(linkModal);
            }

            linkModal?.querySelectorAll('[data-editor-page-option]').forEach(function (option) {
                option.addEventListener('click', function () {
                    selectLinkPage(option.getAttribute('data-route') || '', option.getAttribute('data-title') || '', option);
                });
                option.addEventListener('dblclick', function () {
                    selectLinkPage(option.getAttribute('data-route') || '', option.getAttribute('data-title') || '', option);
                    confirmLinkPicker();
                });
            });

            linkModal?.querySelectorAll('[data-editor-media-link-option]').forEach(function (option) {
                option.addEventListener('click', function () {
                    selectLinkFile(option.getAttribute('data-path') || '', option);
                });
                option.addEventListener('dblclick', function () {
                    selectLinkFile(option.getAttribute('data-path') || '', option);
                    confirmLinkPicker();
                });
            });

            linkModal?.querySelectorAll('[data-editor-link-tab]').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    showLinkPane(tab.dataset.editorLinkTab);
                });
            });

            linkUrlInput?.addEventListener('input', function () {
                selectLinkUrl(linkUrlInput.value.trim());
            });
            linkUrlInput?.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    confirmLinkPicker();
                }
            });

            linkTextInput?.addEventListener('input', function () {
                linkTextTouched = true;
            });
            linkModal?.querySelector('[data-editor-link-text-reset]')?.addEventListener('click', function () {
                if (linkTextInput) {
                    linkTextInput.value = linkDefaultText();
                    linkTextTouched = false;
                    linkTextInput.focus();
                }
            });

            linkUploadInput?.addEventListener('change', function () {
                selectLinkUploadFile(linkUploadInput.files?.[0] || null);
            });
            const linkDropzone = linkModal?.querySelector('[data-editor-link-upload-dropzone]');
            linkDropzone?.addEventListener('click', function () {
                linkUploadInput?.click();
            });
            linkDropzone?.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    linkUploadInput?.click();
                }
            });
            ['dragover', 'dragenter'].forEach(function (type) {
                linkDropzone?.addEventListener(type, function (event) {
                    event.preventDefault();
                    linkDropzone.classList.add('is-dragover');
                });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                linkDropzone?.addEventListener(type, function (event) {
                    event.preventDefault();
                    linkDropzone.classList.remove('is-dragover');
                    if (type !== 'drop') return;
                    const file = event.dataTransfer?.files?.[0];
                    if (!file) return;
                    try {
                        const transfer = new DataTransfer();
                        transfer.items.add(file);
                        if (linkUploadInput) linkUploadInput.files = transfer.files;
                    } catch {
                        // The selection below does not depend on the input.
                    }
                    selectLinkUploadFile(file);
                });
            });

            linkModal?.querySelector('[data-editor-link-confirm]')?.addEventListener('click', confirmLinkPicker);

            if (linkModal) {
                new MutationObserver(function () {
                    if (linkModal.hidden) resetLinkPicker();
                }).observe(linkModal, { attributes: true, attributeFilter: ['hidden'] });
            }
            refreshLinkEmptyHints();

            editor.querySelectorAll('[data-editor-picker-search]').forEach(function (search) {
                search.addEventListener('input', function () {
                    const query = search.value.toLowerCase();
                    search.closest('.admin-modal')?.querySelectorAll('[data-editor-media-option], [data-editor-page-option], [data-editor-media-link-option]').forEach(function (option) {
                        option.hidden = !(option.getAttribute('data-label') || '').toLowerCase().includes(query);
                    });
                    refreshMediaEmptyHint();
                    refreshLinkEmptyHints();
                });
            });

            function prependMediaOption(modal, path, size) {
                const grid = modal.querySelector('[data-editor-media-grid]');
                if (!grid) return;
                const exists = [...modal.querySelectorAll('[data-editor-media-option]')]
                    .some(function (option) { return option.getAttribute('data-path') === path; });
                if (exists) return;
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'admin-media-picker-option';
                button.dataset.editorMediaOption = '';
                button.dataset.path = path;
                if (size) button.dataset.size = size;
                button.dataset.label = path;
                button.setAttribute('aria-label', path);
                const image = document.createElement('img');
                image.src = mediaPathBase + encodeSegments(path);
                image.alt = '';
                image.loading = 'lazy';
                const name = document.createElement('span');
                name.className = 'admin-media-picker-option-name';
                name.textContent = path.split('/').pop();
                button.append(image, name);
                button.addEventListener('click', function () {
                    selectLibraryImage(path, button);
                });
                grid.prepend(button);
                refreshMediaEmptyHint();
            }

            const uploadForm = imageModal?.querySelector('[data-editor-upload-form]');

            async function uploadImageFiles(fileList) {
                const errorsEl = imageModal?.querySelector('[data-editor-upload-errors]');
                if (errorsEl) errorsEl.textContent = '';
                const fallbackText = function (status) {
                    if (status === 413) {
                        const sizeText = uploadForm.getAttribute('data-error-size-label');
                        if (sizeText) return sizeText + ' (' + status + ')';
                    }
                    const text = uploadForm.getAttribute('data-error-fallback-label')
                        || uploadForm.getAttribute('data-error-label') || '';
                    return status ? text + ' (' + status + ')' : text;
                };
                if (!fileList?.length) {
                    if (errorsEl) {
                        errorsEl.textContent = fallbackText();
                    }
                    return [];
                }
                const data = new FormData();
                for (const file of fileList) {
                    data.append('files[]', file);
                }
                const csrf = editor.closest('form')?.querySelector('input[name="_csrf"]')?.value;
                if (csrf) {
                    data.append('_csrf', csrf);
                }
                try {
                    const response = await fetch(uploadForm.dataset.editorUploadUrl, {
                        method: 'POST',
                        headers: { Accept: 'application/json' },
                        body: data,
                        credentials: 'same-origin',
                    });
                    const json = await response.json().catch(function () { return null; });
                    const errors = json?.errors || [];
                    if (errorsEl && errors.length) {
                        errorsEl.textContent = errors.join(' ');
                    }
                    const paths = (json?.files || []).map(function (file) { return file.path; });
                    const sizeByName = {};
                    for (const uploadedFile of fileList) {
                        sizeByName[uploadedFile.name] = uploadedFile.size;
                    }
                    for (const path of paths) {
                        prependMediaOption(imageModal, path, sizeByName[path.split('/').pop()]);
                    }
                    if ((!response.ok || !json || !paths.length) && errorsEl && !errorsEl.textContent) {
                        errorsEl.textContent = fallbackText(response.status);
                    }
                    return paths;
                } catch {
                    if (errorsEl) {
                        errorsEl.textContent = fallbackText();
                    }
                    return [];
                }
            }

            // Upload tab: choosing or dropping a file only selects it
            // (with preview); the upload happens on confirm.
            const uploadInput = uploadForm?.querySelector('[data-editor-upload-input]');
            uploadInput?.addEventListener('change', function () {
                selectUploadFile(uploadInput.files?.[0] || null);
            });
            const dropzone = imageModal?.querySelector('[data-editor-upload-dropzone]');
            dropzone?.addEventListener('click', function () {
                uploadInput?.click();
            });
            dropzone?.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    uploadInput?.click();
                }
            });
            ['dragover', 'dragenter'].forEach(function (type) {
                dropzone?.addEventListener(type, function (event) {
                    event.preventDefault();
                    dropzone.classList.add('is-dragover');
                });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                dropzone?.addEventListener(type, function (event) {
                    event.preventDefault();
                    dropzone.classList.remove('is-dragover');
                    if (type !== 'drop') return;
                    const file = event.dataTransfer?.files?.[0];
                    if (!file) return;
                    try {
                        const transfer = new DataTransfer();
                        transfer.items.add(file);
                        if (uploadInput) uploadInput.files = transfer.files;
                    } catch {
                        // The selection below does not depend on the input.
                    }
                    selectUploadFile(file);
                });
            });

            // External image URL: absolute/protocol-relative URLs are
            // selected (and previewed) as-is, without going through the
            // media library or an upload.
            const urlInput = imageModal?.querySelector('[data-editor-image-url]');
            urlInput?.addEventListener('input', function () {
                selectExternalImage(urlInput.value.trim());
            });
            urlInput?.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    confirmImagePicker();
                }
            });

            imageModal?.querySelectorAll('[data-editor-image-tab]').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    showImagePane(tab.dataset.editorImageTab);
                });
            });

            // Footer confirm: apply the current selection (uploading a
            // chosen file first, if needed) as insertion or replacement.
            async function confirmImagePicker() {
                if (!selectedImage || !imageModal) return;
                const altInput = imageModal.querySelector('[data-editor-image-alt]');
                const captionInput = imageModal.querySelector('[data-editor-image-caption]');
                const alt = altInput?.value || '';
                const caption = captionInput?.value || '';
                if (selectedImage.type === 'file') {
                    const paths = await uploadImageFiles([selectedImage.file]);
                    if (!paths.length) return;
                    chooseImage(paths[0], alt, caption);
                } else if (selectedImage.type === 'url') {
                    chooseImage(selectedImage.url, alt, caption);
                } else {
                    chooseImage(selectedImage.path, alt, caption);
                }
                closeModal(imageModal);
            }
            imageModal?.querySelector('[data-editor-image-confirm]')?.addEventListener('click', confirmImagePicker);
            imageModal?.querySelector('[data-editor-image-preview-img]')?.addEventListener('load', updateImageInfo);
            refreshMediaEmptyHint();

            // Reset the Alt field to the selected file's name (useful
            // when replacing an image whose motif changed).
            imageModal?.querySelector('[data-editor-image-alt-reset]')?.addEventListener('click', function () {
                const fallback = selectedImageAltFallback();
                const altInput = imageModal.querySelector('[data-editor-image-alt]');
                if (altInput && fallback) {
                    altInput.value = fallback;
                    altInput.focus();
                }
            });

            // The editor's own image/link buttons (TopBar and dropped or
            // pasted files) route through the same pickers as the header
            // buttons. Events carry their source container, so multiple
            // segment editors on one page do not interfere.
            window.addEventListener('herbie:editor-image-request', function (event) {
                if (event.detail?.source !== container) return;
                pendingReplacePos = null;
                setImagePickerReplaceMode(false);
                capturedSelection = window.getSelection()?.toString() || '';
                instance?.closePopovers?.();
                if (imageModal) openModal(imageModal, null);
            });
            window.addEventListener('herbie:editor-image-replace-request', function (event) {
                if (event.detail?.source !== container) return;
                if (typeof event.detail?.pos !== 'number' || !instance || typeof instance.replaceImage !== 'function') return;
                pendingReplacePos = event.detail.pos;
                setImagePickerReplaceMode(true);
                const altInput = imageModal?.querySelector('[data-editor-image-alt]');
                if (altInput) altInput.value = event.detail.alt || '';
                const captionInput = imageModal?.querySelector('[data-editor-image-caption]');
                if (captionInput) captionInput.value = event.detail.title || '';
                initReplaceImageSelection(event.detail.src || '');
                instance?.closePopovers?.();
                if (imageModal) openModal(imageModal, null);
            });
            window.addEventListener('herbie:editor-link-edit-request', function (event) {
                if (event.detail?.source !== container) return;
                if (typeof event.detail?.from !== 'number' || typeof event.detail?.to !== 'number' || !instance || typeof instance.replaceLink !== 'function') return;
                instance?.closePopovers?.();
                resetLinkPicker();
                pendingLinkEdit = { from: event.detail.from, to: event.detail.to };
                if (linkModalTitle) linkModalTitle.textContent = linkModalTitle.dataset.editLabel || linkModalTitleDefault;
                if (linkTextInput) {
                    linkTextInput.value = event.detail.text || '';
                    linkTextTouched = true;
                }
                if (linkTitleInput) linkTitleInput.value = event.detail.title || '';
                const href = event.detail.href || '';
                if (href.startsWith(mediaPathBase)) {
                    let path = null;
                    try {
                        path = href.slice(mediaPathBase.length).split('/').map(decodeURIComponent).join('/');
                    } catch {
                        path = href.slice(mediaPathBase.length);
                    }
                    let found = null;
                    if (path) {
                        linkModal.querySelectorAll('[data-editor-media-link-option]').forEach(function (option) {
                            if (option.getAttribute('data-path') === path) found = option;
                        });
                    }
                    if (found) {
                        showLinkPane('files');
                        selectLinkFile(path, found);
                    } else {
                        showLinkPane('files');
                        showLinkPreview(isImageLinkPath(path) ? href : null, path);
                        const nameEl = linkModal.querySelector('[data-editor-link-selected-name]');
                        if (nameEl) nameEl.textContent = path;
                    }
                } else if (href) {
                    let route = null;
                    if (href.startsWith(routePathBase) && routePathBase !== '/') {
                        try {
                            route = href.slice(routePathBase.length).split('/').map(decodeURIComponent).join('/');
                        } catch {
                            route = href.slice(routePathBase.length);
                        }
                    } else if (href.startsWith('/') && !href.startsWith('//')) {
                        route = href.slice(1).split('/').map(function (segment) {
                            try { return decodeURIComponent(segment); } catch { return segment; }
                        }).join('/');
                    }
                    let found = null;
                    if (route) {
                        linkModal.querySelectorAll('[data-editor-page-option]').forEach(function (option) {
                            if (option.getAttribute('data-route') === route) found = option;
                        });
                    }
                    if (found) {
                        showLinkPane('pages');
                        selectLinkPage(route, found.getAttribute('data-title') || route, found);
                    } else {
                        showLinkPane('url');
                        if (linkUrlInput) linkUrlInput.value = href;
                        selectLinkUrl(href);
                    }
                }
                if (linkModal) openModal(linkModal, null);
            });
            window.addEventListener('herbie:editor-insert-link', function (event) {
                if (event.detail?.source !== container) return;
                capturedSelection = window.getSelection()?.toString() || '';
                instance?.closePopovers?.();
                resetLinkPicker();
                if (capturedSelection && linkTextInput) {
                    linkTextInput.value = capturedSelection;
                    linkTextTouched = true;
                }
                if (linkModal) openModal(linkModal, null);
            });
            container.hidden = false;
            textarea.classList.add('d-none');
            window.HerbieMilkdown.create(container, textarea.value, function (markdown) {
                lastSynced = markdown;
                if (textarea.value === markdown) return;
                syncing = true;
                textarea.value = markdown;
                textarea.dispatchEvent(new Event('input', { bubbles: true }));
                syncing = false;
            }, container.dataset.milkdownFlavor).then(function (created) {
                instance = created;
                const form = textarea.closest('form');
                if (form) {
                    form.addEventListener('submit', function () {
                        // Only overwrite when the textarea was not changed
                        // externally (e.g. by autosave restore) since the
                        // last editor sync.
                        if (textarea.value === lastSynced) {
                            textarea.value = instance.getMarkdown();
                        }
                    });
                }
            }).catch(function () {
                container.hidden = true;
                editor.classList.add('is-source-mode');
                textarea.classList.remove('d-none');
                if (toggle) toggle.hidden = true;
                instance = null;
            });
        });
    }
})();
