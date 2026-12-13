<x-admin-layout>
    <section class="access-ui" data-permissions-page>
        <script type="application/json" data-access-data>@json($accessData)</script>
        <section class="access-panel" data-permissions-panel aria-labelledby="permissions-title">
            <header class="access-page-header"><h1 id="permissions-title">Permisos</h1><p>Configura los menús y submenús de cada puesto y los accesos individuales de tus usuarios.</p></header>
            <nav class="access-tabs" role="tablist" aria-label="Administrar permisos">
                <button type="button" id="permissions-roles-tab" role="tab" aria-controls="permissions-workspace" data-access-tab="roles" aria-selected="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="9" cy="7" r="3"/><path d="M3 20v-3a6 6 0 0 1 12 0v3M16 4a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 5v2"/></svg>Por puesto</button>
                <button type="button" id="permissions-users-tab" role="tab" aria-controls="permissions-workspace" data-access-tab="users" aria-selected="false" tabindex="-1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="7" r="4"/><path d="M4 21v-3a8 8 0 0 1 16 0v3"/></svg>Por usuario</button>
            </nav>
            <div id="permissions-workspace" role="tabpanel" aria-labelledby="permissions-roles-tab">
            <div class="access-body">
                <div class="access-section-heading"><div><h2 data-permissions-heading>Permisos por puesto</h2><p class="access-muted" data-permissions-description>Despliega cada puesto para configurar sus menús y submenús. Los accesos comienzan en solo lectura.</p></div></div>
                <div class="access-toolbar"><input type="search" data-permissions-search placeholder="Buscar puesto, menú o submenú" aria-label="Buscar permisos"><select data-permissions-filter aria-label="Filtrar accesos"><option value="all">Todos los accesos</option><option value="enabled">Habilitados</option><option value="disabled">Sin acceso</option></select><button type="button" data-expand-all>＋ Expandir todo</button><button type="button" data-collapse-all>− Contraer todo</button></div>
                <div class="access-select-all"><label><input type="checkbox" data-select-all> Seleccionar todo</label><span>Aplica a los resultados de la búsqueda, incluidos los elementos contraídos.</span></div>
                <div class="access-scroll" data-permissions-content></div>
                <div data-roles-help><p class="access-muted access-legend"><span>☑ Todos habilitados</span><span>◩ Parcial</span><span>☐ Sin acceso</span></p><p class="access-muted">Lectura y edición individual: abre <strong>Ver usuarios</strong>.</p></div>
                <p role="status" data-permissions-message></p>
            </div>
            <footer class="access-page-footer"><span data-permissions-dirty>Sin cambios pendientes.</span><div><button type="button" data-cancel-permissions>Cancelar</button><button type="button" class="access-primary" data-save-permissions>Aceptar</button></div></footer>
            </div>
        </section>
    </section>
</x-admin-layout>
