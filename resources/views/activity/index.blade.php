@extends('layouts.app')
@section('title', 'Activity')
@section('pretitle', 'Everything done in the CRM, by everyone')
@section('actions')
    <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" class="btn btn-outline-secondary" data-no-ajax>{!! icon('download') !!} Export CSV</a>
@endsection

@section('content')
<div class="card">
    <div class="card-body border-bottom" x-data="filterPanel">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small text-secondary mb-1" for="q">Search</label>
                <div class="d-flex gap-2">
                    <div class="input-icon flex-fill">
                        <span class="input-icon-addon">{!! icon('search') !!}</span>
                        <input type="search" class="form-control" id="q" name="q" value="{{ request('q') }}" data-live autocomplete="off" placeholder="S-00012, client name, setting">
                    </div>
                    <button type="button" class="btn btn-outline-secondary filters-toggle" @click="toggle" aria-controls="activity-filters">{!! icon('sliders') !!} <span x-text="toggleLabel">Filters</span></button>
                </div>
            </div>
            <div class="col-12 col-md row g-2 m-0 p-0 filters-body align-items-end" id="activity-filters" :class="panelClass">
                <div class="col-6 col-md-3">
                    <label class="form-label small text-secondary mb-1" for="user">Person</label>
                    <select class="form-select" id="user" name="user" data-autosubmit>
                        <option value="">Everyone</option>
                        @foreach ($people as $id => $name)<option value="{{ $id }}" @selected(request('user') == $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small text-secondary mb-1" for="type">Type</label>
                    <select class="form-select" id="type" name="type" data-autosubmit>
                        <option value="">Everything</option>
                        @foreach ($groups as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-secondary mb-1" for="from">From</label>
                    <input type="date" class="form-control" id="from" name="from" value="{{ request('from') }}" data-autosubmit>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small text-secondary mb-1" for="to">To</label>
                    <input type="date" class="form-control" id="to" name="to" value="{{ request('to') }}" data-autosubmit>
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <button class="btn btn-outline-secondary">Apply</button>
                    @if (request()->hasAny(['q', 'user', 'type', 'from', 'to']))
                        <a href="{{ route('activity.index') }}" class="btn btn-link px-1">Clear</a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    @forelse ($logs as $log)
        @php
            $who = $log->impersonator ?? $log->user;
            $link = ! str_ends_with($log->action, '.deleted') ? $log->subjectUrl() : null;
        @endphp
        <div class="activity-row">
            <div class="activity-when">
                <div class="fw-medium">{{ $log->created_at->timezone('Asia/Dhaka')->format('d M') }}</div>
                <div class="cell-sub">{{ $log->created_at->timezone('Asia/Dhaka')->format('h:i A') }}</div>
            </div>
            <div class="activity-who">
                @if ($who)
                    <span class="avatar avatar-sm">{{ initials($who->name) }}</span>
                @else
                    <span class="avatar avatar-sm">{!! icon('lock') !!}</span>
                @endif
            </div>
            <div class="grow min-w-0">
                <div class="activity-head">
                    <strong>{{ $who?->name ?? ($log->action === 'auth.failed' ? 'Not signed in' : 'System') }}</strong>
                    @if ($log->impersonator)
                        <span class="chip chip-warn">as {{ $log->user?->name }}</span>
                    @elseif ($log->user?->designation)
                        <span class="cell-sub">{{ $log->user->designation }}</span>
                    @endif
                </div>
                <div class="activity-what text-break-all">
                    @if ($link)<a href="{{ $link }}" class="row-link">{{ $log->description }}</a>@else{{ $log->description }}@endif
                </div>
                @if ($log->changes)
                    <ul class="activity-changes">
                        @foreach ($log->changes as $c)
                            <li><span class="text-muted-2">{{ $c['field'] }}:</span>
                                @if ($c['old'] !== null)<s>{{ $c['old'] }}</s> {!! icon('arrow-right') !!}@endif
                                <span>{{ $c['new'] }}</span></li>
                        @endforeach
                    </ul>
                @endif
                <div class="cell-sub">{{ \Illuminate\Support\Str::before($log->action, '.') }} · {{ $log->ip ?: 'no IP' }}</div>
            </div>
        </div>
    @empty
        <div class="empty">{!! icon('pulse') !!}<div>Nothing recorded for these filters.</div></div>
    @endforelse

    @if ($logs->hasPages())
        <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
            <p class="m-0 text-secondary small">{{ $logs->firstItem() }} to {{ $logs->lastItem() }} of {{ $logs->total() }}</p>
            <div class="ms-auto">{{ $logs->onEachSide(1)->links() }}</div>
        </div>
    @endif
</div>
<p class="text-secondary small mt-3">Lines are added automatically and cannot be edited or deleted from the CRM. Passwords and NID numbers are never written here, only that they changed.</p>
@endsection
