<?php

use App\Models\Extinguisher;
use App\Models\ExtinguisherBrand;
use App\Models\Floor;
use App\Models\Inspection;
use App\Models\Placement;
use App\Models\User;
use App\Notifications\InspectionChangedNotification;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function inspectionChecklistPayload(string $result = 'passed'): array
{
    return collect(config('inspections.checklist'))->mapWithKeys(fn (string $label, string $key): array => [$key => $result])->all();
}

test('guests cannot access inspections', function () {
    $this->get(route('inspections.index'))->assertRedirect(route('login'));
});

test('any authenticated user can create an inspection without photos', function () {
    Notification::fake();
    $user = User::factory()->create();
    $administrator = User::factory()->create();
    Role::firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
    $administrator->assignRole('Administrator');
    $extinguisher = Extinguisher::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::inspections.index')
        ->call('startInspection', $extinguisher->id)
        ->set('selectedExtinguisherId', $extinguisher->id)
        ->set('inspection_date', '2026-10-27')
        ->set('checklist', inspectionChecklistPayload())
        ->set('notes', 'Inspeção realizada no local.')
        ->call('saveInspection')
        ->assertHasNoErrors();

    $inspection = Inspection::query()->where('extinguisher_id', $extinguisher->id)->firstOrFail();

    expect($inspection->inspector_id)->toBe($user->id)
        ->and($inspection->items)->toHaveCount(count(config('inspections.checklist')))
        ->and($inspection->getMedia('inspection-photos'))->toHaveCount(0);

    Notification::assertSentTo($administrator, InspectionChangedNotification::class);
});

test('inspection extinguisher search shows at most five matching results', function () {
    $user = User::factory()->create();
    $extinguishers = collect(range(1, 6))->map(
        fn (int $number): Extinguisher => Extinguisher::factory()->create(['serial_number' => "EXT-SEARCH-{$number}"])
    );
    $this->actingAs($user);

    Livewire::test('pages::inspections.index')
        ->call('startInspection')
        ->set('extinguisherSearch', 'EXT-SEARCH-')
        ->assertSee('EXT-SEARCH-1')
        ->assertSee('EXT-SEARCH-5')
        ->assertDontSee('EXT-SEARCH-6');
});

test('inspection extinguisher search ignores type and brand names', function () {
    $user = User::factory()->create();
    $brand = ExtinguisherBrand::factory()->create(['name' => 'Marca Exclusiva Busca']);
    Extinguisher::factory()->create([
        'serial_number' => 'CASCO-NAO-CORRESPONDENTE',
        'extinguisher_brand_id' => $brand->id,
    ]);
    $this->actingAs($user);

    Livewire::test('pages::inspections.index')
        ->call('startInspection')
        ->set('extinguisherSearch', 'Marca Exclusiva')
        ->assertDontSee('CASCO-NAO-CORRESPONDENTE');
});

test('inspection form presents compact checklist answer labels', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::inspections.index')
        ->call('startInspection')
        ->assertSee('OK')
        ->assertSee('NOK')
        ->assertSee('N/A');
});

test('inspection photos are previewable through the authorized media route', function () {
    $user = User::factory()->create();
    $extinguisher = Extinguisher::factory()->create();
    $inspection = Inspection::factory()->create(['extinguisher_id' => $extinguisher->id]);
    $inspection->addMediaFromString('fake image content')
        ->usingFileName('inspection.jpg')
        ->toMediaCollection('inspection-photos');
    $media = $inspection->getFirstMedia('inspection-photos');

    expect($media)->not->toBeNull();

    $this->actingAs($user)
        ->get(route('inspections.media', [$inspection, $media]))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="inspection.jpg"');
});

test('inspection rejects invalid checklist result', function () {
    $user = User::factory()->create();
    $extinguisher = Extinguisher::factory()->create();
    $checklist = inspectionChecklistPayload();
    $checklist[array_key_first($checklist)] = 'invalid';
    $this->actingAs($user);

    Livewire::test('pages::inspections.index')
        ->call('startInspection', $extinguisher->id)
        ->set('selectedExtinguisherId', $extinguisher->id)
        ->set('inspection_date', '2026-10-27')
        ->set('checklist', $checklist)
        ->call('saveInspection')
        ->assertHasErrors(['checklist.'.array_key_first($checklist)]);

    expect(Inspection::query()->count())->toBe(0);
});

test('inspection history is sorted by most recent date', function () {
    $user = User::factory()->create();
    $olderExtinguisher = Extinguisher::factory()->create(['serial_number' => 'EXT-OLDER']);
    $newerExtinguisher = Extinguisher::factory()->create(['serial_number' => 'EXT-NEWER']);
    Inspection::factory()->for($olderExtinguisher)->create(['inspection_date' => '2026-01-01']);
    Inspection::factory()->for($newerExtinguisher)->create(['inspection_date' => '2026-10-01']);
    $this->actingAs($user);

    $this->get(route('inspections.index'))
        ->assertOk()
        ->assertSeeInOrder(['EXT-NEWER', 'EXT-OLDER']);
});

test('selected placement details show inspection action only with equipment', function () {
    $user = User::factory()->create();
    $floor = Floor::factory()->create();
    $placement = Placement::factory()->create(['floor_id' => $floor->id]);
    $extinguisher = Extinguisher::factory()->create(['placement_id' => $placement->id]);
    foreach (['floors.view', 'blueprints.view', 'placements.view'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        $user->givePermissionTo($permission);
    }
    $this->actingAs($user);

    Livewire::test('pages::floors.show', ['floor' => $floor])
        ->call('selectPlacement', $placement->id)
        ->assertSee('Iniciar inspeção')
        ->assertSee(route('inspections.index', ['extinguisher' => $extinguisher->id]), false);
});
