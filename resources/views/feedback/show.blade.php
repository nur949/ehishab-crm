@extends('layouts.app')
@section('title', $deal->customer->display_name)
@section('pretitle', 'Feedback, sale '.$deal->reference)
@section('actions')
    <a href="{{ route('feedback.index') }}" class="btn btn-outline-secondary">{!! icon('arrow-left') !!} Feedback</a>
    <a href="{{ route('deals.show', $deal) }}" class="btn btn-outline-secondary">{!! icon('receipt') !!} Open sale</a>
@endsection

@section('content')
@if ($review->submitted_at)
    @include('deals.partials.client-review', ['review' => $review, 'deal' => $deal])
@else
    @include('deals.partials.finish-install', ['review' => $review, 'deal' => $deal])
@endif
@endsection
