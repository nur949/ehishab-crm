{{-- Month or date range fields for a filter form. Picking one empties the other (data-clears in ui.js). Needs $period (nullable) and $label. --}}
<div class="col-6 col-md-3">
    <label class="form-label small text-secondary mb-1" for="month">{{ $label }}</label>
    <input type="month" class="form-control" id="month" name="month" value="{{ $period && ! $period->isRange ? $period->key() : '' }}" max="{{ now()->format('Y-m') }}" data-autosubmit data-clears="from to">
</div>
<div class="col-12 col-md-auto">
    <span class="form-label small text-secondary mb-1 d-block">Or between dates</span>
    <div class="range-fields">
        <x-date-pick name="from" placeholder="From" :value="$period?->isRange ? $period->start : null" data-autosubmit data-clears="month" />
        <x-date-pick name="to" placeholder="To" :value="$period?->isRange ? $period->end : null" data-autosubmit data-clears="month" />
    </div>
</div>
