{{-- Status chip that opens a dropdown of the statuses this user may set; picking one opens the status popup. --}}
@if ($statuses->isNotEmpty())
    <div class="dropdown">
        <button type="button" class="chip-btn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="Change status of {{ $deal->reference }}">
            {!! $deal->statusChip() !!}{!! icon('chevron-down', 'icon chip-caret') !!}
        </button>
        <div class="dropdown-menu dropdown-menu-end status-menu">
            <h6 class="dropdown-header">Move {{ $deal->reference }} to</h6>
            @php
                // A scheduled install with an engineer reads as Assigned, so that is the one marked Now.
                $now = auth()->user()->runsInstalls() && $deal->status === \App\Enums\DealStatus::Scheduled && ($deal->engineer_id || ($deal->relationLoaded('assignment') && $deal->awaitsEngineer())) ? 'assigned' : $deal->status->value;
            @endphp
            @foreach ($statuses as $s)
                <button type="button" class="dropdown-item status-opt tone-{{ $s->tone() }} {{ $now === $s->value ? 'is-current' : '' }}" data-status="{{ $s->value }}" data-label="{{ $now === $s->value ? 'Update '.$s->label().' details' : 'Move to '.$s->label() }}" @click="openStatus">
                    <span class="status-ico" aria-hidden="true">{!! icon($s->icon()) !!}</span>
                    <span>{{ $s->label() }}</span>
                    @if ($now === $s->value)<span class="status-now">{!! icon('check') !!} Now</span>@endif
                </button>
                @if ($s === \App\Enums\DealStatus::Scheduled && auth()->user()->runsInstalls())
                    <button type="button" class="dropdown-item status-opt tone-assigned {{ $now === 'assigned' ? 'is-current' : '' }}" data-status="assigned" data-label="{{ $now === 'assigned' ? 'Change the date or engineer' : 'Assign to an engineer' }}" @click="openStatus">
                        <span class="status-ico" aria-hidden="true">{!! icon('user-plus') !!}</span>
                        <span>Assigned</span>
                        @if ($now === 'assigned')<span class="status-now">{!! icon('check') !!} Now</span>@endif
                    </button>
                @endif
            @endforeach
        </div>
    </div>
@else
    {!! $deal->statusChip() !!}
@endif
