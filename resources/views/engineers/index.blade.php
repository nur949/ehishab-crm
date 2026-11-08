@extends('layouts.app')
@section('title', 'Engineers')
@section('pretitle', today()->format('F Y'))
@section('actions')
    <a href="{{ route('expenses.index', ['status' => 'submitted']) }}" class="btn btn-outline-secondary">{!! icon('wallet') !!} Claims waiting</a>
    @can('team')
        <a href="{{ route('users.create') }}" class="btn btn-primary">{!! icon('plus') !!} Add engineer</a>
    @endcan
@endsection

@section('content')
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover table-cards">
            <thead>
            <tr>
                <th>Engineer</th>
                <th>Type and area</th>
                <th class="num">Installed this month</th>
                <th>Rating, {{ now()->format('F') }}</th>
                <th class="num">Jobs assigned</th>
                <th class="num">Waiting to accept</th>
                <th class="num">Declined, 90 days</th>
                <th class="num">Cost this month</th>
                <th class="num">Claims waiting</th>
                <th class="num">Approved, not paid</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($engineers as $e)
                <tr class="{{ $e->is_active ? '' : 'text-secondary' }}">
                    <td style="min-width:180px" class="td-full">
                        <a href="{{ route('engineers.show', $e) }}" class="row-link d-flex align-items-center gap-2">
                            @if ($e->avatar)
                                <span class="avatar avatar-sm" style="background-image:url({{ media($e->avatar) }})"></span>
                            @else
                                <span class="avatar avatar-sm">{{ initials($e->name) }}</span>
                            @endif
                            <span>
                                <span class="cell-main d-block">{{ $e->name }}</span>
                                <span class="cell-sub">{{ $e->phone ?: $e->role->label() }}</span>
                            </span>
                        </a>
                    </td>
                    <td class="cell-sub" data-label="Type and area" style="max-width:220px">{{ $e->isEngineer() ? $e->workLabel() : $e->role->label() }}</td>
                    <td class="num" data-label="Installed this month">{{ $e->installed_month }}</td>
                    <td class="text-nowrap" data-label="Rating, {{ now()->format('F') }}">
                        @if ($e->incentive['rating'] !== null)
                            <span class="fw-semibold">{{ number_format($e->incentive['rating'], 1) }}</span><span class="text-secondary small"> / 5</span>
                            @if ($e->incentive['earned'])<span class="chip chip-ok ms-1">Incentive</span>@endif
                        @else
                            <span class="text-secondary">-</span>
                        @endif
                    </td>
                    <td class="num" data-label="Jobs assigned">{{ $e->open_jobs }}</td>
                    <td class="num" data-label="Waiting to accept">@if ($e->waiting_accept)<span class="chip chip-warn">{{ $e->waiting_accept }}</span>@else 0 @endif</td>
                    <td class="num" data-label="Declined, 90 days">@if ($e->declined_90)<span class="chip chip-bad">{{ $e->declined_90 }}</span>@else 0 @endif</td>
                    <td class="num" data-label="Cost this month">{{ money($e->cost_month ?? 0) }}</td>
                    <td class="num" data-label="Claims waiting">@if ($e->waiting_claims)<span class="chip chip-warn">{{ $e->waiting_claims }}</span>@else 0 @endif</td>
                    <td class="num" data-label="Approved, not paid">{{ money($e->unpaid ?? 0) }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-cell"><div class="empty">{!! icon('users') !!}<div>No engineers yet. Add one under Team with the Engineer role.</div></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
