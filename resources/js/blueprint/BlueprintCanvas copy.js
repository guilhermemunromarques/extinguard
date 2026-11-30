import Konva from 'konva';
import * as pdfjsLib from 'pdfjs-dist';
import pdfWorker from 'pdfjs-dist/build/pdf.worker.mjs?url';
import { createExtinguisherMarker } from './ExtinguisherMarker.js';
import { BlueprintEditor } from './BlueprintEditor.js';
import { getCachedOverlapOffsets, clearOverlapCache } from './overlap.js';
import { createPlacementMarker } from './PlacementMarker.js';

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorker;

// Keep track of active canvas instances for Livewire v4 navigation cleanup
const activeCanvases = new Set();

export class BlueprintCanvas {
    constructor(element) {
        this.element = element;
        this.positioned = JSON.parse(element.dataset.positioned || '[]');
        this.unpositioned = JSON.parse(element.dataset.unpositioned || '[]');
        this.canEdit = element.dataset.canEdit === 'true';
        this.editor = new BlueprintEditor(this);
        this.logicalWidth = 1600;
        this.logicalHeight = 1000;
        this.scale = 1;
        this.minScale = 0.15;
        this.offset = { x: 0, y: 0 };
        this.markers = new Map();
        this.history = [];
        this.rendering = false;
        this.isDraggingMarker = false; // Canvas-level guard to suppress modal on drop

        // AbortController automatically cleans up bound document event listeners
        this.abortController = new AbortController();
        activeCanvases.add(this);

        this.bindLivewireEvents();
        this.bindDragAndDrop();
        this.initDomCleanupObserver();
        this.render();
    }

    initDomCleanupObserver() {
        const observer = new MutationObserver((mutations) => {
            for (const mutation of mutations) {
                for (const removedNode of mutation.removedNodes) {
                    if (removedNode === this.element || removedNode.contains?.(this.element)) {
                        this.destroy();
                        observer.disconnect();
                        return;
                    }
                }
            }
        });

        observer.observe(this.element.parentElement || document.body, {
            childList: true,
            subtree: true,
        });
    }

    async render() {
        this.element.innerHTML = '';
        this.element.classList.add('blueprint-canvas');
        this.showLoading('Carregando planta...');

        this.scene = document.createElement('div');
        this.scene.className = 'absolute inset-0';
        this.element.appendChild(this.scene);

        this.surface = document.createElement('div');
        this.surface.className = 'absolute origin-center';
        this.scene.appendChild(this.surface);

        this.pdfCanvas = document.createElement('canvas');
        this.pdfCanvas.className = 'absolute inset-0 block';
        this.surface.appendChild(this.pdfCanvas);

        this.konvaContainer = document.createElement('div');
        this.konvaContainer.className = 'absolute inset-0';
        this.surface.appendChild(this.konvaContainer);

        this.stage = new Konva.Stage({ container: this.konvaContainer, width: 800, height: 500 });
        this.layer = new Konva.Layer();
        this.stage.add(this.layer);

        this.addControls();
        this.bindNavigation();

        try {
            await this.renderPdf();
            this.hideLoading();
        } catch (error) {
            console.error('Não foi possível carregar a planta PDF.', error);
            this.drawPdfPlaceholder();
            this.showLoading('Não foi possível carregar a planta.', true);
        } finally {
            this.drawMarkers();
        }
    }

