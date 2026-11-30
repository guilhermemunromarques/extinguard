<?php

use App\ExtinguisherStatus;
use App\Models\Extinguisher;
use App\Models\ExtinguisherBrand;
use App\Models\ExtinguisherSupplier;
use Carbon\CarbonImmutable;
use App\Models\Placement;
use App\Models\Building;
use App\Models\Floor;
use App\Models\ExtinguisherType;
use App\Policies\ExtinguisherPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Extintores')] class extends Component {
    use WithPagination;

    public string $search = '';
    public string $statusFilter = '';
    public string $typeFilter = '';
    public string $brandFilter = '';
    public string $buildingFilter = '';
    public string $floorFilter = '';
    public string $refillFilter = '';

    public string $sortField = 'next_refill_date';
    public string $sortDirection = 'asc';

    public bool $showForm = false;
    public bool $showDetailsModal = false;
    public ?int $editingExtinguisherId = null;
    public ?Extinguisher $selectedExtinguisher = null;
    public ?string $placement_id = null;
    public string $placementSearch = '';
    public string $serial_number = '';
    public string $extinguisher_type_id = '';
    public ?string $extinguisher_brand_id = null;
    public string $supplier_id = '';
    public string $capacity = '';
    public string $capacity_unit = 'L';
    public string $extinguishing_capacity = '';
    public ?string $maintenance_seal = null;
    public string $status = 'active';
    public string $next_refill_date = '';
    public string $next_maintenance_year = '';
    public ?string $notes = null;

    public bool $showFilters = false;
    public array $originalValues = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Extinguisher::class);
    }

    public function toggleFilters(): void
    {
        $this->showFilters = ! $this->showFilters;
    }

    public function getActiveFilterCountProperty(): int
    {
        return collect([
            $this->statusFilter,
            $this->typeFilter,
            $this->brandFilter,
            $this->buildingFilter,
            $this->floorFilter,
            $this->refillFilter,
        ])->filter()->count();
    }

    // Computed property for server-side searchable placements
    public function getPlacementResultsProperty()
    {
        if (strlen($this->placementSearch) < 2) {
            return Placement::query()
                ->with('floor.building')
                ->where(function ($query) {
                    if ($this->placement_id) {
                        $query->whereKey($this->placement_id);
                    }
                })
                ->orWhereDoesntHave('extinguisher')
                ->limit(15)
                ->orderBy('code')
                ->get();
        }

        return Placement::query()
            ->with('floor.building')
            ->where('code', 'like', "%{$this->placementSearch}%")
            ->orWhereHas('floor.building', fn($q) => $q->where('name', 'like', "%{$this->placementSearch}%"))
            ->limit(20)
            ->get();
    }

    public function updatedSearch(): void { $this->resetPage(); }
    public function updatedStatusFilter(): void { $this->resetPage(); }
    public function updatedTypeFilter(): void { $this->resetPage(); }
    public function updatedBrandFilter(): void { $this->resetPage(); }

    public function updatedBuildingFilter(): void
    {
        $this->floorFilter = '';
        $this->resetPage();
    }

    public function updatedFloorFilter(): void { $this->resetPage(); }
    public function updatedRefillFilter(): void { $this->resetPage(); }

    public function sortBy(string $field): void
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    public function isSortingBy(string $field): bool
    {
        return $this->sortField === $field;
    }

    public function createExtinguisher(): void
    {
        Gate::authorize('create', Extinguisher::class);
        $this->resetForm();
        $this->showForm = true;
    }

    public function editExtinguisher(int $extinguisherId): void
    {
        $extinguisher = Extinguisher::findOrFail($extinguisherId);
        Gate::authorize('update', $extinguisher);

        $this->showDetailsModal = false;
        $this->editingExtinguisherId = $extinguisher->id;
        $this->placement_id = (string) ($extinguisher->placement_id ?? '');
        $this->placementSearch = $extinguisher->placement?->code ?? '';
        $this->serial_number = $extinguisher->serial_number;
        $this->extinguisher_type_id = (string) $extinguisher->extinguisher_type_id;
        $this->extinguisher_brand_id = (string) $extinguisher->extinguisher_brand_id;
        $this->supplier_id = (string) $extinguisher->supplier_id;
        $this->capacity = (string) $extinguisher->capacity;
        $this->capacity_unit = $extinguisher->capacity_unit;
        $this->extinguishing_capacity = (string) ($extinguisher->extinguishing_capacity ?? '');
        $this->maintenance_seal = (string) ($extinguisher->maintenance_seal ?? '');
        $this->status = $extinguisher->status->value;
        $this->next_refill_date = $extinguisher->next_refill_date?->format('Y-m') ?? '';
        $this->next_maintenance_year = (string) ($extinguisher->next_maintenance_year ?? '');
        $this->notes = (string) ($extinguisher->notes ?? '');

        $this->originalValues = [
            'placement_id' => $this->placement_id,
            'serial_number' => $this->serial_number,
            'extinguisher_type_id' => $this->extinguisher_type_id,
            'extinguisher_brand_id' => $this->extinguisher_brand_id,
            'supplier_id' => $this->supplier_id,
            'capacity' => $this->capacity,
            'capacity_unit' => $this->capacity_unit,
            'extinguishing_capacity' => $this->extinguishing_capacity,
            'maintenance_seal' => $this->maintenance_seal,
            'status' => $this->status,
            'next_refill_date' => $this->next_refill_date,
            'next_maintenance_year' => $this->next_maintenance_year,
            'notes' => $this->notes,
        ];

        $this->showForm = true;
    }

    public function viewExtinguisher(int $extinguisherId): void
    {
        $this->selectedExtinguisher = Extinguisher::query()
            ->with(['placement.floor.building', 'type', 'brand', 'supplier', 'latestInspection'])
            ->findOrFail($extinguisherId);

        Gate::authorize('view', $this->selectedExtinguisher);
        $this->showDetailsModal = true;
    }

    public function closeDetailsModal(): void
    {
        $this->selectedExtinguisher = null;
        $this->showDetailsModal = false;
    }

    public function isModified(string $field): bool
    {
        if ($this->editingExtinguisherId === null) {
            return false;
        }

        $currentValue = (string) ($this->{$field} ?? '');
        $originalValue = (string) ($this->originalValues[$field] ?? '');

        return $currentValue !== $originalValue;
    }

    public function saveExtinguisher(): void
    {
        $isCreating = $this->editingExtinguisherId === null;
        $extinguisher = $isCreating
            ? new Extinguisher()
            : Extinguisher::findOrFail($this->editingExtinguisherId);

        Gate::authorize($isCreating ? 'create' : 'update', $isCreating ? Extinguisher::class : $extinguisher);

        $allowedFields = app(ExtinguisherPolicy::class)->updateFields(auth()->user());
        if (! auth()->user()->can('placements.assign_extinguisher')) {
            $allowedFields = array_values(array_diff($allowedFields, ['placement_id']));
        }

        foreach (['placement_id', 'extinguisher_brand_id', 'maintenance_seal', 'next_refill_date', 'notes'] as $field) {
            if ($this->{$field} === '') {
                $this->{$field} = null;
            }
        }

        $this->extinguishing_capacity = strtoupper(trim($this->extinguishing_capacity));

        $rules = $this->validationRules($extinguisher, $isCreating);
        $validated = $this->validate(array_intersect_key($rules, array_flip($allowedFields)));

        if (array_key_exists('extinguishing_capacity', $validated)) {
            $validated['extinguishing_capacity'] = $this->extinguishing_capacity === ''
                ? null
                : $this->extinguishing_capacity;
        }

        if (array_key_exists('next_refill_date', $validated)) {
            $validated['next_refill_date'] .= '-01';
        }

        if ($isCreating && ! array_key_exists('placement_id', $validated)) {
            $validated['placement_id'] = null;
        }

        $extinguisher->fill($validated);
        $extinguisher->save();

        session()->flash('status', $isCreating ? 'Extintor criado.' : 'Extintor atualizado.');
        $this->resetForm();
    }

    private function validationRules(Extinguisher $extinguisher, bool $isCreating): array
    {
        return [
            'placement_id' => [
                'nullable',
                'integer',
                'exists:placements,id',
                Rule::unique('extinguishers', 'placement_id')->ignore($extinguisher->id),
            ],
            'serial_number' => [
                $isCreating ? 'required' : 'sometimes',
                'string',
                'max:255',
                Rule::unique('extinguishers', 'serial_number')->ignore($extinguisher->id),
            ],
            'extinguisher_type_id' => [$isCreating ? 'required' : 'sometimes', 'integer', 'exists:extinguisher_types,id'],
            'extinguisher_brand_id' => ['nullable', 'integer', 'exists:extinguisher_brands,id'],
            'supplier_id' => [$isCreating ? 'required' : 'sometimes', 'integer', 'exists:extinguisher_suppliers,id'],
            'capacity' => [$isCreating ? 'required' : 'sometimes', 'numeric', 'min:0'],
            'capacity_unit' => [$isCreating ? 'required' : 'sometimes', 'in:L,kg'],
            'extinguishing_capacity' => ['nullable', 'regex:/^(?:\d{1,3}-A(?::\d{1,3}-B)?|\d{1,3}-B)(?::(?:C|D|K)|:(?:C:D|C:K|D:C|D:K|K:C|K:D)|:(?:C:D:K|C:K:D|D:C:K|D:K:C|K:C:D|K:D:C))?$/'],
            'maintenance_seal' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('extinguishers', 'maintenance_seal')->ignore($extinguisher->id),
            ],
            'status' => ['sometimes', Rule::enum(ExtinguisherStatus::class)],
            'next_refill_date' => [$isCreating ? 'required' : 'sometimes', 'date_format:Y-m'],
            'next_maintenance_year' => [$isCreating ? 'required' : 'sometimes', 'integer', 'min:2000', 'max:2200'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function resetForm(): void
    {
        $this->reset([
            'editingExtinguisherId',
            'selectedExtinguisher',
            'placement_id',
            'placementSearch',
            'serial_number',
            'extinguisher_type_id',
            'extinguisher_brand_id',
            'supplier_id',
            'capacity',
            'capacity_unit',
            'extinguishing_capacity',
            'maintenance_seal',
            'next_refill_date',
            'next_maintenance_year',
            'notes',
            'originalValues',
        ]);
        $this->status = 'active';
        $this->showForm = false;
        $this->showDetailsModal = false;
        $this->resetValidation();
    }

    private function statusLabel(ExtinguisherStatus $status): string
    {
        return match ($status) {
            ExtinguisherStatus::Active => 'Ativo',
            ExtinguisherStatus::Maintenance => 'Em manutenção',
            ExtinguisherStatus::Decommissioned => 'Desativado',
        };
    }

    private function refillLabel(?CarbonImmutable $date): string
    {
        if ($date === null) {
            return 'Não informado';
        }

        $months = [1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr', 5 => 'mai', 6 => 'jun', 7 => 'jul', 8 => 'ago', 9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez'];

        return $months[$date->month].'-'.$date->format('y');
    }

    public function render()
    {
        $extinguishers = Extinguisher::query()
            ->with(['placement.floor.building', 'type', 'brand', 'supplier', 'latestInspection'])
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query->where('serial_number', 'like', "%{$this->search}%")
                        ->orWhere('maintenance_seal', 'like', "%{$this->search}%")
                        ->orWhereHas('placement', fn ($query) => $query->where('code', 'like', "%{$this->search}%"));
                });
            })
            ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
            ->when($this->typeFilter !== '', fn ($query) => $query->where('extinguisher_type_id', $this->typeFilter))
            ->when($this->brandFilter !== '', fn ($query) => $query->where('extinguisher_brand_id', $this->brandFilter))
            ->when($this->buildingFilter !== '', function ($query) {
                $query->whereHas('placement.floor.building', fn ($q) => $q->where('id', $this->buildingFilter));
            })
            ->when($this->floorFilter !== '', function ($query) {
                $query->whereHas('placement.floor', fn ($q) => $q->where('id', $this->floorFilter));
            })
            ->when($this->refillFilter !== '', function ($query) {
                $date = CarbonImmutable::createFromFormat('Y-m', $this->refillFilter);
                $query->whereBetween('next_refill_date', [$date->startOfMonth(), $date->endOfMonth()]);
            })
            ->when($this->sortField !== '', function ($query) {
                match ($this->sortField) {
                    'placement_code' => $query->leftJoin('placements', 'extinguishers.placement_id', '=', 'placements.id')
                                             ->orderBy('placements.code', $this->sortDirection)
                                             ->select('extinguishers.*'),
                    'type' => $query->leftJoin('extinguisher_types', 'extinguishers.extinguisher_type_id', '=', 'extinguisher_types.id')
                                    ->orderBy('extinguisher_types.name', $this->sortDirection)
                                    ->select('extinguishers.*'),
                    'brand' => $query->leftJoin('extinguisher_brands', 'extinguishers.extinguisher_brand_id', '=', 'extinguisher_brands.id')
                                   ->orderBy('extinguisher_brands.name', $this->sortDirection)
                                   ->select('extinguishers.*'),
                    'supplier' => $query->leftJoin('extinguisher_suppliers', 'extinguishers.supplier_id', '=', 'extinguisher_suppliers.id')
                                    ->orderBy('extinguisher_suppliers.name', $this->sortDirection)
                                    ->select('extinguishers.*'),
                    default => $query->orderBy($this->sortField, $this->sortDirection),
                };
            })
            ->when($this->sortField !== 'id', fn ($query) => $query->orderBy('id', 'desc'))
            ->paginate(10);

        return $this->view([
            'extinguishers' => $extinguishers,
            'types' => ExtinguisherType::query()->orderBy('name')->get(),
            'brands' => ExtinguisherBrand::query()->orderBy('name')->get(),
            'suppliers' => ExtinguisherSupplier::query()->orderBy('name')->get(),
            'buildings' => Building::query()->orderBy('name')->get(),
            'floors' => Floor::query()
                ->when($this->buildingFilter !== '', fn ($q) => $q->where('building_id', $this->buildingFilter))
                ->orderBy('name')
                ->get(),
            'statuses' => ExtinguisherStatus::cases(),
            'canCreate' => auth()->user()->can('create', Extinguisher::class),
            'canEditEquipment' => in_array('serial_number', app(ExtinguisherPolicy::class)->updateFields(auth()->user()), true),
            'canAssignPlacement' => auth()->user()->can('placements.assign_extinguisher'),
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">Extintores</flux:heading>
            <flux:text>Gerencie extintores, datas de manutenção e localização.</flux:text>
        </div>

        @can('create', App\Models\Extinguisher::class)
            <flux:button variant="primary" icon="plus" wire:click="createExtinguisher">Novo extintor</flux:button>
        @endcan
    </div>

    @if (session('status'))
        <flux:callout variant="success">{{ session('status') }}</flux:callout>
    @endif

    <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center items-stretch">
            <div class="flex-1 max-w-md">
                <flux:input wire:model.live.debounce.500ms="search" placeholder="Buscar por Código / Nº Casco / Nº Selo" icon="magnifying-glass" />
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
                <flux:select wire:model.live="statusFilter" placeholder="Todos os status">
                    <flux:select.option value="">Todos os estados</flux:select.option>
                    @foreach ($statuses as $availableStatus)
                        <flux:select.option value="{{ $availableStatus->value }}">{{ $this->statusLabel($availableStatus) }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="typeFilter" placeholder="Todos os tipos">
                    <flux:select.option value="">Todos os tipos</flux:select.option>
                    @foreach ($types as $type)
                        <flux:select.option value="{{ $type->id }}">{{ $type->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="brandFilter" placeholder="Todas as marcas">
                    <flux:select.option value="">Todas as marcas</flux:select.option>
                    @foreach ($brands as $brand)
                        <flux:select.option value="{{ $brand->id }}">{{ $brand->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="buildingFilter" placeholder="Todos os edifícios">
                    <flux:select.option value="">Todos os edifícios</flux:select.option>
                    @foreach ($buildings as $building)
                        <flux:select.option value="{{ $building->id }}">{{ $building->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="floorFilter" placeholder="Todos os andares">
                    <flux:select.option value="">Todos os andares</flux:select.option>
                    @foreach ($floors as $floor)
                        <flux:select.option value="{{ $floor->id }}">{{ $floor->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model.live="refillFilter" type="month" label="Filtrar recarga" />
            </flux:card>
        @endif
    </div>

    @if ($showForm)
        <flux:card class="flex flex-col gap-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <flux:heading size="lg">{{ $editingExtinguisherId ? 'Editar extintor' : 'Novo extintor' }}</flux:heading>
                    <flux:text size="sm" class="text-rose-500 font-medium">
                        {{ $editingExtinguisherId ? 'Preencha apenas os campos que deseja alterar.' : 'Os campos com * são obrigatórios.' }}
                    </flux:text>
                </div>
                <flux:button variant="filled" icon="x-mark" wire:click="resetForm" aria-label="Fechar formulário" />
            </div>

            <form wire:submit="saveExtinguisher" class="grid gap-4 md:grid-cols-2">
                @if ($canEditEquipment)
                    <flux:field>
                        <flux:label>Nº Fab. (Casco) @if($editingExtinguisherId === null)<span class="text-rose-500">*</span>@endif</flux:label>
                        <flux:input
                            wire:model.live.debounce.500ms="serial_number"
                            :required="$editingExtinguisherId === null"
                            input:class="{{ $this->isModified('serial_number') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                        />
                        <flux:error name="serial_number" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Tipo @if($editingExtinguisherId === null)<span class="text-rose-500">*</span>@endif</flux:label>
                        <flux:select wire:model.live="extinguisher_type_id" placeholder="Selecione o tipo" :required="$editingExtinguisherId === null" class="{{ $this->isModified('extinguisher_type_id') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}">
                            @foreach ($types as $type)
                                <flux:select.option value="{{ $type->id }}">{{ $type->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="extinguisher_type_id" />
                    </flux:field>

                    <flux:select wire:model.live="extinguisher_brand_id" label="Marca" class="{{ $this->isModified('extinguisher_brand_id') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}">
                        <flux:select.option value="">Sem marca</flux:select.option>
                        @foreach ($brands as $brand)
                            <flux:select.option value="{{ $brand->id }}">{{ $brand->name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:field>
                        <flux:label>Fornecedor @if($editingExtinguisherId === null)<span class="text-rose-500">*</span>@endif</flux:label>
                        <flux:select wire:model.live="supplier_id" placeholder="Selecione o fornecedor" :required="$editingExtinguisherId === null" class="{{ $this->isModified('supplier_id') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}">
                            @foreach ($suppliers as $supplier)
                                <flux:select.option value="{{ $supplier->id }}">{{ $supplier->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="supplier_id" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Capacidade física @if($editingExtinguisherId === null)<span class="text-rose-500">*</span>@endif</flux:label>
                        <flux:input
                            wire:model.live.debounce.500ms="capacity"
                            type="number"
                            step="0.01"
                            :required="$editingExtinguisherId === null"
                            input:class="{{ $this->isModified('capacity') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                        />
                        <flux:error name="capacity" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Unidade @if($editingExtinguisherId === null)<span class="text-rose-500">*</span>@endif</flux:label>
                        <flux:select wire:model.live="capacity_unit" :required="$editingExtinguisherId === null" class="{{ $this->isModified('capacity_unit') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}">
                            <flux:select.option value="L">Litros (L)</flux:select.option>
                            <flux:select.option value="kg">Quilogramas (kg)</flux:select.option>
                        </flux:select>
                        <flux:error name="capacity_unit" />
                    </flux:field>

                    <flux:input
                        wire:model.live.debounce.500ms="extinguishing_capacity"
                        label="Capacidade extintora [Padrão ABNT]"
                        placeholder="Ex.: 2-A:20-B:C"
                        input:class="{{ $this->isModified('extinguishing_capacity') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                @endif

                @if ($canAssignPlacement)
                    <!-- Searchable Placement Combobox with Keyboard Support & Auto-Scroll -->
                    <div class="relative"
                        x-data="{
                            open: false,
                            highlightedIndex: -1,
                            init() {
                                $watch('open', value => { if (!value) this.highlightedIndex = -1; })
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

                        <flux:field>
                            <flux:label>Cód. Posição</flux:label>
                            <div>
                                <flux:input
                                    wire:model.live.debounce.500ms="placementSearch"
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
                                    @keydown.escape="open = false"
                                    placeholder="Digite para buscar o código da posição..."
                                    icon="magnifying-glass"
                                    input:class="{{ $this->isModified('placement_id') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                                />
                            </div>
                            <flux:error name="placement_id" />
                        </flux:field>

                        <!-- Dropdown Results Box -->
                        <div x-show="open"
                            x-ref="resultsList"
                            class="absolute z-50 w-full mt-1 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-lg shadow-lg max-h-60 overflow-y-auto">

                            <!-- Clear option (Index 0) -->
                            <button type="button"
                                    wire:click="$set('placement_id', null); $set('placementSearch', ''); open = false;"
                                    :class="{ 'bg-zinc-100 dark:bg-zinc-800': highlightedIndex === 0 }"
                                    @mouseenter="highlightedIndex = 0"
                                    class="w-full text-left px-3 py-2 text-sm text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 border-b border-zinc-100 dark:border-zinc-800">
                                Sem posição (Remover)
                            </button>

                            @forelse ($this->placementResults as $index => $placement)
                                <button type="button"
                                        wire:click="$set('placement_id', '{{ $placement->id }}'); $set('placementSearch', '{{ $placement->code }}'); open = false;"
                                        :class="{ 'bg-zinc-100 dark:bg-zinc-800': highlightedIndex === {{ $index + 1 }} }"
                                        @mouseenter="highlightedIndex = {{ $index + 1 }}"
                                        class="w-full text-left px-3 py-2 text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800 flex flex-col">
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $placement->code }}</span>
                                    <span class="text-xs text-zinc-600 dark:text-zinc-300">
                                        {{ $placement->floor->building->name }} / {{ $placement->floor->name }}
                                    </span>
                                </button>
                            @empty
                                <div class="px-3 py-2 text-sm text-zinc-600 dark:text-zinc-300">Nenhuma posição encontrada.</div>
                            @endforelse
                        </div>
                    </div>
                @endif

                <flux:input
                    wire:model.live.debounce.500ms="maintenance_seal"
                    label="Selo Inmetro"
                    input:class="{{ $this->isModified('maintenance_seal') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                />

                <flux:select wire:model.live="status" label="Estado" class="{{ $this->isModified('status') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}">
                    @foreach ($statuses as $availableStatus)
                        <flux:select.option value="{{ $availableStatus->value }}">{{ $this->statusLabel($availableStatus) }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:field>
                    <flux:label>Recarga (Mês-Ano) @if($editingExtinguisherId === null)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live="next_refill_date"
                        type="month"
                        :required="$editingExtinguisherId === null"
                        input:class="{{ $this->isModified('next_refill_date') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="next_refill_date" />
                </flux:field>

                <flux:field>
                    <flux:label>Reteste (Ano) @if($editingExtinguisherId === null)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="next_maintenance_year"
                        type="number"
                        min="2000"
                        max="2200"
                        :required="$editingExtinguisherId === null"
                        input:class="{{ $this->isModified('next_maintenance_year') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="next_maintenance_year" />
                </flux:field>

                <flux:textarea wire:model.live.debounce.500ms="notes" label="Observações" class="md:col-span-2 {{ $this->isModified('notes') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}" />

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
                <flux:table.column wire:key="col-placement_code-{{ $sortField === 'placement_code' ? 'active' : 'inactive' }}" class="first:ps-4 cursor-pointer select-none transition-colors {{ $this->isSortingBy('placement_code') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('placement_code')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Cód. Extintor</span>
                        @if ($this->isSortingBy('placement_code'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-type-{{ $sortField === 'type' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('type') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('type')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Tipo</span>
                        @if ($this->isSortingBy('type'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-brand-{{ $sortField === 'brand' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('brand') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('brand')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Marca</span>
                        @if ($this->isSortingBy('brand'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-capacity-{{ $sortField === 'capacity' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('capacity') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('capacity')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Capacidade</span>
                        @if ($this->isSortingBy('capacity'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-extinguishing_capacity-{{ $sortField === 'extinguishing_capacity' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('extinguishing_capacity') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('extinguishing_capacity')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Cap. Ext.</span>
                        @if ($this->isSortingBy('extinguishing_capacity'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-serial_number-{{ $sortField === 'serial_number' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('serial_number') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('serial_number')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Nº Fab. (Casco)</span>
                        @if ($this->isSortingBy('serial_number'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-maintenance_seal-{{ $sortField === 'maintenance_seal' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('maintenance_seal') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('maintenance_seal')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Selo Inmetro</span>
                        @if ($this->isSortingBy('maintenance_seal'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column class="text-zinc-700 dark:text-zinc-300">Última inspeção</flux:table.column>

                <flux:table.column wire:key="col-next_refill_date-{{ $sortField === 'next_refill_date' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('next_refill_date') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('next_refill_date')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Recarga</span>
                        @if ($this->isSortingBy('next_refill_date'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-next_maintenance_year-{{ $sortField === 'next_maintenance_year' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('next_maintenance_year') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('next_maintenance_year')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Reteste</span>
                        @if ($this->isSortingBy('next_maintenance_year'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-supplier-{{ $sortField === 'supplier' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('supplier') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('supplier')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Fornecedor</span>
                        @if ($this->isSortingBy('supplier'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column wire:key="col-status-{{ $sortField === 'status' ? 'active' : 'inactive' }}" class="cursor-pointer select-none transition-colors {{ $this->isSortingBy('status') ? '!bg-zinc-300 dark:!bg-zinc-700 font-semibold !text-zinc-950 dark:!text-white' : 'hover:bg-zinc-300/50 dark:hover:bg-zinc-700/50 text-zinc-700 dark:text-zinc-300' }}" wire:click="sortBy('status')">
                    <div class="flex items-center gap-1.5 w-full">
                        <span>Estado</span>
                        @if ($this->isSortingBy('status'))
                            <flux:icon name="{{ $sortDirection === 'asc' ? 'chevron-up' : 'chevron-down' }}" class="size-4 text-amber-600 dark:text-amber-400 font-bold" />
                        @endif
                    </div>
                </flux:table.column>

                <flux:table.column class="text-zinc-700 dark:text-zinc-300">Observações</flux:table.column>
                <flux:table.column class="text-end last:pe-4 text-zinc-700 dark:text-zinc-300">Ações</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($extinguishers as $extinguisher)
                    <flux:table.row :key="$extinguisher->id" wire:click="viewExtinguisher({{ $extinguisher->id }})" class="cursor-pointer odd:bg-zinc-50/70 even:bg-transparent hover:bg-zinc-100 dark:odd:bg-zinc-800/20 dark:hover:bg-zinc-800/50">
                        <flux:table.cell>
                            <div class="flex flex-col first:ps-4">
                                <span class="font-medium">{{ $extinguisher->placement?->code ?: 'Sem posição' }}</span>
                                <span class="text-sm text-zinc-600 dark:text-zinc-300">
                                    {{ $extinguisher->placement?->floor->building->name ?: '' }}
                                    {{ $extinguisher->placement?->floor->name ? '/ '.$extinguisher->placement?->floor->name : '' }}
                                </span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->type->name }}</flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->brand?->name ?: 'Não informado' }}</flux:table.cell>
                        <flux:table.cell>{{ rtrim(rtrim(number_format($extinguisher->capacity, 2, '.', ''), '0'), '.') }} {{ $extinguisher->capacity_unit }}</flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->extinguishing_capacity ?: 'Não informado' }}</flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->serial_number }}</flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->maintenance_seal ?: 'Não informado' }}</flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->latestInspection?->inspection_date?->format('d-m-Y') ?: 'Não informado' }}</flux:table.cell>
                        <flux:table.cell>{{ $this->refillLabel($extinguisher->next_refill_date) }}</flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->next_maintenance_year }}</flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->supplier->name }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge :color="$extinguisher->status === App\ExtinguisherStatus::Active ? 'emerald' : ($extinguisher->status === App\ExtinguisherStatus::Maintenance ? 'amber' : 'zinc')">
                                {{ $this->statusLabel($extinguisher->status) }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>{{ $extinguisher->notes ?: 'Não informado' }}</flux:table.cell>
                        <flux:table.cell class="text-end last:pe-4">
                            @can('update', $extinguisher)
                                <flux:button variant="filled" size="sm" wire:click.stop="editExtinguisher({{ $extinguisher->id }})">Editar</flux:button>
                            @endcan
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="14" class="first:ps-4 last:pe-4 py-4 text-zinc-600 dark:text-zinc-300">
                            Nenhum extintor encontrado.
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{ $extinguishers->links() }}

    <flux:modal wire:model="showDetailsModal" class="max-w-3xl space-y-6">
        @if ($selectedExtinguisher)
            <div class="flex flex-col gap-1">
                <flux:heading size="lg">Detalhes do extintor</flux:heading>
                <flux:text>Nº Fab. (Casco): <strong class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->serial_number }}</strong></flux:text>
            </div>

            <div class="grid gap-4 grid-cols-2">
                <div>
                    <flux:text class="text-zinc-600 dark:text-zinc-300">Cód. Posição</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->placement?->code ?: 'Sem posição' }}</flux:text>
                </div>
                <div>
                    <flux:text class="text-zinc-600 dark:text-zinc-300">Tipo</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->type?->name ?: 'Não informado' }}</flux:text>
                </div>
                <div>
                    <flux:text class="text-zinc-600 dark:text-zinc-300">Marca</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->brand?->name ?: 'Não informado' }}</flux:text>
                </div>
                <div>
                    <flux:text class="text-zinc-600 dark:text-zinc-300">Fornecedor</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->supplier?->name ?: 'Não informado' }}</flux:text>
                </div>
                <div>
                    <flux:text class="text-zinc-600 dark:text-zinc-300">Capacidade física</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ rtrim(rtrim(number_format($selectedExtinguisher->capacity, 2, '.', ''), '0'), '.') }} {{ $selectedExtinguisher->capacity_unit }}</flux:text>
                </div>
                <div>
                    <flux:text class="text-zinc-600 dark:text-zinc-300">Capacidade extintora</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->extinguishing_capacity ?: 'Não informado' }}</flux:text>
                </div>
                <div>
                    <flux:text class="text-zinc-600 dark:text-zinc-300">Selo Inmetro</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->maintenance_seal ?: 'Não informado' }}</flux:text>
                </div>
                <div>
                    <flux:text class="text-zinc-600 dark:text-zinc-300">Estado</flux:text>
                    <flux:text class="font-semibold {{ $selectedExtinguisher->status === App\ExtinguisherStatus::Active ? 'text-emerald-600 dark:text-emerald-400' : ($selectedExtinguisher->status === App\ExtinguisherStatus::Maintenance ? 'text-amber-600 dark:text-amber-400' : 'text-zinc-600 dark:text-zinc-400') }}">
                        {{ $this->statusLabel($selectedExtinguisher->status) }}
                    </flux:text>
                </div>
                <div><flux:text class="text-zinc-600 dark:text-zinc-300">Próxima recarga</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $this->refillLabel($selectedExtinguisher->next_refill_date) }}</flux:text>
                </div>
                <div><flux:text class="text-zinc-600 dark:text-zinc-300">Próximo reteste</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->next_maintenance_year ?: 'Não informado' }}</flux:text>
                </div>
                <div><flux:text class="text-zinc-600 dark:text-zinc-300">Última inspeção</flux:text>
                    <flux:text class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->latestInspection?->inspection_date?->format('d-m-Y') ?: 'Não informado' }}</flux:text>
                </div>
                <div class="col-span-2"><flux:text class="text-zinc-600 dark:text-zinc-300">Observações</flux:text>
                    <flux:text class="whitespace-pre-wrap font-semibold text-zinc-900 dark:text-zinc-100">{{ $selectedExtinguisher->notes ?: 'Não informado' }}</flux:text>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                @can('update', $selectedExtinguisher)
                    <flux:button type="button" wire:click="editExtinguisher({{ $selectedExtinguisher->id }})">Editar</flux:button>
                @endcan
                <flux:button variant="primary" wire:click="closeDetailsModal">Fechar</flux:button>
            </div>
        @endif
    </flux:modal>
</div>
