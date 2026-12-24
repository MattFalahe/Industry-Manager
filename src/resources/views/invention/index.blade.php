@extends('web::layouts.grids.12')

@section('title', 'Invention | Industry Manager')
@section('page_header', 'Invention')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        @unless($sdeReady)
            @include('industry-manager::_partials.sde_notice')
        @endunless

        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-flask mr-2"></i> Invention</h3>
            </div>
            <div class="card-body">
                <form method="GET" action="{{ route('industry-manager.invention') }}" class="im-calc-form">
                    <div class="form-row align-items-end">
                        <div class="form-group col-md-6">
                            <label>T1 Blueprint type ID</label>
                            <input type="number" name="bp" class="form-control" value="{{ $bp }}" placeholder="The T1 blueprint you invent from" required>
                            <small class="im-text-muted">Enter the <strong>T1 blueprint</strong> type ID (the source of the invention job), or pick one below.</small>
                        </div>
                        <div class="form-group col-md-3">
                            <button type="submit" class="btn btn-im-primary btn-block"><i class="fas fa-flask mr-1"></i> Look up</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        @if($sdeReady && $bp && !$data)
            <div class="alert alert-warning">
                No invention recipe found for blueprint type ID <code>{{ $bp }}</code>. Make sure it's a T1 blueprint that can be reverse-engineered/invented (most T1 ship/module BPs can).
            </div>
        @endif

        @if($data)
            <div class="row">
                <div class="col-lg-5">
                    {{-- Datacores + skills + time --}}
                    <div class="card card-dark">
                        <div class="card-header">
                            <h4 class="card-title mb-0"><i class="fas fa-vials mr-2"></i> {{ $data['t1_blueprint_name'] }}</h4>
                        </div>
                        <div class="card-body">
                            <div class="im-result-stat mb-3">
                                <div class="im-result-label">Base invention time</div>
                                <div class="im-result-value">{{ \IndustryManager\Helpers\Format::duration($data['time']) }}</div>
                            </div>

                            <h5 class="im-subhead">Datacores &amp; materials</h5>
                            @if(empty($data['datacores']))
                                <p class="im-text-muted">None listed.</p>
                            @else
                                <table class="table im-table im-table-compact">
                                    <tbody>
                                        @foreach($data['datacores'] as $dc)
                                            <tr>
                                                <td>{{ $dc['name'] }}</td>
                                                <td class="text-right">&times;{{ number_format($dc['quantity']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif

                            @if(!empty($data['skills']))
                                <h5 class="im-subhead">Skills</h5>
                                <div>
                                    @foreach($data['skills'] as $sk)
                                        <span class="im-badge im-badge-skill">{{ $sk['name'] }} {{ $sk['level'] }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    @foreach($data['outcomes'] as $i => $oc)
                        @php
                            $rows = $matrices[$i] ?? [];
                            $priced = collect($rows)->contains(fn ($r) => $r['total_per_unit'] !== null);
                            $best = collect($rows)->filter(fn ($r) => $r['profit_per_unit'] !== null)->sortByDesc('profit_per_unit')->first();
                            $isk = fn ($v) => $v === null ? 'no price' : \IndustryManager\Helpers\Format::isk((float) $v);
                        @endphp
                        <div class="card card-dark">
                            <div class="card-header">
                                <h4 class="card-title mb-0"><i class="fas fa-dice mr-2"></i> {{ $oc['product_name'] }}</h4>
                            </div>
                            <div class="card-body">
                                <p class="im-text-muted">
                                    @if($skillsAtV)
                                        Chances as if every invention skill were V.
                                        <a href="{{ request()->fullUrlWithQuery(['skills' => null]) }}">Use {{ $characterName ? $characterName . "'s" : 'your' }} skills</a>
                                    @elseif($characterName)
                                        Chances with {{ $characterName }}'s skills, which raise the base chance by {{ \IndustryManager\Helpers\Format::percent(($skillMultiplier - 1) * 100) }}%.
                                        <a href="{{ request()->fullUrlWithQuery(['skills' => 'v']) }}">Show every skill at V</a>
                                    @else
                                        Chances without skills, since you have no character.
                                        <a href="{{ request()->fullUrlWithQuery(['skills' => 'v']) }}">Show every skill at V</a>
                                    @endif
                                </p>
                                <div class="table-responsive">
                                    <table class="table im-table im-table-compact">
                                        <thead>
                                            <tr>
                                                <th>Decryptor</th>
                                                <th class="text-right">Chance</th>
                                                <th class="text-right">Runs</th>
                                                <th class="text-right text-nowrap">ME / TE</th>
                                                @if($priced)
                                                    <th class="text-right">Attempt</th>
                                                    <th class="text-right">Invention a unit</th>
                                                    <th class="text-right">Build a unit</th>
                                                    <th class="text-right">Profit a unit</th>
                                                    <th class="text-right">Profit a copy</th>
                                                @endif
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($rows as $r)
                                                <tr>
                                                    <td>
                                                        {{ $r['name'] }}
                                                        @if($best && $best['id'] === $r['id'])
                                                            <span class="im-badge im-step-ready">Best</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-right">{{ number_format($r['chance'] * 100, 1) }}%</td>
                                                    <td class="text-right">{{ $r['runs'] }}</td>
                                                    <td class="text-right text-nowrap">{{ $r['me'] }} / {{ $r['te'] }}</td>
                                                    @if($priced)
                                                        <td class="text-right">{{ $isk($r['attempt']) }}</td>
                                                        <td class="text-right">{{ $isk($r['invent_per_unit']) }}</td>
                                                        <td class="text-right">{{ $isk($r['build_per_unit']) }}</td>
                                                        <td class="text-right {{ $r['profit_per_unit'] === null ? '' : ($r['profit_per_unit'] >= 0 ? 'im-num-profit' : 'im-num-loss') }}">{{ $isk($r['profit_per_unit']) }}</td>
                                                        <td class="text-right">{{ $isk($r['profit_per_copy']) }}</td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <p class="im-text-muted mb-0 mt-2">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    An invented copy starts at ME {{ $baseMe }} and TE {{ $baseTe }}, and the decryptor adds to both.
                                    @if($priced)
                                        Invention a unit is one attempt's {{ $data['relic'] ? 'relic, datacores' : 'datacores' }} and decryptor, over the chance, spread across the copy's runs. Build a unit is the materials at the copy's ME, at {{ $market['name'] }}.
                                        {{ $data['relic'] ? 'Job fees aren\'t counted.' : 'The T1 copy each attempt uses, and job fees, aren\'t counted.' }}
                                    @elseif(!$pricesAvailable)
                                        With Manager Core installed, this table also shows what each choice costs and earns.
                                    @endif
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @elseif(!$bp && !$picker->isEmpty())
            <div class="card card-dark">
                <div class="card-header"><h4 class="card-title mb-0"><i class="fas fa-hand-pointer mr-2"></i> Pick a blueprint</h4></div>
                <div class="card-body">
                    <p class="im-text-muted">Choose one of your blueprints to check its invention:</p>
                    <div class="im-picker-grid">
                        @foreach($picker->take(60) as $p)
                            <a href="{{ route('industry-manager.invention', ['bp' => $p['type_id']]) }}" class="im-picker-item">
                                <span class="im-picker-name">{{ $p['type_name'] }}</span>
                                <span class="im-picker-meta">{{ $p['total'] }} owned</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

    </div>
</div>
@stop