    async renderPdf() {
        const url = this.element.dataset.pdfUrl;
        if (!url) {
            this.drawPdfPlaceholder();
            return;
        }

        const document = await pdfjsLib.getDocument({ url, withCredentials: true }).promise;
        const page = await document.getPage(1);
        const viewport = page.getViewport({ scale: 1 });
        this.logicalWidth = viewport.width;
        this.logicalHeight = viewport.height;

        // Native CSS size matches the PDF's natural logical dimensions for correct marker proportions
        const cssWidth = viewport.width;
        const cssHeight = viewport.height;

        // Render at high resolution (2x native) so zooming in stays razor-sharp on all screens
        const highResMultiplier = 2;
        const renderViewport = page.getViewport({ scale: highResMultiplier });

        this.setSurfaceSize(cssWidth, cssHeight, renderViewport.width, renderViewport.height);
        await page.render({ canvasContext: this.pdfCanvas.getContext('2d'), viewport: renderViewport }).promise;

        // Calculate fit scale and set viewport-aware zoom limits & initial scale
        const fitScale = Math.min(this.element.clientWidth / viewport.width, this.element.clientHeight / viewport.height);
        const isMobile = window.innerWidth < 768;

        if (isMobile) {
            this.minScale = 0.25; // Small screens can zoom out down to 25%
            this.scale = Math.max(fitScale, 0.60); // Small screens initial zoom set to 60%
        } else {
            this.minScale = 0.15; // Larger screens can zoom out down to 15%
            this.scale = Math.max(fitScale, 0.40); // Larger screens initial zoom set to 40%
        }

        this.applyTransform();
        this.updateZoomIndicator();
        this.updateMarkerScales();
    }

    setSurfaceSize(cssWidth, cssHeight, bitmapWidth = cssWidth, bitmapHeight = cssHeight) {
        this.pdfCanvas.width = bitmapWidth;
        this.pdfCanvas.height = bitmapHeight;
        this.pdfCanvas.style.width = `${cssWidth}px`;
        this.pdfCanvas.style.height = `${cssHeight}px`;
        this.surface.style.width = `${cssWidth}px`;
        this.surface.style.height = `${cssHeight}px`;
        this.surface.style.left = '50%';
        this.surface.style.top = '50%';
        this.surface.style.marginLeft = `${cssWidth / -2}px`;
        this.surface.style.marginTop = `${cssHeight / -2}px`;
        this.stage.size({ width: cssWidth, height: cssHeight });
        this.applyTransform();
    }

    drawPdfPlaceholder() {
        this.setSurfaceSize(800, 500);
        const context = this.pdfCanvas.getContext('2d');
        context.fillStyle = this.isDarkMode() ? '#27272a' : '#f4f4f5';
        context.fillRect(0, 0, 800, 500);
        context.fillStyle = this.isDarkMode() ? '#e4e4e7' : '#71717a';
        context.font = '16px sans-serif';
        context.fillText('Envie uma planta PDF para visualizar o andar.', 24, 40);
    }

    showLoading(message, error = false) {
        if (!this.loading) {
            this.loading = document.createElement('div');
            this.loading.className = 'absolute inset-0 z-10 flex items-center justify-center bg-zinc-100/80 p-4 dark:bg-zinc-900/80';
            this.loading.setAttribute('aria-live', 'polite');
            this.element.appendChild(this.loading);
        }

        this.loading.innerHTML = `<div class="rounded-lg border border-zinc-200 bg-white/95 px-4 py-3 text-sm text-zinc-700 shadow dark:border-zinc-700 dark:bg-zinc-900/95 dark:text-zinc-100"><span class="${error ? '' : 'inline-block animate-spin border-2 border-current border-t-transparent'} me-2 size-4 rounded-full align-[-3px]"></span>${message}</div>`;
        this.loading.hidden = false;
    }

    hideLoading() {
        if (this.loading) {
            this.loading.hidden = true;
        }
    }

    // Zoom-compensating marker scale: grows larger and more prominent when zoomed out below 100% (capped at 4.5x)
    // When scale >= 1.0 (>=100%), markerScale stays locked at 1.0 (crisp, normal size).
    // When scale < 1.0 (<100%), it smoothly grows up to a max cap of 4.5.
    // 0.8 = how fast/aggressively they grow (higher = grows faster)
    getMarkerScale() {
        return Math.min(4.5, Math.max(1.0, 1 / Math.pow(this.scale, 0.8)));
    }

