export class BlueprintEditor {
    constructor(canvas) {
        this.canvas = canvas;
        this.editing = false;
    }

    toggle() {
        this.editing = !this.editing;
        this.canvas.setEditing(this.editing);
        return this.editing;
    }

    requestPosition(placement, position, marker, originalPosition) {
        this.pendingPosition = { placement, position, marker, originalPosition };
        this.showConfirmation();
    }

    showConfirmation() {
        if (this.modal) {
            return;
        }

        this.modal = document.createElement('div');
        this.modal.className = 'absolute inset-0 z-20 flex items-center justify-center bg-black/20 p-4';
        this.modal.innerHTML = `
            <div class="w-full max-w-xs rounded-lg border border-zinc-200 bg-white p-4 text-zinc-900 shadow-xl dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100" role="dialog" aria-modal="true" aria-labelledby="blueprint-confirm-title">
                <h2 id="blueprint-confirm-title" class="text-sm font-semibold">Confirmar nova posição?</h2>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">A posição física será atualizada após a confirmação.</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-zinc-300 px-3 py-2 text-sm text-zinc-700 hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800" data-blueprint-cancel>Cancelar</button>
                    <button type="button" class="rounded-md bg-blue-600 px-3 py-2 text-sm font-medium text-white hover:bg-blue-500" data-blueprint-confirm>Confirmar</button>
                </div>
            </div>
        `;
        this.canvas.element.appendChild(this.modal);
        this.modal.querySelector('[data-blueprint-cancel]').addEventListener('click', () => this.cancel());
        this.modal.querySelector('[data-blueprint-confirm]').addEventListener('click', () => this.confirm());
        this.modal.querySelector('[data-blueprint-confirm]').focus();
    }

    confirm() {
        const pending = this.pendingPosition;
        this.closeModal();

        Promise.resolve(this.canvas.persistPosition(pending.placement, pending.position))
            .catch(() => this.restorePendingPosition(pending));
    }

    cancel() {
        this.restorePendingPosition(this.pendingPosition);
        this.closeModal();
    }

    restorePendingPosition(pending) {
        pending?.marker.position(pending.originalPosition);
        this.canvas.layer?.batchDraw();
    }

    closeModal() {
        this.modal?.remove();
        this.modal = null;
        this.pendingPosition = null;
    }
}
