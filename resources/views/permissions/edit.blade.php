@extends('layouts.app')
@section('title', 'Permissions')
@section('pretitle', 'Who may do what')

@section('content')
<form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('permissions.update') }}">
    @csrf @method('PUT')
    <div class="card mb-3">
        <div class="card-body perm-legend">
            @foreach ($permissions as $permission)
                <div><strong>{{ $permission->label() }}</strong><span>{{ $permission->help() }}</span></div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-cards perm-table">
                <thead>
                <tr>
                    <th>Team member</th>
                    <th>Follows</th>
                    @foreach ($permissions as $permission)<th class="text-center">{{ $permission->label() }}</th>@endforeach
                </tr>
                </thead>
                <tbody>
                @foreach ($people as $person)
                    @php
                        $own = is_array($person->permissions);
                        $has = $person->permissionList();
                    @endphp
                    <tr class="{{ $person->is_active ? '' : 'is-off' }}" @unless ($person->is_superadmin) x-data="permRow" @endunless>
                        <td class="td-full" style="min-width:200px">
                            <div class="cell-main">{{ $person->name }}</div>
                            <div class="cell-sub">{{ $person->designation ?: $person->role->label() }}@unless ($person->is_active) · no sign in @endunless</div>
                        </td>
                        @if ($person->is_superadmin)
                            <td class="td-full" colspan="{{ count($permissions) + 1 }}"><span class="perm-super">{!! icon('lock') !!} Superadmin: everything, including this page</span></td>
                        @else
                            <td data-label="Follows" class="td-full">
                                <label class="visually-hidden" for="perm-{{ $person->id }}-custom">What {{ $person->name }} follows</label>
                                <select class="form-select form-select-sm" id="perm-{{ $person->id }}-custom" name="people[{{ $person->id }}][custom]" data-perm-custom>
                                    <option value="0" @selected(! $own)>Role defaults</option>
                                    <option value="1" @selected($own)>Own permissions</option>
                                </select>
                            </td>
                            @foreach ($permissions as $permission)
                                <td class="text-center" data-label="{{ $permission->label() }}">
                                    <input class="form-check-input perm-box" type="checkbox" name="people[{{ $person->id }}][allow][]" value="{{ $permission->value }}"
                                           aria-label="{{ $permission->label() }} for {{ $person->name }}" @checked(in_array($permission, $has, true))
                                           data-default="{{ in_array($permission, $person->role->defaultPermissions(), true) ? '1' : '0' }}">
                                </td>
                            @endforeach
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="sticky-actions mt-3">
        <button type="submit" class="btn btn-primary">{!! icon('check') !!} Save permissions</button>
        <span class="small text-secondary">Changes are written in the Activity log.</span>
    </div>
</form>
@endsection
