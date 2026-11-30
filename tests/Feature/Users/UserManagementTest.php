<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function grantUserPermission(User $user, string $permission): void
{
    Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    $user->givePermissionTo($permission);
}

function prepareUserRoles(): void
{
    Role::firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'Inspection', 'guard_name' => 'web']);
}

test('users page requires view permission', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('users.index'))->assertForbidden();
});

test('authorized user can see the users page', function () {
    $user = User::factory()->create();
    grantUserPermission($user, 'users.view');
    $this->actingAs($user);

    $this->get(route('users.index'))
        ->assertOk()
        ->assertSee('Usuários');
});

test('clicking a user row opens details and authorized actions', function () {
    prepareUserRoles();
    $admin = User::factory()->create(['name' => 'Administrador Detalhado']);
    grantUserPermission($admin, 'users.view');
    grantUserPermission($admin, 'users.update');
    grantUserPermission($admin, 'users.delete');
    $target = User::factory()->create(['name' => 'Usuário Detalhado']);
    $target->assignRole('Inspection');
    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('viewUser', $target->id)
        ->assertSet('showUserModal', true)
        ->assertSee('Usuário Detalhado')
        ->assertSee('Editar')
        ->assertSee('Desativar');
});

test('user roles are displayed in Brazilian Portuguese', function () {
    prepareUserRoles();
    foreach (['Technician', 'Maintenance'] as $roleName) {
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
    }

    $admin = User::factory()->create();
    grantUserPermission($admin, 'users.view');
    $admin->assignRole('Administrator');

    foreach (['Technician', 'Maintenance', 'Inspection'] as $roleName) {
        $user = User::factory()->create();
        $user->assignRole($roleName);
    }

    $this->actingAs($admin);

    $this->get(route('users.index'))
        ->assertOk()
        ->assertSee('Administrador')
        ->assertSee('Técnico')
        ->assertSee('Manutenção')
        ->assertSee('Inspeção');
});

