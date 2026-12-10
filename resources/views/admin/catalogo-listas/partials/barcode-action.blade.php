<td class="px-3 py-2 text-center">
    <button type="button" class="catalog-barcode-edit" data-edit-barcode
        data-url="{{ $row->barcode_url }}" data-barcode="{{ $row->barcode }}"
        data-product="{{ $row->product }} · {{ $row->presentation }} · {{ $row->commercial_name }}"
        aria-label="Editar código de barras de {{ $row->product }} {{ $row->presentation }} {{ $row->commercial_name }}"
        title="Agregar o editar código de barras" aria-haspopup="dialog" aria-controls="catalog-barcode-dialog">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
            <path d="m15 5 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15z"/>
        </svg>
    </button>
</td>
