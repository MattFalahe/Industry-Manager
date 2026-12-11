@extends('web::layouts.grids.12')

@section('title', 'Structures | Industry Manager')
@section('page_header', 'Industry Structures')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=5">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        @unless($bonusesLoaded)
            @include('industry-manager::_partials.sde_notice')
        @endunless

        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-building mr-2"></i> Industry Structures</h3>
            </div>
            <div class="card-body">
                <p class="im-text-muted">Your corporation's Engineering Complexes, Refineries and faction Fortizars, with fitted rigs and what each saves where the structure stands. Rig bonuses scale with system security, and not every rig the same way: most engineering rigs are worth 1.9&times; in low-sec and 2.1&times; in null, reaction rigs 1.1&times; in null, and Thukker rigs pay off only in low-sec.</p>

                @if($structures->isEmpty())
                    <div class="im-empty-state">
                        <i class="fas fa-building"></i>
                        <p>No industry structures found for your corporations.</p>
                        <p class="im-text-muted">Engineering Complexes (Raitaru, Azbel, Sotiyo), Refineries (Athanor, Tatara) and any structure with an industry bonus of its own, such as the 'Moreau', 'Draccous' and 'Horizon' Fortizars, are shown. SeAT must have structure and asset data synced for your corporation.</p>
                    </div>
                @else
                    <div class="im-structure-grid">
                        @foreach($structures as $st)
                            <div class="im-structure-card">
                                <div class="im-structure-head">
                                    <div>
                                        <span class="im-structure-name">{{ $st['name'] }}</span>
                                        <div class="im-structure-sub">{{ $st['type_name'] }} · {{ $st['class'] }}</div>
                                    </div>
                                    @if($st['size'] !== null)
                                        <span class="im-badge im-badge-size">{{ $st['size'] }}</span>
                                    @endif
                                </div>

                                <div class="im-structure-meta">
                                    <span><i class="fas fa-map-marker-alt mr-1"></i>{{ $st['system_name'] }}</span>
                                    @if($st['security'] !== null)
                                        <span class="im-sec im-sec-{{ \Illuminate\Support\Str::slug($st['security_class']) }}">{{ number_format($st['security'], 1) }} {{ $st['security_class'] }}</span>
                                    @endif
                                </div>

                                @foreach($st['bonuses'] as $b)
                                    <div class="im-text-muted small">{{ $b['activity'] }}: {{ implode(', ', \IndustryManager\Helpers\Format::savings($b)) }}</div>
                                @endforeach

                                <div class="im-structure-rigs">
                                    <div class="im-result-label mb-1">Fitted rigs ({{ count($st['rigs']) }})</div>
                                    @if(empty($st['rigs']))
                                        <div class="im-text-muted">No rigs fitted.</div>
                                    @else
                                        @foreach($st['rigs'] as $rig)
                                            <div class="im-rig-row">
                                                <span class="im-rig-name" title="{{ implode(', ', $rig['targets']) }}">{{ $rig['name'] }}</span>
                                                @foreach($rig['bonuses'] as $b)
                                                    @foreach(\IndustryManager\Helpers\Format::savings($b) as $kind => $text)
                                                        <span class="im-rig-bonus {{ $kind === 'material' ? '' : 'im-rig-te' }}" title="{{ $b['activity'] }}, for this system's security">{{ $text }}</span>
                                                    @endforeach
                                                @endforeach
                                            </div>
                                        @endforeach
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@stop
