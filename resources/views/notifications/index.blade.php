@extends('layouts.app')
@section('title', 'Notifications')
@section('pretitle', $unread ? $unread.' unread' : 'All read')
@section('actions')
    @if ($unread)
        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('notifications.read') }}">
            @csrf
            <button type="submit" class="btn btn-outline-secondary">{!! icon('check') !!} Mark all as read</button>
        </form>
    @endif
@endsection

@section('content')
@php
    $looks = [
        'offered' => ['briefcase', 'is-new'],
        'held' => ['calendar', 'is-new'],
        'assigned' => ['briefcase', 'is-good'],
        'accepted' => ['check-circle', 'is-good'],
        'declined' => ['x', 'is-bad'],
        'withdrawn' => ['x', 'is-quiet'],
        'removed' => ['x', 'is-quiet'],
        'reviewed' => ['star', 'is-good'],
        'pay_supplier' => ['truck', 'is-new'],
        'sale' => ['receipt', 'is-new'],
        'status' => ['refresh', 'is-new'],
        'payment' => ['wallet', 'is-good'],
        'push_on' => ['bell', 'is-quiet'],
        'devices' => ['package', 'is-good'],
    ];
@endphp
<div class="card notice-list">
    @forelse ($notices as $notice)
        @php [$iconName, $tone] = $looks[$notice->data['kind'] ?? ''] ?? ['bell', 'is-quiet']; @endphp
        <a href="{{ route('notifications.open', $notice->id) }}" class="notice-row {{ $notice->read_at ? '' : 'is-unread' }}">
            <span class="notice-icon {{ $tone }}" aria-hidden="true">{!! icon($iconName) !!}</span>
            <span class="notice-text">
                <span class="notice-title">{{ $notice->data['title'] ?? 'Update' }}</span>
                @if (filled($notice->data['body'] ?? null))<span class="notice-body">{{ $notice->data['body'] }}</span>@endif
                <span class="notice-time">{{ dhaka_time($notice->created_at) }} · {{ $notice->created_at->diffForHumans() }}</span>
            </span>
            @unless ($notice->read_at)<span class="notice-dot"><span class="visually-hidden">Unread</span></span>@endunless
        </a>
    @empty
        <div class="empty">{!! icon('bell') !!}<div>No notifications yet. Installs offered to you, and answers to installs you offered, show up here.</div></div>
    @endforelse
    @if ($notices->hasPages())
        <div class="card-footer d-flex"><div class="ms-auto">{{ $notices->onEachSide(1)->links() }}</div></div>
    @endif
</div>
@endsection