    drawMarkers() {
        if (!this.layer) {
            return;
        }

        this.layer.destroyChildren();
        this.markers.clear();

        // Pass all required dimensions for boundary clamping and coordinate scaling
        const offsets = getCachedOverlapOffsets(
            this.positioned,
            65,
            this.logicalWidth,
            this.logicalHeight,
            this.stage.width(),
            this.stage.height()
        );

        const textColor = this.isDarkMode() ? '#f4f4f5' : '#18181b';
        const labelBackground = this.isDarkMode() ? 'rgba(24, 24, 27, 0.86)' : 'rgba(255, 255, 255, 0.86)';

        const stageWidth = this.stage.width();
        const stageHeight = this.stage.height();
        const buffer = 150;

        const markerScale = this.getMarkerScale();

        this.positioned.forEach((placement) => {
            // Pin position is exact (no offset applied to coordinates)
            const position = this.toCanvasPosition(placement);
            const options = {
                draggable: this.editor.editing,
                textColor,
                labelBackground,
                labelOffset: offsets.get(placement.id) || { x: 0, y: 0 }, // Pass overlap offset to labels
                onSelect: (item) => this.select(item),
                dragBoundFunc: function (pos) {
                    return {
                        x: Math.max(-buffer, Math.min(stageWidth + buffer, pos.x)),
                        y: Math.max(-buffer, Math.min(stageHeight + buffer, pos.y)),
                    };
                },
            };
            const markerGroup = placement.serialNumber
                ? createExtinguisherMarker(placement, position, options)
                : createPlacementMarker(placement, position, options);

            // Apply gradual zoom-compensating scale to the marker group
            markerGroup.scale({ x: markerScale, y: markerScale });

            if (this.editor.editing) {
                const originalPosition = { ...position };

                markerGroup.on('dragstart', () => {
                    this.isDraggingMarker = true;
                });

                markerGroup.on('dragend', (e) => {
                    // Keep drag guard active briefly during drop to swallow release clicks
                    setTimeout(() => {
                        this.isDraggingMarker = false;
                    }, 300);

                    const dropzone = document.querySelector('[data-unpositioned-dropzone]');
                    if (dropzone) {
                        const rect = dropzone.getBoundingClientRect();
                        const clientX = e.evt.clientX;
                        const clientY = e.evt.clientY;

                        if (
                            clientX >= rect.left &&
                            clientX <= rect.right &&
                            clientY >= rect.top &&
                            clientY <= rect.bottom
                        ) {
                            this.pushHistory(placement.id, placement.x, placement.y);

                            const wireId = this.element.closest('[wire\\:id]')?.getAttribute('wire:id');
                            const component = wireId && window.Livewire?.find(wireId);

                            if (component) {
                                component.$call('assignCoordinates', Number(placement.id), null, null);
                            }
                            return;
                        }
                    }

                    const rawPos = markerGroup.position();
                    const clampedX = Math.max(0, Math.min(stageWidth, rawPos.x));
                    const clampedY = Math.max(0, Math.min(stageHeight, rawPos.y));

                    markerGroup.position({ x: clampedX, y: clampedY });

                    this.pushHistory(placement.id, placement.x, placement.y);

                    const logicalPosition = this.toLogicalPosition({ x: clampedX, y: clampedY });
                    this.editor.requestPosition(placement, logicalPosition, markerGroup, originalPosition);
                });
            }

            this.markers.set(placement.id, markerGroup);
            this.layer.add(markerGroup);
        });

        // Sync search combobox placements list dynamically on every redraw
        const searchContainer = this.element.querySelector('[data-search-combobox]');
        if (searchContainer && searchContainer._searchData) {
            searchContainer._searchData.placements = [...this.positioned, ...this.unpositioned];
        }

        this.layer.draw();
    }

    // Tracks state across frames to avoid redundant redraws
    lastMarkerScale = null;
    isTicking = false;

    updateMarkerScales() {
        if (!this.layer) return;

        // Throttle execution using requestAnimationFrame for smooth 60 FPS zooming
        if (this.isTicking) return;
        this.isTicking = true;

        requestAnimationFrame(() => {
            const markerScale = this.getMarkerScale();

            // Only update nodes and trigger batchDraw if the scale value actually changed
            if (this.lastMarkerScale !== markerScale) {
                this.lastMarkerScale = markerScale;

                this.markers.forEach((markerGroup) => {
                    markerGroup.scale({ x: markerScale, y: markerScale });
                });

                this.layer.batchDraw();
            }

            this.isTicking = false;
        });
    }

