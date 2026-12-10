<dialog class="price-assignment-dialog" data-price-assignment-dialog aria-labelledby="price-assignment-title">
    <div class="pa-shell">
        <header class="pa-header">
            <div><h2 id="price-assignment-title">Editar asignación</h2><p data-pa-list></p></div>
            <button type="button" data-pa-close aria-label="Cerrar asignación">×</button>
        </header>
        <div class="pa-toolbar">
            <p>Marca los hospitales que usarán esta lista. Al seleccionar uno con otra lista, su asignación se reemplazará al guardar.</p>
            <label class="pa-search">Buscar institución u hospital<input type="search" data-pa-search placeholder="Buscar en el listado…" autocomplete="off"></label>
            <div class="pa-all"><label><input type="checkbox" data-pa-all> <span data-pa-all-label>Seleccionar todo</span></label><span data-pa-count aria-live="polite"></span></div>
        </div>
        <p data-pa-error role="alert" class="pa-error" hidden></p>
        <button type="button" data-pa-retry hidden>Volver a cargar</button>
        <div class="pa-scroll" data-pa-scroll tabindex="0" aria-label="Instituciones y hospitales">
            <div class="pa-columns"><span>Institución / Hospital</span><span>Lista de precios asignada</span></div>
            <div data-pa-tree></div>
            <p data-pa-empty class="pa-empty" aria-live="polite">Cargando instituciones y hospitales…</p>
        </div>
        <footer class="pa-footer">
            <p data-pa-summary aria-live="polite">Sin cambios pendientes.</p>
            <div><button type="button" data-pa-close>Cancelar</button><button type="button" data-pa-save disabled>Guardar cambios</button></div>
        </footer>
    </div>
</dialog>
