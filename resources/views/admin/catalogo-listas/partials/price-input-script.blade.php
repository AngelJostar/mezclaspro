function bindPriceInputs(row, onSelectionChange) {
    const bottle = row.querySelector('.price-bottle-input');
    const unit = row.querySelector('.price-derived-input');
    const selection = row.querySelector('.price-editor-selection');
    const unitAmount = Number(row.dataset.unitAmount);

    const updatePrice = (source, target, convert) => {
        if (source.validity.badInput || source.validity.rangeUnderflow) return;

        const amount = Number(source.value);
        if (unitAmount > 0) target.value = convert(amount).toFixed(4);

        if (amount > 0 && selection && !selection.checked) {
            selection.checked = true;
            onSelectionChange();
        }
    };

    bottle.addEventListener('input', () => updatePrice(bottle, unit, (amount) => amount / unitAmount));
    if (unit.readOnly) {
        unit.value = unitAmount > 0 ? (Number(bottle.value) / unitAmount).toFixed(4) : '0.0000';
        return;
    }

    unit.addEventListener('input', () => updatePrice(unit, bottle, (amount) => amount * unitAmount));
    [bottle, unit].forEach((input) => {
        input.addEventListener('change', () => {
            if (input.value === '' && !input.validity.badInput) input.value = '0.0000';
        });
    });
}
