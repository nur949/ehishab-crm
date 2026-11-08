<div class="purchase-line">
    <div>
        <label class="visually-hidden" for="pl-{{ $i }}-product">Device</label>
        <select class="form-select" id="pl-{{ $i }}-product" name="items[{{ $i }}][product_id]" @change="pickProduct">
            <option value="">Other device</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" @if ($product->last_cost !== null) data-last-cost="{{ (float) $product->last_cost }}" @endif @selected(($row['product_id'] ?? null) == $product->id)>{{ $product->name }}</option>
            @endforeach
        </select>
        <input type="text" class="form-control form-control-sm mt-1" name="items[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" placeholder="Name, if not in the list" aria-label="Device name" maxlength="120" data-name>
    </div>
    <div>
        <label class="visually-hidden" for="pl-{{ $i }}-qty">Quantity</label>
        <input type="number" class="form-control" id="pl-{{ $i }}-qty" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" min="1" max="999" inputmode="numeric" data-qty>
    </div>
    <div>
        <label class="visually-hidden" for="pl-{{ $i }}-cost">Buying price for one</label>
        <input type="number" class="form-control" id="pl-{{ $i }}-cost" name="items[{{ $i }}][unit_cost]" value="{{ isset($row['unit_cost']) ? (float) $row['unit_cost'] : '' }}" min="0" step="1" inputmode="numeric" placeholder="Tk" data-cost>
    </div>
    <button type="button" class="btn btn-outline-danger btn-icon" @click="removeLine" aria-label="Remove device">{!! icon('x') !!}</button>
</div>
