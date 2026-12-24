@php
    $L = $pricing['ledger'];
    $T = $pricing['taxes'];
    $plans = [
        'This plan' => $L,
        'Every part built' => $pricing['build_all'],
        'Every part bought' => $pricing['buy_all'],
    ];
    // Only plans with every price known can be compared, and equal ones have no winner.
    $comparable = collect($plans)->filter(fn ($p) => $p && $p['complete']);
    $cheapest = $comparable->max('cost') - $comparable->min('cost') >= 0.005 ? $comparable->min('cost') : null;
    $feeUnknown = $T['broker'] === null && ($T['buy_orders'] || $T['sell_order']);
    $unknown = $L['unpriced'] === [] && $feeUnknown ? 'fee unknown' : 'no price';
    $profitClass = $L['profit'] === null ? '' : ($L['profit'] >= 0 ? 'im-num-profit' : 'im-num-loss');
    $sidesLabel = ['sell' => 'sell orders', 'buy' => 'buy orders', 'split' => 'halfway between buy and sell orders'];
    $taxNote = $pricing['tax_character']
        ? 'Accounting ' . $pricing['accounting'] . ' on ' . $pricing['tax_character']
        : 'no character, so no skills';
    $brokerNote = $setup['broker_fee'] !== null
        ? 'as set on the Setup page'
        : 'Broker Relations ' . $pricing['broker_relations'];
@endphp

