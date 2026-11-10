{{--
    One stat tile. Colour lives on the stripe and the icon, never on the number.
    count = the plain number the value counts up to (countUp in ui.js); money = format it as Tk.
    meter = 0..100 draws a progress bar under the value instead of a hint.
    was + wasLabel = the same figure for an earlier stretch; draws "+3 vs 1-10 Oct" under the value.
--}}
@props(['label', 'value' => null, 'hint' => null, 'icon' => null, 'tone' => 'green', 'href' => null, 'count' => null, 'money' => false, 'meter' => null, 'was' => null, 'wasLabel' => null])
<div {{ $attributes->class(['kpi', 'tone-'.$tone, 'is-link' => $href]) }}>
    @if ($href)<a href="{{ $href }}" class="kpi-in">@else<div class="kpi-in">@endif
        <div class="kpi-top">
            <span class="label">{{ $label }}</span>
            @if ($icon)<span class="kpi-icon" aria-hidden="true">{!! icon($icon) !!}</span>@endif
        </div>
        @if (! is_null($value))
            <div class="value" @if (! is_null($count)) data-count="{{ (float) $count }}" @if ($money) data-format="money" @endif @endif>{{ $value }}</div>
        @endif
        @if (! is_null($was) && ! is_null($count))
            @php $change = (float) $count - (float) $was; @endphp
            <div class="kpi-delta {{ $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat') }}">
                <span>{{ $change > 0 ? '+' : ($change < 0 ? '-' : '') }}{{ $money ? money(abs($change)) : number_format(abs($change)) }}</span> vs {{ $wasLabel }}
            </div>
        @endif
        @if (! is_null($meter))
            <div class="kpi-meter" role="presentation"><span style="width: {{ max(0, min(100, round($meter))) }}%"></span></div>
        @endif
        @if ($hint || $slot->isNotEmpty())
            <div class="hint">{{ $hint }}{{ $slot }}</div>
        @endif
    @if ($href)</a>@else</div>@endif
</div>