    zoomToMarker(placementId) {
        const placement = [...this.positioned, ...this.unpositioned].find((p) => Number(p.id) === Number(placementId));
        if (!placement) return;

        if (placement.x === null || placement.y === null || placement.x === undefined) {
            console.warn('Este item ainda não está posicionado no mapa.');
            return;
        }

        // Ensure comfortable zoom level for viewing
        this.scale = Math.min(2.0, Math.max(1.0, this.scale));
        this.updateZoomIndicator();
        this.updateMarkerScales();

        const canvasPos = this.toCanvasPosition(placement);
        const containerWidth = this.element.clientWidth;
        const containerHeight = this.element.clientHeight;

        // Center the marker in the view container correctly based on current scale
        this.offset = {
            x: (containerWidth / 2) - (canvasPos.x * this.scale),
            y: (containerHeight / 2) - (canvasPos.y * this.scale),
        };

        this.applyTransform();

        // Pulse animation on the target marker
        const marker = this.markers.get(Number(placementId));
        if (marker) {
            const currentScaleX = marker.scaleX();
            const currentScaleY = marker.scaleY();
            const tween = new Konva.Tween({
                node: marker,
                duration: 0.3,
                scaleX: currentScaleX * 1.5,
                scaleY: currentScaleY * 1.5,
                easing: Konva.Easings.EaseInOut,
                onFinish: () => {
                    const reverseTween = new Konva.Tween({
                        node: marker,
                        duration: 0.3,
                        scaleX: currentScaleX,
                        scaleY: currentScaleY,
                        easing: Konva.Easings.EaseInOut,
                    });
                    reverseTween.play();
                },
            });
            tween.play();
        }
    }

    pushHistory(placementId, x, y) {
        this.history.push({ placementId, x, y });
        this.updateUndoButtonState();
    }

    updateUndoButtonState() {
        const undoBtn = this.element.querySelector('[data-blueprint-undo]');
        if (undoBtn) {
            undoBtn.disabled = this.history.length === 0;
        }
    }

    undo() {
        if (this.history.length === 0) return;
        const lastAction = this.history.pop();
        this.updateUndoButtonState();

        const wireId = this.element.closest('[wire\\:id]')?.getAttribute('wire:id');
        const component = wireId && window.Livewire?.find(wireId);

        if (component) {
            if (lastAction.x === null || lastAction.y === null || lastAction.x === undefined) {
                component.$call('assignCoordinates', Number(lastAction.placementId), null, null);
            } else {
                component.$call('persistPosition', lastAction.placementId, String(lastAction.x), String(lastAction.y));
            }
        }
    }

    toCanvasPosition(placement) {
        return {
            x: (Number(placement.x) / this.logicalWidth) * this.stage.width(),
            y: (Number(placement.y) / this.logicalHeight) * this.stage.height(),
        };
    }

    toLogicalPosition(position) {
        return {
            x: (position.x / this.stage.width()) * this.logicalWidth,
            y: (position.y / this.stage.height()) * this.logicalHeight,
        };
    }

    setEditing(editing) {
        this.drawMarkers();
        this.element.dataset.editing = editing ? 'true' : 'false';
    }

    persistPosition(placement, position) {
        const wireId = this.element.closest('[wire\\:id]')?.getAttribute('wire:id');
        const component = wireId && window.Livewire?.find(wireId);

        return component
            ? component.$call('persistPosition', placement.id, String(position.x), String(position.y))
            : Promise.reject(new Error('Componente Livewire não encontrado.'));
    }

