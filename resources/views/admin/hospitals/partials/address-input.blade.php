@php
    $addressHospital = $hospital ?? new \App\Models\Hospital();
    $addressValues = \App\Support\HospitalAddress::values($addressHospital);
@endphp
<div data-hospital-address-input data-auto-open="{{ ($openAddressOnLoad ?? false) ? 'true' : 'false' }}"
    data-required="{{ ($addressRequired ?? $openAddressOnLoad ?? false) ? 'true' : 'false' }}">
    @foreach ($addressValues as $addressField => $addressValue)
        <input type="hidden" name="{{ $addressField }}" value="{{ old($addressField, $addressField === 'country' ? ($addressValue ?: 'México') : $addressValue) }}" data-address-value="{{ $addressField }}">
    @endforeach
    <input type="hidden" name="address_changed" value="{{ old('address_changed', '0') }}" data-address-changed>
    <p data-address-preview class="text-sm text-gray-600" style="overflow-wrap:anywhere">{{ $addressHospital->full_address ?: 'Registra la dirección del hospital.' }}</p>
    <button type="button" class="hospital-address-open" data-address-open aria-haspopup="dialog">Capturar dirección</button>
</div>
