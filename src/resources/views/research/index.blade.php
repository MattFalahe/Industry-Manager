@extends('web::layouts.grids.12')

@section('title', 'Research | Industry Manager')
@section('page_header', 'Research Planner')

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
                <h3 class="card-title mb-0"><i class="fas fa-microscope mr-2"></i> Research Planner</h3>
            </div>
            <div class="card-body">
                <p class="im-text-muted">How long it takes to research an original from where it is now to where you want it. Each level takes longer than the one before, so the last level or two can take as long as all the others together.</p>
                <form method="GET" action="{{ route('industry-manager.research') }}" class="im-calc-form">
                    <div class="form-row align-items-end">
                        <div class="form-group col-md-4">
                            <label>Blueprint type ID</label>
                            <input type="number" name="bp" class="form-control" value="{{ $bp }}" required>
                        </div>
                        <div class="form-group col-md-2">
                            <label>ME from / to</label>
                            <div class="d-flex">
                                <select name="from_me" class="form-control mr-1">
                                    @for($i = 0; $i <= 10; $i++)
                                        <option value="{{ $i }}" {{ $fromMe === $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                                <select name="to_me" class="form-control">
                                    @for($i = 0; $i <= 10; $i++)
                                        <option value="{{ $i }}" {{ $toMe === $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                        </div>
                        <div class="form-group col-md-2">
                            <label>TE from / to</label>
                            <div class="d-flex">
                                <select name="from_te" class="form-control mr-1">
                                    @for($i = 0; $i <= 20; $i += 2)
                                        <option value="{{ $i }}" {{ $fromTe === $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                                <select name="to_te" class="form-control">
                                    @for($i = 0; $i <= 20; $i += 2)
                                        <option value="{{ $i }}" {{ $toTe === $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                        </div>
                        <div class="form-group col-md-2">
                            <button type="submit" class="btn btn-im-primary btn-block"><i class="fas fa-clock mr-1"></i> Plan</button>
                        </div>
                    </div>
                </form>
                <p class="im-text-muted mb-0">
                    Times use {{ $characterName ? $characterName . "'s skills" : 'no skills' }} and
                    {{ $facility['found'] ? $facility['name'] . "'s bonuses" : 'no facility bonus' }}.
                    <a href="{{ route('industry-manager.setup') }}">Change setup</a>
                </p>
            </div>
        </div>

        @if($bp && !$plan && $sdeReady)
            <div class="alert alert-warning">Type ID <code>{{ $bp }}</code> isn't a blueprint that can be researched.</div>
        @endif

        @if($plan)
            @if($owned->where('is_bpo', true)->isNotEmpty())
                <div class="im-owned-me mb-3">
                    <span class="im-text-muted">You own originals at:</span>
                    @foreach($owned->where('is_bpo', true)->unique(fn ($b) => $b['me'] . '/' . $b['te']) as $o)
                        <a href="{{ route('industry-manager.research', ['bp' => $bp, 'from_me' => $o['me'], 'to_me' => $toMe, 'from_te' => $o['te'], 'to_te' => $toTe]) }}"
                           class="im-pill {{ $fromMe === $o['me'] && $fromTe === $o['te'] ? 'active' : '' }}">ME {{ $o['me'] }} / TE {{ $o['te'] }}</a>
                    @endforeach
                </div>
            @endif

            <div class="row">
                @foreach($plan['lines'] as $line)
                    <div class="col-lg-6">
                        <div class="card card-dark">
                            <div class="card-header">
                                <h4 class="card-title mb-0">{{ $plan['name'] }}: {{ $line['name'] }}</h4>
                            </div>
                            <div class="card-body">
                                @if(empty($line['levels']))
                                    <p class="im-text-muted mb-0">Nothing to research: it is already there.</p>
                                @else
                                    @php $last = end($line['levels']); @endphp
                                    <p>
                                        <strong>{{ \IndustryManager\Helpers\Format::duration($last['cumulative']) }}</strong>
                                        <span class="im-text-muted">in all, one job after another</span>
                                    </p>
                                    <table class="table im-table im-table-compact">
                                        <thead>
                                            @php $savings = $line['step'] === 1 ? ($plan['savings'] ?? null) : null; @endphp
                                            <tr>
                                                <th>Level</th>
                                                <th class="text-right">This level</th>
                                                <th class="text-right">Running total</th>
                                                @if($savings !== null)
                                                    <th class="text-right">Saved a run</th>
                                                @endif
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($line['levels'] as $l)
                                                <tr>
                                                    <td>{{ $line['step'] === 2 ? 'TE ' . ($l['level'] * 2) : 'ME ' . $l['level'] }}</td>
                                                    <td class="text-right">{{ \IndustryManager\Helpers\Format::duration($l['seconds']) }}</td>
                                                    <td class="text-right">{{ \IndustryManager\Helpers\Format::duration($l['cumulative']) }}</td>
                                                    @if($savings !== null)
                                                        <td class="text-right">{{ ($savings[$l['level']] ?? null) === null ? 'no price' : \IndustryManager\Helpers\Format::isk($savings[$l['level']]) }}</td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                    <p class="im-text-muted mb-0">
                                        Level 1 takes {{ \IndustryManager\Helpers\Format::duration($line['base']) }} before skills and facility.
                                        Your skills and facility make each level {{ \IndustryManager\Helpers\Format::percent((1 - $line['multiplier']) * 100) }}% faster.
                                        @if($savings !== null)
                                            Saved a run is what one run's materials cost less than at ME {{ $fromMe }}, at {{ $plan['market']['name'] }}. Research costs only its install fee, which isn't counted yet.
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @elseif(!$bp)
            <div class="card card-dark">
                <div class="card-header">
                    <h4 class="card-title mb-0"><i class="fas fa-hand-pointer mr-2"></i> Pick an original</h4>
                </div>
                <div class="card-body">
                    @if($picker->isEmpty())
                        <p class="im-text-muted mb-0">No originals found for your characters or corporations. You can still enter a blueprint type ID above.</p>
                    @else
                        <div class="im-picker-grid">
                            @foreach($picker->take(60) as $p)
                                <a href="{{ route('industry-manager.research', ['bp' => $p['type_id']]) }}" class="im-picker-item">
                                    <span class="im-picker-name">{{ $p['type_name'] }}</span>
                                    <span class="im-picker-meta">ME {{ $p['best_me'] }} / TE {{ $p['best_te'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
@stop
