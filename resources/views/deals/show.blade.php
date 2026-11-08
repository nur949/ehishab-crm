@extends('layouts.app')
@section('title', $deal->customer->display_name)
@section('pretitle', 'Sale '.$deal->reference)
@section('actions')
    @unless (auth()->user()->isEngineer())
        <a href="{{ route('deals.invoice', $deal) }}" class="btn btn-outline-secondary" target="_blank" rel="noopener" data-no-ajax>{!! icon('printer') !!} Invoice</a>
    @endunless
    @if ($deal->status === \App\Enums\DealStatus::Cancelled)
        @can('changeStatus', [$deal, \App\Enums\DealStatus::Pending])
            <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.status', $deal) }}" data-confirm="Restore {{ $deal->reference }}? It goes back to Pending." data-confirm-label="Restore sale">
                @csrf @method('PUT')
                <input type="hidden" name="status" value="pending">
                <input type="hidden" name="note" value="Restored after cancelling.">
                <button type="submit" class="btn btn-primary">{!! icon('refresh') !!} Restore</button>
            </form>
        @endcan
    @endif
    @can('update', $deal)
        <a href="{{ route('deals.edit', $deal) }}" class="btn btn-outline-secondary">{!! icon('file-text') !!} Edit sale</a>
    @endcan
    @can('delete', $deal)
        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.destroy', $deal) }}" data-confirm="Delete sale {{ $deal->reference }} with its payments and notes?">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-outline-danger">{!! icon('trash') !!} Delete</button>
        </form>
    @endcan
@endsection

@section('content')
@php
    $c = $deal->customer;
    $user = auth()->user();
    $statuses = collect(\App\Enums\DealStatus::cases())->filter(fn ($s) => $user->can('changeStatus', [$deal, $s]));
    $canPay = $user->can('recordPayment', $deal);
    $canCost = $claims !== null && $user->can('create', \App\Models\ExpenseClaim::class) && $deal->acceptsCosts();
    // Forms on the left, everything about the sale on the right; each side shows one tab at a time (Alpine tabs).
    $work = array_filter([
        'status' => $statuses->isNotEmpty() ? 'Status' : null,
        'note' => $user->can('followUp', $deal) ? 'Note' : null,
        'payment' => $canPay ? 'Payment' : null,
        'cost' => $canCost ? 'Cost' : null,
    ]);
    $info = ['details' => 'Details', 'payments' => 'Payments', 'history' => 'History', 'papers' => 'Papers'];
    $firstWork = array_key_first($work);
@endphp

@can('respondToAssignment', $deal)
    <div class="card mb-3 waiting-card">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="grow min-w-0">
                @if ($deal->isOfferedTo($user))
                    <div class="fw-semibold">{{ $deal->assignment->assigner?->name ?? 'The office' }} offered you this install</div>
                    <div class="small text-secondary">It is yours once you accept{{ $deal->install_date ? '. Install on '.$deal->install_date->format('D, d M') : '' }}.@if ($deal->assignment->note) {{ $deal->assignment->note }}@endif</div>
                @else
                    <div class="fw-semibold">Waiting for {{ $deal->offeredTo()?->name }} to accept</div>
                    <div class="small text-secondary">Offered by {{ $deal->assignment->assigner?->name ?? 'the office' }} {{ $deal->assignment->created_at->diffForHumans() }}. Spoke to them on the phone? Record their answer here.</div>
                @endif
            </div>
            @include('deals.partials.assignment-answer', ['deal' => $deal])
        </div>
    </div>
@endcan

@if ($review && ! $review->submitted_at && $deal->finishesByReview())
    @include('deals.partials.finish-install', ['review' => $review, 'deal' => $deal])
@endif

