<?php

use App\ExtinguisherStatus;
use App\Models\Extinguisher;
use App\Models\Floor;
use App\Models\Placement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

function grantSwapPermission(User $user, string ...$permissions): void
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        $user->givePermissionTo($permission);
    }
}

test('authorized user swaps two occupied placements without changing placement coordinates', function () {
    $user = User::factory()->create();
    grantSwapPermission($user, 'floors.view', 'blueprints.view', 'placements.view', 'placements.assign_extinguisher', 'extinguishers.update');
    $floor = Floor::factory()->create();
    $source = Placement::factory()->for($floor)->create(['x' => 100, 'y' => 200]);
    $target = Placement::factory()->for($floor)->create(['x' => 300, 'y' => 400]);
    $sourceExtinguisher = Extinguisher::factory()->create(['serial_number' => 'EXT-SOURCE', 'placement_id' => $source->id, 'status' => 'active']);
    $targetExtinguisher = Extinguisher::factory()->create(['serial_number' => 'EXT-TARGET', 'placement_id' => $target->id, 'status' => 'active']);
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('selectPlacement', $source->id)
        ->set('swapTargetPlacementId', $target->id)
        ->call('swapExtinguishers')
        ->assertHasNoErrors()
        ->assertDispatched('blueprint-extinguishers-swapped');

    expect($sourceExtinguisher->refresh()->placement_id)->toBe($target->id)
        ->and($targetExtinguisher->refresh()->placement_id)->toBe($source->id)
        ->and($source->refresh()->x)->toBe('100.00')
        ->and($source->y)->toBe('200.00')
        ->and($target->refresh()->x)->toBe('300.00')
        ->and($target->y)->toBe('400.00');

    expect(Activity::query()->forSubject($sourceExtinguisher)->where('description', 'Extintor atualizado')->exists())->toBeTrue()
        ->and(Activity::query()->forSubject($targetExtinguisher)->where('description', 'Extintor atualizado')->exists())->toBeTrue()
        ->and(Activity::query()->forSubject($sourceExtinguisher)->where('description', 'Extintor atualizado')->count())->toBe(1)
        ->and(Activity::query()->forSubject($targetExtinguisher)->where('description', 'Extintor atualizado')->count())->toBe(1)
        ->and(Activity::query()->where('subject_type', Extinguisher::class)->whereJsonContains('properties->old->placement_id', null)->exists())->toBeFalse();
});

test('swapping into a reserve placement marks the outgoing extinguisher for maintenance', function () {
    $user = User::factory()->create();
    grantSwapPermission($user, 'floors.view', 'blueprints.view', 'placements.view', 'placements.assign_extinguisher', 'extinguishers.update');
    $floor = Floor::factory()->create();
    $source = Placement::factory()->for($floor)->create(['code' => 'PL-OUT']);
    $reserve = Placement::factory()->for($floor)->create(['code' => 'R-001']);
    $outgoing = Extinguisher::factory()->create(['placement_id' => $source->id, 'status' => 'active']);
    $reserveExtinguisher = Extinguisher::factory()->create(['placement_id' => $reserve->id, 'status' => 'active']);
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('selectPlacement', $source->id)
        ->set('swapTargetPlacementId', $reserve->id)
        ->call('swapExtinguishers')
        ->assertHasNoErrors();

    expect($outgoing->refresh()->placement_id)->toBe($reserve->id)
        ->and($outgoing->status->value)->toBe('maintenance')
        ->and($reserveExtinguisher->refresh()->placement_id)->toBe($source->id);
});

test('swap search only returns placements with active extinguishers', function () {
    $user = User::factory()->create();
    grantSwapPermission($user, 'floors.view', 'blueprints.view', 'placements.view', 'placements.assign_extinguisher', 'extinguishers.update');
    $floor = Floor::factory()->create();
    $source = Placement::factory()->for($floor)->create();
    $activeTarget = Placement::factory()->for($floor)->create(['code' => 'R-001']);
    $maintenanceTarget = Placement::factory()->for($floor)->create(['code' => 'R-002']);
    Extinguisher::factory()->create(['placement_id' => $source->id, 'status' => 'active']);
    Extinguisher::factory()->create(['placement_id' => $activeTarget->id, 'status' => 'active']);
    Extinguisher::factory()->create(['placement_id' => $maintenanceTarget->id, 'status' => 'maintenance']);
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('selectPlacement', $source->id)
        ->assertViewHas('swapPlacementResults', function ($results) use ($activeTarget, $maintenanceTarget): bool {
            return $results->pluck('id')->contains($activeTarget->id)
                && ! $results->pluck('id')->contains($maintenanceTarget->id);
        });
});

