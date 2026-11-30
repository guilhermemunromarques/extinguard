<?php

use App\Livewire\Dashboard;
use App\Models\Building;
use App\Models\Extinguisher;
use App\Models\ExtinguisherType;
use App\Models\Floor;
use App\Models\Inspection;
use App\Models\Placement;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

function grantAdminSurfacePermission(User $user, string $permission): void
{
    Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    $user->givePermissionTo($permission);
}

test('dashboard renders extinguisher totals and grouped counts', function () {
    $user = User::factory()->create();
    grantAdminSurfacePermission($user, 'dashboard.view');

    $building = Building::factory()->create(['name' => 'Edifício Central']);
    $floor = Floor::factory()->for($building)->create(['name' => 'Térreo']);
    $type = ExtinguisherType::factory()->create(['name' => 'PQS-ABC']);
    $firstPlacement = Placement::factory()->for($floor)->create();
    $secondPlacement = Placement::factory()->for($floor)->create();
    Extinguisher::factory()->for($type, 'type')->create(['placement_id' => $firstPlacement->id, 'status' => 'active']);
    Extinguisher::factory()->for($type, 'type')->create(['placement_id' => $secondPlacement->id, 'status' => 'maintenance']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('2')
        ->assertSee('Edifício Central')
        ->assertSee('Térreo')
        ->assertSee('PQS-ABC');
});

test('dashboard combines type, building, and floor filters', function () {
    $user = User::factory()->create();
    grantAdminSurfacePermission($user, 'dashboard.view');
    $building = Building::factory()->create(['name' => 'Edifício Filtrado']);
    $floor = Floor::factory()->for($building)->create(['name' => 'Andar Filtrado']);
    $type = ExtinguisherType::factory()->create(['name' => 'Tipo Filtrado']);
    $otherType = ExtinguisherType::factory()->create(['name' => 'Outro Tipo']);
    $placement = Placement::factory()->for($floor)->create();
    $otherPlacement = Placement::factory()->create();
    Extinguisher::factory()->for($type, 'type')->create(['placement_id' => $placement->id]);
    Extinguisher::factory()->for($otherType, 'type')->create(['placement_id' => $otherPlacement->id]);

    $this->actingAs($user);

    Livewire::test(Dashboard::class)
        ->set('typeFilter', (string) $type->id)
        ->set('buildingFilter', (string) $building->id)
        ->set('floorFilter', (string) $floor->id)
        ->assertSee('Tipo Filtrado')
        ->assertSee('Edifício Filtrado / Andar Filtrado')
        ->assertSee('Total no filtro atual.')
        ->assertSeeHtml('>1<');
});

test('authorized users can open the complete printable dashboard report', function () {
    $user = User::factory()->create();
    grantAdminSurfacePermission($user, 'dashboard.view');
    $extinguisher = Extinguisher::factory()->create(['serial_number' => 'EXT-REPORT-001']);

    $this->actingAs($user)
        ->get(route('dashboard.report'))
        ->assertOk()
        ->assertSee('Relatório geral de extintores')
        ->assertSee('EXT-REPORT-001')
        ->assertSee('Imprimir / Salvar como PDF');
});

test('audit page requires audit permission', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('audit.index'))
        ->assertForbidden();
});

test('authorized user can view the audit activity list', function () {
    $user = User::factory()->create();
    grantAdminSurfacePermission($user, 'audit.view');
    $subject = Extinguisher::factory()->create(['serial_number' => 'EXT-AUDIT-001']);
    $modifiedUser = User::factory()->create(['name' => 'Usuário auditado']);

    $this->actingAs($user)
        ->get(route('audit.index'))
        ->assertOk()
        ->assertSee('Auditoria')
        ->assertSee('Extintor criado')
        ->assertSee('EXT-AUDIT-001')
        ->assertSee('Usuário auditado');
});

test('audit displays separate human-readable entity identifiers', function () {
    $user = User::factory()->create();
    grantAdminSurfacePermission($user, 'audit.view');
    $building = Building::factory()->create(['name' => 'Edifício Central']);
    $floor = Floor::factory()->for($building)->create(['name' => 'Andar 3']);
    $placement = Placement::factory()->for($floor)->create(['code' => 'PL-AUDIT']);
    Extinguisher::factory()->create([
        'serial_number' => 'EXT-AUDIT-CONTEXT',
        'placement_id' => $placement->id,
    ]);

    $this->actingAs($user)
        ->get(route('audit.index'))
        ->assertOk()
        ->assertSee('PL-AUDIT')
        ->assertSee('EXT-AUDIT-CONTEXT')
        ->assertSee('Andar 3 edifício: Edifício Central')
        ->assertDontSee('Andar Andar 3 edifício: Edifício Central');
});

