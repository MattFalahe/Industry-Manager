@extends('web::layouts.grids.12')

@section('title', 'Diagnostics | Industry Manager')
@section('page_header', 'Industry Manager Diagnostics')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
<style>
    .industry-manager-wrapper .nav-tabs .nav-link { color: #c2c7d0; border: none; border-radius: 8px 8px 0 0; }
    .industry-manager-wrapper .nav-tabs .nav-link.active { background-color: var(--im-dark-card); color: #fff; border: 1px solid var(--im-border); border-bottom: none; }
    .im-trace-table td, .im-trace-table th { font-family: monospace; font-size: 0.82rem; }
</style>
@endpush

@section('full')
@php
    $badge = ['ok' => 'im-status-ready', 'warn' => 'im-status-paused', 'info' => 'im-status-active'];
    $importBadge = ['success' => 'im-status-ready', 'failed' => 'im-status-cancelled', 'queued' => 'im-status-active', 'running' => 'im-status-active'];
@endphp
<div class="industry-manager-wrapper">
    <div class="industry-manager">
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-stethoscope mr-2"></i> Industry Manager Diagnostics</h3>
            </div>
            <div class="card-body">

                <ul class="nav nav-tabs" role="tablist">
                    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tab-health"><i class="fas fa-heartbeat mr-1"></i> Health Checks</a></li>
                    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-integrity"><i class="fas fa-database mr-1"></i> Data Integrity</a></li>
                    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-imports"><i class="fas fa-download mr-1"></i> Imports</a></li>
                    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#tab-trace"><i class="fas fa-route mr-1"></i> Industry Trace</a></li>
                </ul>

                <div class="tab-content pt-3">

                    {{-- ============ HEALTH ============ --}}
                    <div class="tab-pane fade show active" id="tab-health">
                        <div class="diag-tab-intro">
                            <h4>What this tab does</h4>
                            <p>Checks that Industry Manager has its static data from CCP: which build is loaded, whether the last import worked, when CCP was last asked for a new build, and that the hourly check is in SeAT's schedule.</p>
                            <h4>When to use</h4>
                            <p>First stop when the calculator, schematics, invention or reactions show the "recipe data not loaded yet" notice, or when a new item is missing from them.</p>
                            <h4>Heads up</h4>
                            <p>A failed import leaves the tables on the build they had, so the pages keep working on slightly older data until the next import succeeds.</p>
                        </div>

                        <table class="table im-table im-table-compact">
                            <thead><tr><th>Check</th><th class="text-center">Status</th><th>Detail</th></tr></thead>
                            <tbody>
                                @foreach($checks as $check)
                                    <tr>
                                        <td>{{ $check['label'] }}</td>
                                        <td class="text-center"><span class="im-badge {{ $badge[$check['status']] ?? 'im-status-delivered' }}">{{ $check['status'] }}</span></td>
                                        <td>{{ $check['message'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="im-text-muted">Cache driver: <code>{{ $cacheDriver }}</code></p>
                    </div>

                    {{-- ============ DATA INTEGRITY ============ --}}
                    <div class="tab-pane fade" id="tab-integrity">
                        <div class="diag-tab-intro">
                            <h4>What this tab does</h4>
                            <p>Shows how many rows each static data table holds, next to the least an import must bring before it is allowed to replace the previous build.</p>
                            <h4>When to use</h4>
                            <p>After an import, to confirm it was complete, or when a recipe you expect is missing.</p>
                            <h4>Heads up</h4>
                            <p>Row counts are cached for 5 minutes. All zeros means nothing has been imported yet.</p>
                        </div>

                        <div class="im-result-grid">
                            <div class="im-result-stat"><div class="im-result-label">Manufacturing blueprints</div><div class="im-result-value">{{ number_format($coverage['manufacturing_blueprints']) }}</div></div>
                            <div class="im-result-stat"><div class="im-result-label">Reaction formulas</div><div class="im-result-value">{{ number_format($coverage['reaction_formulas']) }}</div></div>
                            <div class="im-result-stat"><div class="im-result-label">Material rows</div><div class="im-result-value">{{ number_format($coverage['material_rows']) }}</div></div>
                            <div class="im-result-stat"><div class="im-result-label">Structure and rig bonuses</div><div class="im-result-value">{{ number_format($coverage['structure_bonuses']) }}</div></div>
                        </div>

                        <table class="table im-table im-table-compact">
                            <thead><tr><th>Table</th><th class="text-center">Present</th><th class="text-right">Rows</th><th class="text-right">Least an import needs</th></tr></thead>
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
                                        <td class="text-right im-text-muted">{{ number_format($info['minimum']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- ============ IMPORTS ============ --}}
                    <div class="tab-pane fade" id="tab-imports">
                        <div class="diag-tab-intro">
                            <h4>What this tab does</h4>
                            <p>Lists the latest imports, finished or not, with the build each one brought and what it reported.</p>
                            <h4>When to use</h4>
                            <p>When an import failed, to read why, or to see how often CCP's builds changed something Industry Manager uses.</p>
                            <h4>Heads up</h4>
                            <p>A check that found nothing new leaves no row here; only imports do. An import queued or running for over 30 minutes is marked failed at the next check.</p>
                        </div>

                        @if($imports->isEmpty())
                            <p class="im-text-muted">No imports yet.</p>
                        @else
                            <table class="table im-table im-table-compact">
                                <thead><tr><th>#</th><th>Build</th><th>From</th><th class="text-center">Status</th><th>Started (UTC)</th><th>Finished (UTC)</th><th>Notes</th></tr></thead>
                                <tbody>
                                    @foreach($imports as $import)
                                        <tr>
                                            <td>{{ $import->id }}</td>
                                            <td>{{ $import->build_number ?? '?' }}</td>
                                            <td>{{ $import->source }}</td>
                                            <td class="text-center"><span class="im-badge {{ $importBadge[$import->status] ?? 'im-status-delivered' }}">{{ $import->status }}</span></td>
                                            <td>{{ $import->started_at ?? $import->created_at }}</td>
                                            <td>{{ $import->finished_at }}</td>
                                            <td class="im-text-muted">{{ $import->message }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>

                    {{-- ============ INDUSTRY TRACE ============ --}}
                    <div class="tab-pane fade" id="tab-trace">
                        <div class="diag-tab-intro">
                            <h4>What this tab does</h4>
                            <p>Walks the material calculation for one blueprint line by line: base quantity, times runs, times the ME modifier, rounded, final. This is how you reconcile a number against the in-game industry window.</p>
                            <h4>When to use</h4>
                            <p>When a calculator result disagrees with the game. Find the material whose <code>final</code> differs and the step where it diverges.</p>
                            <h4>Heads up</h4>
                            <p>A trace uses the facility in your production setup, the same as the calculator does, so it matches a job installed there. Change the facility on the Setup page to trace another.</p>
                        </div>

                        <form method="GET" action="{{ route('industry-manager.diagnostic') }}" class="im-calc-form form-row align-items-end">
                            <div class="form-group col-md-4"><label>Blueprint type ID</label><input type="number" name="trace_bp" class="form-control" value="{{ $traceBp }}"></div>
                            <div class="form-group col-md-2"><label>ME</label><input type="number" name="trace_me" class="form-control" value="{{ $traceMe }}" min="0" max="10"></div>
                            <div class="form-group col-md-2"><label>Runs</label><input type="number" name="trace_runs" class="form-control" value="{{ $traceRuns }}" min="1"></div>
                            <div class="form-group col-md-2"><button class="btn btn-im-primary btn-block" type="submit">Trace</button></div>
                        </form>

                        @if($trace)
                            <p class="im-text-muted">Tracing <strong>{{ $trace['recipe']['blueprint_name'] }}</strong> at ME {{ $trace['me'] }}, {{ $trace['runs'] }} run(s). Modifier = (1 - ME/100) &times; facility({{ round($trace['facility_modifier'], 6) }}){{ $traceFacility ? ', the structure and rigs of ' . $traceFacility : ', no facility bonus' }}.</p>
                            <table class="table im-table im-table-compact im-trace-table">
                                <thead><tr><th>Material</th><th class="text-right">base</th><th class="text-right">&times;runs</th><th class="text-right">&times;mod</th><th class="text-right">adjusted</th><th class="text-right">round(2)</th><th class="text-right">final</th></tr></thead>
                                <tbody>
                                    @foreach($trace['rows'] as $r)
                                        <tr>
                                            <td style="font-family: inherit;">{{ $r['name'] }}</td>
                                            <td class="text-right">{{ $r['base_quantity'] }}</td>
                                            <td class="text-right">{{ $r['after_runs'] }}</td>
                                            <td class="text-right">{{ rtrim(rtrim(number_format($r['modifier'], 4), '0'), '.') }}</td>
                                            <td class="text-right">{{ $r['adjusted'] }}</td>
                                            <td class="text-right">{{ $r['rounded'] }}</td>
                                            <td class="text-right"><strong>{{ number_format($r['final']) }}</strong></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif($traceBp)
                            <div class="alert im-inline-alert alert-mc-warning">No recipe for blueprint <code>{{ $traceBp }}</code>.</div>
                        @endif
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>
@stop

@push('javascript')
<script>
    $(function () {
        // Deep-link to the trace tab after a trace submit.
        if (window.location.search.indexOf('trace_bp=') !== -1) {
            $('.nav-tabs a[href="#tab-trace"]').tab('show');
        }
    });
</script>
@endpush
