<?php

use Carbon\CarbonImmutable;
use App\Models\Extinguisher;
use App\Models\Inspection;
use App\Models\Placement;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Auditoria')] class extends Component {
    use WithPagination;

    public string $search = '';
    public string $dateFilter = '';
    public ?Activity $selectedActivity = null;
    public bool $showActivityModal = false;

    public function mount(): void
    {
        Gate::authorize('audit.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedDateFilter(): void
    {
        $this->resetPage();
    }

    public function viewActivity(int $activityId): void
    {
        Gate::authorize('audit.view');

        $this->selectedActivity = Activity::query()
            ->with(['causer', 'subject'])
            ->findOrFail($activityId);
        $this->showActivityModal = true;
    }

    public function closeActivityModal(): void
    {
        $this->selectedActivity = null;
        $this->showActivityModal = false;
    }

    public function subjectLabel(?string $subjectType): string
    {
        return match ($subjectType) {
            App\Models\User::class => 'Usuário',
            App\Models\Extinguisher::class => 'Extintor',
            App\Models\Placement::class => 'Posicionamento',
            App\Models\Inspection::class => 'Inspeção',
            App\Models\Building::class => 'Edifício',
            App\Models\Floor::class => 'Andar',
            App\Models\Blueprint::class => 'Planta',
            default => 'Registro',
        };
    }

    public function displayFieldValue(Activity $activity, string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($field === 'is_active') {
            return in_array($value, [true, 1, '1', 'true'], true) ? 'Ativo' : 'Inativo';
        }

        if (in_array($field, ['next_refill_date', 'inspection_date'], true)) {
            return CarbonImmutable::parse((string) $value)->format('d-m-Y');
        }

        $relatedValue = match ($field) {
            'extinguisher_id' => $activity->subject_type === Inspection::class
                ? $this->extinguisherReference((int) $value)
                : Extinguisher::query()->find($value)?->serial_number,
            'placement_id' => Placement::query()->find($value)?->code,
            'extinguisher_type_id' => App\Models\ExtinguisherType::query()->find($value)?->name,
            'extinguisher_brand_id' => App\Models\ExtinguisherBrand::query()->find($value)?->name,
            'supplier_id' => App\Models\ExtinguisherSupplier::query()->find($value)?->name,
            'building_id' => App\Models\Building::query()->find($value)?->name,
            'floor_id' => $this->floorReference((int) $value),
            'inspector_id' => User::query()->find($value)?->name,
            default => null,
        };

        return $relatedValue ?? $this->displayValue($value);
    }

    public function extinguisherReference(int $extinguisherId): ?string
    {
        $extinguisher = Extinguisher::query()->with('placement')->find($extinguisherId);

        return $extinguisher === null
            ? null
            : trim(($extinguisher->placement?->code ?? 'Sem posicionamento').' '.$extinguisher->serial_number);
    }

    public function floorReference(int $floorId): ?string
    {
        $floor = App\Models\Floor::query()->with('building')->find($floorId);

        return $floor === null
            ? null
            : 'Andar '.preg_replace('/^andar\s+/i', '', trim((string) $floor->name)).' edifício: '.($floor->building?->name ?? 'sem edifício');
    }

    public function activityDescription(Activity $activity): string
    {
        return match ($activity->description) {
            'Extinguisher deleted' => 'Extintor excluído',
            'Placement deleted' => 'Posicionamento excluído',
            default => $activity->description,
        };
    }

    public function fieldLabel(Activity $activity, string $field): string
    {
        $labels = match ($activity->subject_type) {
            App\Models\Placement::class => [
                'location_description' => 'desc_localização',
            ],
            App\Models\Extinguisher::class => [
                'placement_id' => 'código',
                'extinguisher_type_id' => 'tipo',
                'capacity' => 'capacidade',
                'maintenance_seal' => 'selo_inmetro',
                'status' => 'estado',
                'next_refill_date' => 'recarga',
                'next_maintenance_year' => 'reteste',
                'notes' => 'observações',
            ],
            App\Models\Inspection::class => [
                'inspector_id' => 'inspetor',
                'inspection_date' => 'data da inspeção',
                'notes' => 'observações',
            ],
            default => [],
        };

        if (isset($labels[$field])) {
            return $labels[$field];
        }

        return trans('validation.attributes.'.$field, [], 'pt_BR') !== 'validation.attributes.'.$field
            ? trans('validation.attributes.'.$field)
            : match ($field) {
                'is_active' => 'estado',
                'role' => 'função',
                default => $field,
            };
    }

    public function displayValue(mixed $value): string
    {
        return match ((string) $value) {
            'active' => 'Ativo',
            'maintenance' => 'Em manutenção',
            'decommissioned' => 'Desativado',
            default => is_scalar($value) || $value === null ? (string) ($value ?? '—') : json_encode($value),
        };
    }

    public function subjectValue(?object $subject): string
    {
        if ($subject === null) {
            return 'Registro removido';
        }

        return match (true) {
            $subject instanceof App\Models\User => $subject->name,
            $subject instanceof Extinguisher => $subject->serial_number,
            $subject instanceof Placement => $subject->code,
            $subject instanceof App\Models\Inspection => $this->inspectionSubjectValue($subject),
            $subject instanceof App\Models\Building => $subject->name,
            $subject instanceof App\Models\Floor => $subject->name,
            $subject instanceof App\Models\Blueprint => $subject->name,
            default => 'Registro',
        };
    }

    public function inspectionSubjectValue(App\Models\Inspection $inspection): string
    {
        $inspection->loadMissing('extinguisher.placement');

        return collect([
            $inspection->extinguisher?->placement?->code,
            $inspection->extinguisher?->serial_number,
        ])->filter()->implode(' ') ?: 'Inspeção';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function activityChanges(Activity $activity): array
    {
        $changes = $activity->changes;

        if ($changes->isNotEmpty()) {
            $old = $this->formatChanges($activity, $changes->get('old', []), $changes->get('attributes', []));
            $new = $this->formatChanges($activity, $changes->get('attributes', []), $changes->get('old', []));

            return array_filter([
                'Antes' => $old,
                'Depois' => $new,
            ]);
        }

        return $activity->properties->isNotEmpty()
            ? ['Detalhes' => $activity->properties->toArray()]
            : [];
    }

    /**
     * @param array<string, mixed> $changes
     * @param array<string, mixed> $otherChanges
     * @return array<string, mixed>
     */
    public function formatChanges(Activity $activity, array $changes, array $otherChanges): array
    {
        $formatted = [];

        foreach ($changes as $field => $value) {
            if ($activity->subject_type === App\Models\Inspection::class && $field === 'status') {
                continue;
            }

            if ($activity->subject_type === App\Models\Extinguisher::class && $field === 'capacity_unit') {
                continue;
            }

            if ($activity->subject_type === App\Models\Extinguisher::class && $field === 'capacity') {
                $unit = $changes['capacity_unit'] ?? $otherChanges['capacity_unit'] ?? $activity->subject?->capacity_unit;
                $value = trim((string) $value.' '.(string) ($unit ?? ''));
            }

            $formatted[$field] = $value;
        }

        return $formatted;
    }

    public function render()
    {
        $search = trim($this->search);

        return $this->view([
            'activities' => Activity::query()
                ->with(['causer', 'subject'])
                ->when($search !== '', function ($query) use ($search): void {
                    $like = "%{$search}%";

                    $query->where(function ($query) use ($like): void {
                        $query->whereHas('causer', fn ($causer) => $causer->where('name', 'like', $like)->orWhere('email', 'like', $like))
                            ->orWhere(function ($query) use ($like): void {
                                $query->where('subject_type', Extinguisher::class)
                                ->whereIn('subject_id', Extinguisher::query()->select('id')->where('serial_number', 'like', $like)->orWhereHas('placement', fn ($placement) => $placement->where('code', 'like', $like)));
                            })
                            ->orWhere(function ($query) use ($like): void {
                                $query->where('subject_type', Placement::class)
                                    ->whereIn('subject_id', Placement::query()->select('id')->where('code', 'like', $like));
                            })
                            ->orWhere(function ($query) use ($like): void {
                                $query->where('subject_type', Inspection::class)
                                    ->whereIn('subject_id', Inspection::query()->whereHas('extinguisher', function ($extinguisher) use ($like): void {
                                        $extinguisher->where('serial_number', 'like', $like)
                                            ->orWhereHas('placement', fn ($placement) => $placement->where('code', 'like', $like));
                                    })->select('id'));
                            })
                            ->orWhere(function ($query) use ($like): void {
                                $query->where('subject_type', User::class)
                                    ->whereIn('subject_id', User::query()->select('id')->where('name', 'like', $like)->orWhere('email', 'like', $like));
                            });
                    });
                })
                ->when($this->dateFilter !== '', fn ($query) => $query->whereDate('created_at', $this->dateFilter))
                ->latest('created_at')
                ->latest('id')
                ->paginate(20),
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-col gap-1">
        <flux:heading size="xl">Auditoria</flux:heading>
        <flux:text>Consulte as ações importantes realizadas no sistema.</flux:text>
    </div>

    <div class="flex flex-col items-stretch gap-3 sm:flex-row sm:items-center">
        <div class="max-w-md flex-1">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Buscar por Código / Nº Casco / Usuário" icon="magnifying-glass" />
        </div>
        <div class="w-full sm:w-64">
            <flux:input wire:model.live="dateFilter" type="date" />
        </div>
    </div>

    <flux:card class="overflow-x-auto p-0">
        <flux:table>
            <flux:table.columns class="bg-zinc-200 dark:bg-zinc-800">
                <flux:table.column class="first:ps-4">Data</flux:table.column>
                <flux:table.column>Usuário</flux:table.column>
                <flux:table.column>Ação</flux:table.column>
                <flux:table.column>Entidade</flux:table.column>
                <flux:table.column class="last:pe-4">Alterações</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($activities as $activity)
                    <flux:table.row wire:key="activity-{{ $activity->id }}" wire:click="viewActivity({{ $activity->id }})" class="cursor-pointer odd:bg-zinc-50/70 even:bg-transparent hover:bg-zinc-100 dark:odd:bg-zinc-800/20 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="font-medium first:ps-4">{{ $activity->created_at?->format('d-m-Y H:i') }}</flux:table.cell>
                        <flux:table.cell>{{ $activity->causer?->name ?? 'Sistema' }}</flux:table.cell>
                        <flux:table.cell>{{ $this->activityDescription($activity) }}</flux:table.cell>
                        <flux:table.cell>
                            {{ $this->subjectLabel($activity->subject_type) }}:
                            {{ $this->subjectValue($activity->subject) }}
                        </flux:table.cell>
                        <flux:table.cell class="last:pe-4">
                            @if ($this->activityChanges($activity) !== [])
                                <details @click.stop>
                                    <summary class="cursor-pointer text-sm text-blue-600 dark:text-blue-400">Ver alterações</summary>
                                    <dl class="mt-2 flex flex-col gap-1 text-xs">
                                        @foreach ($this->activityChanges($activity) as $changeType => $changes)
                                            @foreach ($changes as $field => $value)
                                                <div class="{{ $changeType === 'Antes' ? 'text-rose-500' : 'text-emerald-600 dark:text-emerald-400' }}">
                                                    <dt class="inline font-medium">{{ $changeType }} - {{ $this->fieldLabel($activity, $field) }}:</dt>
                                                    <dd class="inline">{{ $this->displayFieldValue($activity, $field, $value) }}</dd>
                                                </div>
                                            @endforeach
                                        @endforeach
                                    </dl>
                                </details>
                            @else
                                <span class="text-zinc-600 dark:text-zinc-300">—</span>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="first:ps-4 last:pe-4 py-4 text-zinc-600 dark:text-zinc-300">Nenhuma atividade registrada.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal wire:model="showActivityModal" class="max-w-3xl space-y-6">
        @if ($selectedActivity)
            <div>
                <flux:heading size="lg">Detalhes da atividade</flux:heading>
            </div>
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Data</dt><dd class="font-medium">{{ $selectedActivity->created_at?->format('d-m-Y H:i') }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Usuário</dt><dd class="font-medium">{{ $selectedActivity->causer?->name ?? 'Sistema' }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Ação</dt><dd class="font-medium">{{ $this->activityDescription($selectedActivity) }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Entidade</dt><dd class="font-medium">{{ $this->subjectLabel($selectedActivity->subject_type) }}: {{ $this->subjectValue($selectedActivity->subject) }}</dd></div>
            </dl>

            @if ($this->activityChanges($selectedActivity) !== [])
                <div class="space-y-2">
                    <flux:heading size="sm">Alterações</flux:heading>
                    <div class="max-h-80 overflow-y-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                        @foreach ($this->activityChanges($selectedActivity) as $changeType => $changes)
                            @foreach ($changes as $field => $value)
                                <div class="flex justify-between gap-4 border-b border-zinc-100 px-3 py-2 text-sm last:border-b-0 dark:border-zinc-800">
                                    <span class="font-medium">{{ $changeType }} - {{ $this->fieldLabel($selectedActivity, $field) }}</span>
                                    <span class="{{ $changeType === 'Antes' ? 'text-rose-500' : 'text-green-600 dark:text-green-400' }}">{{ $this->displayFieldValue($selectedActivity, $field, $value) }}</span>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            @else
                <flux:text size="sm" class="text-zinc-600 dark:text-zinc-300">Esta atividade não possui alterações detalhadas.</flux:text>
            @endif

            <div class="flex flex-wrap justify-end gap-3 pt-2">
                <flux:button variant="primary" wire:click="closeActivityModal">Fechar</flux:button>
            </div>
        @endif
    </flux:modal>

    {{ $activities->links() }}
</div>