test('swap search matches placement codes without matching floor or building names', function () {
    $user = User::factory()->create();
    grantSwapPermission($user, 'floors.view', 'blueprints.view', 'placements.view', 'placements.assign_extinguisher', 'extinguishers.update');
    $floor = Floor::factory()->create();
    $source = Placement::factory()->for($floor)->create(['code' => 'PL-SOURCE']);
    $target = Placement::factory()->for($floor)->create(['code' => 'PL-TARGET']);
    Extinguisher::factory()->create(['placement_id' => $source->id, 'status' => 'active']);
    Extinguisher::factory()->create(['placement_id' => $target->id, 'status' => 'active']);
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('selectPlacement', $source->id)
        ->set('swapPlacementSearch', $floor->name)
        ->assertViewHas('swapPlacementResults', fn ($results): bool => $results->isEmpty());
});

test('database seeder creates deterministic reserve placements with assigned and empty inventory', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    foreach (['R-001', 'R-002'] as $reserveCode) {
        $placement = Placement::query()->where('code', $reserveCode)->first();

        expect($placement)->not->toBeNull()
            ->and($placement->extinguisher)->not->toBeNull()
            ->and($placement->extinguisher->status->value)->toBe('active')
            ->and($placement->extinguisher->serial_number)->toMatch('/^EXT-/');
    }

    $emptyReservePlacement = Placement::query()->where('code', 'R-003')->first();

    expect($emptyReservePlacement)->not->toBeNull()
        ->and($emptyReservePlacement->extinguisher)->toBeNull();

    $assignableExtinguishers = Extinguisher::query()
        ->where('serial_number', 'like', 'EXT-ASSIGN-%')
        ->get();

    expect($assignableExtinguishers)->toHaveCount(3);

    foreach ($assignableExtinguishers as $extinguisher) {
        expect($extinguisher->placement_id)->toBeNull()
            ->and($extinguisher->status)->toBe(ExtinguisherStatus::Active);
    }
});

test('empty placement can be assigned an unassigned extinguisher', function () {
    $user = User::factory()->create();
    grantSwapPermission($user, 'floors.view', 'blueprints.view', 'placements.view', 'placements.assign_extinguisher', 'extinguishers.update');
    $floor = Floor::factory()->create();
    $placement = Placement::factory()->for($floor)->create();
    $extinguisher = Extinguisher::factory()->create(['placement_id' => null, 'serial_number' => 'EXT-UNASSIGNED']);
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('selectPlacement', $placement->id)
        ->set('assignmentExtinguisherId', $extinguisher->id)
        ->call('assignExtinguisher')
        ->assertHasNoErrors()
        ->assertDispatched('blueprint-extinguisher-assigned');

    expect($extinguisher->refresh()->placement_id)->toBe($placement->id);
});

test('empty placement cannot assign an extinguisher already assigned elsewhere', function () {
    $user = User::factory()->create();
    grantSwapPermission($user, 'floors.view', 'blueprints.view', 'placements.view', 'placements.assign_extinguisher', 'extinguishers.update');
    $floor = Floor::factory()->create();
    $emptyPlacement = Placement::factory()->for($floor)->create();
    $occupiedPlacement = Placement::factory()->for($floor)->create();
    $extinguisher = Extinguisher::factory()->create(['placement_id' => $occupiedPlacement->id]);
    $this->actingAs($user);

    expect(fn () => Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('selectPlacement', $emptyPlacement->id)
        ->set('assignmentExtinguisherId', $extinguisher->id)
        ->call('assignExtinguisher'))
        ->toThrow(LogicException::class);
});

test('swap rejects an unoccupied target placement', function () {
    $user = User::factory()->create();
    grantSwapPermission($user, 'floors.view', 'blueprints.view', 'placements.view', 'placements.assign_extinguisher', 'extinguishers.update');
    $floor = Floor::factory()->create();
    $source = Placement::factory()->for($floor)->create();
    $target = Placement::factory()->for($floor)->create();
    $extinguisher = Extinguisher::factory()->create(['placement_id' => $source->id]);
    $this->actingAs($user);

    expect(fn () => Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('selectPlacement', $source->id)
        ->set('swapTargetPlacementId', $target->id)
        ->call('swapExtinguishers'))
        ->toThrow(LogicException::class);

    expect($extinguisher->refresh()->placement_id)->toBe($source->id);
});
