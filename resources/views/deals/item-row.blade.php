<div class="item-row">
    <div>
        <label class="visually-hidden" for="item-{{ $i }}-product">Device</label>
        <select class="form-select" id="item-{{ $i }}-product" name="items[{{ $i }}][product_id]" @change="pickProduct">
            <option value="">Other device</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" data-default-price="{{ (float) $product->price }}" @selected(($row['product_id'] ?? null) == $product->id)>{{ $product->name }}</option>
            @endforeach
        </select>
        <input type="text" class="form-control form-control-sm mt-1" name="items[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" placeholder="Name shown on the sale" aria-label="Device name" maxlength="120" data-name>
        @unless ($deal->exists)
            <div class="item-new">New device. It is added to the Devices list when you save.</div>
        @endunless
    </div>
    <div>
        <label class="visually-hidden" for="item-{{ $i }}-qty">Quantity</label>
        <input type="number" class="form-control" id="item-{{ $i }}-qty" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" min="1" max="999" data-qty>
    </div>
    <div class="price">
        <label class="visually-hidden" for="item-{{ $i }}-price">Unit price</label>
        <input type="number" class="form-control" id="item-{{ $i }}-price" name="items[{{ $i }}][unit_price]" value="{{ (float) ($row['unit_price'] ?? 0) }}" min="0" step="1" placeholder="Price" data-price>
    </div>
    <button type="button" class="btn btn-outline-danger btn-icon" @click="removeItem" aria-label="Remove device">{!! icon('x') !!}</button>
</div>