    bindDragAndDrop() {
        if (!this.canEdit) {
            return;
        }

        this.element.closest('[wire\\:id]')?.addEventListener('dragstart', (e) => {
            const button = e.target.closest('[data-unpositioned-placement]');
            if (!button) return;

            if (!this.editor.editing) {
                e.preventDefault();
                return;
            }

            const placementId = button.dataset.unpositionedPlacement;
            e.dataTransfer.setData('text/plain', placementId);
        });

        this.element.addEventListener('dragover', (e) => e.preventDefault());
        this.element.addEventListener('drop', (e) => {
            e.preventDefault();
            if (!this.editor.editing) return;

            const placementId = e.dataTransfer.getData('text/plain');
            if (!placementId) return;

            const subCanvas = this.pdfCanvas;
            if (!subCanvas) return;
            const rect = subCanvas.getBoundingClientRect();

            if (
                e.clientX < rect.left ||
                e.clientX > rect.right ||
                e.clientY < rect.top ||
                e.clientY > rect.bottom
            ) {
                return;
            }

            const clickX = e.clientX - rect.left;
            const clickY = e.clientY - rect.top;

            const x = Math.max(0, Math.min(this.logicalWidth, (clickX / rect.width) * this.logicalWidth));
            const y = Math.max(0, Math.min(this.logicalHeight, (clickY / rect.height) * this.logicalHeight));

            const placement = [...this.positioned, ...this.unpositioned].find((item) => Number(item.id) === Number(placementId));
            if (placement) {
                this.pushHistory(placement.id, placement.x, placement.y);
            }

            const wireId = this.element.closest('[wire\\:id]')?.getAttribute('wire:id');
            const component = wireId && window.Livewire?.find(wireId);

            if (component) {
                component.$call('assignCoordinates', Number(placementId), x.toFixed(2), y.toFixed(2));
            }
        });
    }

    select(placement) {
        if (this.isDraggingMarker) {
            return;
        }
        const wireId = this.element.closest('[wire\\:id]')?.getAttribute('wire:id');
        const component = wireId && window.Livewire?.find(wireId);
        component?.$call('selectPlacement', placement.id);
    }

