<?php

use App\Actions\SwapExtinguishers;
use App\Actions\AssignExtinguisherToPlacement;
use App\Data\Blueprint\PlacementPositionData;
use App\Models\Blueprint;
use App\Models\Extinguisher;
use App\Models\Floor;
use App\Models\Placement;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Planta do andar')] class extends Component {
    use WithFileUploads;

    public Floor $floor;
    public ?Blueprint $blueprint = null;
    public string $blueprintName = '';
    public $blueprintFile;
    public ?int $selectedPlacementId = null;
    public ?int $swapTargetPlacementId = null;
    public string $swapPlacementSearch = '';
    public bool $showSwapConfirmation = false;
    public ?int $assignmentExtinguisherId = null;
    public string $assignmentExtinguisherSearch = '';
    public bool $showAssignmentConfirmation = false;

    public array $originalValues = [];

    public function mount(Floor $floor): void
    {
        Gate::authorize('view', $floor);
        Gate::authorize('viewAny', Blueprint::class);
        $this->floor = $floor->load('building');
        $this->blueprint = Blueprint::query()->where('floor_id', $floor->id)->latest('version')->first();
        $this->blueprintName = $this->blueprint?->name ?? '';

        $this->originalValues = [
            'blueprintName' => $this->blueprintName,
        ];
    }

    public function isModified(string $field): bool
    {
        if ($this->blueprint === null || ! $this->blueprint->exists) {
            return false;
        }

        $currentValue = (string) ($this->{$field} ?? '');
        $originalValue = (string) ($this->originalValues[$field] ?? '');

        return $currentValue !== $originalValue;
    }

    public function uploadBlueprint(): void
    {
        Gate::authorize($this->blueprint ? 'update' : 'create', $this->blueprint ?? Blueprint::class);

        $isUpdating = $this->blueprint !== null && $this->blueprint->exists;

        $validated = $this->validate([
            'blueprintName' => ['required', 'string', 'max:255'],
            'blueprintFile' => [$isUpdating ? 'nullable' : 'required', 'file', 'mimes:pdf', 'max:20480'],
        ], [
            'blueprintName.required' => 'O campo nome da planta é obrigatório.',
            'blueprintName.max' => 'O nome da planta não pode ultrapassar 255 caracteres.',
            'blueprintFile.required' => 'O arquivo PDF da planta é obrigatório.',
            'blueprintFile.mimes' => 'A planta deve ser um arquivo PDF.',
            'blueprintFile.max' => 'A planta não pode ultrapassar 20 MB.',
        ]);

        $blueprint = $this->blueprint ?? new Blueprint();
        $blueprint->fill([
            'floor_id' => $this->floor->id,
            'name' => $validated['blueprintName'],
            'file_type' => 'pdf',
            'version' => $blueprint->exists ? $blueprint->version + 1 : 1,
        ]);
        $blueprint->save();

        if ($this->blueprintFile) {
            $blueprint->clearMediaCollection('blueprint');
            $blueprint->addMedia($this->blueprintFile->getRealPath())
                ->usingFileName($this->blueprintFile->getClientOriginalName())
                ->toMediaCollection('blueprint');
        }

        $this->blueprint = $blueprint->fresh();
        $this->blueprintFile = null;

        $this->originalValues = [
            'blueprintName' => $this->blueprintName,
        ];

        session()->flash('status', 'Planta atualizada.');
        $this->dispatch('blueprint-updated', blueprintUrl: route('blueprints.file', $blueprint));
    }

    public function selectPlacement(int $placementId): void
    {
        $placement = Placement::query()->where('floor_id', $this->floor->id)->findOrFail($placementId);
        Gate::authorize('view', $placement);
        $this->selectedPlacementId = $placement->id;
    }

    public function clearSelection(): void
    {
        $this->selectedPlacementId = null;
        $this->swapTargetPlacementId = null;
        $this->swapPlacementSearch = '';
        $this->assignmentExtinguisherId = null;
        $this->assignmentExtinguisherSearch = '';
        $this->showAssignmentConfirmation = false;
    }

    public function getSwapPlacementResultsProperty()
    {
        if ($this->selectedPlacementId === null) {
            return collect();
        }

        return Placement::query()
            ->with(['floor.building', 'extinguisher'])
            ->where('placements.id', '!=', $this->selectedPlacementId)
            ->whereHas('extinguisher', fn ($query) => $query->where('status', 'active'))
            ->when($this->swapPlacementSearch !== '', function ($query): void {
                $search = "%{$this->swapPlacementSearch}%";
                $query->where(function ($query) use ($search): void {
                    $query->where('code', 'like', $search);
                });
            })
            ->orderBy('code')
            ->limit(5)
            ->get();
    }

    public function getAssignmentExtinguisherResultsProperty()
    {
        return Extinguisher::query()
            ->whereNull('placement_id')
            ->when($this->assignmentExtinguisherSearch !== '', fn ($query) => $query->where('serial_number', 'like', "%{$this->assignmentExtinguisherSearch}%"))
            ->orderBy('serial_number')
            ->limit(5)
            ->get();
    }

    public function requestSwapConfirmation(): void
    {
        $this->validate([
            'selectedPlacementId' => ['required', 'integer'],
            'swapTargetPlacementId' => ['required', 'integer', 'different:selectedPlacementId'],
        ], [
            'selectedPlacementId.required' => 'Selecione uma posição ocupada.',
            'swapTargetPlacementId.required' => 'Selecione a posição de destino.',
            'swapTargetPlacementId.different' => 'Selecione uma posição diferente da atual.',
        ]);

        $this->showSwapConfirmation = true;
    }

    public function swapExtinguishers(SwapExtinguishers $swap): void
    {
        $this->validate([
            'selectedPlacementId' => ['required', 'integer'],
            'swapTargetPlacementId' => ['required', 'integer', 'different:selectedPlacementId'],
        ]);

        $source = Placement::query()->findOrFail($this->selectedPlacementId);
        $target = Placement::query()->findOrFail($this->swapTargetPlacementId);
        Gate::authorize('assignExtinguisher', $source);
        $swap->execute($source, $target);

        $source->refresh()->load('extinguisher');
        $target->refresh()->load('extinguisher');
        $this->dispatch(
            'blueprint-extinguishers-swapped',
            sourcePlacementId: $source->id,
            sourceSerialNumber: $source->extinguisher?->serial_number,
            targetPlacementId: $target->id,
            targetSerialNumber: $target->extinguisher?->serial_number,
        );
        $this->swapTargetPlacementId = null;
        $this->swapPlacementSearch = '';
        $this->showSwapConfirmation = false;
        session()->flash('status', 'Extintores trocados com sucesso.');
    }

    public function cancelSwapConfirmation(): void
    {
        $this->showSwapConfirmation = false;
    }

    public function requestAssignmentConfirmation(): void
    {
        $this->validate([
            'selectedPlacementId' => ['required', 'integer'],
            'assignmentExtinguisherId' => ['required', 'integer', 'exists:extinguishers,id'],
        ], [
            'selectedPlacementId.required' => 'Selecione uma posição sem equipamento.',
            'assignmentExtinguisherId.required' => 'Selecione um extintor.',
        ]);

        $this->showAssignmentConfirmation = true;
    }

    public function assignExtinguisher(AssignExtinguisherToPlacement $assignment): void
    {
        $this->validate([
            'selectedPlacementId' => ['required', 'integer'],
            'assignmentExtinguisherId' => ['required', 'integer', 'exists:extinguishers,id'],
        ]);

        $placement = Placement::query()->findOrFail($this->selectedPlacementId);
        $extinguisher = Extinguisher::query()->findOrFail($this->assignmentExtinguisherId);
        $assignment->execute($placement, $extinguisher);

        $this->dispatch('blueprint-extinguisher-assigned', placementId: $placement->id, serialNumber: $extinguisher->serial_number);
        $this->assignmentExtinguisherId = null;
        $this->assignmentExtinguisherSearch = '';
        $this->showAssignmentConfirmation = false;
        session()->flash('status', 'Extintor atribuído com sucesso.');
    }

    public function cancelAssignmentConfirmation(): void
    {
        $this->showAssignmentConfirmation = false;
    }

    public function assignCoordinates(int $placementId, ?string $x = null, ?string $y = null): void
    {
        $placement = Placement::query()->where('floor_id', $this->floor->id)->findOrFail($placementId);
        Gate::authorize('update', $placement);

        if ($x !== null && $y !== null) {
            $validated = Validator::make(
                ['x' => $x, 'y' => $y],
                ['x' => ['required', 'numeric'], 'y' => ['required', 'numeric']],
            )->validate();

            $x = $validated['x'];
            $y = $validated['y'];
        } else {
            $x = null;
            $y = null;
        }

        $placement->update([
            'x' => $x,
            'y' => $y,
        ]);

        // $this->selectedPlacementId = $placement->id; // Commented so dragging doesn't trigger the modal
        $this->dispatch('blueprint-position-persisted', placementId: $placementId, x: $x, y: $y);
    }

    public function persistPosition(int $placementId, string $x, string $y): void
    {
        $placement = Placement::query()->where('floor_id', $this->floor->id)->findOrFail($placementId);
        Gate::authorize('update', $placement);

        $validated = Validator::make(
            ['x' => $x, 'y' => $y],
            ['x' => ['required', 'numeric'], 'y' => ['required', 'numeric']],
        )->validate();

        $placement->update([
            'x' => $validated['x'],
            'y' => $validated['y'],
        ]);
        $this->dispatch('blueprint-position-persisted', placementId: $placementId, x: $validated['x'], y: $validated['y']);
    }

    public function render()
    {
        $placements = Placement::query()
            ->with(['extinguisher', 'floor'])
            ->where('floor_id', $this->floor->id)
            ->get();

        $toPositionData = fn (Placement $placement): array => (new PlacementPositionData(
            id: $placement->id,
            uuid: $placement->uuid,
            code: $placement->code,
            x: $placement->x,
            y: $placement->y,
            serialNumber: $placement->extinguisher?->serial_number,
            status: $placement->extinguisher?->status?->value,
        ))->toArray();

        return $this->view([
            // NULL means no physical blueprint position; zero is the valid blueprint origin.
            'positionedPlacements' => $placements->filter(fn (Placement $placement): bool => $placement->x !== null && $placement->y !== null)->map($toPositionData)->values()->all(),
            'unpositionedPlacements' => $placements->filter(fn (Placement $placement): bool => $placement->x === null || $placement->y === null)->map($toPositionData)->values()->all(),
            'selectedPlacement' => $this->selectedPlacementId === null ? null : $placements->firstWhere('id', $this->selectedPlacementId),
            'blueprintUrl' => $this->blueprint?->exists ? route('blueprints.file', $this->blueprint) : null,
            'canEditPositions' => auth()->user()->can('placements.update'),
            'canManageBlueprint' => auth()->user()->can($this->blueprint ? 'blueprints.update' : 'blueprints.create'),
            'canSwapExtinguishers' => auth()->user()->can('placements.assign_extinguisher'),
            'swapPlacementResults' => $this->swapPlacementResults,
            'assignmentExtinguisherResults' => $this->assignmentExtinguisherResults,
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">Planta: {{ $floor->building->name }} / {{ $floor->name }}</flux:heading>
            <flux:text>Visualize e posicione os equipamentos do andar.</flux:text>
        </div>
        <flux:button href="{{ route('floors.management') }}" wire:navigate>Voltar para andares</flux:button>
    </div>

    @if (session('status'))
        <flux:callout variant="success">{{ session('status') }}</flux:callout>
    @endif

    {{-- Map & Side Panel Grid --}}
    <div class="grid gap-6 items-start {{ $canEditPositions ? 'xl:grid-cols-[minmax(0,1fr)_20rem]' : '' }}">
        <div class="flex flex-col gap-3">
            <div class="relative min-h-136">
                <div
                    class="blueprint-canvas relative min-h-136 touch-none overflow-hidden overscroll-contain rounded-xl border border-zinc-200 bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900"
                    data-blueprint-canvas
                    data-pdf-url="{{ $blueprintUrl }}"
                    data-positioned="{{ json_encode($positionedPlacements, JSON_THROW_ON_ERROR) }}"
                    data-unpositioned="{{ json_encode($unpositionedPlacements, JSON_THROW_ON_ERROR) }}"
                    data-can-edit="{{ $canEditPositions ? 'true' : 'false' }}"
                    wire:ignore
                ></div>

                @if ($selectedPlacement)
                    <div class="absolute inset-0 z-30 flex items-center justify-center bg-black/20 p-4" role="dialog" aria-modal="true" aria-label="Detalhes do posicionamento">
                        <div class="w-full max-w-sm rounded-xl border border-zinc-200 bg-white p-5 text-zinc-900 shadow-2xl dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <flux:heading size="lg">Detalhes</flux:heading>
                                </div>
                                <flux:button variant="subtle" icon="x-mark" wire:click="clearSelection" aria-label="Fechar detalhes" />
                            </div>
                            <div class="mt-4 flex flex-col gap-2 text-sm">
                                <flux:text class="text-zinc-600 dark:text-zinc-300"><strong>Código:</strong> {{ $selectedPlacement->code }}</flux:text>
                                <flux:text class="text-zinc-600 dark:text-zinc-300"><strong>Extintor:</strong> {{ $selectedPlacement->extinguisher?->serial_number ?: 'Sem equipamento' }}</flux:text>
                                <flux:text class="text-zinc-600 dark:text-zinc-300"><strong>Tipo:</strong> {{ optional($selectedPlacement->extinguisher?->type)->name ?? '—' }}</flux:text>
                                <flux:text class="text-zinc-600 dark:text-zinc-300"><strong>Coordenadas:</strong> {{ $selectedPlacement->x ?? '—' }}, {{ $selectedPlacement->y ?? '—' }}</flux:text>
                            </div>
                            @if ($selectedPlacement->extinguisher)
                                @if ($canSwapExtinguishers)
                                    <div class="relative mt-5" x-data="{ open: false, highlightedIndex: -1 }" @click.away="open = false">
                                        <flux:field>
                                            <flux:label>Trocar com a posição</flux:label>
                                            <flux:input
                                                wire:model.live.debounce.500ms="swapPlacementSearch"
                                                @focus="open = true"
                                                @keydown.escape="open = false"
                                                placeholder="Buscar código da posição"
                                                icon="magnifying-glass"
                                            />
                                            <flux:error name="swapTargetPlacementId" />
                                        </flux:field>
                                        <div x-show="open" class="absolute z-50 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                                            @forelse ($swapPlacementResults as $index => $targetPlacement)
                                                <button
                                                    type="button"
                                                    wire:click="$set('swapTargetPlacementId', {{ $targetPlacement->id }}); $set('swapPlacementSearch', '{{ $targetPlacement->code }}'); open = false;"
                                                    class="flex w-full flex-col px-3 py-2 text-left text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800"
                                                >
                                                    <span class="font-medium">{{ $targetPlacement->code }}</span>
                                                    <span class="text-xs text-zinc-600 dark:text-zinc-300">{{ $targetPlacement->extinguisher->serial_number }}</span>
                                                </button>
                                            @empty
                                                <div class="px-3 py-2 text-sm text-zinc-600 dark:text-zinc-300">Nenhuma posição ocupada encontrada.</div>
                                            @endforelse
                                        </div>
                                    </div>
                                    <flux:button class="mt-3 w-full" variant="filled" icon="arrow-path" wire:click="requestSwapConfirmation">
                                        Trocar extintores
                                    </flux:button>
                                @endif
                                <flux:button class="mt-5 w-full" variant="primary" icon="clipboard-document-check" :href="route('inspections.index', ['extinguisher' => $selectedPlacement->extinguisher->id])" wire:navigate>
                                    Iniciar inspeção
                                </flux:button>
                            @else
                                @if ($canSwapExtinguishers)
                                    <div class="relative mt-5" x-data="{ open: false, highlightedIndex: -1 }" @click.away="open = false">
                                        <flux:field>
                                            <flux:label>Atribuir extintor</flux:label>
                                            <flux:input
                                                wire:model.live.debounce.500ms="assignmentExtinguisherSearch"
                                                @focus="open = true"
                                                @keydown.escape="open = false"
                                                placeholder="Buscar número de casco"
                                                icon="magnifying-glass"
                                            />
                                            <flux:error name="assignmentExtinguisherId" />
                                        </flux:field>
                                        <div x-show="open" class="absolute z-50 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                                            @forelse ($assignmentExtinguisherResults as $extinguisher)
                                                <button
                                                    type="button"
                                                    wire:click="$set('assignmentExtinguisherId', {{ $extinguisher->id }}); $set('assignmentExtinguisherSearch', '{{ $extinguisher->serial_number }}'); open = false;"
                                                    class="flex w-full flex-col px-3 py-2 text-left text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800"
                                                >
                                                    <span class="font-medium">{{ $extinguisher->serial_number }}</span>
                                                    <span class="text-xs text-zinc-600 dark:text-zinc-300">{{ $extinguisher->type?->name ?: 'Sem tipo' }}</span>
                                                </button>
                                            @empty
                                                <div class="px-3 py-2 text-sm text-zinc-600 dark:text-zinc-300">Nenhum extintor sem posição encontrado.</div>
                                            @endforelse
                                        </div>
                                    </div>
                                    <flux:button class="mt-3 w-full" variant="primary" icon="arrow-right-circle" wire:click="requestAssignmentConfirmation">
                                        Atribuir extintor
                                    </flux:button>
                                @endif
                            @endif
                        </div>

                        <flux:modal wire:model="showSwapConfirmation" class="space-y-6">
                            <div>
                                <flux:heading size="lg">Confirmar troca de extintores</flux:heading>
                                <flux:text class="mt-2">Confirma a troca dos extintores entre estas posições?</flux:text>
                            </div>

                            <div class="flex justify-end gap-3">
                                <flux:button variant="filled" wire:click="cancelSwapConfirmation">Cancelar</flux:button>
                                <flux:button variant="primary" wire:click="swapExtinguishers">Confirmar troca</flux:button>
                            </div>
                        </flux:modal>

                        <flux:modal wire:model="showAssignmentConfirmation" class="space-y-6">
                            <div>
                                <flux:heading size="lg">Confirmar atribuição</flux:heading>
                                <flux:text class="mt-2">Confirma a atribuição deste extintor ao posicionamento?</flux:text>
                            </div>

                            <div class="flex justify-end gap-3">
                                <flux:button variant="filled" wire:click="cancelAssignmentConfirmation">Cancelar</flux:button>
                                <flux:button variant="primary" wire:click="assignExtinguisher">Confirmar atribuição</flux:button>
                            </div>
                        </flux:modal>
                    </div>
                @endif
            </div>

            <div class="flex flex-wrap gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                @if ($canEditPositions)<span>• Arraste os itens para o canvas para posicioná-los ou para a lista de pendentes para removê-los</span>@endif
            </div>
        </div>

            <aside class="flex flex-col h-full">
                <flux:card data-unpositioned-dropzone class="flex flex-col h-full min-h-136 max-h-136">
                    <flux:heading size="lg">Posicionamentos pendentes</flux:heading>
                    <flux:text size="sm" class="text-amber-600 dark:text-amber-400 font-medium mb-3">Arraste para o canvas para posicionar, ou solte aqui para remover.</flux:text>

                    {{-- Scrollable container that fills available card height and scrolls internally --}}
                    <div class="flex flex-col gap-2 overflow-y-auto pr-1 flex-1 min-h-0">
                        @forelse ($unpositionedPlacements as $placement)
                            <button
                                type="button"
                                class="rounded-lg border border-zinc-200 px-3 py-2 text-left text-sm hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800 {{ $canEditPositions ? 'cursor-grab active:cursor-grabbing' : '' }}"
                                data-unpositioned-placement="{{ $placement['id'] }}"
                                @if ($canEditPositions) draggable="true" @endif
                            >
                                <span class="font-medium">{{ $placement['code'] }}</span>
                                <span class="block text-zinc-600 dark:text-zinc-300">{{ $placement['serialNumber'] ?: 'Sem equipamento' }}</span>
                            </button>
                        @empty
                            <flux:text>Nenhum posicionamento pendente.</flux:text>
                        @endforelse
                    </div>
                </flux:card>
            </aside>
    </div>

    {{-- Blueprint Management Form --}}
    @if ($canManageBlueprint)
        <flux:card>
            <div x-data="{ open: false }">
                <div class="flex items-center justify-between md:hidden">
                    <div>
                        <flux:heading size="lg">{{ $blueprint ? 'Gerenciar planta' : 'Enviar planta' }}</flux:heading>
                        <flux:text size="sm">Toque para expandir as opções</flux:text>
                    </div>
                    <flux:button variant="subtle" x-on:click="open = !open">
                        <span x-text="open ? 'Recolher' : 'Expandir'"></span>
                    </flux:button>
                </div>

                <form
                    wire:submit="uploadBlueprint"
                    class="mt-4 grid gap-4 md:mt-0 md:grid-cols-3 md:items-start items-start"
                    :class="{ 'hidden md:grid': !open }"
                >
                    <flux:field>
                        <flux:label>Nome da planta</flux:label>
                        <flux:input
                            wire:model.live.debounce.500ms="blueprintName"
                            placeholder="Planta do térreo"
                            required
                            input:class="{{ $this->isModified('blueprintName') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                        />
                        <flux:error name="blueprintName" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Arquivo PDF</flux:label>
                        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                            <label class="cursor-pointer inline-flex items-center justify-center rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-700 shadow-sm hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700 transition-colors">
                                <span>Selecionar PDF</span>
                                <input wire:model="blueprintFile" type="file" accept="application/pdf" class="sr-only" />
                            </label>
                            <span class="text-sm font-medium text-amber-600 dark:text-amber-400 truncate max-w-xs">
                                @if ($blueprintFile)
                                    {{ is_object($blueprintFile) ? $blueprintFile->getClientOriginalName() : 'PDF selecionado' }}
                                @else
                                    Nenhum arquivo selecionado
                                @endif
                            </span>
                        </div>
                        <flux:error name="blueprintFile" />
                    </flux:field>

                    <div class="pt-0 md:pt-6.5">
                        <flux:button variant="primary" type="submit" class="w-full">
                            {{ $blueprint ? 'Atualizar planta' : 'Enviar planta' }}
                        </flux:button>
                    </div>
                </form>
            </div>
        </flux:card>
    @endif
</div>
