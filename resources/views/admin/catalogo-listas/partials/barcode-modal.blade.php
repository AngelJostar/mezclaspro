<dialog id="catalog-barcode-dialog" class="product-modal catalog-barcode-modal" data-catalog-barcode-modal
    aria-labelledby="catalog-barcode-title" aria-describedby="catalog-barcode-product">
    <header class="product-modal-header">
        <div>
            <h2 id="catalog-barcode-title">Editar código de barras</h2>
            <p id="catalog-barcode-product" data-barcode-product></p>
        </div>
        <button type="button" class="product-modal-close" data-close-barcode aria-label="Cerrar edición de código de barras" title="Cerrar">&times;</button>
    </header>
    <form method="POST" data-catalog-barcode-form>
        @csrf
        @method('PATCH')
        <div class="product-modal-body">
            <p class="mb-4 text-sm text-gray-600">Escribe el código o usa el lector para registrarlo en esta presentación.</p>
            <p class="mb-4 text-sm text-red-700" data-barcode-error role="alert" hidden></p>
            <fieldset>
                <x-barcode-field id="catalog_barcode_edit" />
            </fieldset>
        </div>
        <footer class="product-modal-footer">
            <button type="button" data-close-barcode class="rounded-md border border-gray-300 px-5 py-2 text-sm font-semibold">Cancelar</button>
            <button type="submit" data-save-barcode class="rounded-md bg-indigo-900 px-5 py-2 text-sm font-semibold text-white">Guardar cambios</button>
        </footer>
    </form>
</dialog>
