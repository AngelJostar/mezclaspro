<dialog id="hospital-delete-dialog" class="hospital-delete-dialog" data-hospital-delete-dialog
    aria-labelledby="hospital-delete-title" aria-describedby="hospital-delete-description">
    <header>
        <h2 id="hospital-delete-title">Eliminar hospital</h2>
        <button type="button" class="hospital-delete-close" data-hospital-delete-close aria-label="Cerrar confirmación de eliminación" title="Cerrar">&times;</button>
    </header>
    <form method="POST" data-hospital-delete-form>
        @csrf
        @method('DELETE')
        <input type="hidden" name="confirmed" value="1">
        <input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="hospital-delete-body">
            <p id="hospital-delete-description">¿Deseas eliminar el hospital <strong data-hospital-delete-name></strong>?</p>
            <p>El hospital se retirará de los listados y sus usuarios ya no podrán acceder. Su historial de operaciones se conservará.</p>
            <p class="hospital-delete-error" data-hospital-delete-error role="alert" hidden></p>
        </div>
        <footer>
            <button type="button" data-hospital-delete-close data-hospital-delete-cancel>Cancelar</button>
            <button type="submit" data-hospital-delete-confirm>Confirmar eliminación</button>
        </footer>
    </form>
</dialog>
