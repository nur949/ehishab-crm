{{-- The month's report cards, what people ask for first. Needs $period, $kpis and $statusMix. --}}
@php
    $cardStatus = \App\Enums\DealStatus::class;
    $cardMonth = $period->query();
    $cardName = $period->name();
    $span = $period->isRange ? 'in these dates' : 'this month';
    $soldAs = fn ($s) => (int) ($statusMix[$s->value] ?? 0);
    $listAs = fn ($s) => route('deals.index', $cardMonth + ['status' => $s->value]);
    $installedOfSold = $soldAs($cardStatus::Installed);
    $installRate = $kpis['sales'] ? round($installedOfSold / $kpis['sales'] * 100) : 0;
    $seesMoney = ! auth()->user()->isEngineer();
    // Only the dashboard passes $before; Reports shows the month alone.
    $was = fn (string $key) => isset($before) ? ($before['kpis'][$key] ?? null) : null;
    $wasLabel = isset($before) ? $before['label'] : null;
@endphp
<h2 class="section-h">{{ $cardName }} report</h2>
<div class="kpis mb-4" x-data="countUp">
    <x-kpi label="Sales" :value="number_format($kpis['sales'])" :count="$kpis['sales']" :was="$was('sales')" :was-label="$wasLabel" :hint="'Sold '.$span.', all statuses'" icon="receipt" tone="green" :href="route('deals.index', $cardMonth)" />
    <x-kpi label="Installed" :value="number_format($kpis['installed'])" :count="$kpis['installed']" :was="$was('installed')" :was-label="$wasLabel" :hint="$installedOfSold.' of them sold '.$span" icon="check-circle" tone="aqua" :href="route('deals.index', ['installed' => $period->key()])" />
    <x-kpi label="Cancelled" :value="number_format($soldAs($cardStatus::Cancelled))" :count="$soldAs($cardStatus::Cancelled)" :hint="'Sold '.$span.', then cancelled'" icon="x" tone="maroon" :href="$listAs($cardStatus::Cancelled)" />
    @if ($seesMoney)
        <x-kpi label="Due" :value="money($kpis['due'])" :count="$kpis['due']" money :hint="'Still owed on sales '.$span" icon="coins" tone="orange" :href="route('deals.index', $cardMonth + ['due' => 1])" />
    @endif
    <x-kpi label="Pending install" :value="number_format($soldAs($cardStatus::Pending))" :count="$soldAs($cardStatus::Pending)" hint="Waiting for a date" icon="clock" tone="yellow" :href="$listAs($cardStatus::Pending)" />
    <x-kpi label="On hold" :value="number_format($soldAs($cardStatus::OnHold))" :count="$soldAs($cardStatus::OnHold)" hint="Paused by the client" icon="pause" tone="orange" :href="$listAs($cardStatus::OnHold)" />
    <x-kpi label="Scheduled" :value="number_format($soldAs($cardStatus::Scheduled))" :count="$soldAs($cardStatus::Scheduled)" hint="Install date set" icon="calendar" tone="violet" :href="$listAs($cardStatus::Scheduled)" />
    <x-kpi label="Ongoing" :value="number_format($soldAs($cardStatus::InProgress))" :count="$soldAs($cardStatus::InProgress)" hint="Installing now" icon="wrench" tone="blue" :href="$listAs($cardStatus::InProgress)" />
    @if ($seesMoney)
        <x-kpi label="Sale value" :value="money($kpis['revenue'])" :count="$kpis['revenue']" money :was="$was('revenue')" :was-label="$wasLabel" hint="Software and devices" icon="chart" tone="blue" :href="route('deals.index', $cardMonth)" />
        <x-kpi label="Collected" :value="money($kpis['collected'])" :count="$kpis['collected']" money :was="$was('collected')" :was-label="$wasLabel" hint="Advance and later payments" icon="wallet" tone="aqua" />
    @endif
    <x-kpi label="Install rate" :value="$installedOfSold.' / '.$kpis['sales']" :hint="$installRate.'% of sales '.$span.' installed'" icon="target" tone="green" :meter="$installRate" />
</div>