<div class="row row-cards sale-layout">
    {{-- Right on wide screens, kept in view while the forms are used; first in the page so phones and screen readers get it first. --}}
    <div class="{{ $work ? 'col-lg-7' : 'col-12' }} order-lg-2 info-col">
        <div class="card info-card">
            <div class="card-body info-top">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    {!! $deal->statusChip() !!}
                    <span class="text-secondary small">Sold {{ day($deal->sale_date) }} by {{ $deal->seller?->name ?? 'unknown' }}</span>
                </div>
                @if ($c->phone)
                    <div class="contact-actions">
                        <a href="tel:{{ $c->phone }}" class="btn btn-primary">{!! icon('phone') !!} Call {{ $c->phone }}</a>
                        <a href="{{ whatsapp_url($c->phone) }}" class="btn btn-outline-secondary" target="_blank" rel="noopener">{!! icon('whatsapp') !!} WhatsApp</a>
                        @if ($user->runsInstalls() && ! $user->isViewOnly() && $deal->status->isOpen())
                            @include('deals.partials.job-share', ['deal' => $deal])
                        @endif
                    </div>
                @endif
            </div>

            <div x-data="tabs" data-tabs="info" class="info-tabs">
                <div class="tab-row" role="tablist" aria-label="About this sale">
                    @foreach ($info as $key => $label)
                        <button type="button" class="tab-btn {{ $loop->first ? 'is-active' : '' }}" role="tab" id="tab-info-{{ $key }}" aria-controls="panel-info-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-tab="{{ $key }}" @click="pick" @keydown="key">
                            {{ $label }}
                            @if ($key === 'history' && $deal->followUps->isNotEmpty())<span class="count">{{ $deal->followUps->count() }}</span>@endif
                            @if ($key === 'payments' && $deal->payments->isNotEmpty())<span class="count">{{ $deal->payments->count() }}</span>@endif
                        </button>
                    @endforeach
                </div>

                <div class="tab-panels">
                    <div class="card-body" role="tabpanel" id="panel-info-details" aria-labelledby="tab-info-details" data-panel="details" tabindex="0">
                        <dl class="facts">
                            <div><dt>Client</dt><dd><a href="{{ route('customers.show', $c) }}" class="row-link">{{ $c->owner_name ?: '-' }}</a></dd></div>
                            <div><dt>Phone</dt><dd>
                                @foreach ($c->phones as $phone)
                                    <a href="tel:{{ $phone }}" class="phone-link">{!! icon('phone') !!} {{ $phone }}</a>@if (! $loop->last)<br>@endif
                                @endforeach
                            </dd></div>
                            <div><dt>Business</dt><dd>{{ $c->business_name ?: '-' }}@if ($c->business_type)<div class="small text-secondary">{{ $c->business_type }}</div>@endif</dd></div>
                            <div class="facts-wide"><dt>Address</dt><dd>{{ $c->address ?: '-' }}@if ($c->district), {{ $c->district }}@endif</dd></div>
                            <div><dt>Sale date</dt><dd>{{ day($deal->sale_date) }}</dd></div>
                            <div><dt>Install date</dt><dd>
                                @if ($deal->installed_at)
                                    Installed {{ day($deal->installed_at) }}
                                @else
                                    <span class="{{ $deal->install_date?->lt(today()) && $deal->status->isOpen() ? 'text-danger' : '' }}">{{ day($deal->install_date, 'Not set') }}</span>
                                @endif
                            </dd></div>
                            <div><dt>Engineer</dt><dd>
                                @if ($deal->engineer)
                                    @if ($user->runsInstalls())<a href="{{ route('engineers.show', $deal->engineer) }}" class="row-link">{{ $deal->engineer->name }}</a>@else{{ $deal->engineer->name }}@endif
                                @elseif ($deal->awaitsEngineer())
                                    Offered to {{ $deal->offeredTo()?->name }}
                                    <div class="mt-1">{!! chip($deal->assignment->status) !!}</div>
                                @elseif ($deal->assignment?->status === \App\Enums\AssignmentStatus::Declined)
                                    <span class="text-danger">Declined by {{ $deal->assignments->first()?->engineer?->name }}, needs an engineer</span>
                                @else
                                    Not assigned
                                @endif
                            </dd></div>
                            <div><dt>Sold by</dt><dd>{{ $deal->seller?->name ?? '-' }}</dd></div>
                            <div><dt>Maintenance charge</dt><dd>{{ $deal->maintenanceLabel() }}</dd></div>
                            <div><dt>Due</dt><dd class="{{ $deal->due > 0 ? 'text-danger' : '' }}">{{ $deal->due > 0 ? money($deal->due) : 'Paid' }}</dd></div>
                            @if ($deal->cancel_reason)
                                <div><dt>Cancelled because</dt><dd>{{ $deal->cancel_reason }}</dd></div>
                            @endif
                        </dl>
                        @if ($deal->install_note)
                            <div class="alert alert-warning mt-3 mb-0 py-2">{{ $deal->install_note }}</div>
                        @endif
                        @if ($deal->notes)
                            <div class="small text-secondary mt-3" style="white-space:pre-line">{{ $deal->notes }}</div>
                        @endif
                        @if ($deal->requirement_text)
                            <details class="requirement-box mt-3">
                                <summary>Requirement as received from the client</summary>
                                <div class="requirement-text">{{ $deal->requirement_text }}</div>
                            </details>
                        @endif
                    </div>

                    <div role="tabpanel" id="panel-info-payments" aria-labelledby="tab-info-payments" data-panel="payments" tabindex="0" hidden>
                        <div class="card-body">
                            <div class="money-box mb-3">
                                <div><div class="label">Total</div><div class="value">{{ money($deal->total) }}</div></div>
                                <div><div class="label">Paid</div><div class="value">{{ money($deal->paid_total) }}</div></div>
                                <div><div class="label">Due</div><div class="value {{ $deal->due > 0 ? 'due' : '' }}">{{ money($deal->due) }}</div></div>
                            </div>
                            <table class="table table-sm mb-0">
                                <tbody>
                                <tr><td class="text-secondary">Software</td><td class="num">{{ money($deal->software_price) }}</td></tr>
                                @foreach ($deal->items as $item)
                                    <tr><td class="text-break-all">{{ $item->name }}@if ($item->quantity > 1) <span class="text-secondary">x{{ $item->quantity }}</span>@endif</td><td class="num">{{ $item->line_total > 0 ? money($item->line_total) : '-' }}</td></tr>
                                @endforeach
                                @if ($deal->discount > 0)
                                    <tr><td class="text-secondary">Discount</td><td class="num">- {{ money($deal->discount) }}</td></tr>
                                @endif
                                </tbody>
                            </table>
                        </div>
                        <div class="info-section-title">Payments received</div>
                        @forelse ($deal->payments as $p)
                            <div class="list-row">
                                <div class="grow">
                                    <div class="title">{{ money($p->amount) }} <span class="text-secondary fw-normal small">{{ $p->type->label() }}</span></div>
                                    <div class="sub">{{ day($p->paid_on) }} · {{ $p->method->label() }}@if ($p->reference) · {{ $p->reference }}@endif</div>
                                    @if ($p->note)<div class="sub">{{ $p->note }}</div>@endif
                                </div>
                                @can('edit_payments')
                                    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('payments.destroy', $p) }}" data-confirm="Remove this payment of {{ money($p->amount) }}?" data-confirm-label="Remove">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger btn-icon" aria-label="Remove payment">{!! icon('trash') !!}</button>
                                    </form>
                                @endcan
                            </div>
                        @empty
                            <div class="list-row"><div class="grow sub">No payments yet.</div></div>
                        @endforelse
                        @if ($claims !== null)
                            <div class="info-section-title d-flex">
                                Install costs
                                <span class="ms-auto">{{ money($claims->filter(fn ($claim) => in_array($claim->status, [\App\Enums\ClaimStatus::Approved, \App\Enums\ClaimStatus::Paid], true))->sum(fn ($claim) => $claim->payable())) }}</span>
                            </div>
                            @include('partials.claims-list', ['claims' => $claims, 'showEngineer' => true])
                        @endif
                    </div>

                    <div role="tabpanel" id="panel-info-history" aria-labelledby="tab-info-history" data-panel="history" tabindex="0" hidden>
                        @if ($deal->assignments->isNotEmpty())
                            <div class="info-section-title">Engineers on this install</div>
                            @foreach ($deal->assignments as $a)
                                <div class="list-row">
                                    <div class="grow">
                                        <div class="title">{{ $a->engineer?->name ?? 'Removed user' }}</div>
                                        <div class="sub">{{ $a->assigned_by === $a->engineer_id || ($a->status === \App\Enums\AssignmentStatus::Accepted && $a->responded_at?->equalTo($a->created_at)) ? 'Given' : 'Offered' }} by {{ $a->assigner?->name ?? 'the office' }}, {{ dhaka_time($a->created_at) }}@if ($a->responded_at && in_array($a->status, [\App\Enums\AssignmentStatus::Accepted, \App\Enums\AssignmentStatus::Declined], true) && $a->assigned_by !== $a->engineer_id) · answered {{ $a->responded_at->diffForHumans($a->created_at, true) }} later @elseif ($a->responded_at && $a->status === \App\Enums\AssignmentStatus::Withdrawn) · taken back {{ $a->responded_at->diffForHumans($a->created_at, true) }} later @endif</div>
                                        @if ($a->note)<div class="sub">Office: {{ $a->note }}</div>@endif
                                        @if ($a->reply)<div class="sub">{{ $a->engineer?->name }}: {{ $a->reply }}</div>@endif
                                    </div>
                                    {!! chip($a->status) !!}
                                </div>
                            @endforeach
                            <div class="info-section-title">Notes and history</div>
                        @endif
                        <div class="card-body">
                            @if ($deal->followUps->isEmpty())
                                <p class="text-secondary mb-0">No notes yet.</p>
                            @else
                                <ul class="timeline">
                                    @foreach ($deal->followUps as $f)
                                        <li class="{{ $f->kind === \App\Enums\FollowUpKind::System ? 'system' : '' }}">
                                            <div class="meta">
                                                {{ dhaka_time($f->created_at) }} · {{ $f->user?->name ?? 'Imported' }}
                                                @if ($f->outcome) · {!! chip($f->outcome) !!} @endif
                                            </div>
                                            <div class="body {{ $f->kind === \App\Enums\FollowUpKind::System ? 'text-secondary' : '' }}">{{ $f->body }}</div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>

                    <div class="card-body" role="tabpanel" id="panel-info-papers" aria-labelledby="tab-info-papers" data-panel="papers" tabindex="0" hidden>
                        <ul class="checklist">
                            @foreach ($c->requirements() as $label => $done)
                                <li><span class="{{ $done ? 'yes' : 'no' }}">{!! icon($done ? 'check-circle' : 'circle') !!}</span> {{ $label }} <span class="visually-hidden">{{ $done ? 'received' : 'missing' }}</span></li>
                            @endforeach
                        </ul>
                        @can('update', $c)<a href="{{ route('customers.edit', $c) }}" class="btn btn-sm btn-outline-secondary mt-3">{!! icon('file-text') !!} Update papers</a>@endcan
                    </div>
                </div>
            </div>
        </div>
        @if ($review && ($review->submitted_at || $deal->status === \App\Enums\DealStatus::Installed))
            @include('deals.partials.client-review', ['review' => $review, 'deal' => $deal])
        @endif
        @if ($purchases !== null)
            @include('deals.partials.device-purchases', ['purchases' => $purchases, 'deal' => $deal])
        @endif
    </div>
    {{-- Left on wide screens: the forms. --}}
    @if ($work)
    <div class="col-lg-5 order-lg-1">
        <div class="card work-card">
            <div class="card-header"><h3 class="card-title">Update this sale</h3></div>
            <div x-data="tabs" data-tabs="work">
                <div class="tab-row" role="tablist" aria-label="Update this sale">
                    @foreach ($work as $key => $label)
                        <button type="button" class="tab-btn {{ $key === $firstWork ? 'is-active' : '' }}" role="tab" id="tab-work-{{ $key }}" aria-controls="panel-work-{{ $key }}" aria-selected="{{ $key === $firstWork ? 'true' : 'false' }}" data-tab="{{ $key }}" @click="pick" @keydown="key">{{ $label }}</button>
                    @endforeach
                </div>

                @isset($work['status'])
                    <div class="card-body" role="tabpanel" id="panel-work-status" aria-labelledby="tab-work-status" data-panel="status" @if ($firstWork !== 'status') hidden @endif>
                        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.status', $deal) }}">
                            @csrf @method('PUT')
                            <div class="mb-3">
                                <label class="form-label" for="status">Status</label>
                                <select class="form-select" id="status" name="status" data-switch>
                                    @php $current = $user->runsInstalls() && $deal->status === \App\Enums\DealStatus::Scheduled && ($deal->engineer_id || $deal->awaitsEngineer()) ? 'assigned' : $deal->status->value; @endphp
                                    @foreach ($statuses as $s)
                                        <option value="{{ $s->value }}" @selected(old('status', $current) === $s->value)>{{ $s->label() }}</option>
                                        {{-- Assigned: Scheduled with an engineer, picked here so the engineer cannot be left out. --}}
                                        @if ($s === \App\Enums\DealStatus::Scheduled && $user->runsInstalls())
                                            <option value="assigned" @selected(old('status', $current) === 'assigned')>Assigned</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3" data-for="scheduled assigned">
                                <label class="form-label" for="st_install_date">Install date</label>
                                <input type="date" class="form-control" id="st_install_date" name="install_date" value="{{ old('install_date', $deal->install_date?->toDateString()) }}">
                            </div>
                            @if ($user->runsInstalls())
                                <div class="mb-3" data-for="scheduled assigned in_progress installed" x-data="engineerPicker" data-suggest="{{ route('engineers.suggest') }}" data-deal="{{ $deal->id }}">
                                    <label class="form-label" for="st_engineer">Engineer</label>
                                    <select class="form-select" id="st_engineer" name="engineer_id" aria-describedby="st_engineer-hint">
                                        <option value="">Not assigned</option>
                                        @foreach ($engineers as $id => $name)<option value="{{ $id }}" @selected(old('engineer_id', $deal->exists ? $deal->engineerToSuggest() : null) == $id)>{{ $name }}</option>@endforeach
                                    </select>
                                    <div class="form-hint" id="st_engineer-hint" data-picker-hint aria-live="polite"></div>
                                </div>
                            @endif
                            <div class="mb-3" data-for="installed">
                                <label class="form-label" for="st_installed_at">Installed on</label>
                                <input type="date" class="form-control" id="st_installed_at" name="installed_at" value="{{ old('installed_at', ($deal->installed_at ?? today())->toDateString()) }}" max="{{ today()->toDateString() }}">
                            </div>
                            <div class="mb-3" data-for="cancelled">
                                <label class="form-label" for="st_reason">Why cancelled</label>
                                <input class="form-control" id="st_reason" name="cancel_reason" value="{{ old('cancel_reason', $deal->cancel_reason) }}" maxlength="255" placeholder="Bought other software">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="st_note">Note</label>
                                <input class="form-control" id="st_note" name="note" maxlength="1000" placeholder="Optional">
                            </div>
                            <button type="submit" class="btn btn-primary w-100 justify-content-center">Update status</button>
                        </form>
                    </div>
                @endisset

                <div class="card-body" role="tabpanel" id="panel-work-note" aria-labelledby="tab-work-note" data-panel="note" @if ($firstWork !== 'note') hidden @endif>
                    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.follow-ups', $deal) }}" data-reset>
                        @csrf
                        <label class="form-label" for="body">Add a note</label>
                        <textarea class="form-control" id="body" name="body" rows="5" maxlength="2000" required placeholder="Shop decoration not finished, install after the 15th">{{ old('body') }}</textarea>
                        <div class="form-hint">Saved in the History tab with your name and the time.</div>
                        <button type="submit" class="btn btn-primary w-100 justify-content-center mt-3">Save note</button>
                    </form>
                </div>

                @isset($work['payment'])
                    <div class="card-body" role="tabpanel" id="panel-work-payment" aria-labelledby="tab-work-payment" data-panel="payment" hidden>
                        @php
                            $types = \App\Enums\PaymentType::recordable();
                            $defaultType = 'collection';
                        @endphp
                        <div class="money-box mb-3">
                            <div><div class="label">Total</div><div class="value">{{ money($deal->total) }}</div></div>
                            <div><div class="label">Paid</div><div class="value">{{ money($deal->paid_total) }}</div></div>
                            <div><div class="label">Due</div><div class="value {{ $deal->due > 0 ? 'due' : '' }}">{{ money($deal->due) }}</div></div>
                        </div>
                        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.payments', $deal) }}" class="row g-2">
                            @csrf
                            <div class="col-12">
                                <label class="form-label" for="p_type">Payment for</label>
                                <select class="form-select" id="p_type" name="type" data-switch>
                                    @foreach ($types as $t)
                                        <option value="{{ $t->value }}" @selected(old('type', $defaultType) === $t->value)>{{ $t->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-7">
                                <label class="form-label" for="p_amount">Amount</label>
                                <input type="number" class="form-control" id="p_amount" name="amount" value="{{ old('amount', $deal->due > 0 ? (float) $deal->due : ($deal->hasMaintenance() ? $deal->maintenancePeriodAmount() : '')) }}" min="1" step="1" required inputmode="numeric">
                            </div>
                            <div class="col-5">
                                <label class="form-label" for="p_method">Method</label>
                                <select class="form-select" id="p_method" name="method">
                                    @foreach (\App\Enums\PaymentMethod::options() as $value => $label)<option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="p_date">Paid on</label>
                                <input type="date" class="form-control" id="p_date" name="paid_on" value="{{ old('paid_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="p_ref">Transaction ID or note</label>
                                <input class="form-control" id="p_ref" name="reference" value="{{ old('reference') }}" maxlength="100" placeholder="bKash TrxID">
                            </div>
                            <div class="col-12"><button type="submit" class="btn btn-primary w-100 justify-content-center">Save payment</button></div>
                        </form>
                    </div>
                @endisset

                @isset($work['cost'])
                    <div class="card-body" role="tabpanel" id="panel-work-cost" aria-labelledby="tab-work-cost" data-panel="cost" hidden>
                        <p class="form-hint mt-0 mb-3">A cost for this install goes to the office for approval, then shows in the Payments tab.</p>
                        @include('partials.claim-form', [
                            'dealOptions' => [$deal->id => $deal->reference.' · '.$c->display_name],
                            'selectedDeal' => $deal->id,
                            'forUser' => $user->isEngineer() ? $user : $deal->engineer,
                            'engineerChoices' => $user->isEngineer() || $deal->engineer ? [] : $claimEngineers,
                        ])
                    </div>
                @endisset
            </div>
        </div>
    </div>
    @endif
</div>
@endsection
