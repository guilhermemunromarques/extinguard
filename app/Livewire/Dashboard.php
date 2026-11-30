<?php

namespace App\Livewire;

use App\ExtinguisherStatus;
use App\Models\Building;
use App\Models\Extinguisher;
use App\Models\ExtinguisherType;
use App\Models\Floor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Painel')]
class Dashboard extends Component
{
    public string $typeFilter = '';

    public string $buildingFilter = '';

    public string $floorFilter = '';

    public function mount(): void
    {
        Gate::authorize('dashboard.view');
    }

    public function updatedBuildingFilter(): void
    {
        if ($this->floorFilter !== '' && ! Floor::query()
            ->whereKey($this->floorFilter)
            ->where('building_id', $this->buildingFilter)
            ->exists()) {
            $this->floorFilter = '';
        }
    }

    public function render(): View
    {
        $data = $this->dashboardData();

        return view('pages.dashboard.dashboard', [
            ...$data,
            'activeStatus' => ExtinguisherStatus::Active->value,
            'maintenanceStatus' => ExtinguisherStatus::Maintenance->value,
            'buildingTotal' => Building::query()->count(),
            'floorTotal' => Floor::query()->count(),
            'typeTotal' => ExtinguisherType::query()->count(),
        ]);
    }

    /**
     * @return array{
     *     extinguishers: Collection<int, Extinguisher>,
     *     types: Collection<int, ExtinguisherType>,
     *     buildings: Collection<int, Building>,
     *     floors: Collection<int, Floor>,
     *     totalExtinguishers: int,
     *     statusCounts: Collection<int|string, int>,
     *     typeCounts: Collection<string, int>,
     *     buildingCounts: Collection<string, int>,
     *     floorCounts: Collection<string, int>
     * }
     */
    private function dashboardData(): array
    {
        $extinguishers = Extinguisher::query()
            ->with(['type', 'placement.floor.building'])
            ->when($this->typeFilter !== '', fn ($query) => $query->where('extinguisher_type_id', $this->typeFilter))
            ->when($this->buildingFilter !== '', fn ($query) => $query->whereHas('placement.floor', fn ($floor) => $floor->where('building_id', $this->buildingFilter)))
            ->when($this->floorFilter !== '', fn ($query) => $query->whereHas('placement', fn ($placement) => $placement->where('floor_id', $this->floorFilter)))
            ->get();

        return [
            'extinguishers' => $extinguishers,
            'types' => ExtinguisherType::query()->orderBy('name')->get(),
            'buildings' => Building::query()->orderBy('name')->get(),
            'floors' => Floor::query()
                ->with('building')
                ->when($this->buildingFilter !== '', fn ($query) => $query->where('building_id', $this->buildingFilter))
                ->orderBy('name')
                ->get(),
            'totalExtinguishers' => $extinguishers->count(),
            'statusCounts' => $extinguishers->countBy(fn (Extinguisher $extinguisher): string => (string) $extinguisher->getRawOriginal('status')),
            'typeCounts' => $extinguishers
                ->groupBy(fn (Extinguisher $extinguisher): string => (string) ($extinguisher->type?->name ?? 'Sem tipo'))
                ->map->count()
                ->sortKeys(),
            'buildingCounts' => $extinguishers
                ->groupBy(fn (Extinguisher $extinguisher): string => (string) ($extinguisher->placement?->floor?->building?->name ?? 'Sem edifício'))
                ->map->count()
                ->sortKeys(),
            'floorCounts' => $extinguishers
                ->groupBy(fn (Extinguisher $extinguisher): string => sprintf(
                    '%s / %s',
                    $extinguisher->placement?->floor?->building?->name ?? 'Sem edifício',
                    $extinguisher->placement?->floor?->name ?? 'Sem andar',
                ))
                ->map->count()
                ->sortKeys(),
        ];
    }
}
