<dialog class="hospital-address-dialog" data-hospital-address-dialog aria-labelledby="hospital-address-title">
    <header>
        <div><h2 id="hospital-address-title">Dirección del hospital</h2><p data-address-hospital></p></div>
        <button type="button" data-address-close aria-label="Cerrar dirección">×</button>
    </header>
    <p data-address-previous class="hospital-address-previous" hidden></p>
    <p data-address-error role="alert" class="hospital-address-error" hidden></p>
    <button type="button" data-address-retry hidden>Reintentar</button>
    <div class="hospital-address-grid" data-address-fields>
        <label class="hospital-address-wide">Calle <span>*</span><input data-address-field="street" maxlength="255" required autocomplete="address-line1"></label>
        <label>Número exterior <span>*</span><input data-address-field="exterior_number" maxlength="50" required placeholder="Ej. 125 o S/N"></label>
        <label>Número interior<input data-address-field="interior_number" maxlength="50" placeholder="Opcional"></label>
        <label>Alcaldía o municipio <span>*</span><input data-address-field="municipality" maxlength="150" required autocomplete="address-level2"></label>
        <label>Estado <span>*</span><input data-address-field="state" maxlength="100" required autocomplete="address-level1"></label>
        <label>Código postal <span>*</span><input data-address-field="postal_code" maxlength="10" required autocomplete="postal-code"></label>
        <label>Colonia<input data-address-field="neighborhood" maxlength="150" placeholder="Opcional"></label>
        <label>País <span>*</span><input data-address-field="country" maxlength="100" required autocomplete="country-name"></label>
    </div>
    <p class="hospital-address-note" data-address-note>Los campos con * son obligatorios. El número interior es opcional.</p>
    <footer><button type="button" data-address-close>Cancelar</button><button type="button" data-address-save>Guardar dirección</button></footer>
</dialog>
@once
    @push('css')
        <style>
            .hospital-address-dialog { width:min(680px,calc(100vw - 32px)); max-width:calc(100vw - 32px); max-height:calc(100dvh - 32px); padding:24px; border:1px solid #d5deef; border-radius:14px; color:#172b4d; background:#fff; overflow:auto; box-shadow:0 20px 60px #14244233; }
            .hospital-address-dialog::backdrop { background:#12233a66; }
            .hospital-address-dialog header { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; margin-bottom:18px; }
            .hospital-address-dialog h2 { margin:0; font-size:21px; font-weight:600; }
            .hospital-address-dialog header p { font-size:13px; margin-top:5px; }
            .hospital-address-dialog button,.hospital-address-open,.hospital-address-edit { border:1px solid #cbd5e1; background:#fff; color:#303c7a; border-radius:6px; padding:8px 14px; font-size:13px; cursor:pointer; }
            .hospital-address-open { margin-top:8px; }
            .hospital-address-edit { padding:2px 7px; flex-shrink:0; }
            .hospital-address-dialog header button { font-size:22px; padding:0 9px; }
            .hospital-address-dialog button:focus-visible,.hospital-address-open:focus-visible,.hospital-address-edit:focus-visible { outline:2px solid #2563eb; outline-offset:2px; }
            .hospital-address-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
            .hospital-address-grid label { font-size:13px; font-weight:500; }
            .hospital-address-grid label span { color:#d02525; }
            .hospital-address-grid input { display:block; width:100%; min-width:0; margin-top:5px; padding:9px 10px; border:1px solid #cbd5e1; border-radius:5px; font-size:14px; }
            .hospital-address-wide { grid-column:1/-1; }
            .hospital-address-dialog footer { display:flex; justify-content:flex-end; gap:10px; margin-top:20px; padding-top:15px; border-top:1px solid #e2e8f0; }
            .hospital-address-dialog [data-address-save] { background:#303c7a; border-color:#303c7a; color:white; }
            .hospital-address-dialog button:disabled { opacity:.55; cursor:wait; }
            .hospital-address-note { font-size:12px; color:#64748b; margin-top:16px; }
            .hospital-address-error { color:#b91c1c; font-size:13px; margin:12px 0; }
            .hospital-address-previous { padding:10px; background:#f1f5f9; font-size:13px; margin-bottom:16px; overflow-wrap:anywhere; }
            @media(max-width:520px) { .hospital-address-dialog { padding:18px; } .hospital-address-grid { grid-template-columns:1fr; } }
        </style>
    @endpush
@endonce
