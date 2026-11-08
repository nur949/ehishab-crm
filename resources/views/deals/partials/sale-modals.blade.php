{{--
    Shared popups for any list whose rows carry deals/partials/row-data and sit
    inside x-data="salesBoard". Pass $engineers (id => name) for managers, [] otherwise.
--}}
<dialog class="crm-modal" id="status-dialog" aria-labelledby="status-dialog-title">
    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="" class="crm-modal-form">
        @csrf @method('PUT')
        <input type="hidden" name="status" value="">
        <header class="crm-modal-head">
            <div class="min-w-0">
                <h2 class="crm-modal-title" id="status-dialog-title" x-text="modalTitle">Change status</h2>
                <div class="crm-modal-sub" x-text="modalSub"></div>
            </div>
            <button type="button" class="icon-btn" @click="closeModal" aria-label="Close">{!! icon('x') !!}</button>
        </header>
        <div class="crm-modal-body">
            <div class="row g-3">
                <div class="col-sm-6" data-for="scheduled assigned">
                    <label class="form-label" for="m-install-date">Install date</label>
                    <input type="date" class="form-control" id="m-install-date" name="install_date">
                </div>
                @if ($engineers)
                    <div class="col-12" data-for="scheduled assigned in_progress installed" x-data="engineerPicker" data-suggest="{{ route('engineers.suggest') }}">
                        <label class="form-label" for="m-engineer">Engineer</label>
                        <select class="form-select" id="m-engineer" name="engineer_id" aria-describedby="m-engineer-hint">
                            <option value="">Not assigned</option>
                            @foreach ($engineers as $eid => $ename)<option value="{{ $eid }}">{{ $ename }}</option>@endforeach
                        </select>
                        <div class="form-hint" id="m-engineer-hint" data-picker-hint aria-live="polite"></div>
                    </div>
                @endif
                <div class="col-sm-6" data-for="installed">
                    <label class="form-label" for="m-installed-at">Installed on</label>
                    <input type="date" class="form-control" id="m-installed-at" name="installed_at" max="{{ today()->toDateString() }}">
                </div>
                <div class="col-12" data-for="cancelled">
                    <label class="form-label" for="m-reason">Why cancelled <span class="text-danger">*</span></label>
                    <input class="form-control" id="m-reason" name="cancel_reason" maxlength="255" placeholder="Bought other software">
                </div>
                <div class="col-12">
                    <label class="form-label" for="m-status-note">Note</label>
                    <textarea class="form-control" id="m-status-note" name="note" rows="2" maxlength="1000" placeholder="Optional. Saved in the sale history."></textarea>
                </div>
            </div>
        </div>
        <footer class="crm-modal-foot">
            <button type="button" class="btn btn-outline-secondary" @click="closeModal">Cancel</button>
            <button type="submit" class="btn btn-primary">{!! icon('check') !!} Save status</button>
        </footer>
    </form>
</dialog>

<dialog class="crm-modal" id="note-dialog" aria-labelledby="note-dialog-title">
    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="" class="crm-modal-form">
        @csrf
        <header class="crm-modal-head">
            <div class="min-w-0">
                <h2 class="crm-modal-title" id="note-dialog-title" x-text="modalTitle">Add a note</h2>
                <div class="crm-modal-sub" x-text="modalSub"></div>
            </div>
            <button type="button" class="icon-btn" @click="closeModal" aria-label="Close">{!! icon('x') !!}</button>
        </header>
        <div class="crm-modal-body">
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" for="m-note-body">Note <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="m-note-body" name="body" rows="4" maxlength="2000" required placeholder="Shop decoration not finished, install after the 15th"></textarea>
                </div>
            </div>
        </div>
        <footer class="crm-modal-foot">
            <button type="button" class="btn btn-outline-secondary" @click="closeModal">Cancel</button>
            <button type="submit" class="btn btn-primary">{!! icon('check') !!} Save note</button>
        </footer>
    </form>
</dialog>
