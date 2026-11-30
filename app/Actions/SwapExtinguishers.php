<?php

namespace App\Actions;

use App\ExtinguisherStatus;
use App\Models\Placement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LogicException;

class SwapExtinguishers
{
    public function execute(Placement $source, Placement $target): void
    {
        if ($source->is($target)) {
            throw new LogicException('As posições selecionadas são inválidas.');
        }

        Gate::authorize('assignExtinguisher', $source);
        Gate::authorize('assignExtinguisher', $target);

        DB::transaction(function () use ($source, $target): void {
            $firstPlacement = Placement::query()
                ->with('extinguisher')
                ->lockForUpdate()
                ->findOrFail(min($source->id, $target->id));
            $secondPlacement = Placement::query()
                ->with('extinguisher')
                ->lockForUpdate()
                ->findOrFail(max($source->id, $target->id));

            $source = $firstPlacement->is($source) ? $firstPlacement : $secondPlacement;
            $target = $firstPlacement->is($source) ? $secondPlacement : $firstPlacement;

            $sourceExtinguisher = $source->extinguisher;
            $targetExtinguisher = $target->extinguisher;

            if ($sourceExtinguisher === null || $targetExtinguisher === null) {
                throw new LogicException('As duas posições precisam ter extintores para realizar a troca.');
            }

            if ($targetExtinguisher->status !== ExtinguisherStatus::Active) {
                throw new LogicException('A posição de destino precisa ter um extintor ativo.');
            }

            Gate::authorize('update', $sourceExtinguisher);
            Gate::authorize('update', $targetExtinguisher);

            $sourceExtinguisher = $sourceExtinguisher->newQuery()
                ->lockForUpdate()
                ->findOrFail($sourceExtinguisher->id);
            $targetExtinguisher = $targetExtinguisher->newQuery()
                ->lockForUpdate()
                ->findOrFail($targetExtinguisher->id);

            $sourceStatus = str_starts_with($target->code, 'R-')
                ? 'maintenance'
                : $sourceExtinguisher->status->value;

            $sourceAttributes = [
                'placement_id' => $sourceExtinguisher->placement_id,
                'status' => $sourceExtinguisher->status->value,
            ];
            $targetAttributes = [
                'placement_id' => $targetExtinguisher->placement_id,
                'status' => $targetExtinguisher->status->value,
            ];

            DB::table('extinguishers')
                ->whereIn('id', [$sourceExtinguisher->id, $targetExtinguisher->id])
                ->update(['placement_id' => null]);

            DB::statement(
                'UPDATE extinguishers
                 SET placement_id = CASE id WHEN ? THEN ? WHEN ? THEN ? END,
                     status = CASE id WHEN ? THEN ? WHEN ? THEN ? END,
                     updated_at = ?
                 WHERE id IN (?, ?)',
                [
                    $sourceExtinguisher->id,
                    $target->id,
                    $targetExtinguisher->id,
                    $source->id,
                    $sourceExtinguisher->id,
                    $sourceStatus,
                    $targetExtinguisher->id,
                    $targetExtinguisher->status->value,
                    now(),
                    $sourceExtinguisher->id,
                    $targetExtinguisher->id,
                ],
            );

            activity('dominio')
                ->causedBy(auth()->user())
                ->performedOn($sourceExtinguisher)
                ->withProperties([
                    'old' => $sourceAttributes,
                    'attributes' => ['placement_id' => $target->id, 'status' => $sourceStatus],
                ])
                ->log('Extintor atualizado');

            activity('dominio')
                ->causedBy(auth()->user())
                ->performedOn($targetExtinguisher)
                ->withProperties([
                    'old' => $targetAttributes,
                    'attributes' => ['placement_id' => $source->id, 'status' => $targetExtinguisher->status->value],
                ])
                ->log('Extintor atualizado');
        });
    }
}
