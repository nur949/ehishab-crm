@extends('layouts.app')
@section('title', 'Edit client')
@section('pretitle', $customer->display_name)
@section('actions')
    <a href="{{ route('customers.show', $customer) }}" class="btn btn-outline-secondary">{!! icon('arrow-left') !!} Back</a>
@endsection

@section('content')
<form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('customers.update', $customer) }}" enctype="multipart/form-data">
    @csrf @method('PUT')
    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <div class="row">
                        @foreach ([
                            ['owner_name', 'Client name', 'required maxlength=150', 6],
                            ['business_name', 'Business name', 'maxlength=190', 6],
                            ['phone', 'Phone', 'required inputmode=tel', 6],
                            ['alt_phone', 'Other numbers', 'maxlength=120', 6],
                            ['emergency_contact', 'Emergency contact', 'maxlength=60', 6],
                            ['email', 'Email', 'maxlength=190', 6],
                            ['address', 'Address', 'maxlength=500', 8],
                            ['district', 'District', 'maxlength=80', 4],
                            ['business_type', 'Type of business', 'maxlength=80', 6],
                            ['website', 'Website', 'maxlength=190 placeholder=https://', 6],
                        ] as [$name, $label, $attrs, $col])
                            <div class="col-md-{{ $col }} mb-3">
                                <label class="form-label" for="{{ $name }}">{{ $label }}@if (str_contains($attrs, 'required'))<span class="text-danger"> *</span>@endif</label>
                                <input class="form-control" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $customer->{$name}) }}" {!! $attrs !!}>
                            </div>
                        @endforeach
                        <div class="col-12">
                            <label class="form-label" for="notes">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="5000">{{ old('notes', $customer->notes) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <div class="form-section-title">Papers for installation</div>
                    <label class="form-check form-switch mb-3">
                        <input type="hidden" name="nid_received" value="0">
                        <input class="form-check-input" type="checkbox" name="nid_received" value="1" @checked(old('nid_received', $customer->nid_received))>
                        <span class="form-check-label">NID copy received</span>
                    </label>
                    <label class="form-check form-switch mb-3">
                        <input type="hidden" name="logo_received" value="0">
                        <input class="form-check-input" type="checkbox" name="logo_received" value="1" @checked(old('logo_received', $customer->logo_received))>
                        <span class="form-check-label">Business logo received</span>
                    </label>
                    <label class="form-check form-switch mb-3">
                        <input type="hidden" name="card_received" value="0">
                        <input class="form-check-input" type="checkbox" name="card_received" value="1" @checked(old('card_received', $customer->card_received))>
                        <span class="form-check-label">Visiting card received</span>
                    </label>
                    <div class="mb-3">
                        <label class="form-label" for="nid_number">NID number</label>
                        <input class="form-control" id="nid_number" name="nid_number" maxlength="30" autocomplete="off" placeholder="{{ filled($customer->nid_number) ? 'Saved. Type to replace.' : '' }}">
                        <div class="form-hint">Stored encrypted and never shown again.</div>
                    </div>
                    @foreach (['logo' => ['Business logo', 'logo_path'], 'card' => ['Visiting card', 'card_path']] as $input => [$label, $column])
                        <div class="mb-3">
                            <label class="form-label" for="{{ $input }}">{{ $label }}</label>
                            <input type="file" class="form-control" id="{{ $input }}" name="{{ $input }}" accept="image/jpeg,image/png,application/pdf">
                            @if ($customer->{$column})
                                <div class="d-flex gap-3 align-items-center mt-2 small">
                                    <a href="{{ route('customers.file', [$customer, $input]) }}" target="_blank" rel="noopener">Open current</a>
                                    <label class="form-check m-0"><input type="checkbox" class="form-check-input" name="remove_{{ $input }}" value="1"><span class="form-check-label text-secondary">Remove</span></label>
                                </div>
                            @endif
                        </div>
                    @endforeach
                    <div class="form-hint">JPG, PNG or PDF up to 5 MB. Kept private, never public.</div>
                </div>
            </div>
        </div>
    </div>
    <div class="sticky-actions mt-3">
        <button type="submit" class="btn btn-primary">{!! icon('check') !!} Save client</button>
        <a href="{{ route('customers.show', $customer) }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection
