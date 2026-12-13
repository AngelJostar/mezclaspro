<?php

namespace Tests\Fixtures;

use App\Models\User;
use App\Models\Oncologicos\Laboratory;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

final class MenuAccessData
{
    public static function seed(): User
    {
        if (DB::getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') throw new \RuntimeException('In-memory database required.');
        foreach ([
            '2014_10_12_000000_create_users_table.php', '2024_01_10_035338_create_hospitals_table.php',
            '2024_02_05_235617_add_hospital_to_users_table.php', '2024_04_11_013606_create_permission_tables.php',
            '2025_11_06_183220_create_laboratories_table.php', '2026_03_03_004410_add_laboratory_id_to_hospitals_table.php',
            '2026_08_19_000007_add_credential_password_to_users_table.php', '2026_08_19_000008_add_training_credentials_to_users_table.php',
            '2026_08_20_000006_create_personnel_profiles_table.php', '2026_10_02_000001_add_institutional_email_to_personnel_profiles.php',
            '2026_10_02_000002_create_hospital_salesperson_table.php', '2026_10_23_000001_create_training_program_catalog.php',
            '2026_12_13_120000_create_menu_access_profiles.php',
        ] as $migration) (require database_path('migrations/'.$migration))->up();
        $admin = self::user('Administrador', ['Super Admin']);
        Laboratory::create(['nombre' => 'Central de prueba', 'activo' => true]);
        auth()->login($admin);
        return $admin;
    }

    public static function user(string $name, array $positions): User
    {
        $user = User::forceCreate(['name' => $name, 'lastname' => 'Prueba', 'username' => 'persona'.(User::count()+1), 'password' => bcrypt('test-password'), 'is_active' => true]);
        $user->syncRoles(array_map(fn ($name) => Role::findOrCreate($name, 'web'), $positions));
        return $user;
    }
}
