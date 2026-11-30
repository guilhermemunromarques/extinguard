<?php

use App\Models\Building;
use App\Models\Extinguisher;
use App\Models\Floor;
use App\Models\Placement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Posicionamentos')] class extends Component {
    use WithPagination;

    public string $search = '';
    public string $buildingFilter = '';
    public string $floorFilter = '';
    public string $equipmentFilter = '';
    public bool $showForm = false;
    public bool $showFilters = false;
    public ?int $editingPlacementId = null;
    public string $code = '';
    public string $floor_id = '';
    public ?string $x = null;
    public ?string $y = null;
    public ?string $location_description = null;
    public ?string $extinguisher_id = null;
    public string $extinguisherSearch = '';

    public bool $showDeleteModal = false;
    public ?int $placementToDeleteId = null;
    public ?Placement $selectedPlacement = null;
    public bool $showPlacementModal = false;

    public array $originalValues = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Placement::class);
    }

    public function toggleFilters(): void
    {
        $this->showFilters = ! $this->showFilters;
    }

    public function getActiveFilterCountProperty(): int
    {
        return collect([
            $this->buildingFilter,
            $this->floorFilter,
            $this->equipmentFilter,
        ])->filter()->count();
    }

    // Computed property for server-side searchable extinguishers
    public function getExtinguisherResultsProperty()
    {
        if (strlen($this->extinguisherSearch) < 2) {
            return Extinguisher::query()
                ->with(['type', 'brand'])
                ->where(function ($query) {
                    $query->whereDoesntHave('placement');
                    if ($this->editingPlacementId !== null) {
                        $query->orWhereHas('placement', fn ($q) => $q->whereKey($this->editingPlacementId));
                    }
                })
                ->limit(15)
                ->orderBy('serial_number')
                ->get();
        }

        return Extinguisher::query()
            ->with(['type', 'brand'])
            ->where(function ($query) {
                $query->whereDoesntHave('placement');
                if ($this->editingPlacementId !== null) {
                    $query->orWhereHas('placement', fn ($q) => $q->whereKey($this->editingPlacementId));
                }
            })
            ->where('serial_number', 'like', "%{$this->extinguisherSearch}%")
            ->limit(20)
            ->get();
    }

    public function updatedSearch(): void { $this->resetPage(); }
    public function updatedBuildingFilter(): void { $this->floorFilter = ''; $this->resetPage(); }
    public function updatedFloorFilter(): void { $this->resetPage(); }
    public function updatedEquipmentFilter(): void { $this->resetPage(); }

    public function createPlacement(): void
    {
        Gate::authorize('create', Placement::class);
        $this->resetForm();
        $this->showForm = true;
    }

    public function editPlacement(int $placementId): void
    {
        $placement = Placement::findOrFail($placementId);
        Gate::authorize('update', $placement);
        $this->showPlacementModal = false;
        $this->editingPlacementId = $placement->id;
        $this->code = $placement->code;
        $this->floor_id = (string) $placement->floor_id;
        $this->x = $placement->x === null ? null : (string) $placement->x;
        $this->y = $placement->y === null ? null : (string) $placement->y;
        $this->location_description = $placement->location_description;
        $this->extinguisher_id = $placement->extinguisher?->id === null ? null : (string) $placement->extinguisher->id;
        $this->extinguisherSearch = $placement->extinguisher?->serial_number ?? '';

        $this->originalValues = [
            'code' => $this->code,
            'floor_id' => $this->floor_id,
            'x' => $this->x,
            'y' => $this->y,
            'location_description' => $this->location_description,
            'extinguisher_id' => $this->extinguisher_id,
        ];

        $this->showForm = true;
    }

    public function viewPlacement(int $placementId): void
    {
        $placement = Placement::findOrFail($placementId);
        Gate::authorize('view', $placement);

        $this->selectedPlacement = $placement->loadMissing(['floor.building', 'extinguisher']);
        $this->showPlacementModal = true;
    }

    public function closePlacementModal(): void
    {
        $this->selectedPlacement = null;
        $this->showPlacementModal = false;
    }

    public function isModified(string $field): bool
    {
        if ($this->editingPlacementId === null) {
            return false;
        }

        $currentValue = (string) ($this->{$field} ?? '');
        $originalValue = (string) ($this->originalValues[$field] ?? '');

        return $currentValue !== $originalValue;
    }

    public function savePlacement(): void
    {
        $isCreating = $this->editingPlacementId === null;
        $placement = $isCreating ? new Placement() : Placement::findOrFail($this->editingPlacementId);
        Gate::authorize($isCreating ? 'create' : 'update', $isCreating ? Placement::class : $placement);

        $canAssign = auth()->user()->can('placements.assign_extinguisher');
        $rules = [
            'code' => ['required', 'string', 'max:255', Rule::unique('placements', 'code')->ignore($placement->id)],
            'floor_id' => ['required', 'integer', 'exists:floors,id'],
            'x' => ['nullable', 'numeric'],
            'y' => ['nullable', 'numeric'],
            'location_description' => ['nullable', 'string', 'max:255'],
        ];
        if ($canAssign) {
            $rules['extinguisher_id'] = ['nullable', 'integer', 'exists:extinguishers,id'];
        }

        $validated = $this->validate($rules);

        // Convert empty strings to null so Eloquent decimal casts don't throw an error
        $validated['x'] = ($validated['x'] ?? null) !== '' ? $validated['x'] : null;
        $validated['y'] = ($validated['y'] ?? null) !== '' ? $validated['y'] : null;
        $validated['location_description'] = ($validated['location_description'] ?? null) !== '' ? $validated['location_description'] : null;
        if (isset($validated['extinguisher_id'])) {
            $validated['extinguisher_id'] = $validated['extinguisher_id'] !== '' ? $validated['extinguisher_id'] : null;
        }

        if ($canAssign) {
            $selectedExtinguisher = ($validated['extinguisher_id'] ?? null) === null ? null : Extinguisher::find($validated['extinguisher_id']);
            if ($selectedExtinguisher?->placement_id !== null && $selectedExtinguisher->placement_id !== $placement->id) {
                $this->addError('extinguisher_id', 'Este extintor já está atribuído a outro posicionamento.');
                return;
            }
        }

        DB::transaction(function () use ($placement, $validated, $canAssign): void {
            $oldExtinguisher = $placement->extinguisher()->first();
            $placement->fill(collect($validated)->except('extinguisher_id')->all());
            $placement->save();

            if (! $canAssign) {
                return;
            }

            if ($oldExtinguisher !== null && (string) $oldExtinguisher->id !== (string) ($validated['extinguisher_id'] ?? '')) {
                $oldExtinguisher->update(['placement_id' => null]);
            }
            if (($validated['extinguisher_id'] ?? null) !== null) {
                Extinguisher::query()->whereKey($validated['extinguisher_id'])->update(['placement_id' => $placement->id]);
            }
        });

        session()->flash('status', $isCreating ? 'Posicionamento criado.' : 'Posicionamento atualizado.');
        $this->resetForm();
    }

    public function confirmDelete(int $placementId): void
    {
        $placement = Placement::findOrFail($placementId);
        Gate::authorize('delete', $placement);

        $this->showPlacementModal = false;
        $this->placementToDeleteId = $placement->id;
        $this->showDeleteModal = true;
    }

    public function deletePlacement(): void
    {
        if (!$this->placementToDeleteId) {
            return;
        }

        $placement = Placement::findOrFail($this->placementToDeleteId);
        Gate::authorize('delete', $placement);

        if ($placement->extinguisher()->exists()) {
            session()->flash('error', 'Não é possível excluir um posicionamento com extintor atribuído.');
            $this->showDeleteModal = false;
            $this->placementToDeleteId = null;
            return;
        }

        $placement->delete();

        $this->showDeleteModal = false;
        $this->placementToDeleteId = null;

        session()->flash('status', 'Posicionamento excluído.');
    }

    public function resetForm(): void
    {
        $this->reset(['editingPlacementId', 'code', 'floor_id', 'x', 'y', 'location_description', 'extinguisher_id', 'extinguisherSearch', 'originalValues']);
        $this->showForm = false;
        $this->selectedPlacement = null;
        $this->showPlacementModal = false;
        $this->resetValidation();
    }

    public function render()
    {
        return $this->view([
            'placements' => Placement::query()
                ->with(['floor.building', 'extinguisher'])
                ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query->where('code', 'like', "%{$this->search}%")->orWhere('location_description', 'like', "%{$this->search}%")->orWhereHas('extinguisher', fn ($query) => $query->where('serial_number', 'like', "%{$this->search}%"))))
                ->when($this->buildingFilter !== '', fn ($query) => $query->whereHas('floor', fn ($query) => $query->where('building_id', $this->buildingFilter)))
                ->when($this->floorFilter !== '', fn ($query) => $query->where('floor_id', $this->floorFilter))
                ->when($this->equipmentFilter === 'assigned', fn ($query) => $query->whereHas('extinguisher'))
                ->when($this->equipmentFilter === 'empty', fn ($query) => $query->whereDoesntHave('extinguisher'))
                ->orderBy('code')
                ->paginate(10),
            'buildings' => Building::query()->orderBy('name')->get(),
            'floors' => Floor::query()->when($this->buildingFilter !== '', fn ($query) => $query->where('building_id', $this->buildingFilter))->orderBy('building_id')->orderBy('floor_number')->get(),
            'canAssign' => auth()->user()->can('placements.assign_extinguisher'),
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">Posicionamentos</flux:heading>
            <flux:text>Gerencie posições físicas dos extintores.</flux:text>
        </div>

        @can('create', App\Models\Placement::class)
            <flux:button variant="primary" icon="plus" wire:click="createPlacement">Novo posicionamento</flux:button>
        @endcan
    </div>

    @if (session('status'))
        <flux:callout variant="success">{{ session('status') }}</flux:callout>
    @endif

    @if (session('error'))
        <flux:callout variant="danger">{{ session('error') }}</flux:callout>
    @endif

    <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center items-stretch">
            <div class="flex-1 max-w-md">
                <flux:input wire:model.live.debounce.500ms="search" placeholder="Buscar por Código / Descrição / Extintor" icon="magnifying-glass" />
            </div>

            <flux:button variant="filled" icon="adjustments-horizontal" wire:click="toggleFilters" class="shrink-0">
                <span>Filtros</span>
                @if ($this->activeFilterCount > 0)
                    <flux:badge size="sm" color="zinc" class="ms-1.5">{{ $this->activeFilterCount }}</flux:badge>
                @endif
            </flux:button>
        </div>

        @if ($showFilters)
            <flux:card class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 items-end bg-zinc-50 dark:bg-zinc-900/50">
                <flux:select wire:model.live="buildingFilter" placeholder="Todos os edifícios">
                    <flux:select.option value="">Todos os edifícios</flux:select.option>
                    @foreach ($buildings as $building)
                        <flux:select.option value="{{ $building->id }}">{{ $building->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="floorFilter" placeholder="Todos os andares">
                    <flux:select.option value="">Todos os andares</flux:select.option>
                    @foreach ($floors as $floor)
                        <flux:select.option value="{{ $floor->id }}">{{ $floor->building->name }} / {{ $floor->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="equipmentFilter" placeholder="Todos os estados">
                    <flux:select.option value="">Todos os estados</flux:select.option>
                    <flux:select.option value="assigned">Com extintor</flux:select.option>
                    <flux:select.option value="empty">Sem extintor</flux:select.option>
                </flux:select>
            </flux:card>
        @endif
    </div>

    @if ($showForm)
        <flux:card class="flex flex-col gap-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <flux:heading size="lg">{{ $editingPlacementId ? 'Editar posicionamento' : 'Novo posicionamento' }}</flux:heading>
                    <flux:text size="sm" class="text-rose-500 font-medium">
                        {{ $editingPlacementId ? 'Preencha apenas os campos que deseja alterar.' : 'Os campos com * são obrigatórios.' }}
                    </flux:text>
                </div>
                <flux:button variant="filled" icon="x-mark" wire:click="resetForm" aria-label="Fechar formulário" />
            </div>

            <form wire:submit="savePlacement" class="grid gap-4 md:grid-cols-2">
                <flux:field>
                    <flux:label>Código @if(!$editingPlacementId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="code"
                        required
                        input:class="{{ $this->isModified('code') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="code" />
                </flux:field>

                <flux:field>
                    <flux:label>Andar @if(!$editingPlacementId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:select wire:model.live="floor_id" placeholder="Selecione o andar" required class="{{ $this->isModified('floor_id') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}">
                        @foreach ($floors as $floor)
                            <flux:select.option value="{{ $floor->id }}">{{ $floor->building->name }} / {{ $floor->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="floor_id" />
                </flux:field>

                <flux:field>
                    <flux:label>Coordenada X</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="x"
                        type="number"
                        step="0.01"
                        input:class="{{ $this->isModified('x') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="x" />
                </flux:field>

                <flux:field>
                    <flux:label>Coordenada Y</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="y"
                        type="number"
                        step="0.01"
                        input:class="{{ $this->isModified('y') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="y" />
                </flux:field>

                <flux:field class="md:col-span-2">
                    <flux:label>Descrição da localização</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="location_description"
                        input:class="{{ $this->isModified('location_description') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="location_description" />
                </flux:field>

                @if ($canAssign)
                    <!-- Searchable Extinguisher Combobox with Keyboard Support & Auto-Scroll -->
                    <div class="relative md:col-span-2"
                         x-data="{
                             open: false,
                             highlightedIndex: -1,
                             init() {
                                 $watch('open', value => { if (!value) this.highlightedIndex = -1; })
                             },
                             scrollToHighlighted() {
                                 this.$nextTick(() => {
                                     let list = this.$refs.extResultsList;
                                     if (!list) return;
                                     let item = list.children[this.highlightedIndex];
                                     if (item) {
                                         item.scrollIntoView({ block: 'nearest' });
                                     }
                                 });
                             }
                         }"
                         @click.away="open = false">

                        <flux:field>
                            <flux:label>Extintor</flux:label>
                            <div>
                                <flux:input
                                    wire:model.live.debounce.300ms="extinguisherSearch"
                                    @focus="open = true"
                                    @keydown.arrow-down.prevent="
                                        open = true;
                                        let max = $refs.extResultsList ? $refs.extResultsList.children.length - 1 : 0;
                                        highlightedIndex = Math.min(highlightedIndex + 1, max);
                                        scrollToHighlighted();
                                    "
                                    @keydown.arrow-up.prevent="
                                        highlightedIndex = Math.max(highlightedIndex - 1, 0);
                                        scrollToHighlighted();
                                    "
                                    @keydown.enter.prevent="
                                        if (open && highlightedIndex >= 0 && $refs.extResultsList && $refs.extResultsList.children[highlightedIndex]) {
                                            $refs.extResultsList.children[highlightedIndex].click();
                                        }
                                    "
                                    @keydown.escape="open = false"
                                    placeholder="Digite para buscar o nº de série do extintor..."
                                    icon="magnifying-glass"
                                    input:class="{{ $this->isModified('extinguisher_id') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                                />
                            </div>
                            <flux:error name="extinguisher_id" />
                        </flux:field>

                        <!-- Dropdown Results Box -->
                        <div x-show="open"
                             x-ref="extResultsList"
                             class="absolute z-50 w-full mt-1 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-lg shadow-lg max-h-60 overflow-y-auto">

                            <!-- Clear option (Index 0) -->
                            <button type="button"
                                    wire:click="$set('extinguisher_id', null); $set('extinguisherSearch', ''); open = false;"
                                    :class="{ 'bg-zinc-100 dark:bg-zinc-800': highlightedIndex === 0 }"
                                    @mouseenter="highlightedIndex = 0"
                                    class="w-full text-left px-3 py-2 text-sm text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 border-b border-zinc-100 dark:border-zinc-800">
                                Sem extintor (Remover)
                            </button>

                            @forelse ($this->extinguisherResults as $index => $extinguisher)
                                <button type="button"
                                        wire:click="$set('extinguisher_id', '{{ $extinguisher->id }}'); $set('extinguisherSearch', '{{ $extinguisher->serial_number }}'); open = false;"
                                        :class="{ 'bg-zinc-100 dark:bg-zinc-800': highlightedIndex === {{ $index + 1 }} }"
                                        @mouseenter="highlightedIndex = {{ $index + 1 }}"
                                        class="w-full text-left px-3 py-2 text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800 flex flex-col">
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $extinguisher->serial_number }}</span>
                                    <span class="text-xs text-zinc-600 dark:text-zinc-300">
                                        {{ $extinguisher->type->name }} @if($extinguisher->brand) • {{ $extinguisher->brand->name }} @endif
                                    </span>
                                </button>
                            @empty
                                <div class="px-3 py-2 text-sm text-zinc-600 dark:text-zinc-300">Nenhum extintor encontrado.</div>
                            @endforelse
                        </div>
                    </div>
                @endif

                <div class="flex gap-3 md:col-span-2">
                    <flux:button variant="primary" type="submit">Salvar</flux:button>
                    <flux:button type="button" wire:click="resetForm">Cancelar</flux:button>
                </div>
            </form>
        </flux:card>
    @endif

    <flux:card class="overflow-x-auto p-0">
        <flux:table>
            <flux:table.columns class="bg-zinc-200 dark:bg-zinc-800">
                <flux:table.column class="first:ps-4">Código / Extintor</flux:table.column>
                <flux:table.column>Edifício / Andar</flux:table.column>
                <flux:table.column>Desc. Localização</flux:table.column>
                <flux:table.column>Coordenadas</flux:table.column>
                <flux:table.column class="text-end last:pe-4">Ações</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($placements as $placement)
                    <flux:table.row :key="$placement->id" wire:click="viewPlacement({{ $placement->id }})" class="cursor-pointer odd:bg-zinc-50/70 even:bg-transparent hover:bg-zinc-100 dark:odd:bg-zinc-800/20 dark:hover:bg-zinc-800/50">
                        <flux:table.cell>
                            <div class="flex flex-col first:ps-4">
                                <span class="font-medium">{{ $placement->code }}</span>
                                <span class="text-sm text-zinc-600 dark:text-zinc-300">
                                    {{ $placement->extinguisher?->serial_number ? 'Extintor: ' . $placement->extinguisher->serial_number : 'Sem extintor' }}
                                </span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $placement->floor->building->name }} / {{ $placement->floor->name }}</flux:table.cell>
                        <flux:table.cell>{{ $placement->location_description ?: 'Não informado' }}</flux:table.cell>
                        <flux:table.cell>{{ $placement->x ?? '—' }}, {{ $placement->y ?? '—' }}</flux:table.cell>
                        <flux:table.cell class="text-end last:pe-4">
                            <div class="flex justify-end gap-2">
                                @can('update', $placement)
                                    <flux:button variant="filled" size="sm" wire:click.stop="editPlacement({{ $placement->id }})">Editar</flux:button>
                                @endcan
                                @can('delete', $placement)
                                    <flux:button variant="danger" size="sm" wire:click.stop="confirmDelete({{ $placement->id }})">Excluir</flux:button>
                                @endcan
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="first:ps-4 last:pe-4 py-4 text-zinc-600 dark:text-zinc-300">
                            Nenhum posicionamento encontrado.
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal wire:model="showPlacementModal" class="max-w-2xl space-y-6">
        @if ($selectedPlacement)
            <div>
                <flux:heading size="lg">Detalhes do posicionamento</flux:heading>
            </div>
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Código</dt><dd class="font-medium">{{ $selectedPlacement->code }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Extintor</dt><dd class="font-medium">{{ $selectedPlacement->extinguisher?->serial_number ?: 'Sem extintor' }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Edifício</dt><dd class="font-medium">{{ $selectedPlacement->floor->building->name }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Andar</dt><dd class="font-medium">{{ $selectedPlacement->floor->name }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Descrição da localização</dt><dd class="font-medium">{{ $selectedPlacement->location_description ?: 'Não informado' }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Coordenadas</dt><dd class="font-medium">{{ $selectedPlacement->x ?? '—' }}, {{ $selectedPlacement->y ?? '—' }}</dd></div>
            </dl>
            <div class="flex flex-wrap justify-end gap-3 pt-2">
                @can('update', $selectedPlacement)
                    <flux:button variant="filled" wire:click="editPlacement({{ $selectedPlacement->id }})">Editar</flux:button>
                @endcan
                @can('delete', $selectedPlacement)
                    <flux:button variant="danger" wire:click="confirmDelete({{ $selectedPlacement->id }})">Excluir</flux:button>
                @endcan
                <flux:button variant="primary" wire:click="closePlacementModal">Fechar</flux:button>
            </div>
        @endif
    </flux:modal>

    <flux:modal wire:model="showDeleteModal" class="space-y-6">
        <div>
            <flux:heading size="lg">Excluir posicionamento</flux:heading>
            <flux:text class="mt-2">Tem certeza que deseja excluir este posicionamento? Esta ação não poderá ser desfeita.</flux:text>
        </div>

        <div class="flex gap-3 justify-end">
            <flux:button variant="filled" wire:click="$set('showDeleteModal', false)">Cancelar</flux:button>
            <flux:button variant="danger" wire:click="deletePlacement">Sim, excluir</flux:button>
        </div>
    </flux:modal>

    {{ $placements->links() }}
</div>
