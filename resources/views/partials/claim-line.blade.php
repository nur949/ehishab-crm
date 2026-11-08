<div class="claim-line">
    <label class="visually-hidden" for="line-{{ $i }}-cat">Cost type</label>
    <select class="form-select" id="line-{{ $i }}-cat" name="items[{{ $i }}][category]">
        @foreach ($categories as $value => $label)<option value="{{ $value }}" @selected($preset === $value)>{{ $label }}</option>@endforeach
    </select>
    <label class="visually-hidden" for="line-{{ $i }}-amount">Amount</label>
    <input type="number" class="form-control" id="line-{{ $i }}-amount" name="items[{{ $i }}][amount]" min="1" max="100000" step="1" inputmode="numeric" placeholder="Tk" data-amount>
    <label class="visually-hidden" for="line-{{ $i }}-note">Detail</label>
    <input class="form-control line-note" id="line-{{ $i }}-note" name="items[{{ $i }}][note]" maxlength="255" placeholder="CNG, bus, rickshaw">
    <button type="button" class="btn btn-outline-danger btn-icon" @click="removeLine" aria-label="Remove cost">{!! icon('x') !!}</button>
</div>
