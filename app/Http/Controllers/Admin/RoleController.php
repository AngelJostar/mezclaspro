<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $request->validate(['q' => ['nullable', 'string', 'max:255'], 'laboratory_id' => ['nullable', 'integer']]);
        $roles = Role::query()->withCount('users')->orderBy('id')->get();
        $search = trim((string) $request->query('q', ''));
        $laboratories = \App\Models\Oncologicos\Laboratory::query()->orderBy('nombre')->get(['id', 'nombre']);
        $selectedLaboratory = $laboratories->firstWhere('id', $request->integer('laboratory_id'));
        $users = \App\Support\PersonnelDirectory::query($selectedLaboratory?->id)
            ->select('id', 'name', 'lastname', 'username', 'password', 'credential_password',
                'training_username', 'training_password', 'training_credential_password', 'hospital_id', 'is_active')
            ->with(['roles:id,name', 'personnelProfile.laboratory:id,nombre', 'hospital:id,laboratory_id', 'hospital.laboratory:id,nombre'])
            ->when($search !== '', function ($query) use ($search) {
                foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
                    $query->where(fn ($query) => $query->where('name', 'like', '%'.$term.'%')->orWhere('lastname', 'like', '%'.$term.'%')
                        ->orWhere('username', 'like', '%'.$term.'%')->orWhere('training_username', 'like', '%'.$term.'%'));
                }
            })
            ->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();

        return response()->view('admin.roles.index', compact('roles', 'users', 'laboratories', 'selectedLaboratory', 'search'))
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $permissions = Permission::all();
        return view('admin.roles.create', compact('permissions'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $menuAccess = app(\App\Services\MenuAccess::class);
        if ($menuAccess->available()) abort_unless($menuAccess->canManage($request->user()), 403);
        $request->validate([
            'name' => ['required', 'unique:roles,name'],
            'permissions' => 'nullable|array',
        ]);

        $role = Role::create([
            'name' => $request->name
        ]);

        $role->permissions()->attach($request->permissions);
        if ($menuAccess->available() && !in_array($role->name, array_merge(\App\Services\MenuAccess::EXTERNAL_ROLES, ['Super Admin']), true)) {
            $menuAccess->save('role', $role->id, $menuAccess->roleAccess($role->fresh('permissions')), 0, $request->user(), 'create');
        }

        session()->flash('swal', [
            'icon' => 'success',
            'title' => '¡Bien hecho!',
            'text' => 'El rol se creó correctamente',
        ]);

        return redirect()->route('admin.roles.edit', $role);
    }

    /**
     * Display the specified resource.
     */
    public function show(Role $role)
    {
        return view('admin.roles.show', compact('role'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Role $role)
    {
        if (app(\App\Services\MenuAccess::class)->available()
            && !in_array($role->name, array_merge(\App\Services\MenuAccess::EXTERNAL_ROLES, ['Super Admin']), true)) {
            return redirect()->route('admin.permissions.index', ['role' => $role->id]);
        }
        $permissions = Permission::all();
        return view('admin.roles.edit', compact('role', 'permissions'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Role $role)
    {
        if (app(\App\Services\MenuAccess::class)->available()) {
            abort_unless($request->user()->hasRole('Super Admin'), 403);
            abort_unless(in_array($role->name, array_merge(\App\Services\MenuAccess::EXTERNAL_ROLES, ['Super Admin']), true), 422, 'Configura los accesos del puesto en Permisos → Por puesto.');
        }
        if (in_array($role->name, ['Capacitacion', 'Administracion y facturacion'], true)) {
            $role->syncPermissions([]);

            session()->flash('swal', [
                'icon' => 'success',
                'title' => 'Rol actualizado',
                'text' => "El rol {$role->name} conserva sus accesos exclusivos.",
            ]);

            return redirect()->route('admin.roles.edit', $role);
        }

        $request->validate([
            'name' => ['required', 'unique:roles,name,'. $role->id],
            'permissions' => 'nullable|array',
        ]);

        $role->update($request->all());
        $role->permissions()->sync($request->permissions);

        session()->flash('swal', [
            'icon' => 'success',
            'title' => '¡Bien hecho!',
            'text' => 'El rol se actualizó correctamente',
        ]);

        return redirect()->route('admin.roles.edit', $role);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Role $role)
    {
        //
    }
}
