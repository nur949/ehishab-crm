{{--
    Twelve months of bars with a tip per month and the same numbers as a table.
    $rows: list of ['key', 'label', 'year', ...values]; $series: [key => name], one or two,
    painted with --series-1 then --series-2; $current: the month key to mark;
    $columns: extra table-only columns [key => [name, 'money'|'number']]; $label: what the chart shows.
--}}
@php
    $columns ??= [];
    $keys = array_keys($series);
    $max = max(1, collect($rows)->max(fn ($row) => max(array_map(fn ($key) => $row[$key], $keys))));
@endphp
<div class="chart" role="group" aria-label="{{ $label }}. Exact numbers are in the table below.">
    @foreach ($rows as $row)
        @php $tip = $row['label'].' '.$row['year'].': '.collect($series)->map(fn ($name, $key) => $row[$key].' '.\Illuminate\Support\Str::lower($name))->implode(', '); @endphp
        <div class="col" tabindex="0" role="img" aria-label="{{ $tip }}" style="--i: {{ $loop->index }}">
            @foreach ($keys as $i => $key)
                <span class="bar s{{ $i + 1 }}" style="height: {{ round($row[$key] / $max * 100, 1) }}%"></span>
            @endforeach
            <span class="tip" aria-hidden="true">{{ $tip }}</span>
        </div>
    @endforeach
</div>
<div class="chart-axis" aria-hidden="true">
    @foreach ($rows as $row)
        <span class="{{ $row['key'] === $current ? 'cur' : '' }}">{{ $row['label'] }}</span>
    @endforeach
</div>
<details class="mt-3">
    <summary class="small text-secondary">Show as table</summary>
    <div class="table-responsive mt-2">
        <table class="table table-sm mb-0">
            <thead>
            <tr>
                <th>Month</th>
                @foreach ($series as $name)<th class="num">{{ $name }}</th>@endforeach
                @foreach ($columns as [$name])<th class="num">{{ $name }}</th>@endforeach
            </tr>
            </thead>
            <tbody>
            @foreach (array_reverse($rows) as $row)
                <tr>
                    <td>{{ $row['label'] }} {{ $row['year'] }}</td>
                    @foreach ($keys as $key)<td class="num">{{ $row[$key] }}</td>@endforeach
                    @foreach ($columns as $key => [$name, $format])<td class="num">{{ $format === 'money' ? money($row[$key]) : $row[$key] }}</td>@endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</details>
