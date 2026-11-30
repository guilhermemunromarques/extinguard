import Konva from 'konva';
import * as pdfjsLib from 'pdfjs-dist';
import pdfWorker from 'pdfjs-dist/build/pdf.worker.mjs?url';
import { createExtinguisherMarker } from './ExtinguisherMarker.js';
import { BlueprintEditor } from './BlueprintEditor.js';
import { getCachedOverlapOffsets, clearOverlapCache } from './overlap.js';
import { createPlacementMarker } from './PlacementMarker.js';
import { createBlueprintControls } from './BlueprintControls.js';
import { BlueprintNavigation } from './BlueprintNavigation.js';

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
        this.navigation = new BlueprintNavigation(this);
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

        createBlueprintControls(this);
        this.navigation.bindNavigation();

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

        this.layer.draw();
    }

    // Tracks state across frames to avoid redundant redraws
    lastMarkerScale = null;
    isTicking = false;

    updateMarkerScales() {
        if (!this.layer) return;

        // Throttle execution using requestAnimationFrame for smooth zooming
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
        this.navigation.zoomToMarker(placementId);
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

    // Cap maximum zoom at 200% (2.0) since 2x high-res rendering keeps text crisp up to this limit
    zoom(factor) {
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

    updateZoomIndicator() {
        const indicator = this.element.querySelector('[data-zoom-indicator]');
        if (indicator) {
            indicator.textContent = `${Math.round(this.scale * 100)}%`;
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

        document.addEventListener('blueprint-extinguishers-swapped', (event) => {
            const {
                sourcePlacementId,
                sourceSerialNumber,
                targetPlacementId,
                targetSerialNumber,
            } = event.detail ?? {};

            for (const placement of [...this.positioned, ...this.unpositioned]) {
                if (Number(placement.id) === Number(sourcePlacementId)) {
                    placement.serialNumber = sourceSerialNumber;
                }
                if (Number(placement.id) === Number(targetPlacementId)) {
                    placement.serialNumber = targetSerialNumber;
                }
            }

            this.drawMarkers();
        }, { signal });

        document.addEventListener('blueprint-extinguisher-assigned', (event) => {
            const { placementId, serialNumber } = event.detail ?? {};

            for (const placement of [...this.positioned, ...this.unpositioned]) {
                if (Number(placement.id) === Number(placementId)) {
                    placement.serialNumber = serialNumber;
                }
            }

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
