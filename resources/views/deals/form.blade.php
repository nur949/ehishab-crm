@extends('layouts.app')
@section('title', $deal->exists ? 'Edit sale '.$deal->reference : 'New sale')
@section('pretitle', 'Sales')
@section('actions')
    <a href="{{ $deal->exists ? route('deals.show', $deal) : route('deals.index') }}" class="btn btn-outline-secondary">{!! icon('arrow-left') !!} Back</a>
@endsection

@section('content')
@php
    $c = $deal->customer;
    $isManager = auth()->user()->isManager();
    $runsInstalls = auth()->user()->runsInstalls();
    $items = old('items', $deal->exists ? $deal->items->map(fn ($i) => $i->only(['product_id', 'name', 'quantity', 'unit_price']))->all() : []);
    $methods = \App\Enums\PaymentMethod::options();
    // Money already received is changed only by administrators, as on the sale page.
    $canEditPayments = $deal->exists && auth()->user()->can('edit_payments');
@endphp
<form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ $deal->exists ? route('deals.update', $deal) : route('deals.store') }}" @class(['is-pasting' => ! $deal->exists && blank(old('owner_name'))]) novalidate>
    @csrf
    @if ($deal->exists) @method('PUT') @endif

    <div class="row row-cards" x-data="dealForm" data-paid="{{ (float) $deal->paid_total }}" @unless ($deal->exists) data-lookup="{{ route('customers.lookup') }}" data-parse="{{ route('deals.parse') }}" @endunless>
        @unless ($deal->exists)
            <div class="col-12">
                <div class="card paste-card">
                    <div class="card-body">
                        <div x-show="isPasteStep">
                            <h2 class="paste-title">Paste the installation requirement</h2>
                            <p class="paste-hint">Copy the client's requirement from WhatsApp and paste it here. Fill reads every line, new devices too, and opens the sale form for you to check.</p>
                            <label class="visually-hidden" for="requirement_text">Installation requirement</label>
                            <textarea class="form-control" id="requirement_text" name="requirement_text" rows="12" maxlength="10000" @input="trackPaste"
                                      placeholder="Owner Name : ...&#10;Businesses Name: ...&#10;Phone Number : 01...&#10;Barcode printer: 7700&#10;Software price-8000&#10;Advance-1000&#10;Date of installation-25-10-26&#10;Sale by ...">{{ old('requirement_text') }}</textarea>
                            <div class="paste-actions">
                                <button type="button" class="btn btn-primary" @click="parse" :disabled="cannotParse">{!! icon('clipboard') !!} <span x-text="parseLabel">Fill the form</span></button>
                                <button type="button" class="btn btn-outline-secondary" @click="clearPaste" x-show="hasPaste" x-cloak>Clear</button>
                                <button type="button" class="btn btn-link paste-skip" @click="typeIt">Type it in instead</button>
                            </div>
                        </div>
                        <div class="parse-result" x-show="isFormStep" x-cloak role="status">
                            <div class="parse-summary">
                                {!! icon('check-circle') !!}
                                <span x-text="summaryLine"></span>
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="pasteAgain">{!! icon('clipboard') !!} <span x-text="pasteLabel">Paste requirement</span></button>
                            </div>
                            <ul class="parse-warnings" data-warnings></ul>
                        </div>
                    </div>
                </div>
            </div>
        @endunless
        <div class="col-lg-8" data-form-step>
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Client</h3></div>
                <div class="card-body">
                    @unless ($deal->exists)
                        <p class="form-hint mt-0 mb-3">If the phone number is already on file, this sale is added to that client.</p>
                    @endunless
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="owner_name">Client name <span class="text-danger">*</span></label>
                            <input class="form-control" id="owner_name" name="owner_name" value="{{ old('owner_name', $c?->owner_name) }}" required maxlength="150">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="business_name">Business name</label>
                            <input class="form-control" id="business_name" name="business_name" value="{{ old('business_name', $c?->business_name) }}" maxlength="190">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="phone">Phone <span class="text-danger">*</span></label>
                            <input type="tel" class="form-control" id="phone" name="phone" value="{{ old('phone', $c?->phone) }}" required inputmode="tel" placeholder="01XXXXXXXXX" autocomplete="off" @input="lookup">
                            @unless ($deal->exists)
                                <div class="lookup-note" x-show="isFound" x-cloak>
                                    <span>Already a client: <strong x-text="foundName"></strong>, <span x-text="foundDeals"></span>. This sale will be added to them.</span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="fillClient">Fill details</button>
                                </div>
                                <div class="lookup-note is-muted" x-show="isHidden" x-cloak>This number belongs to a client of another sales person. The sale will be added to that client.</div>
                                <div class="lookup-note is-muted" x-show="isNew" x-cloak>New client.</div>
                            @endunless
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="alt_phone">Other numbers</label>
                            <input class="form-control" id="alt_phone" name="alt_phone" value="{{ old('alt_phone', $c?->alt_phone) }}" placeholder="Separate with commas">
                        </div>
                        <div class="col-md-8 mb-3">
                            <label class="form-label" for="address">Address</label>
                            <input class="form-control" id="address" name="address" value="{{ old('address', $c?->address) }}" maxlength="500" placeholder="Market, area, upazila">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label" for="district">District</label>
                            <input class="form-control" id="district" name="district" value="{{ old('district', $c?->district) }}" maxlength="80" list="districts">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="business_type">Type of business</label>
                            <input class="form-control" id="business_type" name="business_type" value="{{ old('business_type', $c?->business_type) }}" maxlength="80" list="business-types" placeholder="Super shop, pharmacy, fashion">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="email">Email</label>
                            <input type="email" class="form-control" id="email" name="email" value="{{ old('email', $c?->email) }}">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="emergency_contact">Emergency contact</label>
                            <input type="tel" class="form-control" id="emergency_contact" name="emergency_contact" value="{{ old('emergency_contact', $c?->emergency_contact) }}" maxlength="60" inputmode="tel">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="website">Website or Facebook page</label>
                            <input type="url" class="form-control" id="website" name="website" value="{{ old('website', $c?->website) }}" maxlength="190" placeholder="https://">
                        </div>
                    </div>
                    <div class="form-section-title mt-1">Papers for installation</div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="nid_number">NID number</label>
                            <input class="form-control" id="nid_number" name="nid_number" maxlength="30" inputmode="numeric" autocomplete="off" placeholder="{{ filled($c?->nid_number) ? 'Saved. Type to replace.' : '' }}">
                        </div>
                        <div class="col-md-6 mb-3 d-flex flex-column justify-content-end gap-2">
                            <label class="form-check form-switch m-0">
                                <input type="hidden" name="logo_received" value="0">
                                <input class="form-check-input" type="checkbox" name="logo_received" value="1" @checked(old('logo_received', $c?->logo_received))>
                                <span class="form-check-label">Business logo received</span>
                            </label>
                            <label class="form-check form-switch m-0">
                                <input type="hidden" name="card_received" value="0">
                                <input class="form-check-input" type="checkbox" name="card_received" value="1" @checked(old('card_received', $c?->card_received))>
                                <span class="form-check-label">Visiting card received</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Devices</h3></div>
                <div class="card-body">
                    <p class="form-hint mt-0 mb-3">Leave empty when the client has their own hardware.</p>
                    <div data-item-rows>
                        @foreach ($items as $i => $row)
                            @include('deals.item-row', ['i' => $i, 'row' => $row])
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="addItem">{!! icon('plus') !!} Add device</button>
                    <template id="item-template">@include('deals.item-row', ['i' => '__i__', 'row' => []])</template>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Installation</h3></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="install_date">Planned install date</label>
                            <input type="date" class="form-control" id="install_date" name="install_date" value="{{ old('install_date', $deal->install_date?->toDateString()) }}">
                            <div class="form-hint">Leave empty if the client has not given a date yet.@if ($runsInstalls && ! $deal->exists) With a date and an engineer the sale is saved as Scheduled.@endif</div>
                        </div>
                        @if ($runsInstalls)
                            {{-- An installed, on hold or cancelled sale is not being planned, so nobody shows as busy. --}}
                            <div class="col-md-6 mb-3" x-data="engineerPicker" data-suggest="{{ route('engineers.suggest') }}" data-not-devices="{{ implode('|', array_map('mb_strtolower', config('crm.not_devices'))) }}"
                                 @if ($deal->exists) data-deal="{{ $deal->id }}" @endif
                                 @if ($deal->exists && in_array($deal->status, [\App\Enums\DealStatus::Installed, \App\Enums\DealStatus::OnHold, \App\Enums\DealStatus::Cancelled], true)) data-plan="0" @endif>
                                <label class="form-label" for="engineer_id">Engineer</label>
                                <select class="form-select" id="engineer_id" name="engineer_id" aria-describedby="engineer_id-hint">
                                    <option value="">Not assigned</option>
                                    @foreach ($engineers as $id => $name)<option value="{{ $id }}" @selected(old('engineer_id', $deal->exists ? $deal->engineerToSuggest() : null) == $id)>{{ $name }}</option>@endforeach
                                </select>
                                <div class="form-hint" id="engineer_id-hint" data-picker-hint aria-live="polite">One install a day per engineer. Pick the date first to see who is free.</div>
                            </div>
                        @endif
                        <div class="col-12 mb-3">
                            <label class="form-label" for="install_note">What the client said about installation</label>
                            <input class="form-control" id="install_note" name="install_note" value="{{ old('install_note', $deal->install_note) }}" maxlength="500" placeholder="Shop decoration not finished, will call when ready">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="notes">Internal notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="5000">{{ old('notes', $deal->notes) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4" data-form-step>
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Sale</h3></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="sale_date">Date of sale <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="sale_date" name="sale_date" value="{{ old('sale_date', $deal->sale_date?->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                    </div>
                    @if ($isManager)
                        <div class="mb-3">
                            <label class="form-label" for="sold_by">Sold by <span class="text-danger">*</span></label>
                            {{-- A new sale starts with nobody picked, so the seller is always a choice, never a default. --}}
                            <select class="form-select" id="sold_by" name="sold_by" required>
                                @unless ($deal->exists)<option value="">Pick who sold it</option>@endunless
                                @foreach ($sellers as $id => $name)<option value="{{ $id }}" @selected(old('sold_by', $deal->sold_by) == $id)>{{ $name }}</option>@endforeach
                            </select>
                            @can('people')
                                <button type="button" class="btn btn-link btn-sm px-0 mt-1" @click="openSellerAdd" :hidden="addingSeller">{!! icon('user-plus') !!} Add a new salesperson</button>
                                <div class="quick-seller mt-2" data-quick-seller="{{ route('sellers.quick') }}" :hidden="sellerPanelHidden" hidden>
                                    <label class="form-label small mb-1" for="quick_seller_name">New salesperson</label>
                                    <div class="d-flex gap-2">
                                        <input type="text" class="form-control" id="quick_seller_name" maxlength="120" autocomplete="off" placeholder="Full name" @keydown.enter.prevent="addSeller">
                                        <button type="button" class="btn btn-primary" @click="addSeller" :disabled="sellerBusy">Add</button>
                                    </div>
                                    <div class="form-hint">Added without a sign in. Give them an email and password under Team when they need one.</div>
                                </div>
                            @endcan
                        </div>
                    @endif
                    <div class="mb-3">
                        <label class="form-label" for="software_price">Software price <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Tk</span>
                            <input type="number" class="form-control" id="software_price" name="software_price" value="{{ old('software_price', $deal->exists ? (float) $deal->software_price : '') }}" min="0" step="1" required inputmode="numeric">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="discount">Discount</label>
                        <div class="input-group">
                            <span class="input-group-text">Tk</span>
                            <input type="number" class="form-control" id="discount" name="discount" value="{{ old('discount', $deal->exists && $deal->discount > 0 ? (float) $deal->discount : '') }}" min="0" step="1" inputmode="numeric">
                        </div>
                    </div>
                    @unless ($deal->exists)
                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label" for="advance">Advance taken</label>
                                <div class="input-group">
                                    <span class="input-group-text">Tk</span>
                                    <input type="number" class="form-control" id="advance" name="advance" value="{{ old('advance') }}" min="0" step="1" inputmode="numeric">
                                </div>
                            </div>
                            <div class="col-5">
                                <label class="form-label" for="advance_method">Paid by</label>
                                <select class="form-select" id="advance_method" name="advance_method">
                                    @foreach ($methods as $value => $label)<option value="{{ $value }}" @selected(old('advance_method') === $value)>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                    @endunless
                    <div class="money-box">
                        <div><div class="label">Devices</div><div class="value" x-text="hardwareText">{{ money($deal->hardware_total ?? 0) }}</div></div>
                        <div><div class="label">Total</div><div class="value" x-text="totalText">{{ money($deal->total ?? 0) }}</div></div>
                        <div><div class="label">Due</div><div class="value due" x-text="dueText">{{ money($deal->due ?? 0) }}</div></div>
                    </div>
                    @if ($deal->exists && ! $canEditPayments)
                        <div class="form-hint">Payments are added on the sale page.</div>
                    @endif
                </div>
            </div>

            @if ($canEditPayments)
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Payments received</h3></div>
                    <div class="card-body">
                        <div data-pay-rows>
                            @foreach ($deal->payments as $payment)
                                @include('deals.payment-row', ['key' => $payment->id, 'p' => $payment])
                            @endforeach
                        </div>
                        <p class="form-hint mt-0 mb-2" data-pay-empty @if ($deal->payments->isNotEmpty()) hidden @endif>No payments yet.</p>
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="addPayment">{!! icon('plus') !!} Add payment</button>
                        <template id="pay-template">@include('deals.payment-row', ['key' => 'new__p__', 'p' => null])</template>
                        <div class="form-hint">Saved with the sale and written in its history. Due updates as you type.</div>
                    </div>
                </div>
            @endif

            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Maintenance charge</h3></div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-7 mb-3">
                            <label class="form-label" for="maintenance_fee">Amount</label>
                            <div class="input-group">
                                <span class="input-group-text">Tk</span>
                                <input type="number" class="form-control" id="maintenance_fee" name="maintenance_fee" value="{{ old('maintenance_fee', $deal->exists ? (float) $deal->maintenance_fee : setting('default_maintenance_fee', 500)) }}" min="0" step="1" inputmode="numeric">
                            </div>
                        </div>
                        <div class="col-5 mb-3">
                            <label class="form-label" for="billing_cycle">Every</label>
                            <select class="form-select" id="billing_cycle" name="billing_cycle">
                                @foreach (\App\Enums\BillingCycle::cases() as $cycle)
                                    <option value="{{ $cycle->value }}" @selected(old('billing_cycle', $deal->billing_cycle?->value ?? 'monthly') === $cycle->value)>{{ $cycle === \App\Enums\BillingCycle::Monthly ? 'Month' : 'Year' }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <label class="form-label" for="branches">Branches</label>
                    <input type="number" class="form-control" id="branches" name="branches" value="{{ old('branches', $deal->branches ?? 1) }}" min="1" max="200" required>
                    <div class="form-hint">The charge is per branch. Set 0 as amount for no charge.</div>
                </div>
            </div>
        </div>
        @unless ($deal->exists)
            <div class="col-12" x-show="hasPaste" x-cloak data-form-step>
                <label class="check-box-row form-check m-0">
                    <input class="form-check-input" type="checkbox" name="checked_ok" value="1">
                    <span class="form-check-label">I checked every filled field against the client's requirement</span>
                </label>
            </div>
        @endunless
    </div>

    <div class="sticky-actions" data-form-step>
        <button type="submit" class="btn btn-primary">{!! icon('check') !!} {{ $deal->exists ? 'Save changes' : 'Save sale' }}</button>
        <a href="{{ $deal->exists ? route('deals.show', $deal) : route('deals.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>

<datalist id="districts">
    @foreach (array_keys(config('crm.districts')) as $d)
        <option value="{{ $d }}">
    @endforeach
</datalist>
<datalist id="business-types">
    @foreach (['Super shop', 'Grocery', 'Pharmacy', 'Fashion and clothing', 'Shoes', 'Electronics', 'Mobile and telecom', 'Motorbike and parts', 'Furniture', 'Restaurant', 'Bakery', 'Cosmetics', 'Library and stationery', 'Hardware and tools', 'Salon'] as $t)
        <option value="{{ $t }}">
    @endforeach
</datalist>
@endsection
