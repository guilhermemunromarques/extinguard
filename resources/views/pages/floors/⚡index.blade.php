<?php

use App\Models\Building;
use App\Models\Floor;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Andares')] class extends Component {
    use WithPagination;

    public string $search = '';
    public string $buildingFilter = '';
    public bool $showForm = false;
    public ?int $editingFloorId = null;
    public string $building_id = '';
    public string $floor_number = '';
    public string $name = '';

    public bool $showDeleteModal = false;
    public ?int $floorToDeleteId = null;
    public ?Floor $selectedFloor = null;
    public bool $showFloorModal = false;

    public array $originalValues = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Floor::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedBuildingFilter(): void
    {
        $this->resetPage();
    }

    public function createFloor(): void
    {
        Gate::authorize('create', Floor::class);
        $this->resetForm();
        $this->showForm = true;
    }

    public function editFloor(int $floorId): void
    {
        $floor = Floor::findOrFail($floorId);
        Gate::authorize('update', $floor);
        $this->showFloorModal = false;

        $this->editingFloorId = $floor->id;
        $this->building_id = (string) $floor->building_id;
        $this->floor_number = (string) $floor->floor_number;
        $this->name = $floor->name;

        $this->originalValues = [
            'building_id' => $this->building_id,
            'floor_number' => $this->floor_number,
            'name' => $this->name,
        ];

        $this->showForm = true;
    }

    public function viewFloor(int $floorId): void
    {
        $floor = Floor::findOrFail($floorId);
        Gate::authorize('view', $floor);

        $this->selectedFloor = $floor->loadMissing('building')->loadCount('placements');
        $this->showFloorModal = true;
    }

    public function closeFloorModal(): void
    {
        $this->selectedFloor = null;
        $this->showFloorModal = false;
    }

    public function isModified(string $field): bool
    {
        if ($this->editingFloorId === null) {
            return false;
        }

        $currentValue = (string) ($this->{$field} ?? '');
        $originalValue = (string) ($this->originalValues[$field] ?? '');

        return $currentValue !== $originalValue;
    }

    public function saveFloor(): void
    {
        $isCreating = $this->editingFloorId === null;
        $floor = $isCreating ? new Floor() : Floor::findOrFail($this->editingFloorId);
        Gate::authorize($isCreating ? 'create' : 'update', $isCreating ? Floor::class : $floor);

        $validated = $this->validate([
            'building_id' => ['required', 'integer', 'exists:buildings,id'],
            'floor_number' => ['required', 'integer', 'min:-100', 'max:1000', Rule::unique('floors', 'floor_number')->where(fn ($query) => $query->where('building_id', $this->building_id))->ignore($floor->id)],
            'name' => ['required', 'string', 'max:255'],
        ]);

        $floor->fill($validated)->save();

        session()->flash('status', $isCreating ? 'Andar criado.' : 'Andar atualizado.');
        $this->resetForm();
    }

    public function confirmDelete(int $floorId): void
    {
        $floor = Floor::findOrFail($floorId);
        Gate::authorize('delete', $floor);

        $this->showFloorModal = false;
        $this->floorToDeleteId = $floor->id;
        $this->showDeleteModal = true;
    }

    public function deleteFloor(): void
    {
        if (!$this->floorToDeleteId) {
            return;
        }

        $floor = Floor::findOrFail($this->floorToDeleteId);
        Gate::authorize('delete', $floor);

        if ($floor->placements()->exists()) {
            session()->flash('error', 'Não é possível excluir um andar que possui posicionamentos.');
            $this->showDeleteModal = false;
            $this->floorToDeleteId = null;
            return;
        }

        $floor->delete();

        $this->showDeleteModal = false;
        $this->floorToDeleteId = null;

        session()->flash('status', 'Andar excluído.');
    }

    public function resetForm(): void
    {
        $this->reset(['editingFloorId', 'building_id', 'floor_number', 'name', 'originalValues']);
        $this->showForm = false;
        $this->selectedFloor = null;
        $this->showFloorModal = false;
        $this->resetValidation();
    }

    public function render()
    {
        return $this->view([
            'floors' => Floor::query()
                ->with('building')
                ->withCount('placements')
                ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', "%{$this->search}%")->orWhere('floor_number', $this->search)))
                ->when($this->buildingFilter !== '', fn ($query) => $query->where('building_id', $this->buildingFilter))
                ->orderBy('building_id')
                ->orderBy('floor_number')
                ->paginate(10),
            'buildings' => Building::query()->orderBy('name')->get(),
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">Andares</flux:heading>
            <flux:text>Organize os andares de cada edifício.</flux:text>
        </div>

        @can('create', App\Models\Floor::class)
            <flux:button variant="primary" icon="plus" wire:click="createFloor">Novo andar</flux:button>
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
                <flux:input wire:model.live.debounce.500ms="search" placeholder="Buscar por Nome / Nº Andar" icon="magnifying-glass" />
            </div>

            <div class="w-full sm:w-64">
                <flux:select wire:model.live="buildingFilter" placeholder="Todos os edifícios">
                    <flux:select.option value="">Todos os edifícios</flux:select.option>
                    @foreach ($buildings as $building)
                        <flux:select.option value="{{ $building->id }}">{{ $building->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>
    </div>

    @if ($showForm)
        <flux:card class="flex flex-col gap-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <flux:heading size="lg">{{ $editingFloorId ? 'Editar andar' : 'Novo andar' }}</flux:heading>
                    <flux:text size="sm" class="text-rose-500 font-medium">
                        {{ $editingFloorId ? 'Preencha apenas os campos que deseja alterar.' : 'Os campos com * são obrigatórios.' }}
                    </flux:text>
                </div>
                <flux:button variant="filled" icon="x-mark" wire:click="resetForm" aria-label="Fechar formulário" />
            </div>

            <form wire:submit="saveFloor" class="grid gap-4 md:grid-cols-2 items-start">
                <flux:field>
                    <flux:label>Edifício @if(!$editingFloorId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:select wire:model.live="building_id" placeholder="Selecione o edifício" required class="{{ $this->isModified('building_id') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}">
                        @foreach ($buildings as $building)
                            <flux:select.option value="{{ $building->id }}">{{ $building->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="building_id" />
                </flux:field>

                <flux:field>
                    <flux:label>Número do andar @if(!$editingFloorId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="floor_number"
                        type="number"
                        required
                        input:class="{{ $this->isModified('floor_number') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="floor_number" />
                </flux:field>

                <flux:field class="md:col-span-2">
                    <flux:label>Nome @if(!$editingFloorId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="name"
                        required
                        input:class="{{ $this->isModified('name') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="name" />
                </flux:field>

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
                <flux:table.column class="first:ps-4">Edifício</flux:table.column>
                <flux:table.column>Nº Andar</flux:table.column>
                <flux:table.column>Nome</flux:table.column>
                <flux:table.column>Posicionamentos</flux:table.column>
                <flux:table.column class="text-end last:pe-4">Ações</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($floors as $floor)
                    <flux:table.row :key="$floor->id" wire:click="viewFloor({{ $floor->id }})" class="cursor-pointer odd:bg-zinc-50/70 even:bg-transparent hover:bg-zinc-100 dark:odd:bg-zinc-800/20 dark:hover:bg-zinc-800/50">
                        <flux:table.cell>
                            <span class="font-medium first:ps-4">{{ $floor->building->name }}</span>
                        </flux:table.cell>
                        <flux:table.cell>{{ $floor->floor_number }}</flux:table.cell>
                        <flux:table.cell class="font-medium">{{ $floor->name }}</flux:table.cell>
                        <flux:table.cell>{{ $floor->placements_count }}</flux:table.cell>
                        <flux:table.cell class="text-end last:pe-4">
                            <div class="flex justify-end gap-2">
                                @can('view', $floor)
                                    @can('viewAny', App\Models\Blueprint::class)
                                        <flux:button variant="filled" size="sm" :href="route('floors.blueprint', $floor)" wire:navigate wire:click.stop class="border border-blue-500 ring-2 ring-blue-500/30">Planta</flux:button>
                                    @endcan
                                @endcan
                                @can('update', $floor)
                                    <flux:button variant="filled" size="sm" wire:click.stop="editFloor({{ $floor->id }})">Editar</flux:button>
                                @endcan
                                @can('delete', $floor)
                                    <flux:button variant="danger" size="sm" wire:click.stop="confirmDelete({{ $floor->id }})">Excluir</flux:button>
                                @endcan
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="first:ps-4 last:pe-4 py-4 text-zinc-600 dark:text-zinc-300">
                            Nenhum andar encontrado.
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal wire:model="showFloorModal" class="max-w-xl space-y-6">
        @if ($selectedFloor)
            <div>
                <flux:heading size="lg">Detalhes do andar</flux:heading>
            </div>
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Edifício</dt><dd class="font-medium">{{ $selectedFloor->building->name }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Número</dt><dd class="font-medium">{{ $selectedFloor->floor_number }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Nome</dt><dd class="font-medium">{{ $selectedFloor->name }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Posicionamentos</dt><dd class="font-medium">{{ $selectedFloor->placements_count }}</dd></div>
            </dl>
            <div class="flex flex-wrap justify-end gap-3 pt-2">
                @can('view', $selectedFloor)
                    @can('viewAny', App\Models\Blueprint::class)
                        <flux:button variant="filled" :href="route('floors.blueprint', $selectedFloor)" wire:navigate wire:navigate wire:click.stop class="border border-blue-500 ring-2 ring-blue-500/30">Planta</flux:button>
                    @endcan
                @endcan
                @can('update', $selectedFloor)
                    <flux:button variant="filled" wire:click="editFloor({{ $selectedFloor->id }})">Editar</flux:button>
                @endcan
                @can('delete', $selectedFloor)
                    <flux:button variant="danger" wire:click="confirmDelete({{ $selectedFloor->id }})">Excluir</flux:button>
                @endcan
                <flux:button variant="primary" wire:click="closeFloorModal">Fechar</flux:button>
            </div>
        @endif
    </flux:modal>

    <flux:modal wire:model="showDeleteModal" class="space-y-6">
        <div>
            <flux:heading size="lg">Excluir andar</flux:heading>
            <flux:text class="mt-2">Tem certeza que deseja excluir este andar? Esta ação não poderá ser desfeita.</flux:text>
        </div>

        <div class="flex gap-3 justify-end">
            <flux:button variant="filled" wire:click="$set('showDeleteModal', false)">Cancelar</flux:button>
            <flux:button variant="danger" wire:click="deleteFloor">Sim, excluir</flux:button>
        </div>
    </flux:modal>

    {{ $floors->links() }}
</div>
