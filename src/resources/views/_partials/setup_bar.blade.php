{{-- What every number on the page assumes, with the way to change it. --}}
@php
    $facilityText = $facility['found']
        ? $facility['name'] . ($facility['system_name'] ? ' in ' . $facility['system_name'] : '')
        : 'No facility (no structure or rig bonus)';
    $corpCount = count($setup['corporation_divisions']);
    $stockParts = array_filter([
        $setup['count_personal'] ? 'your hangars' : null,
        $corpCount ? $corpCount . ' corporation ' . ($corpCount === 1 ? 'hangar set' : 'hangar sets') : null,
    ]);
    $stockText = $stockParts ? implode(' and ', $stockParts) : 'nothing';
    if ($stockParts && $setup['stock_in_system_only'] && $facility['system_name']) {
        $stockText .= ' in ' . $facility['system_name'] . ' only';
    } elseif ($stockParts && $setup['stock_in_system_only']) {
        $stockText .= ' everywhere, since there\'s no facility to limit it to';
    }
@endphp
<div class="im-setup-bar">
    <span><i class="fas fa-industry mr-1"></i><strong>Facility:</strong> {{ $facilityText }}</span>
    @isset($bonus)
        @if($facility['found'])
            <span><strong>On this item:</strong> {{ \IndustryManager\Helpers\Format::percent((1 - $bonus['material']) * 100) }}% less material, {{ \IndustryManager\Helpers\Format::percent((1 - $bonus['time']) * 100) }}% less time</span>
        @endif
    @endisset
    <span><i class="fas fa-user mr-1"></i><strong>Skills:</strong> {{ $characterName ?? 'none (no character)' }}</span>
    <span><strong>Components:</strong> ME {{ $setup['component_me'] }} / TE {{ $setup['component_te'] }}</span>
    <span><i class="fas fa-boxes mr-1"></i><strong>Stock:</strong> {{ $stockText }}</span>
    <a href="{{ route('industry-manager.setup') }}" class="im-mini-btn"><i class="fas fa-sliders-h"></i> Change setup</a>
</div>
