<?php

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\WithPagination;
use Livewire\Component;
use Spatie\Permission\Models\Role;

new #[Title('Usuários')] class extends Component {
    use PasswordValidationRules, WithPagination;

    public string $search = '';
    public string $roleFilter = '';
    public bool $showForm = false;
    public ?int $editingUserId = null;

    public bool $showDeactivateModal = false;
    public ?int $userToDeactivateId = null;
    public ?User $selectedUser = null;
    public bool $showUserModal = false;

    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $role = 'Inspection';

    public array $originalValues = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function createUser(): void
    {
        Gate::authorize('create', User::class);

        $this->resetForm();
        $this->showForm = true;
    }

    public function editUser(int $userId): void
    {
        $user = User::findOrFail($userId);
        Gate::authorize('update', $user);
        $this->showUserModal = false;

        $this->editingUserId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->password_confirmation = '';
        $this->role = $user->getRoleNames()->first() ?? 'Inspection';

        $this->originalValues = [
            'name' => $this->name,
            'email' => $this->email,
            'password' => $this->password,
            'password_confirmation' => $this->password_confirmation,
            'role' => $this->role,
        ];

        $this->showForm = true;
    }

    public function viewUser(int $userId): void
    {
        $user = User::findOrFail($userId);
        Gate::authorize('view', $user);

        $this->selectedUser = $user->loadMissing('roles');
        $this->showUserModal = true;
    }

    public function closeUserModal(): void
    {
        $this->selectedUser = null;
        $this->showUserModal = false;
    }

    public function isModified(string $field): bool
    {
        if ($this->editingUserId === null) {
            return false;
        }

        $currentValue = (string) ($this->{$field} ?? '');
        $originalValue = (string) ($this->originalValues[$field] ?? '');

        return $currentValue !== $originalValue;
    }

    public function saveUser(): void
    {
        $isCreating = $this->editingUserId === null;
        $user = $isCreating ? new User : User::findOrFail($this->editingUserId);
        Gate::authorize($user->exists ? 'update' : 'create', $user->exists ? $user : User::class);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
        ];

        if ($isCreating) {
            $rules['password'] = ['required', 'string', 'min:8', 'confirmed'];
        } elseif ($this->password !== '') {
            $rules['password'] = ['string', 'min:8', 'confirmed'];
        }

        if (auth()->user()->can('users.manage')) {
            $rules['role'] = ['required', Rule::exists('roles', 'name')->where('guard_name', 'web')];
        }

        $validated = $this->validate($rules);

        if (! $isCreating && $user->is(auth()->user()) && ! auth()->user()->hasRole('Administrator') && $validated['name'] !== $user->name) {
            throw ValidationException::withMessages([
                'name' => 'Você não pode alterar seu próprio nome.',
            ]);
        }

        $roleChanged = $isCreating || $this->role !== ($this->originalValues['role'] ?? '');
        $previousRole = $user->getRoleNames()->first();

        if (! $isCreating && $roleChanged && $previousRole === 'Administrator' && $validated['role'] !== 'Administrator') {
            if (! Gate::allows('changeRole', $user)) {
                $this->addError('role', 'Não é possível remover a função de Administrador do último Administrador ativo. Mantenha pelo menos um Administrador ativo.');

                return;
            }
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            ...($this->password !== '' ? ['password' => $this->password] : []),
        ]);
        $user->save();

        if (auth()->user()->can('users.manage') && $roleChanged) {
            $user->syncRoles([$validated['role']]);
            activity('usuarios')
                ->causedBy(auth()->user())
                ->performedOn($user)
                ->withProperties([
                    'attributes' => ['role' => $validated['role']],
                    'old' => ['role' => $previousRole],
                ])
                ->log('Role do usuário atualizada');
        } elseif ($isCreating) {
            $user->assignRole('Inspection');
        }

        session()->flash('status', $this->editingUserId ? 'Usuário atualizado.' : 'Usuário criado.');
        $this->resetForm();
    }

    public function confirmDeactivate(int $userId): void
    {
        $user = User::findOrFail($userId);
        Gate::authorize('delete', $user);

        $this->showUserModal = false;
        $this->userToDeactivateId = $user->id;
        $this->showDeactivateModal = true;
    }

    public function toggleUserStatus(int $userId): void
    {
        $user = User::findOrFail($userId);

        if ($user->is_active) {
            if ($user->is(auth()->user())) {
                Gate::authorize('delete', $user);
            }

            if (! Gate::allows('delete', $user)) {
                $this->addError('status', 'Não é possível desativar o último Administrador ativo. Mantenha pelo menos dois Administradores ativos.');

                return;
            }
        } else {
            Gate::authorize('restore', $user);
        }

        $newStatus = !$user->is_active;
        $user->forceFill(['is_active' => $newStatus])->save();

        if ($this->userToDeactivateId === $userId) {
            $this->showDeactivateModal = false;
            $this->userToDeactivateId = null;
        }

        session()->flash('status', $newStatus ? 'Usuário reativado.' : 'Usuário desativado.');
    }

    public function resetForm(): void
    {
        $this->reset(['editingUserId', 'name', 'email', 'password', 'password_confirmation', 'originalValues']);
        $this->role = 'Inspection';
        $this->showForm = false;
        $this->selectedUser = null;
        $this->showUserModal = false;
        $this->resetValidation();
    }

    public function roleLabel(string $role): string
    {
        return [
            'Administrator' => 'Administrador',
            'Technician' => 'Técnico',
            'Maintenance' => 'Manutenção',
            'Inspection' => 'Inspeção',
        ][$role] ?? $role;
    }

    public function render()
    {
        $users = User::query()
            ->with('roles')
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query->where('name', 'like', "%{$this->search}%")
                        ->orWhere('email', 'like', "%{$this->search}%");
                });
            })
            ->when($this->roleFilter !== '', fn ($query) => $query->whereHas('roles', fn ($query) => $query->where('name', $this->roleFilter)))
            ->orderBy('name')
            ->paginate(10);

        return $this->view([
            'users' => $users,
            'roles' => Role::query()->where('guard_name', 'web')->orderBy('name')->pluck('name'),
            'canManageUsers' => auth()->user()->can('users.manage'),
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">Usuários</flux:heading>
            <flux:text>Gerencie o acesso dos usuários à aplicação.</flux:text>
        </div>

        @can('create', App\Models\User::class)
            <flux:button variant="primary" icon="plus" wire:click="createUser">Novo usuário</flux:button>
        @endcan
    </div>

    @if (session('status'))
        <flux:callout variant="success">{{ session('status') }}</flux:callout>
    @endif

    @error('status')
        <flux:callout variant="danger">{{ $message }}</flux:callout>
    @enderror

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center items-stretch">
        <div class="flex-1 max-w-md">
            <flux:input wire:model.live.debounce.500ms="search" placeholder="Buscar por Nome / E-mail" icon="magnifying-glass" />
        </div>

        <div class="w-full sm:w-64">
            <flux:select wire:model.live="roleFilter">
                <flux:select.option value="">Todos os cargos</flux:select.option>
                @foreach ($roles as $availableRole)
                    <flux:select.option value="{{ $availableRole }}">{{ $this->roleLabel($availableRole) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    @if ($showForm)
        <flux:card class="flex flex-col gap-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <flux:heading size="lg">{{ $editingUserId ? 'Editar usuário' : 'Novo usuário' }}</flux:heading>
                    <flux:text size="sm" class="text-rose-500 font-medium">
                        {{ $editingUserId ? 'Preencha apenas os campos que deseja alterar.' : 'Os campos com * são obrigatórios.' }}
                    </flux:text>
                </div>
                <flux:button variant="filled" icon="x-mark" wire:click="resetForm" aria-label="Fechar formulário" />
            </div>

            <form wire:submit="saveUser" class="grid gap-4 md:grid-cols-2 items-start">
                <flux:field>
                    <flux:label>Nome @if(!$editingUserId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="name"
                        required
                        :disabled="$editingUserId === auth()->id() && ! auth()->user()->hasRole('Administrator')"
                        input:class="{{ $this->isModified('name') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="name" />
                </flux:field>

                <flux:field>
                    <flux:label>E-mail @if(!$editingUserId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="email"
                        type="email"
                        required
                        input:class="{{ $this->isModified('email') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="email" />
                </flux:field>

                <flux:field>
                    <flux:label>Senha @if(!$editingUserId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="password"
                        type="password"
                        :required="! $editingUserId"
                        input:class="{{ $this->isModified('password') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="password" />
                </flux:field>

                <flux:field>
                    <flux:label>Confirmar senha @if(!$editingUserId)<span class="text-rose-500">*</span>@endif</flux:label>
                    <flux:input
                        wire:model.live.debounce.500ms="password_confirmation"
                        type="password"
                        :required="! $editingUserId"
                        input:class="{{ $this->isModified('password_confirmation') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                    />
                    <flux:error name="password_confirmation" />
                </flux:field>

                @if ($canManageUsers)
                    <flux:field class="md:col-span-2">
                        <flux:label>Cargo @if(!$editingUserId)<span class="text-rose-500">*</span>@endif</flux:label>
                        <flux:select
                            wire:model.live="role"
                            required
                            class="{{ $this->isModified('role') ? '!border-amber-400 !ring-2 !ring-amber-400/50' : '' }}"
                        >
                            @foreach ($roles as $availableRole)
                                <flux:select.option value="{{ $availableRole }}">{{ $this->roleLabel($availableRole) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="role" />
                    </flux:field>
                @endif

                <div class="flex gap-3 md:col-span-2">
                    <flux:button variant="primary" type="submit">Salvar</flux:button>
                    <flux:button type="button" wire:click="resetForm">Cancelar</flux:button>
                </div>
            </form>
        </flux:card>
    @endif

    <flux:card class="overflow-x-auto p-0">
        <flux:table>
            <flux:table.columns class="bg-zinc-200 dark:bg-zinc-800">
                <flux:table.column class="first:ps-4">Nome</flux:table.column>
                <flux:table.column>E-mail</flux:table.column>
                <flux:table.column>Cargo</flux:table.column>
                <flux:table.column>Estado</flux:table.column>
                <flux:table.column class="text-end last:pe-4">Ações</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($users as $user)
                    <flux:table.row :key="$user->id" id="user-{{ $user->id }}" wire:click="viewUser({{ $user->id }})" class="cursor-pointer odd:bg-zinc-50/70 even:bg-transparent hover:bg-zinc-100 dark:odd:bg-zinc-800/20 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="font-medium first:ps-4">{{ $user->name }}</flux:table.cell>
                        <flux:table.cell>{{ $user->email }}</flux:table.cell>
                        <flux:table.cell>{{ $user->getRoleNames()->map(fn ($role) => $this->roleLabel($role))->join(', ') ?: 'Sem role' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge :color="$user->is_active ? 'emerald' : 'zinc'">
                                {{ $user->is_active ? 'Ativo' : 'Inativo' }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="text-end last:pe-4">
                            <div class="flex justify-end gap-2">
                                @can('update', $user)
                                    <flux:button variant="filled" size="sm" wire:click.stop="editUser({{ $user->id }})">Editar</flux:button>
                                @endcan

                                @can('delete', $user)
                                    @if ($user->is_active)
                                        <flux:button variant="danger" size="sm" wire:click.stop="confirmDeactivate({{ $user->id }})">Desativar</flux:button>
                                    @endif
                                @endcan

                                @can('restore', $user)
                                    @if (! $user->is_active)
                                        <flux:button variant="primary" color="emerald" size="sm" wire:click.stop="toggleUserStatus({{ $user->id }})">Reativar</flux:button>
                                    @endif
                                @endcan
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="first:ps-4 last:pe-4 py-4 text-zinc-600 dark:text-zinc-300">
                            Nenhum usuário encontrado.
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal wire:model="showUserModal" class="max-w-xl space-y-6">
        @if ($selectedUser)
            <div>
                <flux:heading size="lg">Detalhes do usuário</flux:heading>
                <flux:text>Informações de cadastro e acesso.</flux:text>
            </div>

            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Nome</dt><dd class="font-medium">{{ $selectedUser->name }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">E-mail</dt><dd class="font-medium break-all">{{ $selectedUser->email }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Cargo</dt><dd class="font-medium">{{ $selectedUser->getRoleNames()->map(fn ($role) => $this->roleLabel($role))->join(', ') ?: 'Sem cargo' }}</dd></div>
                <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"><dt class="text-sm text-zinc-600 dark:text-zinc-300">Estado</dt><dd class="font-medium {{ $selectedUser->is_active ? 'text-emerald-600 dark:text-emerald-400' : 'text-zinc-600 dark:text-zinc-300' }}">{{ $selectedUser->is_active ? 'Ativo' : 'Inativo' }}</dd></div>
            </dl>

            <div class="flex flex-wrap justify-end gap-3 pt-2">
                @can('update', $selectedUser)
                    <flux:button variant="filled" wire:click="editUser({{ $selectedUser->id }})">Editar</flux:button>
                @endcan
                @can('delete', $selectedUser)
                    @if ($selectedUser->is_active)
                        <flux:button variant="danger" wire:click="confirmDeactivate({{ $selectedUser->id }})">Desativar</flux:button>
                    @endif
                @endcan
                @can('restore', $selectedUser)
                    @if (! $selectedUser->is_active)
                        <flux:button variant="primary" color="emerald" wire:click="toggleUserStatus({{ $selectedUser->id }})">Reativar</flux:button>
                    @endif
                @endcan
                <flux:button variant="primary" wire:click="closeUserModal">Fechar</flux:button>
            </div>
        @endif
    </flux:modal>

    <flux:modal wire:model="showDeactivateModal" class="space-y-6">
        <div>
            <flux:heading size="lg">Desativar usuário</flux:heading>
            <flux:text class="mt-2">Tem certeza que deseja desativar este usuário? Ele perderá o acesso ao sistema até ser reativado.</flux:text>
        </div>

        <div class="flex gap-3 justify-end">
            <flux:button variant="filled" wire:click="$set('showDeactivateModal', false)">Cancelar</flux:button>
            <flux:button variant="danger" wire:click="toggleUserStatus({{ $userToDeactivateId }})">Sim, desativar</flux:button>
        </div>
    </flux:modal>

    {{ $users->links() }}
</div>
