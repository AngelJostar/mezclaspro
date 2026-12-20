<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class IssueDrSamIntegrationToken extends Command
{
    protected $signature = 'integration:issue-drsam-token
        {username=drsam.integration : Usuario tecnico propietario del token}
        {--name=dr-sam-integration : Nombre auditable del token}
        {--npt-links : Habilita solicitudes de vínculo NPT, sin capacidad de aprobarlas}
        {--npt-link-admin : Emite solo la capacidad de vincular hospitales directamente para NPT}
        {--provision : Crear el usuario tecnico si no existe}
        {--upgrade-existing : Actualizar las capacidades de los tokens existentes sin revelar ni rotar secretos}';

    protected $description = 'Emite un token de servicio para la integracion controlada con Dr. Sam';

    public function handle(): int
    {
        $username = (string) $this->argument('username');
        if ($this->option('npt-link-admin') && ($this->option('provision') || $this->option('npt-links') || $this->option('upgrade-existing'))) {
            $this->error('Emite esta credencial por separado, con el mismo usuario técnico NPT ya existente.');

            return self::FAILURE;
        }
        $user = User::query()->where('username', $username)->first();

        if (! $user && $this->option('provision')) {
            $user = User::query()->create([
                'name' => 'Dr. Sam',
                'lastname' => 'Integracion',
                'username' => $username,
                'password' => Hash::make(Str::random(64)),
                'is_active' => true,
            ]);
        }

        if (! $user) {
            $this->error('No existe el usuario indicado. Usa --provision para crear la identidad tecnica.');

            return self::FAILURE;
        }

        $abilities = [
            'catalogs:read',
            'requests:prevalidate',
            'requests:create',
            'requests:read',
            'requests:documents',
        ];
        if ($this->option('upgrade-existing')) {
            if ($this->option('npt-links')) {
                $this->error('Emite un token separado para los vínculos NPT sin usar --upgrade-existing.');

                return self::FAILURE;
            }
            $updated = $user->tokens()->where('abilities', 'not like', '%npt-links:manage%')
                ->where('abilities', 'not like', '%npt-links:activate%')->update(['abilities' => json_encode($abilities)]);
            $this->info("Tokens actualizados: {$updated}.");

            return self::SUCCESS;
        }

        $token = $user->createToken((string) $this->option('name'), match (true) {
            $this->option('npt-link-admin') => ['npt-links:activate'],
            $this->option('npt-links') => ['npt-links:manage', 'catalogs:read', 'requests:prevalidate', 'requests:create', 'requests:read'],
            default => $abilities,
        });

        $this->warn('Guarda este token ahora; no volvera a mostrarse:');
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
