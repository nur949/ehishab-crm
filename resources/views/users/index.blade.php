@extends('layouts.app')
@section('title', auth()->user()->can('team') ? 'Team' : 'Sales staff')
@section('pretitle', 'Setup')
@section('actions')
    <a href="{{ route('users.create') }}" class="btn btn-primary">{!! icon('plus') !!} {{ auth()->user()->can('team') ? 'Add team member' : 'Add salesperson' }}</a>
@endsection

@section('content')
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-cards">
            <thead><tr><th>Name</th><th>Role</th><th class="num">Sales</th><th class="num">Installs</th><th>Last sign in</th>@can('superadmin')<th>Can sign in</th>@endcan<th class="w-1"></th></tr></thead>
            <tbody>
            @foreach ($users as $u)
                <tr class="{{ $u->is_active ? '' : 'text-secondary' }}">
                    <td style="min-width:200px" class="td-full">
                        <div class="d-flex align-items-center gap-2">
                            @if ($u->avatar)
                                <span class="avatar avatar-sm" style="background-image:url({{ media($u->avatar) }})"></span>
                            @else
                                <span class="avatar avatar-sm">{{ initials($u->name) }}</span>
                            @endif
                            <div class="text-break-all">{{ $u->name }}<div class="small text-secondary">{{ $u->email }}</div></div>
                        </div>
                    </td>
                    <td class="text-nowrap" data-label="Role">{{ $u->role->label() }}@if ($u->designation)<div class="cell-sub">{{ $u->designation }}</div>@endif @if ($u->left_on) <span class="chip chip-bad ms-1">Left {{ $u->left_on->format('d M Y') }}</span>@endif @cannot('superadmin')@unless ($u->is_active) <span class="chip chip-muted ms-1">No sign in</span>@endunless @endcannot</td>
                    <td class="num" data-label="Sales">{{ $u->sold_deals_count }}</td>
                    <td class="num" data-label="Installs">{{ $u->installs_count }}</td>
                    <td class="small text-secondary text-nowrap" data-label="Last sign in">{{ $u->last_login_at ? dhaka_time($u->last_login_at) : 'Never' }}</td>
                    @can('superadmin')
                        <td data-label="Can sign in">
                            @if ($u->id === auth()->id())
                                <span class="small text-secondary">You</span>
                            @elseif ($u->left_on)
                                <span class="small text-secondary">Left</span>
                            @else
                                <label class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" @checked($u->is_active) x-data="toggleSwitch" x-on:change="save" data-url="{{ route('users.active', $u) }}" aria-label="{{ $u->name }} can sign in">
                                </label>
                            @endif
                        </td>
                    @endcan
                    <td class="text-nowrap td-actions">
                        @if ($u->left_on && $u->handover_count)
                            @can('manage-person', $u)
                                <details class="handover">
                                    <summary class="btn btn-sm btn-primary">{!! icon('users') !!} Hand over {{ $u->handover_count }}</summary>
                                    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('users.handover', $u) }}" class="handover-form"
                                          data-confirm="Give {{ $u->handover_count }} open or due {{ \Illuminate\Support\Str::plural('sale', $u->handover_count) }} of {{ $u->name }} to the person you picked?" data-confirm-label="Hand over">
                                        @csrf
                                        <label class="form-label small" for="handover-{{ $u->id }}">Give their open sales and dues to</label>
                                        <select class="form-select" id="handover-{{ $u->id }}" name="to" required>
                                            <option value="">Pick a person</option>
                                            @foreach ($sellers as $id => $name)
                                                @continue($id === $u->id)
                                                <option value="{{ $id }}">{{ $name }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-primary w-100 mt-2">Hand over</button>
                                    </form>
                                </details>
                            @endcan
                        @endif
                        <div class="btn-list flex-nowrap">
@can('impersonate', $u)
                                <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('users.impersonate', $u) }}" data-confirm="Sign in as {{ $u->name }}? You will see the CRM exactly as they do. Use Back to return." data-confirm-label="Sign in as {{ $u->name }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">{!! icon('user') !!} Sign in as</button>
                                </form>
                            @endcan
                            @can('activity')
                                <a href="{{ route('activity.index', ['user' => $u->id]) }}" class="btn btn-sm btn-outline-secondary" aria-label="Activity of {{ $u->name }}" title="Activity">{!! icon('pulse') !!}</a>
                            @endcan
                            @can('manage-person', $u)
                                <a href="{{ route('users.edit', $u) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                                @if ($u->id !== auth()->id())
                                    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('users.destroy', $u) }}"
                                          data-confirm="Delete {{ $u->name }}?{{ $u->sold_deals_count || $u->installs_count ? ' They can no longer sign in and leave every list. Their past work keeps their name.' : '' }}" data-confirm-label="Delete">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger btn-icon" aria-label="Delete {{ $u->name }}">{!! icon('trash') !!}</button>
                                    </form>
                                @endif
                            @endcan
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@can('team')
<p class="text-secondary small mt-3">Administrators manage everything. Managers see all sales, money and reports. Sales staff see their own clients. Engineers see the installs assigned to them. People imported from the sheet have no sign in until you give them an email and password and switch sign in on. Sign in as lets an administrator see the CRM as an active staff member; the switch is logged.</p>
@else
<p class="text-secondary small mt-3">Everyone with the Sales role. Someone with past sales leaves the lists when deleted, and those sales keep their name.</p>
@endcan
@endsection
