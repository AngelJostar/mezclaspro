<?php

namespace App\Support;

use App\Services\MenuAccess;
use Illuminate\Http\Request;

/** Resolve only the signed original route, never the client-supplied action name as authorization. */
final class LivewireMenuAccess
{
    public static function boot(): void
    {
        \Livewire\on('dehydrate', function ($component, $context) {
            $key = request()->attributes->get('menu_access_livewire_key', AdminMenuAccess::requiredPermission(request()));
            $context->addMemo('menu_access_key', $key);
        });
        \Livewire\on('snapshot-verified', function (array $snapshot) {
            $access = app(MenuAccess::class);
            if (!$access->managed(auth()->user())) return;
            $request = Request::create('/'.ltrim($snapshot['memo']['path'] ?? '', '/'), 'GET');
            $request->setUserResolver(fn () => auth()->user());
            $route = app('router')->getRoutes()->match($request);
            $request->setRouteResolver(fn () => $route);
            $hasKey = array_key_exists('menu_access_key', $snapshot['memo']);
            $key = $snapshot['memo']['menu_access_key'] ?? AdminMenuAccess::requiredPermission($request);
            abort_unless($key === null || $access->allows(auth()->user(), $key), 403);
            request()->attributes->set('menu_access_livewire_key', $key);
            request()->attributes->set('menu_access_livewire_write', $hasKey && ($key === null || $access->allows(auth()->user(), $key, 'edit')));
        });
        \Livewire\on('call', function ($component, $method) {
            if (request()->attributes->get('menu_access_livewire_write', true)) return;
            abort_unless(in_array($method, ['nextPage', 'previousPage', 'gotoPage', 'setPage', 'resetPage', 'sortBy', 'aplicarBusqueda'], true), 403, 'Tu acceso es de solo lectura.');
        });
        \Livewire\on('update', function ($component, $property) {
            if (request()->attributes->get('menu_access_livewire_write', true)) return;
            abort_unless(in_array(explode('.', $property)[0], ['search', 'searchTerm', 'perPage', 'sortField', 'sortDirection', 'paginators'], true), 403, 'Tu acceso es de solo lectura.');
        });
    }
}
