<dialog class="product-modal" data-product-modal aria-labelledby="product-modal-title">
    <header class="product-modal-header">
        <div>
            <h2 id="product-modal-title">Nuevo producto - {{ $categories[$category]['label'] }}</h2>
            <p>Registra el producto y su presentación comercial en la categoría seleccionada.</p>
        </div>
        <button type="button" data-close-product class="product-modal-close" aria-label="Cerrar nuevo producto" title="Cerrar">&times;</button>
    </header>
    <p class="product-modal-loading" data-product-loading role="status" hidden>Cargando formulario...</p>
    <div class="product-modal-load-error" data-product-load-error hidden>
        <p role="alert">No se pudo cargar el formulario.</p>
        <button type="button" data-product-retry>Reintentar</button>
    </div>
    <div data-product-form-host></div>
</dialog>
