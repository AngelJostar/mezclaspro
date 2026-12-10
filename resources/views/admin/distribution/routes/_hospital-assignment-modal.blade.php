<dialog class="price-assignment-dialog" data-route-hospital-assignment-dialog aria-labelledby="route-hospital-assignment-title">
    <div class="pa-shell">
        <header class="pa-header">
            <div><h2 id="route-hospital-assignment-title">Editar hospitales en ruta</h2><p data-pa-list></p></div>
            <button type="button" data-pa-close aria-label="Cerrar hospitales en ruta">×</button>
        </header>
        <div class="pa-toolbar">
            <p>Selecciona los hospitales de esta ruta. Los que pertenecen a otra ruta se muestran como no disponibles. Los hospitales nuevos se agregarán al final del recorrido.</p>
            <label class="pa-search">Buscar institución u hospital<input type="search" data-pa-search placeholder="Buscar en el listado…" autocomplete="off"></label>
            <div class="pa-all"><label><input type="checkbox" data-pa-all> <span data-pa-all-label>Seleccionar todo</span></label><span data-pa-count aria-live="polite"></span></div>
        </div>
        <p data-pa-error role="alert" class="pa-error" hidden></p>
        <button type="button" data-pa-retry hidden>Volver a cargar</button>
        <div class="pa-scroll" data-pa-scroll tabindex="0" aria-label="Instituciones y hospitales">
            <div class="pa-columns"><span>Institución / Hospital</span><span>Ruta asignada</span></div>
            <div data-pa-tree></div>
            <p data-pa-empty class="pa-empty" aria-live="polite">Cargando instituciones y hospitales…</p>
        </div>
        <footer class="pa-footer">
            <p data-pa-summary aria-live="polite">Sin cambios pendientes.</p>
            <div><button type="button" data-pa-close>Cancelar</button><button type="button" data-pa-save disabled>Guardar cambios</button></div>
        </footer>
    </div>
</dialog>
