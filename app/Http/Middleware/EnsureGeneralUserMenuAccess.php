<?php

namespace App\Http\Middleware;

use App\Support\AdminMenuAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGeneralUserMenuAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $access = app(\App\Services\MenuAccess::class);
        // Training credentials retain their separately assigned learner access.
        if ($user && $request->session()->get('access_context') === 'training'
            && !$request->routeIs('admin.capacitaciones.asignaciones.task.review')
            && $request->routeIs('admin.capacitaciones.index', 'admin.capacitaciones.programas', 'admin.capacitaciones.asignaciones.*', 'admin.capacitaciones.continua.*')) return $next($request);
        if ($access->managed($user)) {
            $key = AdminMenuAccess::requiredPermission($request);
            $flag = $request->isMethodSafe() ? 'read' : 'edit';
            if ($request->routeIs('*.create', '*.edit')) $flag = 'edit';
            abort_unless($key === null || $access->allows($user, $key, $flag), 403, $flag === 'edit' ? 'Tu acceso a esta sección es de solo lectura.' : 'No tienes acceso a esta sección.');
            return $next($request);
        }
        if ($request->routeIs('admin.agents.*')) return $next($request);

        if ($user?->isSalesperson() && $request->routeIs('admin.solicitudes.cotizacion.*')) {
            return $next($request);
        }

        if (! $user?->hasRole(AdminMenuAccess::GENERAL_ROLE)) {
            return $next($request);
        }

        $permission = AdminMenuAccess::requiredPermission($request);
        // Existing general users may still carry the former parent-only permissions.
        if (str_starts_with((string) $permission, 'menu.solicitudes.') && $user->can('menu.solicitudes')) return $next($request);
        if (str_starts_with((string) $permission, 'menu.distribucion.') && $user->can('menu.distribucion')) return $next($request);
        if ($permission === 'menu.compras.minimum-stock' && $user->can('menu.compras')) return $next($request);

        // An explicit assignment grants access to the employee's own learner area, not to administration.
        if ($request->routeIs('admin.capacitaciones.index', 'admin.capacitaciones.programas', 'admin.capacitaciones.asignaciones.*', 'admin.capacitaciones.continua.*')
            && \App\Models\TrainingAssignment::where('user_id', $user->id)->exists()) {
            return $next($request);
        }

        if ($permission === null || ($permission !== '__deny__' && $user->can($permission))) {
            return $next($request);
        }

        abort(403, 'No tienes permiso para acceder a esta seccion.');
    }
}
