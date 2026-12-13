<x-admin-layout>
    @php
        $access = app(\App\Services\MenuAccess::class);
        $canManagePermissions = $access->canManage(auth()->user());
        $canCreatePersonnel = $access->managed(auth()->user()) ? $access->allows(auth()->user(), 'menu.capacitaciones.personal', 'edit') : auth()->user()->can('usuarios');
    @endphp
    <section class="users-directory" data-users-directory>
        <header class="users-directory-header">
            <div><p class="users-directory-eyebrow">Usuarios y Permisos</p><h1>Usuarios y accesos</h1><p>Consulta los accesos al software y al panel de capacitación registrados en Personal.</p></div>
            @if ($canCreatePersonnel)
                <a class="users-directory-primary" href="{{ route('admin.capacitaciones.personal', ['newUser' => 1]) }}">＋ Nuevo usuario</a>
            @endif
        </header>
        <form method="GET" class="users-directory-filters" role="search" aria-label="Buscar usuarios">
            <label>Nombre o usuario<input type="search" name="q" value="{{ $search }}" placeholder="Buscar por nombre o usuario..." maxlength="255"></label>
            <label>Central de mezclas<select name="laboratory_id"><option value="">Todas las centrales</option>@foreach ($laboratories as $laboratory)<option value="{{ $laboratory->id }}" @selected($selectedLaboratory?->id === $laboratory->id)>{{ $laboratory->nombre }}</option>@endforeach</select></label>
            <button type="submit" class="users-directory-primary">Buscar</button><a class="users-directory-button" href="{{ route('admin.roles.index') }}">Limpiar</a>
        </form>
        <div class="users-directory-summary"><span><strong>{{ $users->total() }}</strong> usuarios <span id="users-column-filter-summary" role="status" hidden></span></span><span>Los cambios se reflejan también en Personal.</span></div>
        <div class="users-directory-scroll" tabindex="0" aria-label="Usuarios y credenciales">
            <table class="users-directory-table" data-column-filter-summary="users-column-filter-summary" data-column-filter-scope="Filtra los usuarios de esta página.">
                <thead>
                    <tr><th rowspan="2" scope="col" data-column-filter-columns="0">Personal</th><th colspan="2" scope="colgroup" class="is-software" data-column-filter-columns="1,2">Acceso al software</th><th colspan="2" scope="colgroup" class="is-training" data-column-filter-columns="3,4">Acceso a capacitación</th><th rowspan="2" scope="col" data-column-filter-columns="5">Central</th><th rowspan="2" scope="col" data-column-filter-columns="6">Puestos</th><th rowspan="2" scope="col" data-column-filter-columns="7">Acciones</th></tr>
                    <tr><th scope="col" class="is-software" data-column-filter-columns="1">Usuario software</th><th scope="col" class="is-software" data-column-filter-columns="2">Contraseña software</th><th scope="col" class="is-training" data-column-filter-columns="3">Usuario capacitación</th><th scope="col" class="is-training" data-column-filter-columns="4">Contraseña capacitación</th></tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        @php
                            $name = \Illuminate\Support\Str::of(trim($user->name.' '.$user->lastname))->squish()->lower()->title()->toString();
                            $initials = collect(explode(' ', $name))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->join('');
                        @endphp
                        <tr data-account-id="{{ $user->id }}">
                            <td><div class="users-directory-person"><span class="users-directory-avatar">{{ $initials }}</span><div><strong>{{ $name }}</strong><small>ID {{ $user->id }} · {{ $user->is_active ? 'Activo' : 'Inactivo' }}</small></div></div></td>
                            @include('admin.users.partials.credential-cells', ['personUser' => $user])
                            <td>{{ $user->personnelProfile?->laboratory?->nombre ?? $user->hospital?->laboratory?->nombre ?? 'Sin central asignada' }}</td>
                            <td>{{ $user->roles->map(fn ($role) => \App\Support\AdminMenuAccess::roleLabel($role->name))->join(', ') ?: 'Sin puesto asignado' }}</td>
                            <td>@if ($user->hasRole('Super Admin'))<span class="users-directory-muted">Acceso completo</span>@elseif (auth()->user()->can('permisos'))<a class="users-directory-button" href="{{ route('admin.permissions.index', ['tab' => 'users', 'user' => $user->id]) }}">Ver permisos</a>@else<span class="users-directory-muted">Solo consulta</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="users-directory-empty">No se encontraron usuarios con estos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="users-directory-footer">{{ $users->links() }}</footer>
    </section>
    @if ($canManagePermissions)
        <details class="users-directory users-directory-positions">
            <summary>Administrar puestos <span>{{ $roles->count() }}</span></summary>
            <div class="users-directory-header"><p>Un puesto equivale a un rol. Configura sus accesos desde Permisos.</p><a class="users-directory-button" href="{{ route('admin.roles.create') }}">Agregar puesto</a></div>
            <div class="users-directory-scroll"><table class="users-directory-table"><thead><tr><th>Puesto</th><th>Usuarios</th><th>Acciones</th></tr></thead><tbody>@foreach ($roles as $role)<tr><td>{{ \App\Support\AdminMenuAccess::roleLabel($role->name) }}</td><td>{{ $role->users_count }}</td><td><a class="users-directory-button" href="{{ route('admin.roles.edit', $role) }}">Editar</a></td></tr>@endforeach</tbody></table></div>
        </details>
    @endif
    @include('admin.capacitaciones.partials.personnel-user-management', ['isSuperAdmin' => false])
</x-admin-layout>
