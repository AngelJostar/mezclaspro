<dialog class="hospital-general-dialog" data-hospital-general-dialog aria-labelledby="hospital-general-title">
    <header>
        <h2 id="hospital-general-title">Información del hospital</h2>
        <button type="button" data-hospital-general-close aria-label="Cerrar formato del hospital" title="Cerrar">&times;</button>
    </header>
    <div class="hospital-general-frame-wrap">
        <iframe title="Formato del hospital" data-hospital-general-frame src="about:blank"></iframe>
        <p data-hospital-general-loading role="status" hidden>Cargando formato…</p>
        <div data-hospital-general-load-error role="alert" hidden>
            <p>No se pudo cargar el formato.</p>
            <button type="button" data-hospital-general-retry>Reintentar</button>
        </div>
    </div>
</dialog>
