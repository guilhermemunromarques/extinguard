<?php

use App\Models\Extinguisher;
use App\Models\Inspection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Inspeções')] class extends Component {
    use WithFileUploads, WithPagination;

    public string $search = '';
    public string $dateFilter = '';
    public bool $showForm = false;
    public ?int $selectedExtinguisherId = null;
    public string $extinguisherSearch = '';
    public string $inspection_date = '';
    public string $notes = '';
    public array $checklist = [];
    public array $photos = [];

    public ?Inspection $selectedInspection = null;
    public bool $showInspectionModal = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', Inspection::class);
        $this->resetForm();

        $extinguisherId = request()->integer('extinguisher');
        if ($extinguisherId > 0 && Extinguisher::query()->whereKey($extinguisherId)->exists()) {
            $this->selectedExtinguisherId = $extinguisherId;
            $this->extinguisherSearch = (string) Extinguisher::query()->whereKey($extinguisherId)->value('serial_number');
            $this->showForm = true;
        }
    }

    public function updatedSearch(): void { $this->resetPage(); }
    public function updatedDateFilter(): void { $this->resetPage(); }

    public function startInspection(?int $extinguisherId = null): void
    {
        Gate::authorize('create', Inspection::class);
        $this->resetForm();
        $this->selectedExtinguisherId = $extinguisherId;
        if ($extinguisherId !== null) {
            $this->extinguisherSearch = (string) Extinguisher::query()->whereKey($extinguisherId)->value('serial_number');
        }
        $this->showForm = true;
    }

    public function selectExtinguisher(int $extinguisherId): void
    {
        $extinguisher = Extinguisher::query()->findOrFail($extinguisherId);
        $this->selectedExtinguisherId = $extinguisher->id;
        $this->extinguisherSearch = $extinguisher->serial_number;
    }

    public function viewInspection(int $inspectionId): void
    {
        $this->selectedInspection = Inspection::query()
            ->with(['extinguisher.type', 'extinguisher.brand', 'inspector', 'items'])
            ->findOrFail($inspectionId);

        $this->showInspectionModal = true;
    }

    public function closeInspectionModal(): void
    {
        $this->selectedInspection = null;
        $this->showInspectionModal = false;
    }

    public function removePendingPhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    public function saveInspection(): void
    {
        Gate::authorize('create', Inspection::class);

        $checklistRules = [];
        foreach (array_keys(config('inspections.checklist', [])) as $key) {
            $checklistRules["checklist.{$key}"] = ['required', Rule::in(array_keys(config('inspections.results', [])))];
        }

        $validated = $this->validate([
            'selectedExtinguisherId' => ['required', 'integer', 'exists:extinguishers,id'],
            'inspection_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ...$checklistRules,
        ]);

        $inspection = DB::transaction(function () use ($validated): Inspection {
            $inspection = Inspection::query()->create([
                'extinguisher_id' => $validated['selectedExtinguisherId'],
                'inspector_id' => auth()->id(),
                'inspection_date' => $validated['inspection_date'],
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach (config('inspections.checklist', []) as $key => $label) {
                $inspection->items()->create([
                    'key' => $key,
                    'label' => $label,
                    'result' => $validated['checklist'][$key],
                ]);
            }

            return $inspection;
        });

        foreach ($this->photos as $photo) {
            $inspection->addMedia($photo->getRealPath())
                ->usingFileName($photo->getClientOriginalName())
                ->toMediaCollection('inspection-photos');
        }

        session()->flash('status', 'Inspeção registrada.');
        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->selectedExtinguisherId = null;
        $this->extinguisherSearch = '';
        $this->inspection_date = now()->toDateString();
        $this->notes = '';
        $this->photos = [];
        $this->checklist = collect(config('inspections.checklist', []))
            ->mapWithKeys(fn (string $label, string $key): array => [$key => null])
            ->all();
        $this->showForm = false;
        $this->resetValidation();
    }

    private function resultLabel(?string $result): string
    {
        return config("inspections.results.{$result}", 'Não informado');
    }

    public function getExtinguisherResultsProperty()
    {
        return Extinguisher::query()
            ->with(['type', 'brand'])
            ->when($this->extinguisherSearch !== '', function ($query) {
                $query->where('serial_number', 'like', "%{$this->extinguisherSearch}%");
            })
            ->orderBy('serial_number')
            ->limit(5)
            ->get();
    }

    public function render()
    {
        $inspections = Inspection::query()
            ->with(['extinguisher.type', 'extinguisher.brand', 'inspector', 'items'])
            ->when($this->search !== '', function ($query) {
                $query->where(function ($sub) {
                    $sub->whereHas('extinguisher', fn ($q) => $q->where('serial_number', 'like', "%{$this->search}%"))
                        ->orWhereHas('inspector', fn ($q) => $q->where('name', 'like', "%{$this->search}%")->orWhere('email', 'like', "%{$this->search}%"))
                        ->orWhere('notes', 'like', "%{$this->search}%");
                });
            })
            ->when($this->dateFilter !== '', fn ($query) => $query->whereDate('inspection_date', $this->dateFilter))
            ->orderByDesc('inspection_date')
            ->orderByDesc('id')
            ->paginate(10);

        return $this->view([
            'inspections' => $inspections,
            'extinguisherResults' => $this->extinguisherResults,
            'checklistLabels' => config('inspections.checklist', []),
            'resultLabels' => config('inspections.results', []),
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">Inspeções</flux:heading>
            <flux:text>Registre e consulte inspeções dos extintores.</flux:text>
        </div>

        @can('create', App\Models\Inspection::class)
            <flux:button variant="primary" icon="plus" wire:click="startInspection">Nova inspeção</flux:button>
        @endcan
    </div>

    @if (session('status'))
        <flux:callout variant="success">{{ session('status') }}</flux:callout>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center items-stretch">
        <div class="flex-1 max-w-md">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Buscar por Nº Casco / Inspetor / Observações" icon="magnifying-glass" />
        </div>

        <div class="w-full sm:w-64">
            <flux:input wire:model.live="dateFilter" type="date" />
        </div>
    </div>

    @if ($showForm)
        <flux:card class="flex flex-col gap-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <flux:heading size="lg">Nova inspeção</flux:heading>
                    <flux:text size="sm" class="text-rose-500 font-medium">
                        Os campos com <span class="text-rose-500">*</span> são obrigatórios.
                    </flux:text>
                </div>
                <flux:button variant="filled" icon="x-mark" wire:click="resetForm" aria-label="Fechar formulário" />
            </div>

            <form wire:submit="saveInspection" class="flex flex-col gap-5">
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="relative" x-data="{ open: false }" @click.away="open = false">
                        <flux:field>
                            <flux:label>Extintor <span class="text-rose-500">*</span></flux:label>
                            <flux:input
                                wire:model.live.debounce.500ms="extinguisherSearch"
                                @focus="open = true"
                                placeholder="Buscar por Nº do casco..."
                                icon="magnifying-glass"
                                required
                            />
                            <flux:error name="selectedExtinguisherId" />
                        </flux:field>

                        <div x-show="open" class="absolute z-50 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                            @forelse ($extinguisherResults as $extinguisher)
                                <button
                                    type="button"
                                    wire:key="inspection-extinguisher-result-{{ $extinguisher->id }}"
                                    wire:click="selectExtinguisher({{ $extinguisher->id }})"
                                    @click="open = false"
                                    class="flex w-full flex-col px-3 py-2 text-left text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800"
                                >
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $extinguisher->serial_number }}</span>
                                    <span class="text-xs text-zinc-600 dark:text-zinc-300">{{ $extinguisher->type?->name ?: 'Sem tipo' }} · {{ $extinguisher->brand?->name ?: 'Sem marca' }}</span>
                                </button>
                            @empty
                                <div class="px-3 py-2 text-sm text-zinc-600 dark:text-zinc-300">Nenhum extintor encontrado.</div>
                            @endforelse
                        </div>
                    </div>
                    <flux:field>
                        <flux:label>Data da inspeção <span class="text-rose-500">*</span></flux:label>
                        <flux:input wire:model="inspection_date" type="date" required />
                        <flux:error name="inspection_date" />
                    </flux:field>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    @foreach ($checklistLabels as $key => $label)
                        <flux:field>
                            <flux:label>{{ $label }} <span class="text-rose-500">*</span></flux:label>
                            <div class="flex flex-wrap gap-x-5 gap-y-3 pt-2">
                                @foreach ($resultLabels as $result => $resultLabel)
                                    <label wire:key="inspection-result-{{ $key }}-{{ $result }}" class="inline-flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                        <input type="radio" wire:model="checklist.{{ $key }}" value="{{ $result }}" required class="border-zinc-300 text-blue-600 focus:ring-blue-500 dark:border-zinc-600 dark:bg-zinc-800" />
                                        <span>{{ $resultLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <flux:error name="checklist.{{ $key }}" />
                        </flux:field>
                    @endforeach
                </div>

                <flux:textarea wire:model="notes" label="Observações" />

                <flux:field>
                    <flux:label>Fotos</flux:label>
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                        <label class="cursor-pointer inline-flex items-center justify-center rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-700 shadow-sm hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700 transition-colors">
                            <span>Selecionar arquivos</span>
                            <input wire:model="photos" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" multiple class="sr-only" />
                        </label>
                        <span class="text-sm font-medium text-amber-600 dark:text-amber-400">
                            @if (!empty($photos))
                                {{ count($photos) }} {{ count($photos) === 1 ? 'arquivo selecionado' : 'arquivos selecionados' }}
                            @else
                                Nenhum arquivo selecionado
                            @endif
                        </span>
                    </div>
                    <flux:error name="photos" />
                    <flux:error name="photos.*" />
                    <div wire:loading wire:target="photos" class="flex items-center gap-2 text-sm text-blue-600 dark:text-blue-400">
                        <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"></path>
                        </svg>
                        Enviando fotos...
                    </div>
                    <flux:text size="sm" class="text-zinc-600 dark:text-zinc-300">
                        Formatos aceitos: JPG, JPEG, PNG e WEBP. Até 5 MB por foto e 10 fotos por inspeção.
                    </flux:text>
                    @if (!empty($photos))
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            @foreach ($photos as $index => $photo)
                                <div wire:key="pending-photo-{{ $index }}" class="relative overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
                                    <img src="{{ $photo->temporaryUrl() }}" alt="Pré-visualização da foto {{ $index + 1 }}" class="aspect-square w-full object-cover" />
                                    <flux:button
                                        type="button"
                                        variant="danger"
                                        size="sm"
                                        icon="x-mark"
                                        wire:click="removePendingPhoto({{ $index }})"
                                        class="absolute right-1 top-1"
                                        aria-label="Remover foto selecionada"
                                    />
                                </div>
                            @endforeach
                        </div>
                    @endif
                </flux:field>

                <div class="flex gap-3">
                    <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="saveInspection,photos">
                        <span wire:loading.remove wire:target="saveInspection">Salvar inspeção</span>
                        <span wire:loading wire:target="saveInspection">Salvando...</span>
                    </flux:button>
                    <flux:button type="button" wire:click="resetForm">Cancelar</flux:button>
                </div>
            </form>
        </flux:card>
    @endif

    <flux:card class="overflow-x-auto p-0">
        <flux:table>
            <flux:table.columns class="bg-zinc-200 dark:bg-zinc-800">
                <flux:table.column class="first:ps-4">Data</flux:table.column>
                <flux:table.column>Extintor</flux:table.column>
                <flux:table.column>Inspetor</flux:table.column>
                <flux:table.column>Resultado</flux:table.column>
                <flux:table.column class="last:pe-4">Observações</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($inspections as $inspection)
                    <flux:table.row :key="$inspection->id" wire:click="viewInspection({{ $inspection->id }})" class="cursor-pointer odd:bg-zinc-50/70 even:bg-transparent hover:bg-zinc-100 dark:odd:bg-zinc-800/20 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="font-medium first:ps-4">{{ $inspection->inspection_date->format('d-m-Y') }}</flux:table.cell>
                        <flux:table.cell>{{ $inspection->extinguisher->serial_number }}</flux:table.cell>
                        <flux:table.cell>{{ $inspection->inspector?->name ?: 'Usuário removido' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:button variant="subtle" size="sm" icon="eye" wire:click.stop="viewInspection({{ $inspection->id }})">
                                Ver detalhes
                            </flux:button>
                        </flux:table.cell>
                        <flux:table.cell class="last:pe-4">{{ $inspection->notes ?: 'Não informado' }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="first:ps-4 last:pe-4 py-4 text-zinc-600 dark:text-zinc-300">
                            Nenhuma inspeção encontrada.
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <!-- Inspection Details Modal -->
    <flux:modal wire:model="showInspectionModal" class="max-w-3xl space-y-6">
        @if ($selectedInspection)
            <div>
                <flux:heading size="lg">Detalhes da Inspeção</flux:heading>
                <div class="text-sm text-zinc-600 dark:text-zinc-300">
                    <span class="whitespace-nowrap">Extintor: <strong>{{ $selectedInspection->extinguisher?->serial_number }}</strong> |</span>
                    <span class="whitespace-nowrap">Inspetor: <strong>{{ $selectedInspection->inspector?->name }}</strong> |</span>
                    <span class="whitespace-nowrap">Data: <strong>{{ $selectedInspection->inspection_date->format('d-m-Y') }}</strong></span>
                </div>
            </div>

            <div class="space-y-3">
                <flux:heading size="sm">Checklist de Itens</flux:heading>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-[34rem] overflow-y-auto pr-1">
                    @foreach ($selectedInspection->items as $item)
                        <div class="flex items-center justify-between rounded-lg border border-zinc-200 bg-zinc-50/50 p-2.5 text-sm dark:border-zinc-700 dark:bg-zinc-800/50">
                            <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $item->label }}</span>
                            @php
                                $badgeColor = match ($item->result) {
                                    'passed' => 'emerald',
                                    'failed' => 'rose',
                                    default => 'zinc',
                                };
                            @endphp
                            <flux:badge size="sm" :color="$badgeColor">{{ $this->resultLabel($item->result) }}</flux:badge>
                        </div>
                    @endforeach
                </div>
            </div>

            @if ($selectedInspection->notes)
                <div class="space-y-1">
                    <flux:heading size="sm">Observações</flux:heading>
                    <flux:text class="text-sm bg-zinc-50 dark:bg-zinc-800 p-3 rounded-lg border border-zinc-200 dark:border-zinc-700">{{ $selectedInspection->notes }}</flux:text>
                </div>
            @endif

            <div class="space-y-2">
                <flux:heading size="sm">Fotos Anexadas</flux:heading>
                <div class="flex flex-wrap gap-3">
                    @forelse ($selectedInspection->getMedia('inspection-photos') as $media)
                        <a href="{{ route('inspections.media', [$selectedInspection, $media]) }}" target="_blank" class="block size-20 rounded-lg overflow-hidden border border-zinc-200 dark:border-zinc-700 hover:opacity-90 transition-opacity shadow-sm">
                            <img src="{{ route('inspections.media', [$selectedInspection, $media]) }}" alt="Foto da inspeção" class="size-full object-cover" />
                        </a>
                    @empty
                        <flux:text size="sm" class="text-zinc-600 dark:text-zinc-300 italic">Nenhuma foto anexada para esta inspeção.</flux:text>
                    @endforelse
                </div>
            </div>

            <div class="flex flex-wrap justify-end gap-3 pt-2">
                @can('create', App\Models\Inspection::class)
                    @if ($selectedInspection->extinguisher)
                        <flux:button variant="filled" :href="route('inspections.index', ['extinguisher' => $selectedInspection->extinguisher_id])" wire:navigate>Nova inspeção deste extintor</flux:button>
                    @endif
                @endcan
                <flux:button variant="primary" wire:click="closeInspectionModal">Fechar</flux:button>
            </div>
        @endif
    </flux:modal>

    {{ $inspections->links() }}

</div>
