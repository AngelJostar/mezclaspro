@if (session('supplier_sync_warning'))
    <p role="status" class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">{{ session('supplier_sync_warning') }}</p>
@elseif (session('supplier_sync_success'))
    <p role="status" class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-900">{{ session('supplier_sync_success') }}</p>
@endif
