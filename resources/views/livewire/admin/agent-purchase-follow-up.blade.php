<div class="agent-purchase-follow-up" x-data @agent-purchases-closed="$nextTick(() => $refs.openPurchases.focus())">
    <div class="agent-purchases-link">
        <div><h4>Compras registradas</h4><p>Consulta las compras de todos los usuarios, desglosadas por producto.</p></div>
        <button type="button" class="agent-command" wire:click="openPurchases" wire:loading.attr="disabled" wire:target="openPurchases"
            aria-haspopup="dialog" aria-controls="agent-purchases-{{ $agentId }}" x-ref="openPurchases">Ver</button>
    </div>

    @if ($showPurchases)
        <div class="agent-modal-overlay agent-purchases-overlay" wire:key="purchases-modal-{{ $agentId }}">
            <section id="agent-purchases-{{ $agentId }}" class="agent-modal agent-purchases-modal" role="dialog" aria-modal="true"
                aria-labelledby="agent-purchases-title-{{ $agentId }}" aria-describedby="agent-purchases-help-{{ $agentId }}"
                x-data x-trap.inert.noscroll.noreturn="true" x-init="$nextTick(() => $refs.closePurchases.focus())"
                @keydown.escape.prevent.stop="$wire.closePurchases()">
                <header class="agent-modal-header agent-purchases-heading">
                    <span class="agent-purchases-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M5 7h14l1 14H4L5 7Z"/><path d="M8 9V6a4 4 0 0 1 8 0v3"/></svg></span>
                    <div class="agent-purchases-title"><span class="agent-purchases-eyebrow">Compras y proveedores</span><h3 id="agent-purchases-title-{{ $agentId }}">Detalle de compras</h3><p>Seguimiento de las compras registradas por los usuarios.</p></div>
                    <button type="button" class="agent-edit" wire:click="closePurchases" x-ref="closePurchases" aria-label="Cerrar detalle de compras" title="Cerrar">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
                    </button>
                </header>
                <div class="agent-purchases-summary"><span><strong>{{ number_format($orders->total()) }}</strong> {{ $orders->total() === 1 ? 'compra registrada' : 'compras registradas' }}</span><span>Una fila por producto</span></div>
                <div class="agent-purchases-table-wrap" tabindex="0" role="region" aria-label="Productos de las compras" data-disable-sticky-x>
                    <table class="agent-purchases-table">
                        <thead><tr>
                            <th scope="col">Folio de compra</th><th scope="col">Fecha de solicitud</th><th scope="col">Descripción del producto</th>
                            <th scope="col" class="agent-purchase-number">Cantidad</th><th scope="col" class="agent-purchase-number">Precio unitario</th><th scope="col" class="agent-purchase-number">Total por partida</th>
                            <th scope="col">Usuario que solicita</th><th scope="col">Proveedor</th><th scope="col">Estado</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($orders as $order)
                                @php
                                    $items = collect($order->items ?? [])->filter(fn ($item) => is_array($item));
                                    $legacy = $items->isEmpty();
                                    if ($legacy) $items = collect([['description' => $order->details ?: 'Sin descripción registrada']]);
                                @endphp
                                @foreach ($items as $item)
                                    @php
                                        $quantity = is_numeric($item['quantity'] ?? null) ? (float) $item['quantity'] : null;
                                        $unitPrice = is_numeric($item['unit_price'] ?? null) ? (float) $item['unit_price'] : null;
                                        $lineTotal = is_numeric($item['subtotal'] ?? null) ? (float) $item['subtotal'] : ($quantity !== null && $unitPrice !== null ? round($quantity * $unitPrice, 2) : null);
                                    @endphp
                                    <tr wire:key="purchase-line-{{ $order->id }}-{{ $loop->index }}">
                                        <td><span class="agent-purchase-folio">{{ $order->folio }}</span></td>
                                        <td class="agent-purchase-date">{{ $order->requested_at?->format('d/m/Y') ?? 'Sin registrar' }}</td>
                                        <td class="agent-purchase-description">{{ $item['description'] ?? 'Sin descripción registrada' }}@if ($legacy)<small>Compra sin desglose de partidas registrado.</small>@endif</td>
                                        <td class="agent-purchase-number">{{ $quantity !== null ? rtrim(rtrim(number_format($quantity, 4, '.', ','), '0'), '.') : 'Sin registrar' }}</td>
                                        <td class="agent-purchase-number">{{ $unitPrice !== null ? '$'.number_format($unitPrice, 2) : 'Sin registrar' }}</td>
                                        <td class="agent-purchase-number agent-purchase-total">{{ $lineTotal !== null ? '$'.number_format($lineTotal, 2) : 'Sin registrar' }}</td>
                                        <td>{{ $order->creator?->name ?: ($order->prepared_by ?: 'Sin usuario registrado') }}</td>
                                        <td>{{ $order->supplier ?: 'Sin proveedor registrado' }}</td>
                                        <td><span class="agent-purchase-status" data-status="{{ $order->status }}">{{ ucfirst(str_replace('_', ' ', $order->status ?: 'Sin registrar')) }}</span></td>
                                    </tr>
                                @endforeach
                            @empty
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if (!$orders->total())
                    <div class="agent-purchases-empty" role="status">
                        <span class="agent-purchases-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 3h12v19l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 7h6M9 11h6M9 15h4"/></svg></span>
                        <h4>No hay compras registradas.</h4><p>Las compras aparecerán aquí cuando se registren en el sistema.</p>
                    </div>
                @endif
                <p id="agent-purchases-help-{{ $agentId }}" class="agent-purchases-help"><span aria-hidden="true">ⓘ</span> Los importes por partida no incluyen IVA ni descuentos generales de la orden.</p>
                <footer class="agent-purchases-footer">
                    <p role="status">@if ($orders->total())Compras {{ $orders->firstItem() }}–{{ $orders->lastItem() }} de {{ $orders->total() }}@else 0 compras @endif</p>
                    @if ($orders->hasPages())
                        <nav aria-label="Páginas de compras">
                            <button type="button" class="agent-command" wire:click="previousPage('purchasesPage')" wire:loading.attr="disabled" @disabled($orders->onFirstPage())>Anterior</button>
                            <span>Página {{ $orders->currentPage() }} de {{ $orders->lastPage() }}</span>
                            <button type="button" class="agent-command" wire:click="nextPage('purchasesPage')" wire:loading.attr="disabled" @disabled(!$orders->hasMorePages())>Siguiente</button>
                        </nav>
                    @endif
                    <button type="button" class="agent-command agent-purchases-close" wire:click="closePurchases">Cerrar</button>
                </footer>
            </section>
        </div>
    @endif
</div>
