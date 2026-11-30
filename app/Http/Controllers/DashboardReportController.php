<?php

namespace App\Http\Controllers;

use App\Models\Extinguisher;
use Illuminate\Contracts\View\View;

class DashboardReportController extends Controller
{
    public function __invoke(): View
    {
        $extinguishers = Extinguisher::query()
            ->with(['type', 'placement.floor.building'])
            ->orderBy('serial_number')
            ->get();

        return view('reports.dashboard', [
            'extinguishers' => $extinguishers,
            'byBuilding' => $extinguishers
                ->groupBy(fn (Extinguisher $extinguisher): string => $extinguisher->placement?->floor?->building?->name ?? 'Sem edifício')
                ->sortKeys(),
            'byFloor' => $extinguishers
                ->groupBy(fn (Extinguisher $extinguisher): string => sprintf(
                    '%s / %s',
                    $extinguisher->placement?->floor?->building?->name ?? 'Sem edifício',
                    $extinguisher->placement?->floor?->name ?? 'Sem andar',
                ))
                ->sortKeys(),
        ]);
    }
}
