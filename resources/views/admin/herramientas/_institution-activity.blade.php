<section class="hospital-tools mt-6" aria-labelledby="hospital-activity-title">
    <div class="ht-log-heading"><h2 id="hospital-activity-title">Actividad por hospital</h2></div>
    <p class="mb-4 text-sm">Consulta las solicitudes registradas y las conciliaciones intercambiadas con Prodifem.</p>
    <div class="ht-table-scroll" tabindex="0" aria-label="Actividad por hospital">
        <table class="ht-table">
            <thead><tr><th>Hospital</th><th>Solicitudes nutricionales</th><th>Solicitudes oncológicas</th><th>Solicitudes antibióticas</th><th>Conciliaciones de Prodifem</th><th>Conciliaciones del hospital</th><th>Detalle</th></tr></thead>
            <tbody>
                @forelse ($activity as $row)
                    <tr><td>{{ $row['hospital']->name }}</td><td>{{ $row['nutricionales'] }}</td><td>{{ $row['oncologicos'] }}</td><td>{{ $row['antibioticos'] }}</td><td>{{ $row['sent'] }}</td><td>{{ $row['received'] }}</td>
                        <td><a class="ht-secondary" href="{{ route('admin.solicitudes.index', ['institution_hospital' => $row['hospital']->id]) }}">Ver solicitudes</a>
                            <a class="ht-secondary" href="{{ route('admin.herramientas.index', ['seccion' => 'conciliacion', 'institution_hospital' => $row['hospital']->id]) }}">Ver conciliaciones</a></td></tr>
                @empty
                    <tr><td colspan="7" class="ht-empty">No hay hospitales vinculados a la institución.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
