@extends('web::layouts.grids.12')

@section('title', 'Settings | Industry Manager')
@section('page_header', 'Settings')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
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
                    <div class="alert alert-mc-success im-inline-alert"><i class="fas fa-check-circle mr-2"></i> Build <code>{{ $last->build_number }}</code> is loaded, imported {{ $last->finished_at }} UTC.</div>
                @else
                    <div class="alert alert-mc-warning im-inline-alert"><i class="fas fa-info-circle mr-2"></i> No static data is loaded yet. The hourly check imports it from CCP within the hour; until then the calculator, schematics, invention and reactions stay empty. Pages built on SeAT's live data work normally.</div>
                @endif

                @if($attempt && $attempt->status === 'failed')
                    <div class="alert alert-mc-warning im-inline-alert"><i class="fas fa-exclamation-triangle mr-2"></i> The last import failed {{ $attempt->finished_at }} UTC: {{ $attempt->message }} The tables kept the build they had.</div>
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

        {{-- Facilities --}}
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-industry mr-2"></i> Facilities</h3>
            </div>
            <div class="card-body">
                @if(session('success'))
                    <div class="alert im-inline-alert alert-mc-success"><i class="fas fa-check-circle mr-2"></i>{{ session('success') }}</div>
                @endif
                @if(session('error'))
                    <div class="alert im-inline-alert alert-warning"><i class="fas fa-exclamation-triangle mr-2"></i>{{ session('error') }}</div>
                @endif

                <p class="im-text-muted">Structures your corporations own are picked up from SeAT with the rigs fitted to them, so they never need adding here. Add the ones your members build in but don't own, such as an alliance Sotiyo or a public Azbel, with the rigs fitted to them. Every user can then pick them on the Setup page.</p>

                @if(empty($facilities))
                    <p class="im-text-muted mb-3">No facilities added yet.</p>
                @else
                    <table class="table im-table im-table-compact mb-3">
                        <thead>
                            <tr><th>Name</th><th>Structure</th><th>System</th><th>Rigs</th><th class="text-right">Tax</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach($facilities as $f)
                                <tr>
                                    <td>{{ $f['name'] }}</td>
                                    <td>{{ $f['type_name'] }}</td>
                                    <td>{{ $f['system_name'] }} @if($f['security'] !== null)<span class="im-text-muted">({{ number_format($f['security'], 1) }})</span>@endif</td>
                                    <td>{{ $f['rigs'] ? implode(', ', array_column($f['rigs'], 'name')) : 'None' }}</td>
                                    <td class="text-right">{{ $f['tax'] !== null ? rtrim(rtrim(number_format($f['tax'], 2), '0'), '.') . '%' : 'Not set' }}</td>
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('industry-manager.facilities.delete', ['facility_id' => $f['id']]) }}" onsubmit="return confirm('Remove this facility? Users who picked it go back to no facility.');">
                                            @csrf
                                            <button type="submit" class="im-mini-btn"><i class="fas fa-trash"></i> Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif

                <h5 class="im-subhead">Add a facility</h5>
                <form method="POST" action="{{ route('industry-manager.facilities.add') }}">
                    @csrf
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label>Name</label>
                            <input type="text" name="name" class="form-control" maxlength="100" value="{{ old('name') }}" required>
                        </div>
                        <div class="form-group col-md-3">
                            <label>Structure</label>
                            <select name="structure_type_id" class="form-control" required>
                                @foreach($structureTypes as $id => $name)
                                    <option value="{{ $id }}" {{ (int) old('structure_type_id') === $id ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group col-md-3">
                            <label>Solar system</label>
                            <input type="text" name="system_name" class="form-control" value="{{ old('system_name') }}" placeholder="e.g. Jita" required>
                        </div>
                        <div class="form-group col-md-2">
                            <label>Facility tax %</label>
                            <input type="number" name="facility_tax" class="form-control" min="0" max="50" step="0.01" value="{{ old('facility_tax') }}">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Rigs <span class="im-text-muted">(up to three; hold Ctrl to pick more than one)</span></label>
                        <select name="rig_type_ids[]" class="form-control" multiple size="8">
                            @foreach($rigTypes as $id => $name)
                                <option value="{{ $id }}" {{ in_array($id, array_map('intval', (array) old('rig_type_ids', [])), true) ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                        @if(empty($rigTypes))
                            <small class="im-text-muted">Rigs are listed once the static data is imported.</small>
                        @endif
                    </div>
                    <button type="submit" class="btn btn-im-primary"><i class="fas fa-plus mr-1"></i> Add facility</button>
                </form>
            </div>
        </div>

        {{-- How it works --}}
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-info-circle mr-2"></i> How Industry Manager gets its data</h3>
            </div>
            <div class="card-body">
                <ul class="im-text-muted">
                    <li><strong>No ESI calls.</strong> Blueprints, jobs, structures, rigs and colonies all come from data SeAT already syncs.</li>
                    <li><strong>Recipes, names and structure bonuses</strong> come from CCP's static data export, which Industry Manager downloads into its own tables. It does not use SeAT's copy, which is held at an older build. An hourly check asks CCP for a new build at most once a day, and downloads one only when something the plugin uses has changed.</li>
                    <li><strong>Prices</strong> come from Manager Core, which is optional. Each user picks one of its markets on the Setup page, and Industry Manager asks Manager Core to keep prices for the items users calculate. Without Manager Core everything works except the ISK.</li>
                    <li><strong>Each user's production setup</strong> (facility, whose skills count, component ME and TE, which hangars hold their stock) is saved on the Setup page and used on every calculation.</li>
                    <li><strong>Corporation hangars</strong> count only for users holding <em>Industry Manager: count corporation hangars</em> for that corporation. A corporation's CEO and directors hold it already.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@stop
