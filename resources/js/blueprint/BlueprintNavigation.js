import Konva from 'konva';

export class BlueprintNavigation {
    constructor(canvas) {
        this.canvas = canvas;
    }

    bindNavigation() {
        this.canvas.stage.on('pointerdown', (event) => {
            if (this.canvas.editor.editing || event.target !== this.canvas.stage) {
                return;
            }

            event.evt.preventDefault();
            const pointer = event.evt;
            this.canvas.panState = { startX: pointer.clientX, startY: pointer.clientY, offset: { ...this.canvas.offset } };
            this.canvas.element.classList.add('cursor-grabbing');
            document.documentElement.classList.add('blueprint-pan-active');
        });

        this.canvas.stage.on('pointermove', (event) => {
            if (!this.canvas.panState) {
                return;
            }

            event.evt.preventDefault();
            const pointer = event.evt;
            this.canvas.offset = {
                x: this.canvas.panState.offset.x + pointer.clientX - this.canvas.panState.startX,
                y: this.canvas.panState.offset.y + pointer.clientY - this.canvas.panState.startY,
            };
            this.canvas.applyTransform();
        });

        const stopPan = () => {
            this.canvas.panState = null;
            this.canvas.element.classList.remove('cursor-grabbing');
            document.documentElement.classList.remove('blueprint-pan-active');
        };

        this.canvas.stage.on('pointerup pointercancel pointerleave', stopPan);
        window.addEventListener('blur', stopPan);

        this.canvas.element.addEventListener('wheel', (event) => {
            // Allow normal scrolling if pointer is inside the search results dropdown list
            if (event.target.closest('.blueprint-search-dropdown')) {
                return;
            }
            event.preventDefault();
            this.canvas.zoom(event.deltaY < 0 ? 1.08 : 0.92);
        }, { passive: false });
    }

    zoomToMarker(placementId) {
        const placement = [...this.canvas.positioned, ...this.canvas.unpositioned].find((p) => Number(p.id) === Number(placementId));
        if (!placement) return;

        if (placement.x === null || placement.y === null || placement.x === undefined) {
            this.focusUnpositionedPlacement(placementId);
            return;
        }

        // Set comfortable view scale (at least 100%)
        this.canvas.scale = Math.min(2.0, Math.max(1.0, this.canvas.scale));
        this.canvas.updateZoomIndicator();
        this.canvas.updateMarkerScales();

        const canvasPos = this.canvas.toCanvasPosition(placement);
        const elementRect = this.canvas.element.getBoundingClientRect();
        const viewportCenter = {
            x: elementRect.left + elementRect.width / 2,
            y: elementRect.top + elementRect.height / 2,
        };

        // Read the actual rendered stage origin after applying the selected zoom.
        // This accounts for the surface's CSS transform origin and centering.
        this.canvas.offset = { x: 0, y: 0 };
        this.canvas.applyTransform();
        const stageRect = this.canvas.stage.container().getBoundingClientRect();
        const markerCenter = {
            x: stageRect.left + canvasPos.x * this.canvas.scale,
            y: stageRect.top + canvasPos.y * this.canvas.scale,
        };

        this.canvas.offset = {
            x: viewportCenter.x - markerCenter.x,
            y: viewportCenter.y - markerCenter.y,
        };

        this.canvas.applyTransform();

        // Smooth pulse animation on the target marker
        const marker = this.canvas.markers.get(Number(placementId));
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

    focusUnpositionedPlacement(placementId) {
        const item = document.querySelector(`[data-unpositioned-placement="${Number(placementId)}"]`);
        if (!item) {
            console.warn('Não foi possível localizar o posicionamento pendente.');
            return;
        }

        document.querySelectorAll('[data-unpositioned-placement].blueprint-search-focus').forEach((element) => {
            element.classList.remove('blueprint-search-focus');
        });
        item.classList.add('blueprint-search-focus');
        item.scrollIntoView({ behavior: 'smooth', block: 'center' });
        window.setTimeout(() => item.classList.remove('blueprint-search-focus'), 1800);
    }
}
