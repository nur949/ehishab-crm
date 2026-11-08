@extends('layouts.app')
@section('title', $profile ? 'My profile' : ($user->exists ? 'Edit '.$user->name : 'Add team member'))
@section('pretitle', $profile ? 'Account' : 'Team')

@section('content')
<form method="POST" x-data="ajaxForm" x-on:submit="submit" enctype="multipart/form-data"
      action="{{ $profile ? route('profile.update') : ($user->exists ? route('users.update', $user) : route('users.store')) }}">
    @csrf
    @if ($profile || $user->exists) @method('PUT') @endif
    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="name">Name <span class="text-danger">*</span></label>
                            <input class="form-control" id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="120">
                        </div>
                        @unless ($profile)
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="designation">Designation</label>
                                <input class="form-control" id="designation" name="designation" value="{{ old('designation', $user->designation) }}" maxlength="80" placeholder="Managing Director, Sales Executive">
                            </div>
                        @endunless
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="email" name="email" value="{{ old('email', $user->email) }}" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="phone">Phone</label>
                            <input type="tel" class="form-control" id="phone" name="phone" value="{{ old('phone', $user->phone) }}">
                        </div>
                        @unless ($profile)
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="role">Role</label>
                                <select id="role" name="role" class="form-select">
                                    @foreach (auth()->user()->grantableRoles() as $role)
                                        <option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>{{ $role->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="job_status">Job status</label>
                                <select id="job_status" name="job_status" class="form-select" aria-describedby="job_status-hint">
                                    <option value="working">Working</option>
                                    <option value="left" @selected(old('job_status', $user->left_on ? 'left' : 'working') === 'left')>Left the job</option>
                                </select>
                                <div class="form-hint" id="job_status-hint">Left the job: cannot sign in and cannot be picked for a new sale or install. Their past work keeps their name.</div>
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))>
                                    <span class="form-check-label">Can sign in</span>
                                </label>
                            </div>
                        @endunless
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="area">Working area</label>
                            <input class="form-control" id="area" name="area" value="{{ old('area', $user->area) }}" maxlength="120" placeholder="Dhaka north, Gazipur">
                        </div>
                        @unless ($profile)
                            <div class="col-12" x-data="engineerWork">
                                <div class="row">
                                    <div class="col-md-6 mb-3" data-engineer-only>
                                        <label class="form-label" for="engineer_type">Engineer type</label>
                                        <select class="form-select" id="engineer_type" name="engineer_type">
                                            <option value="">Not set</option>
                                            @foreach (\App\Enums\EngineerType::options() as $value => $label)
                                                <option value="{{ $value }}" @selected(old('engineer_type', $user->engineer_type?->value) === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <div class="form-hint">Full-time engineers cover {{ implode(', ', \App\Support\Districts::home()) }} and travel for big installs. Freelancers get installs in their own districts.</div>
                                    </div>
                                    <fieldset class="col-12 mb-3" data-freelance-only>
                                        <legend class="form-label">Districts this freelancer works in</legend>
                                        <div class="district-groups">
                                            @php $picked = old('service_districts', $user->service_districts ?? []); @endphp
                                            @foreach (\App\Support\Districts::byDivision() as $division => $districts)
                                                @php $ticked = array_values(array_intersect($districts, $picked)); @endphp
                                                <details class="district-group" @if ($ticked) open @endif>
                                                    <summary>
                                                        <span class="district-division">{{ $division }} division</span>
                                                        @if ($ticked)<span class="district-picked">{{ implode(', ', $ticked) }}</span>@endif
                                                        {!! icon('chevron-down') !!}
                                                    </summary>
                                                    <div class="district-list">
                                                        @foreach ($districts as $district)
                                                            <label class="form-check">
                                                                <input class="form-check-input" type="checkbox" name="service_districts[]" value="{{ $district }}" @checked(in_array($district, $picked, true))>
                                                                <span class="form-check-label">{{ $district }}</span>
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                </details>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                </div>
                            </div>
                        @endunless
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="bkash_number">bKash number</label>
                            <input type="tel" class="form-control" id="bkash_number" name="bkash_number" value="{{ old('bkash_number', $user->bkash_number) }}" inputmode="numeric" placeholder="01XXXXXXXXX">
                            <div class="form-hint">Approved install costs are paid here.</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="emergency_contact">Emergency contact</label>
                            <input class="form-control" id="emergency_contact" name="emergency_contact" value="{{ old('emergency_contact', $user->emergency_contact) }}" maxlength="60" placeholder="Name and phone">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="nid_number">NID number</label>
                            <input class="form-control" id="nid_number" name="nid_number" inputmode="numeric" autocomplete="off" placeholder="{{ filled($user->nid_number) ? 'Saved. Type to replace.' : '' }}">
                        </div>
                        <div class="col-md-8 mb-3">
                            <label class="form-label" for="address">Address</label>
                            <input class="form-control" id="address" name="address" value="{{ old('address', $user->address) }}" maxlength="500">
                        </div>
                        @unless ($profile)
                            <div class="col-md-4 mb-3">
                                <label class="form-label" for="joined_on">Joined on</label>
                                <input type="date" class="form-control" id="joined_on" name="joined_on" value="{{ old('joined_on', $user->joined_on?->toDateString()) }}" max="{{ today()->toDateString() }}">
                            </div>
                        @endunless
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="avatar">Photo</label>
                            <input type="file" id="avatar" name="avatar" class="form-control" accept="image/jpeg,image/png,image/webp">
                        </div>
                    </div>
                    <div class="form-section-title mt-2">{{ $user->exists ? 'Change password (leave blank to keep it)' : 'Password' }}</div>
                    <div class="row">
                        @if ($profile)
                            <div class="col-md-4 mb-3">
                                <label class="form-label" for="current_password">Current password</label>
                                <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password">
                            </div>
                        @endif
                        <div class="col-md-4 mb-3">
                            <label class="form-label" for="password">New password</label>
                            <input type="password" class="form-control" id="password" name="password" autocomplete="new-password" @required(! $user->exists)>
                            <div class="form-hint">At least 10 characters with upper and lower case letters and a number.</div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label" for="password_confirmation">Confirm password</label>
                            <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" autocomplete="new-password">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="sticky-actions mt-3">
        <button type="submit" class="btn btn-primary">{!! icon('check') !!} Save</button>
        @unless ($profile)<a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Cancel</a>@endunless
    </div>
</form>
@endsection
