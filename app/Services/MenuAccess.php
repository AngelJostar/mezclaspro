<?php

namespace App\Services;

use App\Models\User;
use App\Support\AdminMenuAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class MenuAccess
{
    public const NONE = ['visible' => false, 'read' => false, 'edit' => false];
    public const READ = ['visible' => true, 'read' => true, 'edit' => false];
    public const EXTERNAL_ROLES = ['Cliente', 'Institucion', 'Capacitacion', 'Ventas', 'Administracion y facturacion'];
    private array $users = [];
    private array $roles = [];
    private ?bool $available = null;

    public function canManage(?User $user): bool
    {
        if (!$user) return false;
        if ($user->hasRole('Super Admin')) return true;
        return $this->managed($user) ? $this->allows($user, 'menu.users.permissions', 'edit') : $user->can('permisos');
    }

    /** Compatibility with old can: middleware. The request middleware enforces the precise leaf. */
    public function legacyGrant(User $user, string $ability): ?bool
    {
        if (!$this->managed($user)) return null;
        $flag = request()->isMethodSafe() || request()->routeIs('*livewire.update') ? 'read' : 'edit';
        if (str_starts_with($ability, 'menu.')) return $this->allows($user, $ability, $flag);
        foreach (self::tree() as $menu) foreach ($menu['children'] ?? [$menu] as $leaf) {
            if (in_array($ability, AdminMenuAccess::supportingPermissionNames([$menu['permission'], $leaf['permission']]), true)
                && $this->allows($user, $leaf['permission'], $flag)) return true;
        }
        return null;
    }

    public function available(): bool { return $this->available ??= Schema::hasTable('menu_access_profiles'); }

    public static function tree(): array { return AdminMenuAccess::tree(); }

    public static function keys(): array
    {
        return collect(self::tree())->flatMap(fn ($menu) => array_column($menu['children'] ?? [$menu], 'permission'))->values()->all();
    }

    public function profile(string $type, int $id): ?object
    {
        return $this->available() ? DB::table('menu_access_profiles')->where('subject_type', $type)->where('subject_id', $id)->first() : null;
    }

    public function roleAccess(Role $role): array
    {
        if (isset($this->roles[$role->id])) return $this->roles[$role->id];
        $profile = $this->profile('role', $role->id);
        if ($profile) return $this->roles[$role->id] = json_decode($profile->access, true);
        $permissions = $role->permissions->pluck('name')->all();
        $matrix = [];
        foreach (self::tree() as $menu) {
            foreach ($menu['children'] ?? [$menu] as $leaf) {
                $key = $leaf['permission'];
                $allowed = in_array($role->name, ['Admin', 'Responsable sanitario'], true)
                    || in_array($key, $permissions, true) || in_array($menu['permission'], $permissions, true)
                    || count(array_intersect($permissions, AdminMenuAccess::supportingPermissionNames([$key]))) > 0;
                $matrix[$key] = $allowed ? self::READ : self::NONE;
            }
        }
        return $this->roles[$role->id] = $matrix;
    }

    public function inherited(iterable $roles): array
    {
        $result = array_fill_keys(self::keys(), self::NONE);
        foreach ($roles as $role) foreach ($this->roleAccess($role) as $key => $state) {
            if (!isset($result[$key])) continue;
            foreach (self::NONE as $flag => $_) $result[$key][$flag] = $result[$key][$flag] || ($state[$flag] ?? false);
        }
        return $result;
    }

    public function userAccess(User $user): array
    {
        if (isset($this->users[$user->id])) return $this->users[$user->id];
        $roles = $user->roles;
        $profile = $this->profile('user', $user->id);
        $managed = $profile !== null || ($this->available() && DB::table('menu_access_profiles')->where('subject_type', 'role')->whereIn('subject_id', $roles->modelKeys())->exists());
        $inherited = $this->inherited($roles);
        $overrides = $profile ? json_decode($profile->access, true) : [];
        $effective = array_replace($inherited, $overrides);
        return $this->users[$user->id] = compact('managed', 'inherited', 'overrides', 'effective') + ['version' => $profile?->version ?? 0];
    }

    public function managed(?User $user): bool
    {
        return $user && !$user->hasRole('Super Admin') && !$user->isInstitutionAccount()
            && !$user->hasAnyRole(['Cliente', 'Institucion']) && $this->available() && $this->userAccess($user)['managed'];
    }

    public function allows(User $user, string $key, string $flag = 'read'): bool
    {
        if ($user->hasRole('Super Admin')) return true;
        $matrix = $this->userAccess($user)['effective'];
        if (isset($matrix[$key])) return (bool) ($matrix[$key]['visible'] && $matrix[$key][$flag]);
        $menu = collect(self::tree())->firstWhere('permission', $key);
        foreach ($menu['children'] ?? [] as $child) if ($this->allows($user, $child['permission'], $flag)) return true;
        return false;
    }

    public function normalize(array $access, bool $role = false): array
    {
        $result = [];
        foreach ($access as $key => $state) {
            if (!in_array($key, self::keys(), true) || !is_array($state)
                || array_diff(array_keys($state), ['visible', 'read', 'edit'])
                || count($state) !== 3 || count(array_filter($state, 'is_bool')) !== 3) {
                throw ValidationException::withMessages(['access' => 'Los accesos enviados no son válidos.']);
            }
            if (!$state['visible']) $state = self::NONE;
            if ($state['edit']) $state['read'] = true;
            if ($role) $state = $state['visible'] ? self::READ : self::NONE;
            $result[$key] = $state;
        }
        return $role ? array_replace(array_fill_keys(self::keys(), self::NONE), $result) : $result;
    }

    public function save(string $type, int $id, array $access, int $version, User $actor, string $action = 'update'): void
    {
        DB::transaction(function () use ($type, $id, $access, $version, $actor, $action) {
            $subject = $type === 'role' ? Role::lockForUpdate()->findOrFail($id) : User::lockForUpdate()->findOrFail($id);
            abort_if($type === 'role' ? $subject->name === 'Super Admin' : $subject->hasRole('Super Admin'), 422, 'El acceso del superadministrador es permanente.');
            abort_if($type === 'user' && ($subject->isInstitutionAccount() || $subject->hasAnyRole(['Cliente', 'Institucion'])), 422, 'Los accesos de hospitales e instituciones se administran en su propio perfil.');
            $profile = $this->profile($type, $id);
            abort_if((int) ($profile?->version ?? 0) !== $version, 409, 'Los permisos cambiaron. Cierra y vuelve a abrir para revisar la versión actual.');
            $before = $profile ? json_decode($profile->access, true) : ($type === 'role' ? $this->roleAccess($subject) : []);
            $access = $this->normalize($access, $type === 'role');
            DB::table('menu_access_profiles')->updateOrInsert(['subject_type' => $type, 'subject_id' => $id], [
                'access' => json_encode($access), 'version' => $version + 1, 'updated_by' => $actor->id,
                'created_at' => $profile?->created_at ?? now(), 'updated_at' => now(),
            ]);
            $this->audit($type, $id, $actor, $action, $before, $access);
        });
        $this->users = $this->roles = [];
    }

    public function audit(string $type, int $id, User $actor, string $action, array $before, array $after): void
    {
        DB::table('menu_access_audits')->insert(['subject_type' => $type, 'subject_id' => $id, 'actor_id' => $actor->id,
            'actor_name' => trim($actor->name.' '.$actor->lastname), 'action' => $action,
            'before' => json_encode($before), 'after' => json_encode($after), 'created_at' => now()]);
    }

    public function syncPositions(User $user, array $positions, User $actor): void
    {
        if (!$this->available()) return;
        $names = collect(\App\Support\PersonnelPositions::catalog())->flatten()->all();
        $before = $user->roles()->whereIn('name', $names)->pluck('name')->all();
        foreach (array_diff($before, $positions) as $name) $user->removeRole($name);
        foreach ($positions as $name) $user->assignRole(Role::findOrCreate($name, 'web'));
        if ($before !== $positions) $this->audit('user', $user->id, $actor, 'positions', $before, $positions);
        $user->unsetRelation('roles');
        $this->users = [];
    }

    public function rolesRevision(iterable $roles): string
    {
        $values = [];
        foreach ($roles as $role) $values[$role->id] = $this->roleAccess($role);
        ksort($values);
        return hash('sha256', json_encode($values));
    }

    public function validateNewUser(\Illuminate\Http\Request $request, array $positions): array
    {
        if (!$this->available()) return [];
        $data = $request->validate(['access_overrides' => 'required|json', 'access_revision' => 'required|string', 'access_reviewed' => 'accepted']);
        $overrides = json_decode($data['access_overrides'], true);
        if (!is_array($overrides)) throw ValidationException::withMessages(['access_overrides' => 'Revisa los accesos del usuario.']);
        $overrides = $this->normalize($overrides);
        $roles = Role::with('permissions')->where('guard_name', 'web')->whereIn('name', $positions)->orderBy('id')->lockForUpdate()->get();
        if (!hash_equals($this->rolesRevision($roles), $data['access_revision'])) throw ValidationException::withMessages(['access_revision' => 'Los permisos del puesto cambiaron. Revisa nuevamente los accesos.']);
        $this->authorizeDelegation($request->user(), $roles, $overrides);
        return $overrides;
    }

    public function authorizeDelegation(User $actor, iterable $roles, array $overrides = []): void
    {
        if ($this->canManage($actor)) return;
        abort_if(count($overrides) > 0, 403, 'Solo un administrador de permisos puede personalizar accesos.');
        foreach ($this->inherited($roles) as $key => $state) {
            if ($state['read']) abort_unless($this->managed($actor) && $this->allows($actor, $key), 403, 'No puedes asignar un puesto con accesos superiores a los tuyos.');
        }
    }
}