test('audit maps domain fields to localized readable values', function () {
    $user = User::factory()->create();
    grantAdminSurfacePermission($user, 'audit.view');
    $placement = Placement::factory()->create(['code' => 'PL-MAP', 'location_description' => 'Entrada']);
    $extinguisher = Extinguisher::factory()->create([
        'serial_number' => 'EXT-MAP-001',
        'placement_id' => $placement->id,
        'capacity' => 5,
        'capacity_unit' => 'L',
        'maintenance_seal' => 'SEAL-MAP',
        'status' => 'active',
        'next_refill_date' => '2026-12-01',
        'next_maintenance_year' => 2028,
        'notes' => 'Observação inicial',
    ]);
    $extinguisher->update([
        'capacity' => 6,
        'capacity_unit' => 'kg',
        'maintenance_seal' => 'SEAL-NOVO',
        'status' => 'maintenance',
        'next_refill_date' => '2027-01-01',
        'next_maintenance_year' => 2029,
        'notes' => 'Observação nova',
    ]);

    $this->actingAs($user)
        ->get(route('audit.index'))
        ->assertOk()
        ->assertSee('código')
        ->assertSee('capacidade')
        ->assertSee('6.00 kg')
        ->assertSee('selo_inmetro')
        ->assertSee('estado')
        ->assertSee('recarga')
        ->assertSee('01-01-2027')
        ->assertSee('reteste')
        ->assertSee('observações');
});

test('inspection audit omits status and formats its fields', function () {
    $user = User::factory()->create();
    grantAdminSurfacePermission($user, 'audit.view');
    $inspector = User::factory()->create(['name' => 'Inspetor Teste']);
    $inspection = Inspection::factory()->create([
        'inspector_id' => $inspector->id,
        'inspection_date' => '2026-02-01',
        'notes' => 'Nota anterior',
    ]);
    $inspection->update([
        'inspector_id' => $user->id,
        'inspection_date' => '2026-03-15',
        'status' => 'approved',
        'notes' => 'Nota atual',
    ]);

    $inspectionActivityFields = Activity::query()
        ->where('subject_type', Inspection::class)
        ->get()
        ->flatMap(fn (Activity $activity): array => array_keys($activity->changes->get('attributes', [])));

    expect($inspectionActivityFields)->not->toContain('status');

    $this->actingAs($user)
        ->get(route('audit.index'))
        ->assertOk()
        ->assertSee('inspetor')
        ->assertSee('data da inspeção')
        ->assertSee('15-03-2026')
        ->assertSee('observações');
});

test('audit filters activities by extinguisher, placement, user, and date', function () {
    $user = User::factory()->create(['name' => 'Administrador de busca']);
    grantAdminSurfacePermission($user, 'audit.view');
    $placement = Placement::factory()->create(['code' => 'PL-FILTRO']);
    $extinguisher = Extinguisher::factory()->create([
        'serial_number' => 'EXT-FILTRO',
        'placement_id' => $placement->id,
    ]);

    $this->actingAs($user);
    $user->update(['name' => 'Administrador de busca atualizado']);

    Livewire::test('pages::audit.index')
        ->set('search', 'EXT-FILTRO')
        ->assertViewHas('activities', fn ($activities): bool => $activities->contains('subject_id', $extinguisher->id));

    Livewire::test('pages::audit.index')
        ->set('search', 'PL-FILTRO')
        ->assertViewHas('activities', fn ($activities): bool => $activities->contains('subject_id', $extinguisher->id));

    Livewire::test('pages::audit.index')
        ->set('search', 'Administrador de busca atualizado')
        ->assertViewHas('activities', fn ($activities): bool => $activities->contains('causer_id', $user->id));

    Livewire::test('pages::audit.index')
        ->set('dateFilter', now()->format('Y-m-d'))
        ->assertViewHas('activities', fn ($activities): bool => $activities->isNotEmpty());
});

test('clicking an audit row opens the activity details modal', function () {
    $user = User::factory()->create(['name' => 'Administrador da auditoria']);
    grantAdminSurfacePermission($user, 'audit.view');
    $building = Building::factory()->create(['name' => 'Edifício Auditado']);
    activity('edificios')
        ->causedBy($user)
        ->performedOn($building)
        ->log('Edifício criado');
    $audit = Activity::query()->latest('id')->firstOrFail();
    $this->actingAs($user);

    Livewire::test('pages::audit.index')
        ->call('viewActivity', $audit->id)
        ->assertSet('showActivityModal', true)
        ->assertSee('Detalhes da atividade')
        ->assertSee('Administrador da auditoria')
        ->assertSee('Edifício Auditado');
});

test('user status changes are displayed with localized labels', function () {
    $user = User::factory()->create(['name' => 'Administrador do estado']);
    grantAdminSurfacePermission($user, 'audit.view');
    $target = User::factory()->create([
        'name' => 'Usuário com estado',
        'is_active' => true,
    ]);

    $target->update(['is_active' => false]);

    $this->actingAs($user)
        ->get(route('audit.index'))
        ->assertOk()
        ->assertSee('estado')
        ->assertSee('Ativo')
        ->assertSee('Inativo');
});

test('validation constraint messages are localized to Brazilian Portuguese', function () {
    $validator = Validator::make(
        ['email' => 'nao-e-mail', 'extinguisher_id' => 999999],
        ['email' => ['required', 'email'], 'extinguisher_id' => ['required', 'exists:extinguishers,id']],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('email'))->toBe('O campo e-mail deve ser um endereço de e-mail válido.')
        ->and($validator->errors()->first('extinguisher_id'))->toBe('O extintor selecionado é inválido.');
});
