<?php

use App\Models\Blueprint;
use App\Models\Floor;
use App\Models\Placement;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

function grantBlueprintPermission(User $user, string ...$permissions): void
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        $user->givePermissionTo($permission);
    }
}

test('blueprint page requires floor and blueprint view permissions', function () {
    $user = User::factory()->create();
    $floor = Floor::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])->assertForbidden();
});

test('authorized user can upload a PDF blueprint for a floor', function () {
    $user = User::factory()->create();
    grantBlueprintPermission($user, 'floors.view', 'blueprints.view', 'blueprints.create');
    $floor = Floor::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])
        ->set('blueprintName', 'Planta térreo')
        ->set('blueprintFile', UploadedFile::fake()->createWithContent('terreo.pdf', "%PDF-1.4\n% blueprint test\n"))
        ->call('uploadBlueprint')
        ->assertHasNoErrors()
        ->assertSee('Planta atualizada.');

    $blueprint = Blueprint::query()->where('floor_id', $floor->id)->firstOrFail();

    expect($blueprint->name)->toBe('Planta térreo')
        ->and($blueprint->getFirstMedia('blueprint'))->not->toBeNull();

    $this->get(route('blueprints.file', $blueprint))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('authorized user can persist a placement position from the blueprint', function () {
    $user = User::factory()->create();
    grantBlueprintPermission($user, 'floors.view', 'blueprints.view', 'placements.view', 'placements.update');
    $floor = Floor::factory()->create();
    $placement = Placement::factory()->create(['floor_id' => $floor->id, 'x' => 100, 'y' => 200]);
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('persistPosition', $placement->id, '320.50', '480.25')
        ->assertDispatched('blueprint-position-persisted')
        ->assertHasNoErrors();

    expect($placement->refresh()->x)->toBe('320.50')
        ->and($placement->y)->toBe('480.25');
});

test('position persistence cannot cross floors', function () {
    $user = User::factory()->create();
    grantBlueprintPermission($user, 'floors.view', 'blueprints.view', 'placements.update');
    $floor = Floor::factory()->create();
    $otherPlacement = Placement::factory()->create();
    $this->actingAs($user);

    expect(fn () => Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('persistPosition', $otherPlacement->id, '10', '20'))
        ->toThrow(ModelNotFoundException::class);
});
