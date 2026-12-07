(() => {
    const fieldSelector = '.admin-workspace select.form-select:not([multiple]):not([size])';
    let nextId = 0;
    let openPicker = null;
    let firstInvalid = null;

    function normalize(text) {
        return text.trim().toLocaleLowerCase().normalize('NFD').replace(/\p{Mark}/gu, '');
    }

    function enhance(select) {
        if (select.closest('.admin-select-field')) return;

        const id = 'admin-select-' + ++nextId;
        const wrapper = document.createElement('div');
        wrapper.className = 'admin-select-field';
        wrapper.style.cssText = select.style.cssText;

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'form-select admin-select-trigger';
        for (const sizeClass of ['form-select-sm', 'form-select-lg']) {
            if (select.classList.contains(sizeClass)) trigger.classList.add(sizeClass);
        }
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-controls', id + '-popup');
        const value = document.createElement('span');
        value.id = id + '-value';
        trigger.append(value);

        const labels = Array.from(select.labels ?? []);
        if (!labels.length && select.previousElementSibling?.matches('label')) {
            labels.push(select.previousElementSibling);
        }
        labels.forEach((label, index) => {
            label.id ||= id + '-label-' + index;
            label.addEventListener('click', event => {
                if (event.target.closest('a, button')) return;
                event.preventDefault();
                trigger.focus();
            });
        });
        const fieldName = select.getAttribute('aria-label') ||
            labels.map(label => label.textContent.trim()).join(' ') ||
            select.name.replaceAll('_', ' ');
        if (labels.length) {
            trigger.setAttribute('aria-labelledby', [...labels.map(label => label.id), value.id].join(' '));
        }

        const panel = document.createElement('div');
        panel.className = 'admin-select-panel';
        panel.id = id + '-popup';
        panel.popover = 'manual';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', fieldName);

        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'form-control admin-select-search';
        search.placeholder = 'Search options…';
        search.autocomplete = 'off';
        search.setAttribute('aria-label', 'Search ' + fieldName);
        search.setAttribute('role', 'combobox');
        search.setAttribute('aria-expanded', 'true');
        search.setAttribute('aria-autocomplete', 'list');
        search.setAttribute('aria-controls', id + '-options');

        const list = document.createElement('div');
        list.className = 'admin-select-options';
        list.id = id + '-options';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', fieldName);

        const empty = document.createElement('div');
        empty.className = 'admin-select-empty';
        empty.setAttribute('role', 'status');
        empty.textContent = 'No matching options';

        const error = document.createElement('div');
        error.className = 'invalid-feedback';
        error.id = id + '-error';

        panel.append(search, list, empty);
        select.before(wrapper);
        wrapper.append(select, trigger, panel, error);
        select.classList.add('admin-select-native');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        let options = [];
        let active = -1;
        let opened = false;

        function sync() {
            value.textContent = select.selectedOptions[0]?.label.trim() || 'Select an option';
            if (!labels.length) trigger.setAttribute('aria-label', fieldName + ', ' + value.textContent);
            trigger.disabled = select.matches(':disabled');
            if (select.validity.valid) {
                error.textContent = '';
                trigger.classList.remove('is-invalid');
                trigger.removeAttribute('aria-invalid');
            }
            const description = [select.getAttribute('aria-describedby'), error.textContent ? error.id : '']
                .filter(Boolean).join(' ');
            if (description) trigger.setAttribute('aria-describedby', description);
            else trigger.removeAttribute('aria-describedby');
        }

        function position() {
            const rect = trigger.getBoundingClientRect();
            const viewport = window.visualViewport;
            const top = viewport?.offsetTop ?? 0;
            const bottom = top + (viewport?.height ?? window.innerHeight);
            if (rect.bottom < top || rect.top > bottom) {
                close();
                return;
            }
            const below = bottom - rect.bottom - 8;
            const above = rect.top - top - 8;
            const placeAbove = below < 230 && above > below;
            const width = Math.min(Math.max(rect.width, 220), document.documentElement.clientWidth - 16);
            panel.style.width = width + 'px';
            panel.style.left = Math.max(8, Math.min(rect.left, document.documentElement.clientWidth - width - 8)) + 'px';
            panel.style.maxHeight = Math.min(320, Math.max(0, placeAbove ? above : below)) + 'px';
            panel.style.top = (placeAbove ? rect.top - panel.offsetHeight - 4 : rect.bottom + 4) + 'px';
        }

        function highlight(index, scroll = false) {
            options[active]?.element.classList.remove('is-highlighted');
            active = index;
            const item = options[active]?.element;
            if (!item) {
                search.removeAttribute('aria-activedescendant');
                return;
            }
            item.classList.add('is-highlighted');
            search.setAttribute('aria-activedescendant', item.id);
            if (scroll) item.scrollIntoView({block: 'nearest'});
        }

        function render() {
            const term = normalize(search.value);
            options = Array.from(select.options).flatMap((option, index) => {
                if (option.hidden || option.parentElement.hidden || !normalize(option.label).includes(term)) return [];
                const element = document.createElement('div');
                element.className = 'admin-select-option';
                element.id = id + '-option-' + index;
                element.dataset.index = index;
                element.setAttribute('role', 'option');
                element.setAttribute('aria-selected', String(option.selected));
                const disabled = option.disabled || option.closest('optgroup')?.disabled || false;
                element.setAttribute('aria-disabled', String(disabled));
                element.textContent = option.label.trim();
                return [{element, index, disabled}];
            });
            list.replaceChildren(...options.map(option => option.element));
            empty.hidden = options.length > 0;
            list.scrollTop = 0;
            const selected = options.findIndex(option => !option.disabled && option.index === select.selectedIndex);
            highlight(selected >= 0 ? selected : options.findIndex(option => !option.disabled), true);
            position();
        }

        function close(restoreFocus = false) {
            if (!opened) return;
            opened = false;
            openPicker = null;
            panel.hidePopover();
            trigger.setAttribute('aria-expanded', 'false');
            if (restoreFocus && trigger.isConnected) trigger.focus({preventScroll: true});
        }

        function open() {
            openPicker?.close();
            sync();
            if (trigger.disabled) return;
            opened = true;
            openPicker = {wrapper, close, position};
            search.value = '';
            panel.showPopover();
            trigger.setAttribute('aria-expanded', 'true');
            render();
            if (opened) search.focus({preventScroll: true});
        }

        function choose(option) {
            if (!option || option.disabled) return;
            const changed = select.selectedIndex !== option.index;
            select.selectedIndex = option.index;
            if (changed) {
                select.dispatchEvent(new Event('input', {bubbles: true}));
                select.dispatchEvent(new Event('change', {bubbles: true}));
            }
            sync();
            close(true);
        }

        trigger.addEventListener('mousedown', event => {
            if (opened) event.preventDefault();
        });
        trigger.addEventListener('click', () => opened ? close(true) : open());
        trigger.addEventListener('keydown', event => {
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            open();
        });
        search.addEventListener('input', event => {
            event.stopPropagation();
            render();
        });
        search.addEventListener('keydown', event => {
            if (event.key === 'Escape' || event.key === 'Enter') {
                event.preventDefault();
                if (event.key === 'Escape') close(true);
                else choose(options[active]);
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            for (let index = active < 0 && step < 0 ? options.length - 1 : active + step;
                index >= 0 && index < options.length; index += step) {
                if (!options[index].disabled) {
                    highlight(index, true);
                    break;
                }
            }
        });
        panel.addEventListener('focusout', event => {
            if (event.relatedTarget && !panel.contains(event.relatedTarget)) close();
        });
        list.addEventListener('mousedown', event => event.preventDefault());
        list.addEventListener('click', event => {
            const item = event.target.closest('[data-index]');
            if (item) choose(options.find(option => option.index === Number(item.dataset.index)));
        });
        select.addEventListener('change', sync);
        select.form?.addEventListener('reset', () => setTimeout(sync, 0));
        select.addEventListener('invalid', event => {
            event.preventDefault();
            error.textContent = select.validationMessage;
            trigger.classList.add('is-invalid');
            trigger.setAttribute('aria-invalid', 'true');
            sync();
            if (firstInvalid) return;
            firstInvalid = trigger;
            queueMicrotask(() => {
                firstInvalid.focus();
                firstInvalid = null;
            });
        });

        new MutationObserver(() => {
            sync();
            if (opened && trigger.disabled) close();
            else if (opened) render();
        }).observe(select, {childList: true, subtree: true, attributes: true, characterData: true});
        sync();
    }

    document.querySelectorAll('.admin-searchable-menu').forEach(menu => {
        const search = menu.querySelector('input[type="search"]');
        const links = Array.from(menu.querySelectorAll('.dropdown-item'));
        const empty = menu.querySelector('.admin-select-empty');
        function filter() {
            const term = normalize(search.value);
            for (const link of links) {
                link.parentElement.hidden = !normalize(link.textContent).includes(term);
            }
            empty.hidden = links.some(link => !link.parentElement.hidden);
        }
        search.addEventListener('input', filter);
        menu.addEventListener('shown.bs.dropdown', () => search.focus());
        menu.addEventListener('hidden.bs.dropdown', () => {
            search.value = '';
            filter();
        });
    });

    if (!HTMLElement.prototype.showPopover) return;

    document.querySelectorAll(fieldSelector).forEach(enhance);
    const workspace = document.querySelector('.admin-workspace');
    if (!workspace) return;

    new MutationObserver(records => {
        if (openPicker && !openPicker.wrapper.isConnected) openPicker.close();
        for (const record of records) {
            for (const node of record.addedNodes) {
                if (!(node instanceof Element)) continue;
                if (node.matches(fieldSelector)) enhance(node);
                node.querySelectorAll('select.form-select:not([multiple]):not([size])').forEach(enhance);
            }
        }
    }).observe(workspace, {childList: true, subtree: true});

    document.addEventListener('pointerdown', event => {
        if (openPicker && !openPicker.wrapper.contains(event.target)) openPicker.close();
    });
    document.addEventListener('scroll', event => {
        if (openPicker && !openPicker.wrapper.contains(event.target)) openPicker.position();
    }, true);
    window.addEventListener('resize', () => openPicker?.position());
    window.visualViewport?.addEventListener('resize', () => openPicker?.position());
    window.visualViewport?.addEventListener('scroll', () => openPicker?.position());
})();
