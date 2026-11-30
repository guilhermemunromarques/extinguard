export function createBlueprintControls(canvasInstance) {
    const controls = document.createElement('div');
    controls.className = 'absolute end-3 top-3 z-10 flex flex-col items-end gap-2 max-w-[calc(100%-1.5rem)]';

    let editControlsHtml = '';
    if (canvasInstance.canEdit) {
        editControlsHtml = `
            <button type="button" class="whitespace-nowrap rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-800 shadow ring-2 ring-amber-400/70 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100" data-blueprint-edit>Editar posições</button>
            <button type="button" class="whitespace-nowrap rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-800 shadow dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 disabled:opacity-50 disabled:cursor-not-allowed" data-blueprint-undo disabled>Desfazer</button>
        `;
    }

    // Default alphabetical sorting by code
    const allPlacements = [...canvasInstance.positioned, ...canvasInstance.unpositioned].sort((a, b) =>
        (a.code || '').localeCompare(b.code, undefined, { numeric: true, sensitivity: 'base' })
    );
    const placementsJson = JSON.stringify(allPlacements).replace(/"/g, '&quot;');

    controls.innerHTML = `
        <div class="flex flex-nowrap items-center justify-end gap-2">
            ${editControlsHtml}
            <div class="inline-flex shrink-0 items-center rounded-md border border-zinc-300 bg-white shadow dark:border-zinc-600 dark:bg-zinc-800">
                <button type="button" class="px-3 py-2 text-sm text-zinc-800 hover:bg-zinc-50 dark:text-zinc-100 dark:hover:bg-zinc-700 rounded-l-md transition-colors" aria-label="Reduzir zoom" data-blueprint-zoom-out>-</button>
                <span class="w-12 py-2 text-xs font-medium text-center tabular-nums text-zinc-700 dark:text-zinc-300 border-x border-zinc-300 dark:border-zinc-600 select-none bg-zinc-50/50 dark:bg-zinc-800/50" data-zoom-indicator>100%</span>
                <button type="button" class="px-3 py-2 text-sm text-zinc-800 hover:bg-zinc-50 dark:text-zinc-100 dark:hover:bg-zinc-700 rounded-r-md transition-colors" aria-label="Aumentar zoom" data-blueprint-zoom-in>+</button>
            </div>
        </div>

        <!-- Collapsible Search Combobox Row -->
        <div class="relative w-72 max-w-full"
            data-search-combobox
            x-data="{
                open: false,
                search: '',
                highlightedIndex: -1,
                placements: ${placementsJson},
                get filteredPlacements() {
                    const list = this.placements || [];
                    const sorted = [...list].sort((a, b) => (a.code || '').localeCompare(b.code, undefined, { numeric: true, sensitivity: 'base' }));
                    if (!this.search.trim()) return sorted;
                    const query = this.search.toLowerCase();
                    return sorted.filter(p =>
                        (p.code && p.code.toLowerCase().includes(query)) ||
                        (p.serialNumber && p.serialNumber.toLowerCase().includes(query))
                    );
                },
                scrollToHighlighted() {
                    this.$nextTick(() => {
                        let list = this.$refs.resultsList;
                        if (!list) return;
                        let item = list.children[this.highlightedIndex];
                        if (item) {
                            item.scrollIntoView({ block: 'nearest' });
                        }
                    });
                }
            }"
            @click.away="open = false">

            <!-- Collapsed Icon Button State -->
            <div x-show="!open" class="flex justify-end">
                <button type="button"
                    @click="open = true; $nextTick(() => $refs.searchInput.focus())"
                    class="inline-flex items-center gap-2 rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-700 shadow hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700 transition-colors"
                    aria-label="Buscar item no mapa">
                    <svg class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                    <span class="text-xs font-medium">Buscar ativo</span>
                </button>
            </div>

            <!-- Expanded Search Input State -->
            <div x-show="open" x-cloak class="relative">
                <div class="relative flex items-center">
                    <svg class="absolute left-3 size-4 text-zinc-400 pointer-events-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                    <input x-ref="searchInput"
                        type="text"
                        x-model="search"
                        @focus="open = true"
                        @keydown.arrow-down.prevent="
                            open = true;
                            let max = $refs.resultsList ? $refs.resultsList.children.length - 1 : 0;
                            highlightedIndex = Math.min(highlightedIndex + 1, max);
                            scrollToHighlighted();
                        "
                        @keydown.arrow-up.prevent="
                            highlightedIndex = Math.max(highlightedIndex - 1, 0);
                            scrollToHighlighted();
                        "
                        @keydown.enter.prevent="
                            if (open && highlightedIndex >= 0 && $refs.resultsList && $refs.resultsList.children[highlightedIndex]) {
                                $refs.resultsList.children[highlightedIndex].click();
                            }
                        "
                        @keydown.escape="open = false; search = '';"
                        placeholder="Buscar por código ou série..."
                        class="w-full rounded-md border border-zinc-300 bg-white py-2 pl-9 pr-8 text-sm text-zinc-900 shadow focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100"
                    />
                    <button type="button"
                        @click="open = false; search = '';"
                        class="absolute right-2 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200"
                        aria-label="Fechar busca">
                        <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Results Dropdown -->
                <div x-show="open"
                    x-ref="resultsList"
                    class="blueprint-search-dropdown absolute z-50 right-0 w-full mt-1 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-lg shadow-xl max-h-60 overflow-y-auto">
                    <template x-for="(item, index) in filteredPlacements" :key="item.id">
                        <button type="button"
                            @click="
                                $dispatch('blueprint-placement-selected', { id: item.id });
                                open = false;
                                search = '';
                            "
                            :class="{ 'bg-zinc-100 dark:bg-zinc-800': highlightedIndex === index }"
                            @mouseenter="highlightedIndex = index"
                            class="w-full text-left px-3 py-2 text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800 flex flex-col border-b border-zinc-100 dark:border-zinc-800 last:border-none">
                            <div class="flex items-center justify-between">
                                <span class="font-medium text-zinc-900 dark:text-zinc-100" x-text="item.code"></span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded font-medium" :class="item.x !== null ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'" x-text="item.x !== null ? 'Posicionado' : 'Pendente'"></span>
                            </div>
                            <span class="text-xs text-zinc-500" x-text="item.serialNumber || 'Sem equipamento'"></span>
                        </button>
                    </template>
                    <div x-show="filteredPlacements.length === 0" class="px-3 py-3 text-sm text-zinc-500 text-center">
                        Nenhum ativo encontrado.
                    </div>
                </div>
            </div>
        </div>
    `;

    canvasInstance.element.appendChild(controls);
    controls.addEventListener('blueprint-placement-selected', (event) => {
        canvasInstance.zoomToMarker(event.detail.id);
    });

    if (canvasInstance.canEdit) {
        controls.querySelector('[data-blueprint-edit]').addEventListener('click', () => {
            const editing = canvasInstance.editor.toggle();
            controls.querySelector('[data-blueprint-edit]').textContent = editing ? 'Sair da edição' : 'Editar posições';
        });
        controls.querySelector('[data-blueprint-undo]').addEventListener('click', () => canvasInstance.undo());
    }

    controls.querySelector('[data-blueprint-zoom-in]').addEventListener('click', () => canvasInstance.zoom(1.15));
    controls.querySelector('[data-blueprint-zoom-out]').addEventListener('click', () => canvasInstance.zoom(0.85));
}
