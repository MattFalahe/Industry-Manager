@extends('web::layouts.grids.12')

@section('title', 'Settings | Industry Manager')
@section('page_header', 'Settings')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=4">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        {{-- Static data status --}}
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-database mr-2"></i> Static Data</h3>
            </div>
            <div class="card-body">
                @php
                    $last = $imports['last_success'];
                    $attempt = $imports['last_attempt'];
                @endphp

                @if($sde['installed'] && $last)
                    <div class="alert alert-mc-success im-inline-alert"><i class="fas fa-circle-check mr-2"></i> Build <code>{{ $last->build_number }}</code> is loaded, imported {{ $last->finished_at }} UTC.</div>
                @else
                    <div class="alert alert-mc-warning im-inline-alert"><i class="fas fa-circle-info mr-2"></i> No static data is loaded yet. The hourly check imports it from CCP within the hour; until then the calculator, schematics, invention and reactions stay empty. Pages built on SeAT's live data work normally.</div>
                @endif

                @if($attempt && $attempt->status === 'failed')
                    <div class="alert alert-mc-warning im-inline-alert"><i class="fas fa-triangle-exclamation mr-2"></i> The last import failed {{ $attempt->finished_at }} UTC: {{ $attempt->message }} The tables kept the build they had.</div>
                @endif

                <div class="im-result-grid mb-3">
                    <div class="im-result-stat">
                        <div class="im-result-label">Loaded build</div>
                        <div class="im-result-value">{{ $last->build_number ?? 'none' }}</div>
                    </div>
                    <div class="im-result-stat">
                        <div class="im-result-label">CCP's latest</div>
                        <div class="im-result-value">{{ $imports['latest'] ?? 'not asked yet' }}</div>
                    </div>
                    <div class="im-result-stat">
                        <div class="im-result-label">Follows</div>
                        <div class="im-result-value">{{ $imports['pinned'] !== null ? 'Pinned to ' . $imports['pinned'] : 'CCP\'s latest' }}</div>
                    </div>
                    <div class="im-result-stat">
                        <div class="im-result-label">Manufacturing blueprints</div>
                        <div class="im-result-value">{{ number_format($coverage['manufacturing_blueprints']) }}</div>
                    </div>
                    <div class="im-result-stat">
                        <div class="im-result-label">Reaction formulas</div>
                        <div class="im-result-value">{{ number_format($coverage['reaction_formulas']) }}</div>
                    </div>
                    <div class="im-result-stat">
                        <div class="im-result-label">Structure and rig bonuses</div>
                        <div class="im-result-value">{{ number_format($coverage['structure_bonuses']) }}</div>
                    </div>
                    <div class="im-result-stat">
                        <div class="im-result-label">Cache driver</div>
                        <div class="im-result-value">{{ $cacheDriver }}</div>
                    </div>
                </div>

                <h5 class="im-subhead">Tables</h5>
                <table class="table im-table im-table-compact">
                    <thead><tr><th>Table</th><th class="text-center">Present</th><th class="text-right">Rows</th></tr></thead>
                    <tbody>
                        @foreach($sde['tables'] as $name => $info)
                            <tr>
                                <td><code>{{ $name }}</code></td>
                                <td class="text-center">
                                    @if($info['exists'])
                                        <span class="im-badge im-status-ready">yes</span>
                                    @else
                                        <span class="im-badge im-status-cancelled">no</span>
                                    @endif
                                </td>
                                <td class="text-right">{{ number_format($info['rows']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- How it works --}}
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-circle-info mr-2"></i> How Industry Manager gets its data</h3>
            </div>
            <div class="card-body">
                <ul class="im-text-muted">
                    <li><strong>No ESI calls.</strong> Blueprints, jobs, structures, rigs and colonies all come from data SeAT already syncs.</li>
                    <li><strong>Recipes, names and structure bonuses</strong> come from CCP's static data export, which Industry Manager downloads into its own tables. It does not use SeAT's copy, which is held at an older build. An hourly check asks CCP for a new build at most once a day, and downloads one only when something the plugin uses has changed.</li>
                    <li><strong>Pricing / ISK</strong> is not part of this version. It arrives with Manager Core integration in a later update.</li>
                    <li>Persisted preferences (default ME, decryptor, etc.) are planned but not stored yet.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@stop
