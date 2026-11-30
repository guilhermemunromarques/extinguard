<?php

namespace Database\Seeders;

use App\ExtinguisherStatus;
use App\Models\Building;
use App\Models\Extinguisher;
use App\Models\ExtinguisherBrand;
use App\Models\ExtinguisherSupplier;
use App\Models\ExtinguisherType;
use App\Models\Floor;
use App\Models\Placement;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $roles = [
            'Administrator' => [
                'dashboard.view',
                'users.view',
                'users.create',
                'users.update',
                'users.delete',
                'users.manage',
                'buildings.view',
                'buildings.create',
                'buildings.update',
                'buildings.delete',
                'floors.view',
                'floors.create',
                'floors.update',
                'floors.delete',
                'placements.view',
                'placements.create',
                'placements.update',
                'placements.delete',
                'placements.assign_extinguisher',
                'blueprints.view',
                'blueprints.create',
                'blueprints.update',
                'blueprints.delete',
                'extinguishers.view',
                'extinguishers.create',
                'extinguishers.update',
                'extinguishers.delete',
                'extinguishers.batch_create',
                'inspections.view',
                'inspections.create',
                'inspections.update',
                'qr_codes.view',
                'qr_codes.generate',
                'qr_codes.print',
                'reports.view',
                'documents.view',
                'audit.view',
                'sync.use',
            ],
            'Technician' => [
                'dashboard.view',
                'users.view',
                'buildings.view',
                'buildings.create',
                'buildings.update',
                'buildings.delete',
                'floors.view',
                'floors.create',
                'floors.update',
                'floors.delete',
                'placements.view',
                'placements.create',
                'placements.update',
                'placements.delete',
                'placements.assign_extinguisher',
                'blueprints.view',
                'blueprints.create',
                'blueprints.update',
                'blueprints.delete',
                'extinguishers.view',
                'extinguishers.create',
                'extinguishers.update',
                'extinguishers.delete',
                'extinguishers.batch_create',
                'inspections.view',
                'inspections.create',
                'inspections.update',
                'qr_codes.view',
                'qr_codes.generate',
                'qr_codes.print',
                'reports.view',
                'documents.view',
                'audit.view',
                'sync.use',
            ],
            'Maintenance' => [
                'dashboard.view',
                'buildings.view',
                'floors.view',
                'placements.view',
                'placements.assign_extinguisher',
                'extinguishers.view',
                'extinguishers.update',
                'inspections.view',
                'inspections.create',
                'inspections.update',
                'documents.view',
                'sync.use',
            ],
            'Inspection' => [
                'dashboard.view',
                'buildings.view',
                'floors.view',
                'placements.view',
                'blueprints.view',
                'extinguishers.view',
                'inspections.view',
                'inspections.create',
                'inspections.update',
                'qr_codes.view',
                'reports.view',
                'documents.view',
                'sync.use',
            ],
        ];

        foreach ($roles as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            foreach ($permissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
                $role->givePermissionTo($permission);
            }
        }

        $user = User::firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $user->syncRoles('Administrator');

        foreach (['admin' => 'Administrator', 'technician' => 'Technician', 'maintenance' => 'Maintenance', 'inspection' => 'Inspection'] as $username => $roleName) {
            $roleUser = User::firstOrCreate(
                ['email' => "{$username}@example.com"],
                [
                    'name' => ucfirst($username).' User',
                    'password' => 'password',
                    'email_verified_at' => now(),
                ],
            );

            $roleUser->syncRoles($roleName);
        }

        // Seed domain data
        $this->seedDomainData();
    }

    private function seedDomainData(): void
    {
        // Create extinguisher types, brands and suppliers
        $types = [
            'PQS-ABC',
            'PQS-BC',
            'CO2',
            'AP',
            'Espuma',
            'FE-36',
        ];

        $brands = [
            'Mocelin',
            'Metalcasty',
            'Resil',
            'Extinpel',
            'Lifeguard',
        ];

        $suppliers = [
            'Bucka',
            'Prevale',
            'Sul Brasil',
        ];

        foreach ($types as $type) {
            ExtinguisherType::firstOrCreate(['name' => $type]);
        }

        foreach ($brands as $brand) {
            ExtinguisherBrand::firstOrCreate(['name' => $brand]);
        }

        foreach ($suppliers as $supplier) {
            ExtinguisherSupplier::firstOrCreate(['name' => $supplier]);
        }

        // Create sample buildings with floors, placements and extinguishers
        $building = Building::factory()
            ->has(
                Floor::factory()
                    ->count(3)
                    ->has(Placement::factory()->count(8), 'placements')
            )
            ->create();

        // Assign some extinguishers to placements
        $placements = $building->floors[0]->placements;
        $types = ExtinguisherType::all();
        $brands = ExtinguisherBrand::all();
        $suppliers = ExtinguisherSupplier::all();

        foreach ($placements->take(8) as $placement) {
            $extinguisher = Extinguisher::factory()
                ->for($types->random(), 'type')
                ->for($brands->random(), 'brand')
                ->for($suppliers->random(), 'supplier')
                ->create(['placement_id' => $placement->id]);
        }

        // Create some reserve extinguishers
        foreach (range(1, 2) as $reserveNumber) {
            $reserveCode = 'R-'.str_pad((string) $reserveNumber, 3, '0', STR_PAD_LEFT);
            $reservePlacement = Placement::query()->firstOrNew(['code' => $reserveCode]);
            $reservePlacement->forceFill([
                'uuid' => $reservePlacement->uuid ?? (string) Str::uuid(),
                'floor_id' => $building->floors[0]->id,
                'location_description' => 'Posição de reserva '.$reserveNumber,
            ]);
            $reservePlacement->save();

            $reserveExtinguisher = Extinguisher::query()
                ->where('placement_id', $reservePlacement->id)
                ->first();

            if ($reserveExtinguisher === null) {
                $reserveExtinguisher = Extinguisher::factory()
                    ->for($types->random(), 'type')
                    ->for($brands->random(), 'brand')
                    ->for($suppliers->random(), 'supplier')
                    ->make([
                        'placement_id' => $reservePlacement->id,
                        'status' => 'active',
                    ]);
            } elseif (str_starts_with($reserveExtinguisher->serial_number, 'R-')) {
                $reserveExtinguisher->serial_number = Extinguisher::factory()->make()->serial_number;
            }

            $reserveExtinguisher->forceFill([
                'placement_id' => $reservePlacement->id,
                'status' => 'active',
            ]);
            $reserveExtinguisher->save();
        }

        foreach (range(1, 3) as $assignableNumber) {
            $serialNumber = 'EXT-ASSIGN-'.str_pad((string) $assignableNumber, 3, '0', STR_PAD_LEFT);

            if (Extinguisher::query()->where('serial_number', $serialNumber)->exists()) {
                continue;
            }

            Extinguisher::factory()
                ->for($types->random(), 'type')
                ->for($brands->random(), 'brand')
                ->for($suppliers->random(), 'supplier')
                ->create([
                    'placement_id' => null,
                    'serial_number' => $serialNumber,
                    'status' => ExtinguisherStatus::Active,
                ]);
        }

        Placement::query()->firstOrCreate(
            ['code' => 'R-003'],
            [
                'uuid' => (string) Str::uuid(),
                'floor_id' => $building->floors[0]->id,
                'location_description' => 'Posição de reserva sem equipamento',
            ],
        );
    }
}