test('authorized administrator can create an inspection user', function () {
    prepareUserRoles();
    $admin = User::factory()->create();
    grantUserPermission($admin, 'users.view');
    grantUserPermission($admin, 'users.create');
    grantUserPermission($admin, 'users.manage');
    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('createUser')
        ->set('name', 'Pessoa Nova')
        ->set('email', 'pessoa@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->set('role', 'Inspection')
        ->call('saveUser')
        ->assertHasNoErrors();

    $created = User::where('email', 'pessoa@example.com')->firstOrFail();

    expect($created->name)->toBe('Pessoa Nova')
        ->and(Hash::check('password', $created->password))->toBeTrue()
        ->and($created->hasRole('Inspection'))->toBeTrue();
});

test('authorized administrator can edit and deactivate another user', function () {
    prepareUserRoles();
    Role::firstOrCreate(['name' => 'Technician', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    grantUserPermission($admin, 'users.view');
    grantUserPermission($admin, 'users.update');
    grantUserPermission($admin, 'users.delete');
    grantUserPermission($admin, 'users.manage');
    $target = User::factory()->create(['name' => 'Nome Original']);
    $target->assignRole('Inspection');
    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('editUser', $target->id)
        ->set('name', 'Nome Atualizado')
        ->set('role', 'Technician')
        ->call('saveUser')
        ->call('toggleUserStatus', $target->id)
        ->assertHasNoErrors();

    expect($target->refresh()->name)->toBe('Nome Atualizado')
        ->and($target->is_active)->toBeFalse();

    $this->assertDatabaseHas('activity_log', [
        'log_name' => 'usuarios',
        'subject_type' => User::class,
        'subject_id' => $target->id,
        'description' => 'Role do usuário atualizada',
    ]);

    $roleActivity = Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $target->id)
        ->where('description', 'Role do usuário atualizada')
        ->latest('id')
        ->firstOrFail();

    expect($roleActivity->changes->get('old'))->toMatchArray(['role' => 'Inspection'])
        ->and($roleActivity->changes->get('attributes'))->toMatchArray(['role' => 'Technician']);
});

test('changing only a password does not create a role audit entry', function () {
    prepareUserRoles();
    $admin = User::factory()->create();
    grantUserPermission($admin, 'users.view');
    grantUserPermission($admin, 'users.update');
    grantUserPermission($admin, 'users.manage');
    $target = User::factory()->create();
    $target->assignRole('Inspection');
    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('editUser', $target->id)
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('saveUser')
        ->assertHasNoErrors();

    expect(Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $target->id)
        ->where('description', 'Role do usuário atualizada')
        ->exists())->toBeFalse();
});

test('user cannot change their own name', function () {
    $user = User::factory()->create(['name' => 'Nome original']);
    grantUserPermission($user, 'users.view');
    grantUserPermission($user, 'users.update');
    $this->actingAs($user);

    Livewire::test('pages::users.index')
        ->call('editUser', $user->id)
        ->set('name', 'Novo nome')
        ->call('saveUser')
        ->assertHasErrors(['name' => 'Você não pode alterar seu próprio nome.']);

    expect($user->refresh()->name)->toBe('Nome original');
});

test('administrator can change their own name from user management', function () {
    prepareUserRoles();
    $admin = User::factory()->create(['name' => 'Nome original']);
    grantUserPermission($admin, 'users.view');
    grantUserPermission($admin, 'users.update');
    grantUserPermission($admin, 'users.manage');
    $admin->assignRole('Administrator');
    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('editUser', $admin->id)
        ->set('name', 'Nome administrativo')
        ->call('saveUser')
        ->assertHasNoErrors();

    expect($admin->refresh()->name)->toBe('Nome administrativo');
});

test('password changes create a safe audit event without password data', function () {
    $user = User::factory()->create(['password' => 'password']);
    $this->actingAs($user);

    $user->update(['password' => 'new-password']);

    $activity = Activity::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->where('description', 'Senha alterada')
        ->latest('id')
        ->firstOrFail();

    expect($activity->properties->toArray())->not->toContain('password')
        ->and(json_encode($activity->properties->toArray()))->not->toContain('new-password');
});

test('administrator cannot deactivate their own account', function () {
    $admin = User::factory()->create();
    grantUserPermission($admin, 'users.view');
    grantUserPermission($admin, 'users.delete');
    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('toggleUserStatus', $admin->id)
        ->assertForbidden();

    expect($admin->refresh()->is_active)->toBeTrue();
});

test('the only active administrator cannot be deactivated', function () {
    prepareUserRoles();
    $admin = User::factory()->create();
    grantUserPermission($admin, 'users.view');
    grantUserPermission($admin, 'users.delete');
    $admin->assignRole('Administrator');
    $actor = User::factory()->create();
    grantUserPermission($actor, 'users.view', 'users.delete');
    $this->actingAs($actor);

    Livewire::test('pages::users.index')
        ->call('toggleUserStatus', $admin->id)
        ->assertHasErrors(['status' => 'Não é possível desativar o último Administrador ativo. Mantenha pelo menos dois Administradores ativos.']);

    expect($admin->refresh()->is_active)->toBeTrue();
});

test('the only active administrator cannot have the administrator role removed', function () {
    prepareUserRoles();
    Role::firstOrCreate(['name' => 'Technician', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    grantUserPermission($admin, 'users.view');
    grantUserPermission($admin, 'users.update');
    grantUserPermission($admin, 'users.manage');
    $admin->assignRole('Administrator');
    $this->actingAs($admin);

    Livewire::test('pages::users.index')
        ->call('editUser', $admin->id)
        ->set('role', 'Technician')
        ->call('saveUser')
        ->assertHasErrors(['role' => 'Não é possível remover a função de Administrador do último Administrador ativo. Mantenha pelo menos um Administrador ativo.']);

    expect($admin->refresh()->hasRole('Administrator'))->toBeTrue();
});
