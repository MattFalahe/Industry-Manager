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
                        Every blueprint you can use, ranked by what one job slot earns in a day from it. Each one is costed at its own ME and TE,
                        with every part built or bought the way the calculator would choose, at {{ $market['name'] }}, your facility and your skills.
                        Sales tax and broker fee are taken off; job fees aren't counted yet.
                    </p>
                    <p class="im-text-muted">
                        A day never counts more units than your copies have runs for, or than {{ $sellingToBuyOrders ? 'the buy orders at the market want' : 'the market has listed' }}.
                        A T2 or T3 copy's cost includes what inventing it takes, with your skills and failed attempts; the calculator leaves that out.
                        What you paid for a copy from a drop, a loyalty store or a trade isn't known, so those are marked.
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
                    @if(empty($rows))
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
                                        <th class="text-right">Units a day</th>
                                        <th class="text-right">Profit a day</th>
                                        <th class="text-right">Sell orders</th>
                                        <th class="text-right">Action</th>
                                    </tr>
                                </thead>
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
        if (!$.fn.DataTable || !document.getElementById('im-opportunities-table')) {
            return;
        }

        // blueprint id, name, ME, TE, copy runs left, copy's origin, cost, invention's part of it,
        // price, profit, return, units a day, what limits them, profit a day, sell orders
        var rows = @json($rows);
        var calculator = @json(route('industry-manager.calculator'));
        var limits = {
            copy: 'all its copies have left',
            market: @json($sellingToBuyOrders ? 'all the buy orders take' : 'as many as are listed')
        };
        var text = $.fn.dataTable.render.text().display;
        var figure = function (n, digits) {
            return n.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
        };
        // The same shortening as the rest of the plugin: 1.25B, 340.50M, 12.30K.
        var isk = function (n) {
            var size = Math.abs(n), sign = n < 0 ? '-' : '';
            var units = [[1e12, 'T'], [1e9, 'B'], [1e6, 'M'], [1e3, 'K']];
            for (var i = 0; i < units.length; i++) {
                if (size >= units[i][0]) { return sign + figure(size / units[i][0], 2) + units[i][1]; }
            }
            return sign + figure(size, 2);
        };
        var money = function (n, type) {
            if (type !== 'display') { return n === null ? -1e18 : n; }
            return n === null ? '' : isk(n);
        };
        var gain = function (n, type) {
            return type === 'display' && n !== null ? '<span class="' + (n >= 0 ? 'im-num-profit' : 'im-num-loss') + '">' + isk(n) + '</span>' : money(n, type);
        };
        var note = function (words) { return '<span class="im-text-muted im-step-meta">' + words + '</span>'; };

        $('#im-opportunities-table').DataTable({
            data: rows,
            deferRender: true,
            order: [[7, 'desc']],
            pageLength: 25,
            columns: [
                {
                    data: 1,
                    render: function (name, type, row) {
                        if (type !== 'display') { return name; }
                        return '<span class="im-bp-name">' + text(name) + '</span>'
                            + (row[4] === null ? '' : ' <span class="im-badge im-badge-bpc">copy, ' + figure(row[4], 0) + (row[4] === 1 ? ' run' : ' runs') + '</span>')
                            + (row[5] === 'unknown' ? ' <span class="im-badge im-status-paused">copy\'s own cost not counted</span>' : '');
                    }
                },
                { data: 2, className: 'text-center text-nowrap', render: function (me, type, row) { return type === 'display' ? me + ' / ' + row[3] : me * 100 + row[3]; } },
                {
                    data: 6,
                    className: 'text-right',
                    render: function (cost, type, row) {
                        return type === 'display' && row[7] !== null ? isk(cost) + note(isk(row[7]) + ' of it invention') : money(cost, type);
                    }
                },
                { data: 8, className: 'text-right', render: money },
                { data: 9, className: 'text-right', render: gain },
                { data: 10, className: 'text-right', render: function (n, type) { return type === 'display' ? (n === null ? '' : figure(n, 1) + '%') : (n === null ? -1e18 : n); } },
                {
                    data: 11,
                    className: 'text-right',
                    render: function (n, type, row) {
                        if (type !== 'display') { return n === null ? -1 : n; }
                        return n === null ? '' : figure(n, n < 100 && n % 1 !== 0 ? 1 : 0) + (row[12] ? note(limits[row[12]]) : '');
                    }
                },
                { data: 13, className: 'text-right', render: gain },
                { data: 14, className: 'text-right', render: function (n, type) { return type === 'display' ? figure(n, 0) : n; } },
                {
                    data: 0,
                    className: 'text-right',
                    orderable: false,
                    searchable: false,
                    render: function (id, type, row) {
                        return '<a href="' + calculator + '?bp=' + id + '&amp;me=' + row[2] + '&amp;te=' + row[3] + '&amp;runs=1" class="btn btn-sm btn-im-primary"><i class="fas fa-calculator mr-1"></i> Calculate</a>';
                    }
                }
            ]
        });
    });
</script>
@endpush
