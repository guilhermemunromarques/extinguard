<div class="flex w-full flex-1 flex-col gap-8">
        <div class="flex flex-col gap-2">
            <flux:heading size="xl">Olá, {{ auth()->user()->name }}</flux:heading>
            <flux:text>Visão geral do gerenciamento de extintores.</flux:text>
        </div>

        <div class="flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <flux:heading size="lg">Filtros rápidos</flux:heading>
                <flux:button href="{{ route('dashboard.report') }}" icon="document-text" variant="subtle" wire:navigate>
                    Relatório completo
                </flux:button>
            </div>
            <div class="grid gap-4 md:grid-cols-3">
                <flux:field>
                    <flux:label>Por tipo</flux:label>
                    <flux:select wire:model.live="typeFilter" placeholder="Todos os tipos">
                        <flux:select.option value="">Todos os tipos</flux:select.option>
                        @foreach ($types as $type)
                            <flux:select.option value="{{ $type->id }}">{{ $type->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </flux:field>
                <flux:field>
                    <flux:label>Por edifício</flux:label>
                    <flux:select wire:model.live="buildingFilter" placeholder="Todos os edifícios">
                        <flux:select.option value="">Todos os edifícios</flux:select.option>
                        @foreach ($buildings as $building)
                            <flux:select.option value="{{ $building->id }}">{{ $building->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </flux:field>
                <flux:field>
                    <flux:label>Por andar</flux:label>
                    <flux:select wire:model.live="floorFilter" placeholder="Todos os andares">
                        <flux:select.option value="">Todos os andares</flux:select.option>
                        @foreach ($floors as $floor)
                            <flux:select.option value="{{ $floor->id }}">{{ $floor->building?->name }} / {{ $floor->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </flux:field>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <flux:card class="flex flex-col gap-2">
                <flux:text>Extintores</flux:text>
                <flux:heading size="lg">{{ $totalExtinguishers }}</flux:heading>
                <flux:text size="sm">Total no filtro atual.</flux:text>
            </flux:card>
            <flux:card class="flex flex-col gap-2">
                <flux:text>Operacionais</flux:text>
                <flux:heading size="lg" class="text-emerald-600 dark:text-emerald-400">{{ $statusCounts[$activeStatus] ?? 0 }}</flux:heading>
                <flux:text size="sm">Extintores em operação.</flux:text>
            </flux:card>
            <flux:card class="flex flex-col gap-2">
                <flux:text>Em manutenção</flux:text>
                <flux:heading size="lg" class="text-amber-600 dark:text-amber-400">{{ $statusCounts[$maintenanceStatus] ?? 0 }}</flux:heading>
                <flux:text size="sm">Extintores em manutenção.</flux:text>
            </flux:card>
            <flux:card class="flex flex-col gap-2">
                <flux:text>Distribuição</flux:text>
                <flux:heading size="lg">{{ $buildingTotal }} edifícios</flux:heading>
                <flux:text size="sm">{{ $floorTotal }} andares e {{ $typeTotal }} tipos cadastrados.</flux:text>
            </flux:card>
        </div>

        <div class="grid gap-6 xl:grid-cols-3">
            @foreach (['typeCounts' => 'Por tipo', 'buildingCounts' => 'Por edifício', 'floorCounts' => 'Por andar'] as $counts => $heading)
                <flux:card class="flex flex-col gap-4">
                    <flux:heading size="lg">{{ $heading }}</flux:heading>
                    <div class="flex flex-col gap-3">
                        @forelse ($$counts as $label => $count)
                            <div class="flex items-center justify-between gap-4 text-sm">
                                <span class="truncate text-zinc-600 dark:text-zinc-300">{{ $label }}</span>
                                <flux:badge>{{ $count }}</flux:badge>
                            </div>
                        @empty
                            <flux:text>Nenhum dado disponível para os filtros atuais.</flux:text>
                        @endforelse
                    </div>
                </flux:card>
            @endforeach
        </div>

        <flux:card class="flex items-center gap-3 text-sm text-amber-600 dark:text-amber-400">
            <flux:icon name="shield-check" class="size-5" />
            <span>Seu acesso é controlado por permissões.</span>
        </flux:card>
</div>
