<?php

namespace App\Actions;

use App\Models\Extinguisher;
use App\Models\Placement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LogicException;

class AssignExtinguisherToPlacement
{
    public function execute(Placement $placement, Extinguisher $extinguisher): void
    {
        Gate::authorize('assignExtinguisher', $placement);
        Gate::authorize('update', $extinguisher);

        DB::transaction(function () use ($placement, $extinguisher): void {
            $placement = Placement::query()
                ->with('extinguisher')
                ->lockForUpdate()
                ->findOrFail($placement->id);
            $extinguisher = Extinguisher::query()
                ->lockForUpdate()
                ->findOrFail($extinguisher->id);

            if ($placement->extinguisher !== null) {
                throw new LogicException('O posicionamento selecionado já possui um extintor.');
            }

            if ($extinguisher->placement_id !== null) {
                throw new LogicException('O extintor selecionado já está atribuído a um posicionamento.');
            }

            $extinguisher->update(['placement_id' => $placement->id]);
        });
    }
}
