@extends('web::layouts.grids.12')

@section('title', 'Reactions | Industry Manager')
@section('page_header', 'Reactions')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        @unless($sdeReady)
            @include('industry-manager::_partials.sde_notice')
        @endunless

        @if($sdeReady && $formula && !$recipe)
            <div class="alert alert-warning">
                No reaction formula found for type ID <code>{{ $formula }}</code>. Pick one from the list below.
            </div>
        @endif

        @if($recipe)
            <div class="card card-dark">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0"><i class="fas fa-atom mr-2"></i> {{ $productName ?? $recipe['blueprint_name'] }}</h3>
                    <a href="{{ route('industry-manager.reactions') }}" class="im-mini-btn"><i class="fas fa-arrow-left mr-1"></i> All formulas</a>
                </div>
                <div class="card-body">
                    <div class="im-result-grid mb-3">
                        <div class="im-result-stat">
                            <div class="im-result-label">Formula</div>
                            <div class="im-result-value">{{ $recipe['blueprint_name'] }}</div>
                        </div>
                        <div class="im-result-stat">
                            <div class="im-result-label">Output / cycle</div>
                            <div class="im-result-value">{{ number_format($recipe['product_quantity'] ?? 0) }}</div>
                        </div>
                        <div class="im-result-stat">
                            <div class="im-result-label">Cycle time</div>
                            <div class="im-result-value">{{ \IndustryManager\Helpers\Format::duration($recipe['time'] ?? 0) }}</div>
                        </div>
                    </div>

                    @php
                        $cycle = $cycles[$formula] ?? null;
                        $isk = fn ($v) => $v === null ? 'no price' : \IndustryManager\Helpers\Format::isk((float) $v);
                    @endphp
                    @if($cycle)
                        <div class="im-result-grid mb-3">
                            <div class="im-result-stat">
                                <div class="im-result-label">Cycle here</div>
                                <div class="im-result-value">{{ \IndustryManager\Helpers\Format::duration((int) round($cycle['seconds'])) }}</div>
                            </div>
                            @if($priced)
                                <div class="im-result-stat">
                                    <div class="im-result-label">Inputs a cycle</div>
                                    <div class="im-result-value">{{ $isk($cycle['input_cost']) }}</div>
                                </div>
                                <div class="im-result-stat">
                                    <div class="im-result-label">Output after tax</div>
                                    <div class="im-result-value">{{ $isk($cycle['output_value']) }}</div>
                                </div>
                                <div class="im-result-stat">
                                    <div class="im-result-label">Profit a day</div>
                                    <div class="im-result-value {{ $cycle['per_day'] === null ? '' : ($cycle['per_day'] >= 0 ? 'im-num-profit' : 'im-num-loss') }}">{{ $isk($cycle['per_day']) }}</div>
                                </div>
                            @endif
                        </div>
                    @endif

                    <h5 class="im-subhead">Inputs a cycle</h5>
                    <table class="table im-table im-table-compact">
                        <thead>
                            <tr>
                                <th>Material</th>
                                <th class="text-right">Base</th>
                                <th class="text-right">Here</th>
                                @if($priced)
                                    <th class="text-right">Price</th>
                                    <th class="text-right">Value</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recipe['materials'] as $i => $m)
                                @php $in = $cycle['inputs'][$i] ?? null; @endphp
                                <tr>
                                    <td>{{ $m['name'] }}</td>
                                    <td class="text-right">{{ number_format($m['base_quantity']) }}</td>
                                    <td class="text-right">{{ $in ? number_format($in['quantity'], 1) : '' }}</td>
                                    @if($priced)
                                        <td class="text-right">{{ $isk($in['price'] ?? null) }}</td>
                                        <td class="text-right">{{ $isk($in['value'] ?? null) }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if(isset($alchemy[(int) $recipe['product_type_id']]))
                        <h5 class="im-subhead">What the output refines into</h5>
                        <form method="GET" action="{{ route('industry-manager.reactions') }}" class="form-inline mb-2">
                            <input type="hidden" name="formula" value="{{ $formula }}">
                            <label class="mr-2" for="im-yield">Your reprocessing yield</label>
                            <input type="number" id="im-yield" name="yield" class="form-control form-control-sm mr-1" style="width: 6rem" min="0" max="100" step="0.1" value="{{ $yield }}">
                            <span class="mr-2">%</span>
                            <button type="submit" class="btn btn-sm btn-im-primary">Apply</button>
                        </form>
                        <table class="table im-table im-table-compact">
                            <thead>
                                <tr>
                                    <th>Material</th>
                                    <th class="text-right">A cycle</th>
                                    @if($priced)
                                        <th class="text-right">Price</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($cycle['refined'] ?? [] as $r)
                                    <tr>
                                        <td>{{ $r['name'] }}</td>
                                        <td class="text-right">{{ number_format($r['per_cycle'], 1) }}</td>
                                        @if($priced)
                                            <td class="text-right">{{ $isk($r['price']) }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="im-text-muted">Alchemy's unrefined output hardly trades, so it's valued as what it refines into. A structure refines at 50% before its rigs and your skills; enter the yield you get.</p>
                    @endif

                    @if(!empty($recipe['skills']))
                        <h5 class="im-subhead">Skills</h5>
                        <div>
                            @foreach($recipe['skills'] as $sk)
                                <span class="im-badge im-badge-skill">{{ $sk['name'] }} {{ $sk['level'] }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if($priced && ($orders[$formula] ?? 0) < $minimumOrders)
                        <p class="im-text-warning mt-2 mb-0">
                            <i class="fas fa-exclamation-triangle mr-1"></i>
                            {{ $market['name'] }} has only {{ $orders[$formula] }} {{ $orders[$formula] === 1 ? 'sell order' : 'sell orders' }} for what this makes, so its price may say little about what it would sell for.
                        </p>
                    @endif
                    <p class="im-text-muted mt-2">
                        <i class="fas fa-info-circle mr-1"></i>
                        Here is {{ $facility['name'] ?? 'your facility' }}, with its rigs and your skills, from your production setup. Quantities are a cycle's average; a job rounds its total up once.
                        @if($priced)
                            Inputs are bought and the output sold at {{ $market['name'] }}, after sales tax and broker fee. Job fees aren't counted.
                        @elseif(!$pricesAvailable)
                            With Manager Core installed, this page also shows what a cycle costs and earns.
                        @elseif($market && !$feesKnown)
                            {{ $market['name'] }} is a player structure, so profit shows once you enter its broker fee on the Production Setup page.
                        @endif
                    </p>
                </div>
            </div>
        @else
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-atom mr-2"></i> Reaction Formulas</h3>
                </div>
                <div class="card-body">
                    @if($formulas->isEmpty())
                        <p class="im-text-muted">No reaction formulas available. They arrive with the static data import (see the notice above if shown).</p>
                    @else
                        <p class="im-text-muted">
                            {{ number_format($formulas->count()) }} reaction formulas. Open one to see its inputs, output and cycle time.
                            @if($priced)
                                Profit uses {{ $market['name'] }} prices, your facility and your skills, and alchemy is valued as what it refines into at {{ rtrim(rtrim(number_format($yield, 1), '0'), '.') }}%.
                            @elseif($market && !$feesKnown)
                                {{ $market['name'] }} is a player structure, so profit shows once you enter its broker fee on the Production Setup page.
                            @endif
                        </p>
                        @if($priced)
                            <form method="GET" action="{{ route('industry-manager.reactions') }}" class="form-inline mb-3">
                                <input type="hidden" name="yield" value="{{ $yield }}">
                                <label class="mr-2" for="im-orders">Only rank outputs with at least</label>
                                <input type="number" id="im-orders" name="orders" class="form-control form-control-sm mr-2" style="width: 5rem" min="0" max="1000" value="{{ $minimumOrders }}">
                                <span class="mr-2">sell orders</span>
                                <button type="submit" class="btn btn-sm btn-im-primary">Apply</button>
                            </form>
                        @endif
                        <div class="table-responsive">
                            <table id="im-reactions-table" class="table im-table" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Output</th>
                                        <th>Formula</th>
                                        <th class="text-center">Output a cycle</th>
                                        @if($priced)
                                            <th class="text-right">Inputs a cycle</th>
                                            <th class="text-right">Profit a cycle</th>
                                            <th class="text-right">Profit a day</th>
                                            <th class="text-right">Sell orders</th>
                                        @endif
                                        <th class="text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($formulas as $f)
                                        <tr>
                                            <td><span class="im-bp-name">{{ $f['output_name'] }}</span></td>
                                            <td class="im-text-muted">{{ $f['formula_name'] }}</td>
                                            <td class="text-center">{{ number_format($f['output_qty']) }}</td>
                                            @if($priced)
                                                @php
                                                    $c = $cycles[$f['formula_type_id']] ?? null;
                                                    $sellOrders = $orders[$f['formula_type_id']] ?? 0;
                                                    $thin = $sellOrders < $minimumOrders;
                                                    // Thin markets sort after every real one, and before no price at all.
                                                    $rank = $c['per_day'] ?? null;
                                                    $rank = $rank === null ? -1e18 : ($thin ? $rank - 1e17 : $rank);
                                                @endphp
                                                <td class="text-right" data-order="{{ $c['input_cost'] ?? -1 }}">{{ $c && $c['input_cost'] !== null ? \IndustryManager\Helpers\Format::isk($c['input_cost']) : 'no price' }}</td>
                                                <td class="text-right" data-order="{{ $c['profit'] ?? -1e18 }}">{{ $c && $c['profit'] !== null ? \IndustryManager\Helpers\Format::isk($c['profit']) : 'no price' }}</td>
                                                <td class="text-right {{ $c && $c['per_day'] !== null ? ($c['per_day'] >= 0 ? 'im-num-profit' : 'im-num-loss') : '' }}" data-order="{{ $rank }}">{{ $c && $c['per_day'] !== null ? \IndustryManager\Helpers\Format::isk($c['per_day']) : 'no price' }}</td>
                                                <td class="text-right" data-order="{{ $sellOrders }}">
                                                    {{ number_format($sellOrders) }}
                                                    @if($thin)
                                                        <span class="im-text-warning im-step-meta">thin market</span>
                                                    @endif
                                                </td>
                                            @endif
                                            <td class="text-right">
                                                <a href="{{ route('industry-manager.reactions', ['formula' => $f['formula_type_id']]) }}" class="btn btn-sm btn-im-primary">
                                                    <i class="fas fa-vial mr-1"></i> View
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif

    </div>
</div>
@stop

@push('javascript')
<script>
    $(function () {
        if ($.fn.DataTable && document.getElementById('im-reactions-table')) {
            var priced = {{ $priced ? 'true' : 'false' }};
            $('#im-reactions-table').DataTable({
                order: priced ? [[5, 'desc']] : [[0, 'asc']],
                pageLength: 25,
                columnDefs: [{ orderable: false, targets: [priced ? 7 : 3] }]
            });
        }
    });
</script>
@endpush
