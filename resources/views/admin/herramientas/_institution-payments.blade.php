<section class="hospital-tools mt-6" aria-labelledby="hospital-payments-title">
    <div class="ht-log-heading"><h2 id="hospital-payments-title">Pagos reportados por los hospitales</h2></div>
    <div class="ht-table-scroll" tabindex="0" aria-label="Pagos de hospitales">
        <table class="ht-table">
            <thead><tr><th>Hospital</th><th>Fecha de pago</th><th>Referencia</th><th>Importe</th><th>Estado</th><th>Fecha de revisión</th><th>Observaciones</th></tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr><td>{{ $payment->hospital_name }}</td><td>{{ $payment->paid_at->format('d/m/Y') }}</td><td>{{ $payment->reference }}</td>
                        <td>${{ number_format((float) $payment->amount, 2) }} MXN</td><td>{{ ['pending' => 'Pendiente de validación', 'approved' => 'Aprobado', 'rejected' => 'Rechazado'][$payment->status] ?? $payment->status }}</td>
                        <td>{{ $payment->reviewed_at?->format('d/m/Y H:i') ?? '—' }}</td><td>{{ $payment->notes ?: '—' }}</td></tr>
                @empty
                    <tr><td colspan="7" class="ht-empty">No hay pagos reportados para los hospitales seleccionados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $payments->links() }}
</section>
