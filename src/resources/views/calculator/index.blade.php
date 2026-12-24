@extends('web::layouts.grids.12')

@section('title', 'Calculator | Industry Manager')
@section('page_header', 'Production Calculator')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        @unless($sdeReady)
            @include('industry-manager::_partials.sde_notice')
        @endunless

        @if($plan)
            @include('industry-manager::_partials.setup_bar', ['bonus' => $rootBonus])
        @else
            @include('industry-manager::_partials.setup_bar')
        @endif

        @php $reaction = $activity === \IndustryManager\Helpers\IndustryActivity::REACTIONS; @endphp

        {{-- Inputs --}}
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-calculator mr-2"></i> Production Calculator</h3>
            </div>
            <div class="card-body">
                <form method="GET" action="{{ route('industry-manager.calculator') }}" class="im-calc-form">
                    <input type="hidden" name="activity" value="{{ $activity }}">
                    {{-- Buy and build choices outlive a change of runs or ME, but not of blueprint. --}}
                    @if(!empty($overrides))
                        <input type="hidden" name="chosen_for" value="{{ $bp }}">
                        @foreach($overrides as $type => $choice)
                            <input type="hidden" name="{{ $choice }}[]" value="{{ $type }}">
                        @endforeach
                    @endif
                    <div class="form-row align-items-end">
                        <div class="form-group col-md-4">
                            <label>{{ $reaction ? 'Reaction formula type ID' : 'Blueprint type ID' }}</label>
                            <input type="number" name="bp" class="form-control" value="{{ $bp }}" placeholder="e.g. 689" required>
                            <small class="im-text-muted">Pick from your library below, or paste a type ID.</small>
                        </div>
                        <div class="form-group col-md-2">
                            <label>Runs</label>
                            <input type="number" name="runs" class="form-control" value="{{ $runs }}" min="1" max="100000">
                        </div>
                        @unless($reaction)
                            <div class="form-group col-md-2">
                                <label>ME %</label>
                                <select name="me" class="form-control">
                                    @for($i = 0; $i <= 10; $i++)
                                        <option value="{{ $i }}" {{ $me === $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="form-group col-md-2">
                                <label>TE %</label>
                                <select name="te" class="form-control">
                                    @for($i = 0; $i <= 20; $i += 2)
                                        <option value="{{ $i }}" {{ $te === $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                        @endunless
                        <div class="form-group col-md-2">
                            <button type="submit" class="btn btn-im-primary btn-block">
                                <i class="fas fa-cogs mr-1"></i> Calculate
                            </button>
                        </div>
                    </div>
                    @if(!empty($ownedLevels) && !$reaction)
                        <div class="im-owned-me">
                            <span class="im-text-muted">You own this blueprint at:</span>
                            @foreach(array_slice($ownedLevels, 0, 12) as $level)
                                <a href="{{ request()->fullUrlWithQuery(['me' => $level['me'], 'te' => $level['te']]) }}"
                                   class="im-pill {{ $me === $level['me'] && $te === $level['te'] ? 'active' : '' }}">ME {{ $level['me'] }} / TE {{ $level['te'] }}</a>
                            @endforeach
                        </div>
                    @endif
                </form>
            </div>
        </div>

        @if($sdeReady && $bp && !$recipe)
            <div class="alert alert-warning">
                No {{ $reaction ? 'reaction' : 'manufacturing' }} recipe found for type ID <code>{{ $bp }}</code>. Make sure it's the blueprint or formula, not what it makes.
            </div>
        @endif

        @if($plan && $recipe)
            @php
                $root = $plan['root'];
                $totalOutput = $root['runs'] * $root['per_run'];
                $statusLabels = [
                    'ready' => 'Ready to start',
                    'waiting_job' => 'Waiting on a running job',
                    'waiting_step' => 'Waiting on an earlier step',
                    'missing' => 'Missing materials',
                    'covered' => 'Covered by stock',
                ];
                // With slots to spare, each stage takes as long as its longest job.
                $byStage = [];
                $jobsByKind = ['manufacturing' => 0, 'science' => 0, 'reactions' => 0];
                foreach ($plan['steps'] as $s) {
                    $byStage[$s['stage']] = max($byStage[$s['stage']] ?? 0, $s['longest_job_seconds']);
                    $jobsByKind[\IndustryManager\Helpers\IndustrySkill::slotKind($s['activity_id'])] += count($s['jobs']);
                }
                $missingLines = [];
                $allLines = [];
                foreach ($plan['materials'] as $m) {
                    $allLines[] = $m['name'] . "\t" . $m['need'];
                    if ($m['missing'] > 0) {
                        $missingLines[] = $m['name'] . "\t" . $m['missing'];
                    }
                }
                $missingCount = count($missingLines);

                $isk = fn ($v) => $v === null ? 'no price' : \IndustryManager\Helpers\Format::isk((float) $v);
                $pct = fn ($v) => \IndustryManager\Helpers\Format::percent((float) $v) . '%';
                // A choice to buy or build one part, kept in the address so it can be shared.
                $overrideUrl = function (int $type, ?string $to) use ($overrides, $bp) {
                    $next = $overrides;
                    unset($next[$type]);
                    if ($to !== null) {
                        $next[$type] = $to;
                    }

                    return request()->fullUrlWithQuery([
                        'chosen_for' => $next ? $bp : null,
                        'buy' => array_keys(array_filter($next, fn ($c) => $c === 'buy')) ?: null,
                        'build' => array_keys(array_filter($next, fn ($c) => $c === 'build')) ?: null,
                    ]);
                };
            @endphp

            {{-- Result header --}}
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title mb-0">
                        <i class="fas fa-box-open mr-2"></i>
                        {{ $productName ?? $recipe['blueprint_name'] }}
                    </h3>
                </div>
                <div class="card-body">
                    <div class="im-result-grid">
                        <div class="im-result-stat">
                            <div class="im-result-label">Output</div>
                            <div class="im-result-value">{{ number_format($totalOutput) }} <span class="im-text-muted">({{ number_format($runs) }} run&times;{{ $root['per_run'] }})</span></div>
                        </div>
                        <div class="im-result-stat">
                            <div class="im-result-label">Time per run</div>
                            <div class="im-result-value">{{ \IndustryManager\Helpers\Format::duration((int) ceil($root['per_run_seconds'])) }}</div>
                            <div class="im-result-sub im-text-muted">{{ \IndustryManager\Helpers\Format::duration($recipe['time'] ?? 0) }} before TE, skills and facility</div>
                        </div>
                        <div class="im-result-stat">
                            <div class="im-result-label">Jobs</div>
                            <div class="im-result-value">{{ count($root['jobs']) }}</div>
                            <div class="im-result-sub im-text-muted">no job longer than {{ $setup['max_job_days'] }} days</div>
                        </div>
                        <div class="im-result-stat">
                            <div class="im-result-label">Whole build</div>
                            <div class="im-result-value">{{ \IndustryManager\Helpers\Format::duration((int) array_sum($byStage)) }}</div>
                            <div class="im-result-sub im-text-muted">{{ count($byStage) }} {{ count($byStage) === 1 ? 'stage' : 'stages' }}, with slots to spare</div>
                        </div>
                    </div>

                    @if(!empty($recipe['skills']))
                        <div class="im-skill-reqs">
                            <span class="im-text-muted mr-2"><i class="fas fa-graduation-cap mr-1"></i>Skills:</span>
                            @foreach($recipe['skills'] as $sk)
                                <span class="im-badge im-badge-skill">{{ $sk['name'] }} {{ $sk['level'] }}</span>
                            @endforeach
                        </div>
                    @endif

                    @if(!$pricing)
                        <p class="im-text-muted im-no-isk-note">
                            <i class="fas fa-info-circle mr-1"></i>
                            @if(!$pricesAvailable)
                                With Manager Core installed, this page also shows what the build costs and earns.
                            @else
                                Enable a market in Manager Core to see what the build costs and earns.
                            @endif
                        </p>
                    @endif
                </div>
            </div>

            @if($pricing)
                @include('industry-manager::calculator._pricing')
            @endif

            {{-- Build steps --}}
            <div class="card card-dark">
                <div class="card-header">
                    <h4 class="card-title mb-0"><i class="fas fa-list-ol mr-2"></i> Build Steps</h4>
                </div>
                <div class="card-body">
                    <p class="im-text-muted">Every part this build makes, in the order it can be made. What your hangars and running jobs already hold comes off first, and parts several branches share are made together. Stock comes from SeAT's last sync.</p>
                    <div class="table-responsive">
                        <table class="table im-table im-table-compact">
                            <thead>
                                <tr>
                                    <th>Stage</th>
                                    <th>Item</th>
                                    <th class="text-right">Needed</th>
                                    <th class="text-right">In hangars</th>
                                    <th class="text-right">From jobs</th>
                                    <th class="text-right">To build</th>
                                    <th class="text-right">Runs</th>
                                    <th class="text-right">Longest job</th>
                                    <th>Blueprint</th>
                                    <th>Buy or build</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($plan['steps'] as $s)
                                    @php
                                        $match = $matches[$s['type_id']] ?? null;
                                        $stepMeta = \IndustryManager\Helpers\IndustryActivity::name($s['activity_id'])
                                            . ($s['activity_id'] === \IndustryManager\Helpers\IndustryActivity::REACTIONS ? '' : ', ME ' . $s['me'] . ' TE ' . $s['te']);
                                    @endphp
                                    <tr>
                                        <td>{{ $s['stage'] }}</td>
                                        <td>
                                            {{ $s['name'] }}
                                            <span class="im-text-muted im-step-meta">{{ $stepMeta }}</span>
                                        </td>
                                        <td class="text-right">{{ number_format($s['need']) }}</td>
                                        <td class="text-right {{ $s['hangar'] ? '' : 'im-num-zero' }}">{{ number_format($s['hangar']) }}</td>
                                        <td class="text-right {{ $s['pending'] ? '' : 'im-num-zero' }}">{{ number_format($s['pending']) }}</td>
                                        <td class="text-right">{{ number_format($s['build']) }}</td>
                                        <td class="text-right">
                                            {{ number_format($s['runs']) }}
                                            @if(count($s['jobs']) > 1)
                                                <span class="im-text-muted im-step-meta">in {{ count($s['jobs']) }} jobs</span>
                                            @endif
                                            @if($s['surplus'] > 0)
                                                <span class="im-text-muted im-step-meta">{{ number_format($s['surplus']) }} spare</span>
                                            @endif
                                        </td>
                                        <td class="text-right">{{ $s['runs'] ? \IndustryManager\Helpers\Format::duration($s['longest_job_seconds']) : '' }}</td>
                                        <td>
                                            @if($s['runs'] <= 0)
                                            @elseif($match && $match['originals'] > 0)
                                                <span class="im-badge im-badge-bpo">Original</span> <span class="im-text-muted">ME {{ $match['best_me'] }} / TE {{ $match['best_te'] }}</span>
                                            @elseif($match && $match['copies'] > 0)
                                                <span class="im-badge {{ $match['enough'] ? 'im-badge-bpc' : 'im-step-missing' }}">{{ $match['copies'] }} {{ $match['copies'] === 1 ? 'copy' : 'copies' }}</span>
                                                <span class="im-text-muted">{{ number_format($match['copy_runs']) }} runs</span>
                                            @else
                                                <span class="im-text-muted">None owned</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if(!$s['is_root'] && $costing)
                                                @php $part = $costing->part($s['type_id']); @endphp
                                                Build
                                                @if($pricing && ($part['build'] !== null || $part['buy'] !== null))
                                                    <span class="im-text-muted im-step-meta">{{ $isk($part['build']) }} a unit, buying {{ $isk($part['buy']) }}</span>
                                                @endif
                                                <span class="im-step-meta">
                                                    @if($part['forced'])
                                                        your choice, <a href="{{ $overrideUrl($s['type_id'], null) }}">undo</a>
                                                    @else
                                                        <a href="{{ $overrideUrl($s['type_id'], 'buy') }}">Buy instead</a>
                                                    @endif
                                                </span>
                                            @endif
                                        </td>
                                        <td><span class="im-badge im-step-{{ $s['status'] }}">{{ $statusLabels[$s['status']] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="row">
                {{-- Materials to buy --}}
                <div class="col-lg-7">
                    <div class="card card-dark">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h4 class="card-title mb-0"><i class="fas fa-shopping-basket mr-2"></i> Materials</h4>
                            <div class="im-tree-controls">
                                @if($missingCount)
                                    <button type="button" class="im-mini-btn" data-im-copy="im-multibuy-missing"><i class="fas fa-copy"></i> Copy missing ({{ $missingCount }})</button>
                                @endif
                                <button type="button" class="im-mini-btn" data-im-copy="im-multibuy-all"><i class="fas fa-copy"></i> Copy all</button>
                            </div>
                        </div>
                        <div class="card-body">
                            <p class="im-text-muted">What the build takes from outside: everything it doesn't make. The copy buttons give a list the in-game Multibuy window reads.</p>
                            <textarea id="im-multibuy-missing" class="form-control mb-3 d-none" rows="8" readonly>{{ implode("\n", $missingLines) }}</textarea>
                            <textarea id="im-multibuy-all" class="form-control mb-3 d-none" rows="8" readonly>{{ implode("\n", $allLines) }}</textarea>
                            <table class="table im-table im-table-compact">
                                <thead>
                                    <tr>
                                        <th>Material</th>
                                        <th class="text-right">Needed</th>
                                        <th class="text-right">In hangars</th>
                                        <th class="text-right">From jobs</th>
                                        <th class="text-right">Missing</th>
                                        @if($pricing)
                                            <th class="text-right">Price</th>
                                            <th class="text-right">Value</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($plan['materials'] as $m)
                                        @php $part = $costing ? $costing->part($m['type_id']) : null; @endphp
                                        <tr>
                                            <td>
                                                {{ $m['name'] }}
                                                @if($part && $part['buildable'])
                                                    <span class="im-step-meta">
                                                        @if($part['forced'])
                                                            <span class="im-text-muted">Bought, your choice.</span> <a href="{{ $overrideUrl($m['type_id'], null) }}">undo</a>
                                                        @else
                                                            <span class="im-text-muted">Bought: building costs {{ $isk($part['build']) }} a unit.</span> <a href="{{ $overrideUrl($m['type_id'], 'build') }}">Build instead</a>
                                                        @endif
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="text-right">{{ number_format($m['need']) }}</td>
                                            <td class="text-right {{ $m['hangar'] ? '' : 'im-num-zero' }}">{{ number_format($m['hangar']) }}</td>
                                            <td class="text-right {{ $m['pending'] ? '' : 'im-num-zero' }}">{{ number_format($m['pending']) }}</td>
                                            <td class="text-right {{ $m['missing'] ? 'im-num-missing' : 'im-num-zero' }}">{{ number_format($m['missing']) }}</td>
                                            @if($pricing)
                                                @php $unitPrice = $pricing['material_price'][$m['type_id']] ?? null; @endphp
                                                <td class="text-right">{{ $isk($unitPrice) }}</td>
                                                <td class="text-right">{{ $unitPrice === null ? '' : $isk($unitPrice * $m['need']) }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <p class="im-text-muted mb-0"><i class="fas fa-info-circle mr-1"></i> <span data-im-copy-hint>A copied list has one item per line.</span><span data-im-copied class="d-none">Copied to the clipboard.</span><span data-im-copy-manual class="d-none">Your browser blocked the copy, so the list is shown above the table, selected. Press Ctrl+C to copy it.</span></p>
                        </div>
                    </div>
                </div>

                {{-- Job slots --}}
                <div class="col-lg-5">
                    <div class="card card-dark">
                        <div class="card-header">
                            <h4 class="card-title mb-0"><i class="fas fa-users-cog mr-2"></i> Job Slots</h4>
                        </div>
                        <div class="card-body">
                            <p class="im-text-muted">
                                This build needs
                                {{ $jobsByKind['manufacturing'] }} manufacturing {{ $jobsByKind['manufacturing'] === 1 ? 'job' : 'jobs' }}
                                and {{ $jobsByKind['reactions'] }} reaction {{ $jobsByKind['reactions'] === 1 ? 'job' : 'jobs' }}.
                                Free slots now, per character:
                            </p>
                            @if(empty($slots))
                                <p class="im-text-muted">No characters found.</p>
                            @else
                                <table class="table im-table im-table-compact">
                                    <thead>
                                        <tr>
                                            <th>Character</th>
                                            <th class="text-right">Manufacturing</th>
                                            <th class="text-right">Science</th>
                                            <th class="text-right">Reactions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($slots as $c)
                                            <tr>
                                                <td>{{ $c['name'] }}</td>
                                                @foreach(['manufacturing', 'science', 'reactions'] as $kind)
                                                    <td class="text-right {{ $c['free'][$kind] ? '' : 'im-num-zero' }}">{{ $c['free'][$kind] }} <span class="im-text-muted">/ {{ $c['slots'][$kind] }}</span></td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                        <tr class="im-row-total">
                                            <td>Total</td>
                                            @foreach(['manufacturing', 'science', 'reactions'] as $kind)
                                                <td class="text-right">{{ array_sum(array_map(fn ($c) => $c['free'][$kind], $slots)) }} <span class="im-text-muted">/ {{ array_sum(array_map(fn ($c) => $c['slots'][$kind], $slots)) }}</span></td>
                                            @endforeach
                                        </tr>
                                    </tbody>
                                </table>
                                <p class="im-text-muted mb-0">Slots come from Mass Production, Laboratory Operation, Mass Reactions and their advanced skills. A finished job holds its slot until it is delivered.</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- Recipe tree --}}
            @if($tree)
                <div class="card card-dark">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h4 class="card-title mb-0"><i class="fas fa-sitemap mr-2"></i> Recipe Tree</h4>
                        <div class="im-tree-controls">
                            <button type="button" class="im-mini-btn" onclick="imTreeToggle(true)"><i class="fas fa-angle-double-down"></i> Expand</button>
                            <button type="button" class="im-mini-btn" onclick="imTreeToggle(false)"><i class="fas fa-angle-double-up"></i> Collapse</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <p class="im-text-muted">How the recipe breaks down, each branch on its own, before stock and facility bonuses. Build Steps above is what to actually run.</p>
                        <div class="im-tree" id="im-tree">
                            <div class="im-tree-row im-tree-root" style="--im-depth: 0;">
                                <i class="fas fa-industry im-tree-bullet"></i>
                                <span class="im-tree-name">{{ $productName ?? $recipe['blueprint_name'] }}</span>
                                <span class="im-tree-qty">&times;{{ number_format($totalOutput) }}</span>
                            </div>
                            <div class="im-tree-children">
                                @include('industry-manager::calculator._tree_node', ['node' => $tree['root'], 'depth' => 1])
                            </div>
                        </div>
                    </div>
                </div>
            @endif

        @elseif(!$bp)
            {{-- Picker / empty state --}}
            <div class="card card-dark">
                <div class="card-header">
                    <h4 class="card-title mb-0"><i class="fas fa-hand-pointer mr-2"></i> Pick a blueprint</h4>
                </div>
                <div class="card-body">
                    @if($picker->isEmpty())
                        <p class="im-text-muted">No blueprints found for your characters or corporations yet. You can still paste a blueprint type ID above.</p>
                    @else
                        <p class="im-text-muted">Choose one of your blueprints to plan its build:</p>
                        <div class="im-picker-grid">
                            @foreach($picker->take(60) as $p)
                                <a href="{{ route('industry-manager.calculator', ['bp' => $p['type_id'], 'me' => $p['best_me'], 'te' => $p['best_te']]) }}" class="im-picker-item">
                                    <span class="im-picker-name">{{ $p['type_name'] }}</span>
                                    <span class="im-picker-meta">ME {{ $p['best_me'] }} / TE {{ $p['best_te'] }} · {{ $p['total'] }} owned</span>
                                </a>
                            @endforeach
                        </div>
                        @if($picker->count() > 60)
                            <p class="im-text-muted mt-2">Showing first 60 of {{ number_format($picker->count()) }} types. Use the <a href="{{ route('industry-manager.blueprints') }}">Blueprint Library</a> to find a specific one.</p>
                        @endif
                    @endif
                </div>
            </div>
        @endif

    </div>
</div>
@stop

@push('javascript')
<script>
    function imTreeToggle(open) {
        document.querySelectorAll('#im-tree details.im-tree-branch').forEach(function (d) {
            d.open = open;
        });
    }

    document.querySelectorAll('[data-im-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var source = document.getElementById(button.getAttribute('data-im-copy'));
            var note = function (which) {
                ['data-im-copy-hint', 'data-im-copied', 'data-im-copy-manual'].forEach(function (attr) {
                    document.querySelectorAll('[' + attr + ']').forEach(function (el) { el.classList.toggle('d-none', attr !== which); });
                });
            };
            var done = function () {
                source.classList.add('d-none');
                note('data-im-copied');
            };
            // Plain-HTTP installs have no clipboard API, and a browser can
            // refuse it over HTTPS too. The old copy command is the next try;
            // if that fails as well, the list stays on screen, selected.
            var fallback = function () {
                document.querySelectorAll('[data-im-copy]').forEach(function (other) {
                    document.getElementById(other.getAttribute('data-im-copy')).classList.add('d-none');
                });
                source.classList.remove('d-none');
                source.select();
                var copied = false;
                try {
                    copied = document.execCommand('copy');
                } catch (e) {
                    copied = false;
                }
                copied ? done() : note('data-im-copy-manual');
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(source.value).then(done, fallback);
            } else {
                fallback();
            }
        });
    });
</script>
@endpush
