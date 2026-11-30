<?php

namespace App\Console\Commands;

use App\Models\Extinguisher;
use App\Models\User;
use App\Notifications\MaintenanceDueNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Spatie\Activitylog\Models\Activity;

class SendMaintenanceReminders extends Command
{
    protected $signature = 'extinguishers:send-maintenance-reminders
                            {--force : Ignora o bloqueio semanal para testes manuais}
                            {--extinguisher= : Envia apenas para o extintor informado}';

    protected $description = 'Envia lembretes de manutenção próximos do vencimento';

    public function handle(): int
    {
        $today = CarbonImmutable::today();
        $limit = $today->addDays(29);
        $weeklyCutoff = $today->subDays(7);
        $force = (bool) $this->option('force');
        $extinguisherId = $this->option('extinguisher');

        if ($extinguisherId !== null && ! Extinguisher::query()->whereKey($extinguisherId)->exists()) {
            $this->error("Extintor {$extinguisherId} não encontrado.");

            return self::FAILURE;
        }

        $administrators = User::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'Administrator')->where('guard_name', 'web'))
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get();

        $eligibleExtinguishers = 0;
        $sentReminders = 0;
        $skippedReminders = 0;

        Extinguisher::query()
            ->when($extinguisherId !== null, fn ($query) => $query->whereKey($extinguisherId))
            ->where(function ($query): void {
                $query->whereNotNull('next_refill_date')
                    ->orWhereNotNull('next_maintenance_year');
            })
            ->each(function (Extinguisher $extinguisher) use ($force, $limit, $weeklyCutoff, $administrators, &$eligibleExtinguishers, &$sentReminders, &$skippedReminders): void {
                $dueDates = collect([
                    'next_refill_date' => $extinguisher->next_refill_date,
                    'next_maintenance_year' => $extinguisher->next_maintenance_year === null
                        ? null
                        : CarbonImmutable::create((int) $extinguisher->next_maintenance_year, 1, 1),
                ])->filter(fn (mixed $date): bool => $date instanceof CarbonInterface && $date->lessThanOrEqualTo($limit));

                if ($dueDates->isEmpty()) {
                    return;
                }

                $eligibleExtinguishers++;
                $formattedDates = $dueDates->mapWithKeys(fn (CarbonImmutable $date, string $field): array => [
                    $field => [
                        'label' => $field === 'next_refill_date' ? 'Próxima recarga' : 'Próxima manutenção',
                        'date' => $date->format('d-m-Y'),
                    ],
                ])->values()->all();

                foreach ($administrators as $administrator) {
                    $lastReminder = Activity::query()
                        ->where('subject_type', Extinguisher::class)
                        ->where('subject_id', $extinguisher->id)
                        ->where('description', 'Lembrete de manutenção enviado')
                        ->where('causer_type', User::class)
                        ->where('causer_id', $administrator->id)
                        ->latest('created_at')
                        ->first();

                    if (! $force
                        && $lastReminder !== null
                        && $lastReminder->created_at?->greaterThanOrEqualTo($weeklyCutoff)
                        && $lastReminder->getExtraProperty('due_dates') === $formattedDates) {
                        $skippedReminders++;

                        continue;
                    }

                    $administrator->notify(new MaintenanceDueNotification($extinguisher, $formattedDates));
                    $sentReminders++;

                    activity('notificacoes')
                        ->causedBy($administrator)
                        ->performedOn($extinguisher)
                        ->withProperties(['due_dates' => $formattedDates])
                        ->log('Lembrete de manutenção enviado');
                }
            });

        $this->info('Modo: '.($force ? 'forçado' : 'normal').'.');
        $this->info("Administradores destinatários: {$administrators->count()}.");
        $this->info("Extintores elegíveis: {$eligibleExtinguishers}.");
        $this->info("Lembretes enviados: {$sentReminders}; ignorados por duplicidade semanal: {$skippedReminders}.");
        $this->line('As notificações são enfileiradas; execute `php artisan queue:work` para processá-las.');

        if ($administrators->isEmpty()) {
            $this->warn('Nenhum Administrador ativo com e-mail foi encontrado.');
        }

        return self::SUCCESS;
    }
}
