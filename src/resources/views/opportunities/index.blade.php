@extends('web::layouts.grids.12')

@section('title', 'What to Build | Industry Manager')
@section('page_header', 'What to Build')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
@endpush

@section('full')
@php
    $isk = fn ($v) => $v === null ? 'no price' : \IndustryManager\Helpers\Format::isk((float) $v);
    $calcUrl = fn ($row) => route('industry-manager.calculator', ['bp' => $row['blueprint_type_id'], 'me' => $row['me'], 'te' => $row['te'], 'runs' => 1]);
@endphp
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        @unless($sdeReady)
            @include('industry-manager::_partials.sde_notice')
        @endunless

        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-chart-line mr-2"></i> What to Build</h3>
            </div>
            <div class="card-body">
                @if(!$pricesAvailable)
                    <p class="im-text-muted mb-0">This page ranks your blueprints by what building from them earns. It needs prices, which come from Manager Core: install it to use this page.</p>
                @elseif(!$market)
                    <p class="im-text-muted mb-0">Enable a market in Manager Core, then pick it on the <a href="{{ route('industry-manager.setup') }}">Production Setup</a> page.</p>
                @else
                    <p class="im-text-muted">
                        Every blueprint you can use, ranked by profit a day of its job slot. Each one is costed at its best ME and TE,
                        with every part built or bought the way the calculator would choose, at {{ $market['name'] }}, your facility and your skills.
                        Sales tax and broker fee are taken off; job fees aren't counted yet.
                    </p>
                    <form method="GET" action="{{ route('industry-manager.opportunities') }}" class="form-inline">
                        <label class="mr-2" for="im-orders">Only rank products with at least</label>
                        <input type="number" id="im-orders" name="orders" class="form-control form-control-sm mr-2" style="width: 5rem" min="0" max="1000" value="{{ $minimumOrders }}">
                        <span class="mr-2">sell orders</span>
                        <button type="submit" class="btn btn-sm btn-im-primary">Apply</button>
                    </form>
                    @if($result && $result['keep'] === null)
                        <div class="alert alert-warning mt-3 mb-0">
                            {{ $market['name'] }} is a structure, and its broker fee isn't known. Enter it on the <a href="{{ route('industry-manager.setup') }}">Production Setup</a> page to see profit.
                        </div>
                    @endif
                @endif
            </div>
        </div>

        @if($result && $result['keep'] !== null)
            <div class="card card-dark">
                <div class="card-header">
                    <h4 class="card-title mb-0"><i class="fas fa-list-ol mr-2"></i> Ranked</h4>
                </div>
                <div class="card-body">
                    @if(empty($result['ranked']))
                        <p class="im-text-muted mb-0">Nothing to rank yet. Blueprints show here once their product and materials have prices; Manager Core fetches any that are missing, so check back in a few minutes.</p>
                    @else
                        <div class="table-responsive">
                            <table id="im-opportunities-table" class="table im-table" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Blueprint</th>
                                        <th class="text-center">ME / TE</th>
                                        <th class="text-right">Cost a unit</th>
                                        <th class="text-right">Sells for</th>
                                        <th class="text-right">Profit a unit</th>
                                        <th class="text-right">Return</th>
                                        <th class="text-right">Profit a day</th>
                                        <th class="text-right">Sell orders</th>
                                        <th class="text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($result['ranked'] as $r)
                                        <tr>
                                            <td>
                                                <span class="im-bp-name">{{ $r['blueprint'] }}</span>
                                                @unless($r['bpo'])
                                                    <span class="im-badge">copy</span>
                                                @endunless
                                            </td>
                                            <td class="text-center">{{ $r['me'] }} / {{ $r['te'] }}</td>
                                            <td class="text-right" data-order="{{ $r['cost'] }}">{{ $isk($r['cost']) }}</td>
                                            <td class="text-right" data-order="{{ $r['price'] }}">{{ $isk($r['price']) }}</td>
                                            <td class="text-right {{ $r['profit'] >= 0 ? 'im-num-profit' : 'im-num-loss' }}" data-order="{{ $r['profit'] }}">{{ $isk($r['profit']) }}</td>
                                            <td class="text-right" data-order="{{ $r['roi'] ?? -1e18 }}">{{ $r['roi'] === null ? '' : number_format($r['roi'], 1) . '%' }}</td>
                                            <td class="text-right {{ $r['per_day'] >= 0 ? 'im-num-profit' : 'im-num-loss' }}" data-order="{{ $r['per_day'] ?? -1e18 }}">{{ $isk($r['per_day']) }}</td>
                                            <td class="text-right">{{ number_format((int) $r['orders']) }}</td>
                                            <td class="text-right">
                                                <a href="{{ $calcUrl($r) }}" class="btn btn-sm btn-im-primary"><i class="fas fa-calculator mr-1"></i> Calculate</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="im-text-muted mt-2 mb-0">
                            <i class="fas fa-info-circle mr-1"></i>
                            Profit a day counts the final job's slot only, not the slots that build its parts. Open one in the calculator for the full plan.
                        </p>
                    @endif
                </div>
            </div>

            @if(!empty($result['thin']))
                <div class="card card-dark">
                    <div class="card-header">
                        <h4 class="card-title mb-0"><i class="fas fa-exclamation-triangle mr-2"></i> Thin markets</h4>
                    </div>
                    <div class="card-body">
                        <p class="im-text-muted">
                            {{ count($result['thin']) }} {{ count($result['thin']) === 1 ? 'product has' : 'products have' }} fewer than {{ $minimumOrders }} sell orders at {{ $market['name'] }}, so their price may say little about what they'd sell for.
                            <a href="{{ request()->fullUrlWithQuery(['orders' => 0]) }}">Rank them anyway</a>
                        </p>
                        <div class="im-picker-grid">
                            @foreach(collect($result['thin'])->sortByDesc('per_day')->take(60) as $r)
                                <a href="{{ $calcUrl($r) }}" class="im-picker-item">
                                    <span class="im-picker-name">{{ $r['blueprint'] }}</span>
                                    <span class="im-picker-meta">{{ number_format((int) $r['orders']) }} {{ (int) $r['orders'] === 1 ? 'order' : 'orders' }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            @if(!empty($result['unpriced']))
                <div class="card card-dark">
                    <div class="card-header">
                        <h4 class="card-title mb-0"><i class="fas fa-question-circle mr-2"></i> Not priced yet</h4>
                    </div>
                    <div class="card-body">
                        <p class="im-text-muted mb-0">
                            {{ count($result['unpriced']) }} {{ count($result['unpriced']) === 1 ? 'blueprint is' : 'blueprints are' }} missing a price for the product or a material at {{ $market['name'] }}.
                            Manager Core has been asked for them, so most fill in within a few minutes. Items nobody sells there stay unpriced.
                        </p>
                    </div>
                </div>
            @endif
        @endif

    </div>
</div>
@stop

@push('javascript')
<script>
    $(function () {
        if ($.fn.DataTable && document.getElementById('im-opportunities-table')) {
            $('#im-opportunities-table').DataTable({ order: [[6, 'desc']], pageLength: 25, columnDefs: [{ orderable: false, targets: [8] }] });
        }
    });
</script>
@endpush
