{{--
    One payment on the sale form (admins, editing a sale). $key is the payment id,
    or new__p__ in the template for one added on the form. $p is the payment or null.
--}}
@php
    $old = old('payments.'.$key, []);
    $value = fn (string $field, $saved) => $old[$field] ?? $saved;
@endphp
<div class="pay-row" data-pay-row>
    @if ($p)<input type="hidden" name="payments[{{ $key }}][id]" value="{{ $p->id }}">@endif
    <div class="pay-grid">
        <div>
            <label class="form-label" for="pay-{{ $key }}-amount">Amount</label>
            <div class="input-group">
                <span class="input-group-text">Tk</span>
                <input type="number" class="form-control" id="pay-{{ $key }}-amount" name="payments[{{ $key }}][amount]" value="{{ $value('amount', $p ? (float) $p->amount : '') }}" min="1" step="1" inputmode="numeric" data-pay-amount>
            </div>
        </div>
        <div>
            <label class="form-label" for="pay-{{ $key }}-method">Paid by</label>
            <select class="form-select" id="pay-{{ $key }}-method" name="payments[{{ $key }}][method]">
                @foreach (\App\Enums\PaymentMethod::options() as $method => $label)
                    <option value="{{ $method }}" @selected($value('method', $p?->method->value ?? 'cash') === $method)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="pay-wide">
            <label class="form-label" for="pay-{{ $key }}-type">For</label>
            <select class="form-select" id="pay-{{ $key }}-type" name="payments[{{ $key }}][type]" data-pay-type>
                @foreach (collect(\App\Enums\PaymentType::recordable())->mapWithKeys(fn ($t) => [$t->value => $t->label()]) as $type => $label)
                    <option value="{{ $type }}" @selected($value('type', $p?->type->value ?? 'collection') === $type)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="pay-{{ $key }}-date">Paid on</label>
            <input type="date" class="form-control" id="pay-{{ $key }}-date" name="payments[{{ $key }}][paid_on]" value="{{ $value('paid_on', $p?->paid_on?->toDateString() ?? today()->toDateString()) }}" max="{{ today()->toDateString() }}">
        </div>
        <div>
            <label class="form-label" for="pay-{{ $key }}-ref">Reference</label>
            <input class="form-control" id="pay-{{ $key }}-ref" name="payments[{{ $key }}][reference]" value="{{ $value('reference', $p?->reference) }}" maxlength="100" placeholder="TrxID">
        </div>
    </div>
    @if ($p)
        <label class="form-check pay-remove">
            <input type="hidden" name="payments[{{ $key }}][remove]" value="0">
            <input class="form-check-input" type="checkbox" name="payments[{{ $key }}][remove]" value="1" @checked($value('remove', false)) data-pay-remove>
            <span class="form-check-label">Remove this payment</span>
        </label>
    @else
        <button type="button" class="btn btn-link btn-sm pay-remove text-danger" @click="removePayment">{!! icon('x') !!} Remove</button>
    @endif
</div>
