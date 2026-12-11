@extends('web::layouts.grids.12')

@section('title', 'Production Setup | Industry Manager')
@section('page_header', 'Production Setup')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        @if(session('success'))
            <div class="alert im-inline-alert alert-mc-success"><i class="fas fa-check-circle mr-2"></i>{{ session('success') }}</div>
        @endif

        @php
            $current = $setup['facility_id'] ? $setup['facility_kind'] . ':' . $setup['facility_id'] : '';
            $sec = fn ($s) => $s !== null ? ' (' . number_format($s, 1) . ')' : '';
        @endphp

        <form method="POST" action="{{ route('industry-manager.setup.save') }}">
            @csrf

            {{-- Facility --}}
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-industry mr-2"></i> Where you build</h3>
                </div>
                <div class="card-body">
                    <p class="im-text-muted">The calculator applies this facility's structure and rig bonuses to every step. Your corporations' structures come with the rigs fitted to them now. Admins add others on the Settings page.</p>
                    <div class="form-group">
                        <label>Facility</label>
                        <select name="facility" class="form-control">
                            <option value="">No facility (no structure or rig bonus)</option>
                            @if(!empty($options['structures']))
                                <optgroup label="Your corporations' structures">
                                    @foreach($options['structures'] as $o)
                                        <option value="structure:{{ $o['id'] }}" {{ $current === 'structure:' . $o['id'] ? 'selected' : '' }}>{{ $o['name'] }} &middot; {{ $o['type_name'] }}, {{ $o['system_name'] }}{{ $sec($o['security']) }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if(!empty($options['facilities']))
                                <optgroup label="Added by admins">
                                    @foreach($options['facilities'] as $o)
                                        <option value="facility:{{ $o['id'] }}" {{ $current === 'facility:' . $o['id'] ? 'selected' : '' }}>{{ $o['name'] }} &middot; {{ $o['type_name'] }}, {{ $o['system_name'] }}{{ $sec($o['security']) }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if(!empty($options['stations']))
                                <optgroup label="NPC stations (no bonus)">
                                    @foreach($options['stations'] as $o)
                                        <option value="station:{{ $o['id'] }}" {{ $current === 'station:' . $o['id'] ? 'selected' : '' }}>{{ $o['name'] }}{{ $sec($o['security']) }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                        @if($setup['facility_id'] && !$facility['found'])
                            <small class="im-text-warning"><i class="fas fa-exclamation-triangle mr-1"></i>The facility you picked is gone, so no bonus applies. Pick another.</small>
                        @endif
                    </div>

                    @if($facility['found'])
                        <div class="im-setup-facility">
                            <strong>{{ $facility['name'] }}</strong>
                            @if($facility['type_name'])<span class="im-text-muted">{{ $facility['type_name'] }}</span>@endif
                            @if($facility['system_name'])<span class="im-text-muted">{{ $facility['system_name'] }}{{ $sec($facility['security']) }}</span>@endif
                            <div class="im-text-muted">
                                Rigs: {{ $facility['rigs'] ? implode(', ', array_column($facility['rigs'], 'name')) : 'none' }}
                            </div>
                            @if($facility['band'] === null && $facility['rigs'])
                                <small class="im-text-warning">The system's security isn't known, so rig bonuses, which depend on it, are left out.</small>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            {{-- Skills and components --}}
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-user-cog mr-2"></i> How you build</h3>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label>Skills from</label>
                            <select name="character_id" class="form-control">
                                <option value="">Your main ({{ $characters[$mainCharacterId] ?? 'none' }})</option>
                                @foreach($characters as $id => $name)
                                    <option value="{{ $id }}" {{ $setup['character_id'] === $id ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                            <small class="im-text-muted">Their skills set job times.</small>
                        </div>
                        <div class="form-group col-md-2">
                            <label>Component ME</label>
                            <select name="component_me" class="form-control">
                                @for($i = 0; $i <= 10; $i++)
                                    <option value="{{ $i }}" {{ $setup['component_me'] === $i ? 'selected' : '' }}>{{ $i }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="form-group col-md-2">
                            <label>Component TE</label>
                            <select name="component_te" class="form-control">
                                @for($i = 0; $i <= 20; $i += 2)
                                    <option value="{{ $i }}" {{ $setup['component_te'] === $i ? 'selected' : '' }}>{{ $i }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="form-group col-md-4">
                            <label>Longest job</label>
                            <div class="input-group">
                                <input type="number" name="max_job_days" class="form-control" min="1" max="{{ \IndustryManager\Services\SetupService::MAX_JOB_DAYS }}" value="{{ $setup['max_job_days'] }}">
                                <div class="input-group-append"><span class="input-group-text">days</span></div>
                            </div>
                            <small class="im-text-muted">Longer builds are split into jobs no longer than this.</small>
                        </div>
                    </div>
                    <p class="im-text-muted">Component ME and TE apply to every part the build makes for itself. The blueprint you calculate takes the ME and TE you enter on the calculator.</p>
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="im-build-reactions" name="build_reactions" value="1" {{ $setup['build_reactions'] ? 'checked' : '' }}>
                        <label class="custom-control-label" for="im-build-reactions">Run reactions for reaction products</label>
                        <small class="d-block im-text-muted">Off, the build buys them instead.</small>
                    </div>
                </div>
            </div>

            {{-- Stock --}}
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-boxes mr-2"></i> What counts as stock</h3>
                </div>
                <div class="card-body">
                    <p class="im-text-muted">The calculator takes what these hangars hold, and what running jobs will deliver, off what the build needs. Ship cargo, deliveries and asset safety don't count.</p>
                    <div class="custom-control custom-checkbox mb-3">
                        <input type="checkbox" class="custom-control-input" id="im-count-personal" name="count_personal" value="1" {{ $setup['count_personal'] ? 'checked' : '' }}>
                        <label class="custom-control-label" for="im-count-personal">Your characters' hangars and jobs</label>
                    </div>

                    @forelse($hangarCorporations as $corpId => $corp)
                        <div class="im-setup-corp">
                            <div class="im-setup-corp-name">{{ $corp['name'] }}</div>
                            <div class="im-setup-divisions">
                                @foreach($corp['divisions'] as $division => $label)
                                    <div class="custom-control custom-checkbox custom-control-inline">
                                        <input type="checkbox" class="custom-control-input" id="im-div-{{ $corpId }}-{{ $division }}"
                                               name="corporation_divisions[{{ $corpId }}][]" value="{{ $division }}"
                                               {{ in_array($division, $setup['corporation_divisions'][$corpId] ?? [], true) ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="im-div-{{ $corpId }}-{{ $division }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="im-text-muted">Corporation hangars count only with the <em>Industry Manager: count corporation hangars</em> permission for that corporation. A corporation's CEO and directors hold it already.</p>
                    @endforelse

                    <div class="custom-control custom-checkbox mt-3">
                        <input type="checkbox" class="custom-control-input" id="im-system-only" name="stock_in_system_only" value="1" {{ $setup['stock_in_system_only'] ? 'checked' : '' }}>
                        <label class="custom-control-label" for="im-system-only">Only count stock in the facility's system</label>
                        <small class="d-block im-text-muted">Leave it off to count stock wherever it is, if you haul it yourself.</small>
                    </div>
                </div>
            </div>

            {{-- Prices --}}
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="fas fa-balance-scale mr-2"></i> Where you buy and sell</h3>
                </div>
                <div class="card-body">
                    @if(empty($markets))
                        <p class="im-text-muted mb-0">Prices come from Manager Core's markets. With Manager Core installed and a market enabled there, the calculator shows what a build costs and earns.</p>
                    @else
                        @php
                            $sides = ['sell' => 'Sell orders', 'buy' => 'Buy orders', 'split' => 'Halfway between'];
                        @endphp
                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Market</label>
                                <select name="market" class="form-control">
                                    @foreach($markets as $key => $m)
                                        <option value="{{ $key }}" {{ $market && $market['key'] === $key ? 'selected' : '' }}>{{ $m['name'] }}</option>
                                    @endforeach
                                </select>
                                <small class="im-text-muted">Manager Core's markets. An admin adds more there.</small>
                            </div>
                            <div class="form-group col-md-4">
                                <label>Buy materials from</label>
                                <select name="material_price" class="form-control">
                                    @foreach($sides as $side => $label)
                                        <option value="{{ $side }}" {{ $setup['material_price'] === $side ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <small class="im-text-muted">Sell orders is buying outright. Buy orders adds the broker fee.</small>
                            </div>
                            <div class="form-group col-md-4">
                                <label>Sell what you build to</label>
                                <select name="product_price" class="form-control">
                                    @foreach($sides as $side => $label)
                                        <option value="{{ $side }}" {{ $setup['product_price'] === $side ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <small class="im-text-muted">Buy orders sells outright. Sell orders adds the broker fee.</small>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Taxes from</label>
                                <select name="seller_character_id" class="form-control">
                                    <option value="">The skills character</option>
                                    @foreach($characters as $id => $name)
                                        <option value="{{ $id }}" {{ $setup['seller_character_id'] === $id ? 'selected' : '' }}>{{ $name }}</option>
                                    @endforeach
                                </select>
                                <small class="im-text-muted">Their Accounting sets the sales tax, and Broker Relations the broker fee.</small>
                            </div>
                            <div class="form-group col-md-4">
                                <label>Broker fee</label>
                                <div class="input-group">
                                    <input type="number" name="broker_fee" class="form-control" min="0" max="100" step="0.01" value="{{ $setup['broker_fee'] }}" placeholder="From skills">
                                    <div class="input-group-append"><span class="input-group-text">%</span></div>
                                </div>
                                <small class="im-text-muted">Leave it empty to work it out from Broker Relations. Fill it in for a player structure, whose owner sets it, or when your standings lower it.</small>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <button type="submit" class="btn btn-im-primary"><i class="fas fa-save mr-1"></i> Save setup</button>
            <a href="{{ route('industry-manager.calculator') }}" class="btn btn-link">Back to the calculator</a>
        </form>
    </div>
</div>
@stop
