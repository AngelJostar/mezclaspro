<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MenuAccess;
use App\Support\PersonnelPositions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class MenuAccessController extends Controller
{
    public function index(MenuAccess $access)
    {
        return view('admin.permissions.matrix', ['accessData' => $this->data($access)]);
    }

    public function data(MenuAccess $access): array
    {
        $roles = Role::with('permissions')->where('guard_name', 'web')->whereNotIn('name', array_merge(MenuAccess::EXTERNAL_ROLES, ['Super Admin']))->orderBy('name')->get();
        $users = User::with('roles')->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Cliente', 'Institucion', 'Super Admin']))->orderBy('name')->get()->filter(fn ($u) => !$u->isInstitutionAccount());
        return [
            'tree' => MenuAccess::tree(),
            'roles' => $roles->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'access' => $access->roleAccess($r), 'version' => $access->profile('role', $r->id)?->version ?? 0,
                'lastChange' => DB::table('menu_access_audits')->where('subject_type', 'role')->where('subject_id', $r->id)->latest('id')->first(['actor_name', 'created_at'])])->values(),
            'users' => $users->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->name.' '.$u->lastname), 'username' => $u->username, 'roles' => $u->roles->modelKeys(), 'url' => route('admin.permissions.user', $u)])->values(),
            'saveUrl' => route('admin.permissions.positions.save'), 'editable' => $access->canManage(auth()->user()),
        ];
    }

    public function saveRoles(Request $request, MenuAccess $access)
    {
        abort_unless($access->canManage($request->user()), 403);
        $data = $request->validate(['roles' => 'required|array|min:1|max:200', 'roles.*.id' => 'required|integer|distinct', 'roles.*.version' => 'required|integer|min:0', 'roles.*.access' => 'present|array']);
        DB::transaction(function () use ($data, $access, $request) {
            foreach (collect($data['roles'])->sortBy('id') as $role) {
                $target = Role::findOrFail($role['id']);
                abort_if($target->guard_name !== 'web' || in_array($target->name, MenuAccess::EXTERNAL_ROLES, true), 422);
                $access->save('role', $role['id'], $role['access'], $role['version'], $request->user());
            }
        });
        return response()->json($this->data($access));
    }

    public function user(User $user, MenuAccess $access)
    {
        abort_if($user->isInstitutionAccount() || $user->hasAnyRole(['Cliente', 'Institucion', 'Super Admin']), 403);
        return response()->json($access->userAccess($user) + [
            'name' => trim($user->name.' '.$user->lastname),
            'positions' => $user->roles->whereNotIn('name', MenuAccess::EXTERNAL_ROLES)->pluck('name')->values(),
            'revision' => $access->rolesRevision($user->roles),
            'history' => DB::table('menu_access_audits')->where(fn ($q) => $q->where(fn ($q) => $q->where('subject_type', 'user')->where('subject_id', $user->id))
                ->orWhere(fn ($q) => $q->where('subject_type', 'role')->whereIn('subject_id', $user->roles->modelKeys())))->latest('id')->limit(30)->get(['subject_type', 'actor_name', 'action', 'created_at']),
        ]);
    }

    public function saveUser(Request $request, User $user, MenuAccess $access)
    {
        abort_unless($access->canManage($request->user()), 403);
        $data = $request->validate(['access' => 'present|array', 'version' => 'required|integer|min:0', 'revision' => 'required|string']);
        DB::transaction(function () use ($data, $user, $access, $request) {
            // Lock inherited profiles while comparing the preview and committing exceptions.
            Role::whereIn('id', $user->roles->modelKeys())->orderBy('id')->lockForUpdate()->get();
            abort_unless(hash_equals((new MenuAccess())->rolesRevision($user->roles), $data['revision']), 409, 'Los permisos del puesto cambiaron. Vuelve a abrir la matriz.');
            $access->save('user', $user->id, $data['access'], $data['version'], $request->user(), count($data['access']) ? 'update' : 'reset');
        });
        return $this->user($user->fresh(), $access);
    }

    public function preview(Request $request, MenuAccess $access)
    {
        $data = $request->validate(['positions' => 'required|array|min:1', 'positions.*' => ['string', Rule::in(collect(PersonnelPositions::catalog())->flatten()->all())]]);
        $roles = Role::with('permissions')->where('guard_name', 'web')->whereIn('name', $data['positions'])->get();
        return response()->json(['tree' => MenuAccess::tree(), 'inherited' => $access->inherited($roles), 'revision' => $access->rolesRevision($roles), 'editable' => $access->canManage($request->user())]);
    }
}
