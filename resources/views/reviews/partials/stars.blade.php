<span class="star-row" role="img" aria-label="{{ $value }} / 5">@for ($i = 1; $i <= 5; $i++)<span class="{{ $i <= round($value) ? 'on' : '' }}">{!! icon('star') !!}</span>@endfor</span>