    // Canvas button interactions
    addControls() {
        const controls = document.createElement('div');
        controls.className = 'absolute end-3 top-3 z-10 flex flex-col items-end gap-2 max-w-[calc(100%-1.5rem)]';

        let editControlsHtml = '';
        if (this.canEdit) {
            editControlsHtml = `
                <button type="button" class="whitespace-nowrap rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-800 shadow ring-2 ring-amber-400/70 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100" data-blueprint-edit>Editar posições</button>
                <button type="button" class="whitespace-nowrap rounded-md border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-800 shadow dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 disabled:opacity-50 disabled:cursor-not-allowed" data-blueprint-undo disabled>Desfazer</button>
            `;
        }

        // Combine all placements for searchable list
        const allPlacements = [...this.positioned, ...this.unpositioned];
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
                        const list = this.placements && this.placements.length > 0 ? this.placements : [];
                        if (!this.search.trim()) return list;
                        const query = this.search.toLowerCase();
                        return list.filter(p =>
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
                x-init="$el._searchData = $data"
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
                                    $el.closest('[data-blueprint-canvas]')._blueprintCanvas?.zoomToMarker(item.id);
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

        this.element.appendChild(controls);

        // Store direct reference to canvas instance on element for Alpine access
        this.element._blueprintCanvas = this;

        if (this.canEdit) {
            controls.querySelector('[data-blueprint-edit]').addEventListener('click', () => {
                const editing = this.editor.toggle();
                controls.querySelector('[data-blueprint-edit]').textContent = editing ? 'Sair da edição' : 'Editar posições';
            });
            controls.querySelector('[data-blueprint-undo]').addEventListener('click', () => this.undo());
        }

        controls.querySelector('[data-blueprint-zoom-in]').addEventListener('click', () => this.zoom(1.15));
        controls.querySelector('[data-blueprint-zoom-out]').addEventListener('click', () => this.zoom(0.85));
    }

    updateZoomIndicator() {
        const indicator = this.element.querySelector('[data-zoom-indicator]');
        if (indicator) {
            indicator.textContent = `${Math.round(this.scale * 100)}%`;
        }
    }

    bindNavigation() {
        this.stage.on('pointerdown', (event) => {
            if (this.editor.editing || event.target !== this.stage) {
                return;
            }

            event.evt.preventDefault();
            const pointer = event.evt;
            this.panState = { startX: pointer.clientX, startY: pointer.clientY, offset: { ...this.offset } };
            this.element.classList.add('cursor-grabbing');
            document.documentElement.classList.add('blueprint-pan-active');
        });

        this.stage.on('pointermove', (event) => {
            if (!this.panState) {
                return;
            }

            event.evt.preventDefault();
            const pointer = event.evt;
            this.offset = {
                x: this.panState.offset.x + pointer.clientX - this.panState.startX,
                y: this.panState.offset.y + pointer.clientY - this.panState.startY,
            };
            this.applyTransform();
        });

        const stopPan = () => {
            this.panState = null;
            this.element.classList.remove('cursor-grabbing');
            document.documentElement.classList.remove('blueprint-pan-active');
        };

        this.stage.on('pointerup pointercancel pointerleave', stopPan);
        window.addEventListener('blur', stopPan);

        this.element.addEventListener('wheel', (event) => {
            // Allow normal scrolling if pointer is inside the search results dropdown list
            if (event.target.closest('.blueprint-search-dropdown')) {
                return;
            }
            event.preventDefault();
            this.zoom(event.deltaY < 0 ? 1.08 : 0.92);
        }, { passive: false });
    }

    zoom(factor) {
        // Cap maximum zoom at 200% (2.0) since 2x high-res rendering keeps text crisp up to this limit
        this.scale = Math.max(this.minScale || 0.15, Math.min(2.0, this.scale * factor));
        this.applyTransform();
        this.updateZoomIndicator();
        this.updateMarkerScales();
    }

    applyTransform() {
        if (this.surface) {
            this.surface.style.transform = `translate(${this.offset.x}px, ${this.offset.y}px) scale(${this.scale})`;
        }
    }

    isDarkMode() {
        return document.documentElement.classList.contains('dark') || window.matchMedia?.('(prefers-color-scheme: dark)').matches;
    }

    bindLivewireEvents() {
        const signal = this.abortController.signal;

        document.addEventListener('blueprint-updated', (event) => {
            const url = event.detail?.blueprintUrl;
            if (!url) {
                return;
            }

            try {
                clearOverlapCache();
            } catch (e) {
                console.warn('Could not clear overlap cache:', e);
            }

            this.element.dataset.pdfUrl = url;
            this.showLoading('Carregando planta...');
            this.renderPdf().then(() => this.hideLoading()).catch((error) => {
                console.error('Não foi possível atualizar a planta PDF.', error);
                this.drawPdfPlaceholder();
                this.showLoading('Não foi possível carregar a planta.', true);
            }).finally(() => this.drawMarkers());
        }, { signal });

        document.addEventListener('blueprint-position-persisted', (event) => {
            const { placementId, x, y } = event.detail ?? {};
            const placement = [...this.positioned, ...this.unpositioned].find((item) => Number(item.id) === Number(placementId));
            if (!placement) {
                return;
            }
            placement.x = x;
            placement.y = y;
            this.positioned = this.positioned.filter((item) => Number(item.id) !== Number(placementId));
            this.unpositioned = this.unpositioned.filter((item) => Number(item.id) !== Number(placementId));
            (x === null || y === null ? this.unpositioned : this.positioned).push(placement);
            this.drawMarkers();
        }, { signal });
    }

    // Call this when the component is unmounted or cleaned up
    destroy() {
        // Cancel global document listeners
        this.abortController.abort();

        // Clear overlap cache
        clearOverlapCache();

        // Destroy Konva stage to release canvas contexts & memory
        if (this.stage) {
            this.stage.destroy();
        }

        // Remove tracking reference
        activeCanvases.delete(this);
        delete this.element.dataset.blueprintReady;
    }
}

export function initializeBlueprintCanvases(root = document) {
    root.querySelectorAll('[data-blueprint-canvas]:not([data-blueprint-ready])').forEach((element) => {
        element.dataset.blueprintReady = 'true';
        new BlueprintCanvas(element);
    });
}

document.addEventListener('DOMContentLoaded', () => initializeBlueprintCanvases());
document.addEventListener('livewire:navigated', () => initializeBlueprintCanvases());

// Global hook for Livewire v4 SPA page navigation (`wire:navigate`)
document.addEventListener('livewire:navigating', () => {
    activeCanvases.forEach(canvas => canvas.destroy());
});