<div class="card card-dark">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h4 class="card-title mb-0"><i class="fas fa-balance-scale mr-2"></i> Cost and Profit</h4>
        <span class="im-text-muted im-price-source">
            {{ $pricing['market']['name'] . ($pricing['updated'] ? ', prices from' : '') }}
            @if($pricing['updated'])
                <span title="{{ $pricing['updated'] }}">{{ \Illuminate\Support\Carbon::parse($pricing['updated'])->diffForHumans() }}</span>
            @endif
        </span>
    </div>
    <div class="card-body">
        <div class="im-result-grid">
            <div class="im-result-stat">
                <div class="im-result-label">Cost</div>
                <div class="im-result-value">{{ $isk($L['cost']) }}</div>
                @if($L['complete'])
                    <div class="im-result-sub im-text-muted">{{ $isk($L['cost_per_unit']) }} a unit</div>
                @elseif($L['unpriced'] !== [])
                    <div class="im-result-sub im-text-warning">leaves out {{ count($L['unpriced']) }} without a price</div>
                @else
                    <div class="im-result-sub im-text-warning">without the broker fee</div>
                @endif
            </div>
            <div class="im-result-stat">
                <div class="im-result-label">Sells for</div>
                <div class="im-result-value">{{ $L['net'] === null && $L['gross'] !== null ? 'fee unknown' : $isk($L['net']) }}</div>
                <div class="im-result-sub im-text-muted">
                    @if($L['gross'] === null)
                        No price at {{ $pricing['market']['name'] }}
                    @else
                        after taxes, at {{ $sidesLabel[$setup['product_price']] }}
                    @endif
                </div>
            </div>
            <div class="im-result-stat">
                <div class="im-result-label">Profit</div>
                <div class="im-result-value {{ $profitClass }}">{{ $L['profit'] === null ? $unknown : $isk($L['profit']) }}</div>
                <div class="im-result-sub im-text-muted">{{ $L['margin'] !== null ? $pct($L['margin']) . ' on cost' : '' }}</div>
            </div>
            <div class="im-result-stat">
                <div class="im-result-label">Profit per slot-day</div>
                <div class="im-result-value">{{ $L['profit_per_slot_day'] === null ? $unknown : $isk($L['profit_per_slot_day']) }}</div>
                <div class="im-result-sub im-text-muted">{{ number_format($L['slot_days'], 1) }} slot-days in all</div>
            </div>
            <div class="im-result-stat">
                <div class="im-result-label">Break-even</div>
                <div class="im-result-value">{{ $L['break_even'] === null ? $unknown : $isk($L['break_even']) }}</div>
                <div class="im-result-sub im-text-muted">a unit, after taxes</div>
            </div>
            <div class="im-result-stat">
                <div class="im-result-label">Still to buy</div>
                <div class="im-result-value">{{ $isk($pricing['cash']['isk']) }}</div>
                @if($pricing['cash']['unpriced'] > 0)
                    <div class="im-result-sub im-text-warning">leaves out {{ $pricing['cash']['unpriced'] }} without a price</div>
                @else
                    <div class="im-result-sub im-text-muted">what hangars and jobs don't cover</div>
                @endif
            </div>
        </div>

        <div class="row mt-3">
            <div class="col-lg-6">
                <table class="table im-table im-table-compact">
                    <tbody>
                        <tr>
                            <td>Materials, at {{ $sidesLabel[$setup['material_price']] }}</td>
                            <td class="text-right">{{ $isk($L['materials']) }}</td>
                        </tr>
                        @if($T['buy_orders'])
                            <tr>
                                <td>Broker fee on the buy orders{{ $T['broker'] !== null ? ', ' . $pct($T['broker']) : '' }}</td>
                                <td class="text-right">{{ $L['buy_fee'] === null ? 'unknown' : $isk($L['buy_fee']) }}</td>
                            </tr>
                        @endif
                        @if($L['spare'] > 0)
                            <tr>
                                <td>Spare parts whole runs leave over</td>
                                <td class="text-right">-{{ $isk($L['spare']) }}</td>
                            </tr>
                        @endif
                        <tr class="im-row-total">
                            <td>{{ $L['complete'] ? 'Cost' : 'Cost, as far as it\'s known' }}</td>
                            <td class="text-right">{{ $isk($L['cost']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="col-lg-6">
                <table class="table im-table im-table-compact">
                    <tbody>
                        <tr>
                            <td>{{ number_format($L['quantity']) }} at {{ $isk($pricing['product_price']) }}</td>
                            <td class="text-right">{{ $isk($L['gross']) }}</td>
                        </tr>
                        <tr>
                            <td>Sales tax, {{ $pct($T['sales']) }} ({{ $taxNote }})</td>
                            <td class="text-right">{{ $L['sales_tax'] === null ? '' : '-' . $isk($L['sales_tax']) }}</td>
                        </tr>
                        @if($T['sell_order'])
                            <tr>
                                <td>Broker fee on the sell order{{ $T['broker'] !== null ? ', ' . $pct($T['broker']) . ' (' . $brokerNote . ')' : '' }}</td>
                                <td class="text-right">{{ $L['sell_fee'] === null ? 'unknown' : '-' . $isk($L['sell_fee']) }}</td>
                            </tr>
                        @endif
                        <tr class="im-row-total">
                            <td>Profit</td>
                            <td class="text-right {{ $profitClass }}">{{ $L['profit'] === null ? $unknown : $isk($L['profit']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <h5 class="im-subhead">Buy or build</h5>
        <p class="im-text-muted">Each part is built unless buying it is cheaper. Below, the same build with every part built, and with every part bought. The Build Steps and Materials lists let you switch any part.</p>
        <table class="table im-table im-table-compact">
            <thead>
                <tr>
                    <th>Plan</th>
                    <th class="text-right">Cost</th>
                    <th class="text-right">Profit</th>
                    <th class="text-right">Slot-days</th>
                </tr>
            </thead>
            <tbody>
                @foreach($plans as $label => $p)
                    @if($p)
                        <tr>
                            <td>
                                {{ $label }}
                                @if($p['complete'] && $cheapest !== null && abs($p['cost'] - $cheapest) < 0.005)
                                    <span class="im-badge im-step-ready">Cheapest</span>
                                @endif
                            </td>
                            <td class="text-right">
                                {{ $isk($p['cost']) }}
                                @if($p['unpriced'] !== [])
                                    <span class="im-text-warning im-step-meta">leaves out {{ count($p['unpriced']) }} without a price</span>
                                @endif
                            </td>
                            <td class="text-right">{{ $p['profit'] === null ? ($p['unpriced'] === [] && $feeUnknown ? 'fee unknown' : 'no price') : $isk($p['profit']) }}</td>
                            <td class="text-right">{{ number_format($p['slot_days'], 1) }}</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>

        @if(!empty($overrides))
            <p class="mb-2"><a href="{{ request()->fullUrlWithQuery(['buy' => null, 'build' => null, 'chosen_for' => null]) }}">Undo your buy and build choices</a></p>
        @endif

        @if($L['unpriced'] !== [])
            <p class="im-text-warning mb-1">
                <i class="fas fa-exclamation-triangle mr-1"></i>
                {{ $pricing['market']['name'] }} has no price for {{ implode(', ', array_slice($L['unpriced'], 0, 8)) }}{{ count($L['unpriced']) > 8 ? ' and ' . (count($L['unpriced']) - 8) . ' more' : '' }}, so the cost leaves them out and there's no profit to show yet.
                Manager Core is asked for them, so a fresh price may follow.
            </p>
        @endif
        @if($feeUnknown)
            <p class="im-text-warning mb-1">
                <i class="fas fa-exclamation-triangle mr-1"></i>
                {{ $pricing['market']['name'] }} is a player structure, whose owner sets the broker fee. Add it on the <a href="{{ route('industry-manager.setup') }}">Setup</a> page to see profit.
            </p>
        @endif
        <p class="im-text-muted mb-0"><i class="fas fa-info-circle mr-1"></i> Job install fees aren't counted yet.</p>
    </div>
</div>
