{{-- A date box that always shows its day in words: phones draw an empty native date input blank. ui.js keeps the text in step. --}}
@props(['name', 'value' => null, 'placeholder' => 'Pick a day', 'id' => null])
@php
    $day = $value ? \Illuminate\Support\Carbon::parse($value) : null;
    $id ??= 'date-'.$name;
@endphp
<label {{ $attributes->only('class')->class(['date-pick form-control']) }} for="{{ $id }}" data-empty="{{ $placeholder }}">
    {!! icon('calendar') !!}
    <span>{{ $day ? $day->format('d M Y') : $placeholder }}</span>
    <input type="date" id="{{ $id }}" name="{{ $name }}" value="{{ $day?->toDateString() }}" aria-label="{{ $placeholder }}" {{ $attributes->except('class') }}>
</label>
