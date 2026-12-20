if (typeof window.createExcelColumnFilters !== 'function') {
    window.createExcelColumnFilters = function(config) {
        window.__excelColumnFilterInstances = window.__excelColumnFilterInstances || {};
        window.__excelColumnFilterInstances[config.instanceId]?.destroy?.();

        const table = document.getElementById(config.tableId);
        if (!table) return null;

        const rows = Array.from(table.querySelectorAll(config.rowSelector));
        const triggers = Array.from(table.querySelectorAll(config.triggerSelector));
        const columnIndexes = triggers.map((trigger) => Number(trigger.dataset.column));
        const appliedFilters = new Map(Object.entries(config.selectedByColumn || {})
            .map(([column, values]) => [Number(column), new Set(values)]));
        const appliedSearches = new Map();
        const panel = document.createElement('div');
        let activeColumn = null;
        let activeTrigger = null;
        let draftValues = new Set();
        const controller = new AbortController();
        const listenerOptions = { signal: controller.signal };

        const cellValue = (row, columnIndex) => {
            if (config.cellValue) return String(config.cellValue(row, columnIndex) ?? '').trim();
            const cell = row.cells[columnIndex];
            if (!cell) return '';

            if (Object.prototype.hasOwnProperty.call(cell.dataset, 'filterValue')) {
                return String(cell.dataset.filterValue || '').trim();
            }

            const controls = Array.from(cell.querySelectorAll('input:not([type="hidden"]), select, textarea'));
            if (controls.length > 0) {
                return controls.map((control) => {
                    if (control.matches('select')) {
                        return Array.from(control.selectedOptions)
                            .map((option) => option.textContent || option.value)
                            .join(', ');
                    }

                    if (control.matches('[type="checkbox"], [type="radio"]')) {
                        return control.checked ? (control.value || 'Si') : 'No';
                    }

                    return control.value;
                }).join(' ').replace(/\s+/g, ' ').trim();
            }

            return String(cell.textContent || '').replace(/\s+/g, ' ').trim();
        };
        const searchableValue = (value) => String(value || '')
            .toLocaleLowerCase('es')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
        const valuesForColumn = (columnIndex) => {
            const configuredValues = config.valuesByColumn?.[columnIndex];
            if (Array.isArray(configuredValues)) {
                return configuredValues;
            }

            const values = rows
                .map((row) => cellValue(row, columnIndex))
                .filter((value) => value !== '');

            return [...new Set(values)].sort((a, b) => a.localeCompare(b, 'es', {
                numeric: true,
                sensitivity: 'base',
            }));
        };

        panel.id = `${config.instanceId}-column-filter-panel`;
        panel.className = 'fixed z-[100] hidden w-72 overflow-hidden rounded-md border border-slate-300 bg-white text-sm normal-case text-slate-700 shadow-xl';
        panel.innerHTML = `
            <div class="border-b border-slate-200 p-2">
                <input type="search" data-filter-search placeholder="Buscar (Todos)"
                    class="h-9 w-full rounded-sm border-slate-300 px-2 text-sm focus:border-blue-500 focus:ring-blue-500">
            </div>
            <div class="max-h-60 overflow-y-auto p-2">
                <label class="flex cursor-pointer items-center gap-2 border-b border-slate-100 px-1 pb-2 font-semibold">
                    <input type="checkbox" data-filter-all class="rounded border-slate-300 text-blue-700 focus:ring-blue-500">
                    <span>(Todos)</span>
                </label>
                <div data-filter-options class="mt-1 space-y-0.5"></div>
                <p data-filter-empty class="hidden px-1 py-4 text-center text-xs text-slate-400">Sin coincidencias</p>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 p-2">
                <button type="button" data-filter-accept class="rounded border border-slate-800 bg-white px-3 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-100">Aceptar</button>
                <button type="button" data-filter-cancel class="rounded border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-100">Cancelar</button>
            </div>
        `;
        // Modal dialogs make body-level overlays inert; keep their filters in the same top layer.
        const panelParent = config.panelParent || document.body;
        panelParent.appendChild(panel);

        const searchInput = panel.querySelector('[data-filter-search]');
        const allCheckbox = panel.querySelector('[data-filter-all]');
        const optionsContainer = panel.querySelector('[data-filter-options]');
        const emptyMessage = panel.querySelector('[data-filter-empty]');

        function rowMatches(row) {
            return columnIndexes.every((columnIndex) => {
                const selectedValues = appliedFilters.get(columnIndex);
                const query = appliedSearches.get(columnIndex);
                if (!selectedValues && !query) return true;

                const value = cellValue(row, columnIndex);
                return (!selectedValues || selectedValues.has(value))
                    && (!query || searchableValue(value).includes(searchableValue(query)));
            });
        }

        function applyFilters() {
            rows.forEach((row) => {
                row.dataset.columnFilterMatch = rowMatches(row) ? '1' : '0';
            });
            config.onChange?.();
        }

        function updateAllCheckbox() {
            const values = valuesForColumn(activeColumn);
            allCheckbox.checked = values.length > 0 && draftValues.size === values.length;
            allCheckbox.indeterminate = draftValues.size > 0 && draftValues.size < values.length;
        }

        function renderOptions() {
            const values = valuesForColumn(activeColumn);
            optionsContainer.innerHTML = '';

            values.forEach((value) => {
                const label = document.createElement('label');
                const checkbox = document.createElement('input');
                const swatch = document.createElement('span');
                const text = document.createElement('span');
                const swatchClasses = config.swatchesByColumn?.[activeColumn]?.[value];

                label.className = 'js-column-filter-option flex cursor-pointer items-start gap-2 rounded px-1 py-1 hover:bg-slate-100';
                label.dataset.searchValue = searchableValue(value);
                checkbox.type = 'checkbox';
                checkbox.className = 'mt-0.5 rounded border-slate-300 text-blue-700 focus:ring-blue-500';
                checkbox.checked = draftValues.has(value);
                swatch.className = `mt-1 h-3 w-3 shrink-0 rounded-full border ${swatchClasses || 'hidden'}`;
                swatch.setAttribute('aria-hidden', 'true');
                text.className = 'min-w-0 break-words text-xs leading-5';
                text.textContent = value;

                checkbox.addEventListener('change', () => {
                    if (checkbox.checked) {
                        draftValues.add(value);
                    } else {
                        draftValues.delete(value);
                    }
                    updateAllCheckbox();
                });

                label.append(checkbox, swatch, text);
                optionsContainer.appendChild(label);
            });

            filterOptions();
            updateAllCheckbox();
        }

        function closePanel() {
            panel.classList.add('hidden');
            activeTrigger?.setAttribute('aria-expanded', 'false');
            activeColumn = null;
            activeTrigger = null;
            searchInput.value = '';
        }

        function openPanel(trigger) {
            activeTrigger?.setAttribute('aria-expanded', 'false');
            activeTrigger = trigger;
            activeColumn = Number(trigger.dataset.column);
            const values = valuesForColumn(activeColumn);
            const selectedValues = appliedFilters.get(activeColumn);
            draftValues = new Set(selectedValues || values);

            searchInput.value = appliedSearches.get(activeColumn) || '';
            renderOptions();
            panel.classList.remove('hidden');
            trigger.setAttribute('aria-expanded', 'true');

            const rect = trigger.getBoundingClientRect();
            const panelWidth = 288;
            const left = Math.min(Math.max(8, rect.right - panelWidth), window.innerWidth - panelWidth - 8);
            const top = Math.min(rect.bottom + 6, window.innerHeight - panel.offsetHeight - 8);
            panel.style.left = `${left}px`;
            panel.style.top = `${Math.max(8, top)}px`;
            window.setTimeout(() => searchInput.focus(), 0);
        }

        function updateTriggerStates() {
            triggers.forEach((trigger) => {
                const columnIndex = Number(trigger.dataset.column);
                const isActive = appliedFilters.has(columnIndex) || appliedSearches.has(columnIndex);
                trigger.classList.toggle('border-blue-400', isActive);
                trigger.classList.toggle('bg-blue-100', isActive);
                trigger.classList.toggle('text-blue-700', isActive);
                trigger.classList.toggle('text-slate-600', !isActive);
                trigger.setAttribute('title', isActive ? 'Filtro aplicado. Editar filtro' : trigger.getAttribute('aria-label'));
            });
        }

        triggers.forEach((trigger) => {
            trigger.addEventListener('pointerdown', (event) => event.stopPropagation(), listenerOptions);
            trigger.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();

                if (activeTrigger === trigger && !panel.classList.contains('hidden')) {
                    closePanel();
                    return;
                }

                openPanel(trigger);
            }, listenerOptions);
        });

        function filterOptions() {
            const query = searchableValue(searchInput.value);
            let visibleOptions = 0;

            optionsContainer.querySelectorAll('.js-column-filter-option').forEach((option) => {
                const visible = !query || option.dataset.searchValue.includes(query);
                option.classList.toggle('hidden', !visible);
                if (visible) visibleOptions++;
            });

            emptyMessage.classList.toggle('hidden', visibleOptions !== 0);
        }

        searchInput.addEventListener('input', filterOptions, listenerOptions);

        allCheckbox.addEventListener('change', () => {
            const values = valuesForColumn(activeColumn);
            draftValues = allCheckbox.checked ? new Set(values) : new Set();
            renderOptions();
        }, listenerOptions);

        const acceptButton = panel.querySelector('[data-filter-accept]');
        acceptButton.addEventListener('click', () => {
            const values = valuesForColumn(activeColumn);
            const query = searchInput.value.trim();

            if (config.applySearch && query) {
                appliedSearches.set(activeColumn, query);
            } else {
                appliedSearches.delete(activeColumn);
            }

            if (draftValues.size === values.length) {
                appliedFilters.delete(activeColumn);
            } else {
                appliedFilters.set(activeColumn, new Set(draftValues));
            }

            if (config.onAccept) {
                config.onAccept(new Map(appliedFilters));
                closePanel();
                return;
            }
            applyFilters();
            updateTriggerStates();
            closePanel();
        }, listenerOptions);

        if (config.applySearch) {
            searchInput.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' && !event.isComposing) {
                    event.preventDefault();
                    acceptButton.click();
                }
            }, listenerOptions);
        }

        panel.querySelector('[data-filter-cancel]').addEventListener('click', closePanel, listenerOptions);
        document.addEventListener('click', (event) => {
            if (!panel.contains(event.target) && !event.target.closest(config.triggerSelector)) {
                closePanel();
            }
        }, listenerOptions);
        window.addEventListener('resize', closePanel, listenerOptions);
        if (panelParent !== document.body) {
            panelParent.addEventListener('scroll', (event) => {
                if (!panel.contains(event.target)) closePanel();
            }, { ...listenerOptions, capture: true });
        }
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && activeTrigger) {
                if (panelParent.closest('dialog')) event.preventDefault();
                const trigger = activeTrigger;
                closePanel();
                trigger.focus({ preventScroll: true });
            }
        }, listenerOptions);

        applyFilters();
        updateTriggerStates();

        const instance = {
            matches(row) {
                return row?.dataset.columnFilterMatch !== '0';
            },
            apply: applyFilters,
            clear() {
                appliedFilters.clear();
                appliedSearches.clear();
                updateTriggerStates();
                closePanel();
                applyFilters();
            },
            close: closePanel,
            destroy() {
                closePanel();
                controller.abort();
                panel.remove();

                if (window.__excelColumnFilterInstances?.[config.instanceId] === instance) {
                    delete window.__excelColumnFilterInstances[config.instanceId];
                }
            },
        };

        window.__excelColumnFilterInstances[config.instanceId] = instance;

        return instance;
    };
}
