{{--
    Cost claim form. Pass $dealOptions (id => label), and either $forUser (claim
    for that engineer) or $engineerChoices (id => name, a manager picks).
    $selectedDeal (optional) preselects one install, as on the sale page.
--}}
@php $categories = \App\Enums\ExpenseCategory::options(); @endphp
<form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('expenses.store') }}" enctype="multipart/form-data" data-reset>
    @csrf
    <div x-data="claimForm">
        <div class="row g-2">
            @if (! empty($engineerChoices))
                <div class="col-12">
                    <label class="form-label" for="claim_user">Engineer</label>
                    <select class="form-select" id="claim_user" name="user_id" required>
                        @foreach ($engineerChoices as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select>
                </div>
            @elseif (! empty($forUser))
                <input type="hidden" name="user_id" value="{{ $forUser->id }}">
            @endif
            <div class="col-12">
                <label class="form-label" for="claim_deal">Install</label>
                <select class="form-select" id="claim_deal" name="deal_id">
                    <option value="">Not for one install (office, travel)</option>
                    @foreach ($dealOptions as $id => $label)<option value="{{ $id }}" @selected(($selectedDeal ?? null) == $id)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-12">
                <label class="form-label" for="claim_date">Date spent</label>
                <input type="date" class="form-control" id="claim_date" name="spent_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required>
            </div>
        </div>

        <div class="form-section-title mt-3 mb-2">Costs</div>
        <div data-line-rows>
            @foreach (['transport', 'food'] as $i => $preset)
                @include('partials.claim-line', ['i' => $i, 'preset' => $preset, 'categories' => $categories])
            @endforeach
        </div>
        <template data-line-template>@include('partials.claim-line', ['i' => '__i__', 'preset' => 'other', 'categories' => $categories])</template>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
            <button type="button" class="btn btn-sm btn-outline-secondary" @click="addLine">{!! icon('plus') !!} Add cost</button>
            <div class="ms-auto claim-total">Total <strong x-text="totalText">Tk 0</strong></div>
        </div>

        <div class="row g-2 mt-2">
            <div class="col-12">
                <label class="form-label" for="claim_receipts">Memo or receipt photos</label>
                <input type="file" class="form-control" id="claim_receipts" name="receipts[]" accept="image/jpeg,image/png,application/pdf" multiple>
                <div class="form-hint">Up to 3 files, JPG, PNG or PDF, 5 MB each. Phone camera works.</div>
            </div>
            <div class="col-12">
                <label class="form-label" for="claim_note">Note</label>
                <input class="form-control" id="claim_note" name="note" maxlength="500" placeholder="Bus to Narayanganj and back">
            </div>
        </div>
        <button type="submit" class="btn btn-primary mt-3">{!! icon('send') !!} Send for approval</button>
    </div>
</form>
