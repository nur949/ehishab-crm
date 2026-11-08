@extends('layouts.app')
@section('title', 'Settings')
@section('pretitle', $group['title'])

@section('content')
<div class="row row-cards">
    <div class="col-lg-3">
        <div class="card">
            <div class="list-group list-group-flush settings-nav p-2">
                @foreach ($groups as $key => $g)
                    <a href="{{ route('settings', $key) }}" class="list-group-item list-group-item-action {{ $key === $current ? 'active' : '' }}">{!! icon($g['icon']) !!} {{ $g['title'] }}</a>
                @endforeach
            </div>
        </div>
    </div>
    <div class="col-lg-9">
        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('settings.update', $current) }}" enctype="multipart/form-data">
            @csrf @method('PUT')

            @if (isset($group['fields']))
                <div class="card">
                    <div class="card-body">
                        @foreach ($group['fields'] as $name => $field)
                            @include('partials.field', ['name' => $name, 'field' => $field, 'value' => $values[$name] ?? ($field['default'] ?? null)])
                        @endforeach
                    </div>
                </div>
            @else
                <div class="accordion" id="settings-sections">
                    @foreach ($group['sections'] as $sKey => $section)
                        <div class="card mb-2">
                            <div class="card-header" role="button" data-bs-toggle="collapse" data-bs-target="#sec-{{ $sKey }}">
                                <h3 class="card-title d-flex align-items-center gap-2 w-100">
                                    {{ $section['label'] }}
                                    <span class="ms-auto text-secondary">{!! icon('chevron-down') !!}</span>
                                </h3>
                            </div>
                            <div id="sec-{{ $sKey }}" class="collapse {{ $loop->first ? 'show' : '' }}">
                                <div class="card-body">
                                    @foreach ($section['fields'] as $name => $field)
                                        @include('partials.field', ['name' => $name, 'field' => $field, 'value' => $values[$name] ?? ($field['default'] ?? null)])
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="sticky-actions mt-3">
                <button class="btn btn-primary">{!! icon('check') !!} Save {{ strtolower($group['title']) }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
