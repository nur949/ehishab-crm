{{-- Shared confirm box for delete and other one-way actions (see askConfirm in ui.js). --}}
<dialog id="confirm-dialog" class="confirm-dialog" aria-labelledby="confirm-title">
    <form method="dialog" data-no-ajax>
        <h2 id="confirm-title" class="h3 mb-2">Are you sure?</h2>
        <p class="text-secondary mb-4" data-confirm-text></p>
        <div class="d-flex justify-content-end gap-2">
            <button type="submit" value="cancel" class="btn btn-outline-secondary" autofocus>Cancel</button>
            <button type="submit" value="ok" class="btn btn-danger" data-confirm-ok>Delete</button>
        </div>
    </form>
</dialog>
