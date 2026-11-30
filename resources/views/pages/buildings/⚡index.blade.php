<?php

use App\Models\Building;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Edifícios')] class extends Component {
    use WithPagination;

    public string $search = '';
    public bool $showForm = false;
    public ?int $editingBuildingId = null;
    public string $name = '';

    public bool $showDeleteModal = false;
    public ?int $buildingToDeleteId = null;
    public ?Building $selectedBuilding = null;
    public bool $showBuildingModal = false;

    public array $originalValues = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Building::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function createBuilding(): void
    {
        Gate::authorize('create', Building::class);
        $this->resetForm();
        $this->showForm = true;
    }

    public function editBuilding(int $buildingId): void
    {
        $building = Building::findOrFail($buildingId);
        Gate::authorize('update', $building);
        $this->showBuildingModal = false;

        $this->editingBuildingId = $building->id;
        $this->name = $building->name;

        $this->originalValues = [
            'name' => $this->name,
        ];

        $this->showForm = true;
    }

    public function viewBuilding(int $buildingId): void
    {
        $building = Building::findOrFail($buildingId);
        Gate::authorize('view', $building);

        $this->selectedBuilding = $building->loadCount('floors');
        $this->showBuildingModal = true;
    }

    public function closeBuildingModal(): void
    {
        $this->selectedBuilding = null;
        $this->showBuildingModal = false;
    }

    public function isModified(string $field): bool
    {
        if ($this->editingBuildingId === null) {
            return false;
        }

        $currentValue = (string) ($this->{$field} ?? '');
        $originalValue = (string) ($this->originalValues[$field] ?? '');

        return $currentValue !== $originalValue;
    }

    public function saveBuilding(): void
    {
        $isCreating = $this->editingBuildingId === null;
        $building = $isCreating ? new Building() : Building::findOrFail($this->editingBuildingId);
        Gate::authorize($isCreating ? 'create' : 'update', $isCreating ? Building::class : $building);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('buildings', 'name')->ignore($building->id)],
        ]);

        $building->fill($validated)->save();

        session()->flash('status', $isCreating ? 'Edifício criado.' : 'Edifício atualizado.');
        $this->resetForm();
    }

    public function confirmDelete(int $buildingId): void
    {
        $building = Building::findOrFail($buildingId);
        Gate::authorize('delete', $building);

        $this->showBuildingModal = false;
        $this->buildingToDeleteId = $building->id;
        $this->showDeleteModal = true;
    }

    public function deleteBuilding(): void
    {
        if (!$this->buildingToDeleteId) {
            return;
        }

        $building = Building::findOrFail($this->buildingToDeleteId);
        Gate::authorize('delete', $building);

        if ($building->floors()->exists()) {
            session()->flash('error', 'Não é possível excluir um edifício que possui andares.');
            $this->showDeleteModal = false;
            $this->buildingToDeleteId = null;
            return;
        }

        $building->delete();

        $this->showDeleteModal = false;
        $this->buildingToDeleteId = null;

        session()->flash('status', 'Edifício excluído.');
    }

    public function resetForm(): void
    {
        $this->reset(['editingBuildingId', 'name', 'originalValues']);
        $this->showForm = false;
        $this->selectedBuilding = null;
        $this->showBuildingModal = false;
        $this->resetValidation();
    }

    public function render()
    {
        return $this->view([
            'buildings' => Building::query()
                ->withCount('floors')
                ->when($this->search !== '', fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
                ->orderBy('name')
                ->paginate(10),
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">Edifícios</flux:heading>
            <flux:text>Gerencie os locais atendidos.</flux:text>
        </div>

        @can('create', App\Models\Building::class)
            <flux:button variant="primary" icon="plus" wire:click="createBuilding">Novo edifício</flux:button>
        @endcan
    </div>

    @if (session('status'))
        <flux:callout variant="success">{{ session('status') }}</flux:callout>
    @endif

    @if (session('error'))
        <flux:callout variant="danger">{{ session('error') }}</flux:callout>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center items-stretch">
        <div class="flex-1 max-w-md">
            <flux:input wire:model.live.debounce.500ms="search" placeholder="Buscar por Nome" icon="magnifying-glass" />
        </div>
    </div>

    @if ($showForm)
        <flux:card class="flex flex-col gap-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <flux:heading size="lg">{{ $editingBuildingId ? 'Editar edifício' : 'Novo edifício' }}</flux:heading>
                    <flux:text size="sm" class="text-rose-500 font-medium">
                        {{ $editingBuildingId ? 'Preencha apenas os campos que deseja alterar.' : 'Os campos com * são obrigatórios.' }}
                    </flux:text>
                </div>
                <flux:button variant="filled" icon="x-mark" wire:click="resetForm" aria-label="Fechar formulário" />
            </div>

            <form wire:submit="saveBuilding" class="flex flex-col gap-4">
                <flux:field>
                    <flux:label>Nome @if(!$editingBuildingId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="name"
                        required
                        input:class="{{ $this->isModified('name') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="name" />
                </flux:field>

                <div class="flex gap-3">
                    <flux:button variant="primary" type="submit">Salvar</flux:button>
                    <flux:button type="button" wire:click="resetForm">Cancelar</flux:button>
                </div>
            </form>
        </flux:card>
    @endif

    <flux:card class="overflow-x-auto p-0">
        <flux:table>
            <flux:table.columns class="bg-zinc-200 dark:bg-zinc-800">
                <flux:table.column class="first:ps-4">Nome</flux:table.column>
                <flux:table.column>Andares</flux:table.column>
                <flux:table.column class="text-end last:pe-4">Ações</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($buildings as $building)
                    <flux:table.row :key="$building->id" wire:click="viewBuilding({{ $building->id }})" class="cursor-pointer odd:bg-zinc-50/70 even:bg-transparent hover:bg-zinc-100 dark:odd:bg-zinc-800/20 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="font-medium first:ps-4">{{ $building->name }}</flux:table.cell>
                        <flux:table.cell>{{ $building->floors_count }}</flux:table.cell>
                        <flux:table.cell class="text-end last:pe-4">
                            <div class="flex justify-end gap-2">
                                @can('update', $building)
                                    <flux:button variant="filled" size="sm" wire:click.stop="editBuilding({{ $building->id }})">Editar</flux:button>
                                @endcan
                                @can('delete', $building)
                                    <flux:button variant="danger" size="sm" wire:click.stop="confirmDelete({{ $building->id }})">Excluir</flux:button>
                                @endcan
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="3" class="first:ps-4 last:pe-4 py-4 text-zinc-600 dark:text-zinc-400">
                            Nenhum edifício encontrado.
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal wire:model="showBuildingModal" class="max-w-xl space-y-6">
        @if ($selectedBuilding)
            <div>
                <flux:heading size="lg">Detalhes do edifício</flux:heading>
            </div>
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Nome</dt><dd class="font-medium">{{ $selectedBuilding->name }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Andares</dt><dd class="font-medium">{{ $selectedBuilding->floors_count }}</dd></div>
            </dl>
            <div class="flex flex-wrap justify-end gap-3 pt-2">
                @can('update', $selectedBuilding)
                    <flux:button variant="filled" wire:click="editBuilding({{ $selectedBuilding->id }})">Editar</flux:button>
                @endcan
                @can('delete', $selectedBuilding)
                    <flux:button variant="danger" wire:click="confirmDelete({{ $selectedBuilding->id }})">Excluir</flux:button>
                @endcan
                <flux:button variant="primary" wire:click="closeBuildingModal">Fechar</flux:button>
            </div>
        @endif
    </flux:modal>

    <flux:modal wire:model="showDeleteModal" class="space-y-6">
        <div>
            <flux:heading size="lg">Excluir edifício</flux:heading>
            <flux:text class="mt-2">Tem certeza que deseja excluir este edifício? Esta ação não poderá ser desfeita.</flux:text>
        </div>

        <div class="flex gap-3 justify-end">
            <flux:button variant="filled" wire:click="$set('showDeleteModal', false)">Cancelar</flux:button>
            <flux:button variant="danger" wire:click="deleteBuilding">Sim, excluir</flux:button>
        </div>
    </flux:modal>

    {{ $buildings->links() }}
</div>
