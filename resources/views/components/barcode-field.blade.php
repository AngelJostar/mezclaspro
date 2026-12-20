@props([
    'id' => 'product_barcode',
    'name' => 'barcode',
    'value' => null,
    'lookup' => false,
])
<div data-barcode-field>
    <label for="{{ $id }}" class="mb-1 block text-sm font-semibold text-gray-700">{{ $lookup ? 'Buscar por código de barras' : 'Código de barras' }}</label>
    <div class="barcode-input-row">
        <input type="text" id="{{ $id }}" name="{{ $name }}" value="{{ old($name, $value) }}" {{ $attributes }}
            @if($lookup) placeholder="Escanea o escribe el código" @endif
            maxlength="100" autocomplete="off" data-barcode-input
            aria-describedby="{{ $id }}-status{{ $lookup ? ' '.$id.'-match' : '' }}"
            class="w-full rounded-md border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500">
        <button type="button" class="barcode-scan-button" data-barcode-scan aria-haspopup="dialog" aria-controls="barcode-scanner-dialog" aria-expanded="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5M7 7v10m3-10v10m4-10v10m3-10v10"/></svg>
            Escanear
        </button>
    </div>
    <p id="{{ $id }}-status" class="barcode-status" data-barcode-status role="status" aria-live="polite"></p>
    @if($lookup)
        <p id="{{ $id }}-match" class="barcode-status" data-barcode-match role="status" aria-live="polite"></p>
    @endif
</div>
