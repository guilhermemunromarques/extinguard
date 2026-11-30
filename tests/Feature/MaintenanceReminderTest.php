<?php

use App\Models\Extinguisher;
use App\Models\User;
use App\Notifications\MaintenanceDueNotification;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

test('maintenance reminders include overdue and upcoming dates but repeat at most weekly', function () {
    Notification::fake();
    $administrator = User::factory()->create(['is_active' => true]);
    Role::firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
    $administrator->assignRole('Administrator');
    $extinguisher = Extinguisher::factory()->create([
        'next_refill_date' => '2026-11-20',
        'next_maintenance_year' => 2026,
    ]);

    $this->travelTo('2026-11-13');

    $this->artisan('extinguishers:send-maintenance-reminders')->assertSuccessful();
    $this->artisan('extinguishers:send-maintenance-reminders')->assertSuccessful();

    Notification::assertSentTo($administrator, MaintenanceDueNotification::class, 1);
    expect($extinguisher->refresh())->not->toBeNull();

    $extinguisher->update(['next_refill_date' => '2026-11-21']);
    $this->artisan('extinguishers:send-maintenance-reminders')->assertSuccessful();

    Notification::assertSentTo($administrator, MaintenanceDueNotification::class, 2);
});

test('maintenance reminders can be manually forced for one extinguisher', function () {
    Notification::fake();
    $administrator = User::factory()->create(['is_active' => true]);
    Role::firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
    $administrator->assignRole('Administrator');
    $eligible = Extinguisher::factory()->create([
        'next_refill_date' => '2026-11-20',
        'next_maintenance_year' => 2026,
    ]);
    $other = Extinguisher::factory()->create([
        'next_refill_date' => '2026-11-21',
        'next_maintenance_year' => 2026,
    ]);

    $this->travelTo('2026-11-13');
    $this->artisan('extinguishers:send-maintenance-reminders', [
        '--force' => true,
        '--extinguisher' => $eligible->id,
    ])
        ->expectsOutputToContain('Modo: forçado.')
        ->expectsOutputToContain('Lembretes enviados: 1')
        ->assertSuccessful();

    Notification::assertSentTo($administrator, MaintenanceDueNotification::class, 1);
    Notification::assertSentTo($administrator, function (MaintenanceDueNotification $notification) use ($eligible): bool {
        return $notification->extinguisher->is($eligible);
    });
    Notification::assertNotSentTo($administrator, function (MaintenanceDueNotification $notification) use ($other): bool {
        return $notification->extinguisher->is($other);
    });
});
