{{-- Cost claims with review actions. Pass $claims and $showEngineer. --}}
@php
    $me = auth()->user();
    $methods = \App\Enums\PaymentMethod::options();
@endphp
@forelse ($claims as $claim)
    <div class="claim-row" x-data="reviewPanel">
        <div class="claim-main">
            <div class="claim-date">
                <div class="fw-medium">{{ $claim->spent_on->format('d M') }}</div>
                <div class="cell-sub">{{ $claim->spent_on->format('Y') }}</div>
            </div>
            <div class="grow">
                @if ($showEngineer)
                    <a href="{{ route('engineers.show', $claim->user_id) }}" class="title row-link">{{ $claim->engineer?->name }}</a>
                @endif
                <div class="{{ $showEngineer ? 'sub' : 'title' }}">
                    @if ($claim->deal)
                        <a href="{{ route('deals.show', $claim->deal_id) }}" class="row-link">{{ $claim->deal->reference }} · {{ $claim->deal->customer?->display_name }}</a>
                    @else
                        Not for one install
                    @endif
                </div>
                <div class="sub">
                    {{ $claim->items->map(fn ($i) => $i->category->label().' '.money($i->amount).($i->note ? ' ('.$i->note.')' : ''))->implode(' · ') }}
                </div>
                @if ($claim->note)<div class="sub">{{ $claim->note }}</div>@endif
                @if ($claim->review_note)
                    <div class="sub review-note">{{ $claim->reviewer?->name ?? 'Manager' }}: {{ $claim->review_note }}</div>
                @endif
                @if ($claim->status === \App\Enums\ClaimStatus::Paid)
                    <div class="sub">Paid {{ day($claim->paid_on) }} by {{ $claim->paid_method?->label() }}@if ($claim->paid_reference) · {{ $claim->paid_reference }}@endif</div>
                @endif
                @if ($claim->receipts)
                    <div class="d-flex flex-wrap gap-2 mt-1">
                        @foreach ($claim->receipts as $index => $path)
                            <a href="{{ route('expenses.receipt', [$claim, $index]) }}" target="_blank" rel="noopener" class="receipt-link">{!! icon('file-text') !!} Receipt {{ $index + 1 }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="claim-amount">
                <div class="fw-semibold num">{{ money($claim->payable()) }}</div>
                @if ($claim->approved_amount !== null && (float) $claim->approved_amount !== (float) $claim->total)
                    <div class="cell-sub num"><s>{{ money($claim->total) }}</s> claimed</div>
                @endif
                <div class="mt-1">{!! chip($claim->status) !!}</div>
            </div>
        </div>

        @php
            $canReview = $me->can('review', $claim);
            $canDelete = $me->can('delete', $claim);
        @endphp
        @if ($canReview || $canDelete)
            <div class="claim-actions">
                @if ($canReview && in_array($claim->status, [\App\Enums\ClaimStatus::Submitted, \App\Enums\ClaimStatus::Rejected], true))
                    <button type="button" class="btn btn-sm btn-primary" @click="openApprove">Approve</button>
                @endif
                @if ($canReview && $claim->status === \App\Enums\ClaimStatus::Approved)
                    <button type="button" class="btn btn-sm btn-primary" @click="openPay">Mark paid</button>
                @endif
                @if ($canReview && in_array($claim->status, [\App\Enums\ClaimStatus::Submitted, \App\Enums\ClaimStatus::Approved], true))
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="openReject">Reject</button>
                @endif
                @if ($canDelete)
                    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('expenses.destroy', $claim) }}" data-confirm="Remove this claim of {{ money($claim->total) }}?" data-confirm-label="Remove">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                    </form>
                @endif
            </div>

            @if ($canReview)
                <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('expenses.review', $claim) }}" class="claim-panel" x-show="showApprove" x-cloak>
                    @csrf @method('PUT')
                    <input type="hidden" name="decision" value="approve">
                    <div class="row g-2 align-items-end">
                        <div class="col-sm-6">
                            <label class="form-label" for="ap-{{ $claim->id }}">Approve amount</label>
                            <input type="number" class="form-control" id="ap-{{ $claim->id }}" name="approved_amount" value="{{ (float) $claim->total }}" min="0" max="{{ (float) $claim->total }}" step="1">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="apn-{{ $claim->id }}">Note</label>
                            <input class="form-control" id="apn-{{ $claim->id }}" name="review_note" maxlength="255" placeholder="Optional, needed when you cut the amount">
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary">Approve</button>
                            <button type="button" class="btn btn-outline-secondary" @click="close">Cancel</button>
                        </div>
                    </div>
                </form>
                <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('expenses.review', $claim) }}" class="claim-panel" x-show="showReject" x-cloak>
                    @csrf @method('PUT')
                    <input type="hidden" name="decision" value="reject">
                    <div class="row g-2 align-items-end">
                        <div class="col-12">
                            <label class="form-label" for="rj-{{ $claim->id }}">Why rejected</label>
                            <input class="form-control" id="rj-{{ $claim->id }}" name="review_note" maxlength="255" required placeholder="No memo for the bus fare">
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-danger">Reject</button>
                            <button type="button" class="btn btn-outline-secondary" @click="close">Cancel</button>
                        </div>
                    </div>
                </form>
                <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('expenses.review', $claim) }}" class="claim-panel" x-show="showPay" x-cloak>
                    @csrf @method('PUT')
                    <input type="hidden" name="decision" value="pay">
                    <div class="row g-2 align-items-end">
                        <div class="col-sm-4">
                            <label class="form-label" for="pm-{{ $claim->id }}">Paid by</label>
                            <select class="form-select" id="pm-{{ $claim->id }}" name="paid_method">
                                @foreach ($methods as $value => $label)<option value="{{ $value }}" @selected($value === ($claim->engineer?->bkash_number ? 'bkash' : 'cash'))>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label" for="pd-{{ $claim->id }}">Date</label>
                            <input type="date" class="form-control" id="pd-{{ $claim->id }}" name="paid_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label" for="pr-{{ $claim->id }}">TrxID</label>
                            <input class="form-control" id="pr-{{ $claim->id }}" name="paid_reference" maxlength="100" placeholder="{{ $claim->engineer?->bkash_number ? 'To '.$claim->engineer->bkash_number : 'Optional' }}">
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary">Pay {{ money($claim->payable()) }}</button>
                            <button type="button" class="btn btn-outline-secondary" @click="close">Cancel</button>
                        </div>
                    </div>
                </form>
            @endif
        @endif
    </div>
@empty
    <div class="empty">{!! icon('wallet') !!}<div>No cost claims here.</div></div>
@endforelse
