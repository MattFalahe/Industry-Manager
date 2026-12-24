@extends('web::layouts.grids.12')

@section('title', 'Jobs — Industry Manager')
@section('page_header', 'Industry Jobs')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        <div class="row">
            <div class="col-md-3 col-6">
                <div class="im-stat-card im-stat-mini">
                    <div class="im-stat-label">In Progress</div>
                    <div class="im-stat-value">{{ number_format($counts['in_progress']) }}</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="im-stat-card im-stat-mini">
                    <div class="im-stat-label">Ready to Deliver</div>
                    <div class="im-stat-value im-text-ready">{{ number_format($counts['ready']) }}</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="im-stat-card im-stat-mini">
                    <div class="im-stat-label">Paused</div>
                    <div class="im-stat-value">{{ number_format($counts['paused']) }}</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="im-stat-card im-stat-mini">
                    <div class="im-stat-label">{{ $everything ? 'Delivered' : 'Delivered, ' . $historyDays . ' days' }}</div>
                    <div class="im-stat-value im-text-muted">{{ number_format($counts['delivered']) }}</div>
                </div>
            </div>
        </div>

        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="fas fa-cogs mr-2"></i> Industry Jobs</h3>
            </div>
            <div class="card-body">
                @if(empty($rows))
                    <div class="im-empty-state">
                        <i class="fas fa-cogs"></i>
                        <p>{{ $everything ? 'No industry jobs found for your characters or corporations.' : 'No industry jobs in the last ' . $historyDays . ' days for your characters or corporations.' }}</p>
                        <p class="im-text-muted">SeAT syncs jobs periodically. If you just started one, check back after the next sync.</p>
                        @unless($everything)
                            <p><a href="{{ route('industry-manager.jobs', ['history' => 'all']) }}">Show older jobs</a></p>
                        @endunless
                    </div>
                @else
                    <div class="table-responsive">
                        <table id="im-jobs-table" class="table im-table" style="width:100%">
                            <thead>
                                <tr>
                                    <th>Activity</th>
                                    <th>Blueprint → Product</th>
                                    <th class="text-center">Runs</th>
                                    <th>Installer</th>
                                    <th>Facility</th>
                                    <th class="text-center">Status</th>
                                    <th>ETA</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                    <p class="im-text-muted mt-2"><i class="fas fa-info-circle mr-1"></i> ETAs convert EVE (UTC) time to your local time. Job data reflects SeAT's last sync.
                        @if($everything)
                            A job marked "Never closed" ended more than {{ \IndustryManager\Helpers\OpenJobs::ABANDONED_AFTER_DAYS }} days ago and SeAT never saw it delivered, most often because the character's access had lapsed. It holds no slot and isn't counted as stock.
                            <a href="{{ route('industry-manager.jobs') }}">Show the last {{ $historyDays }} days only</a>
                        @else
                            Jobs that ended more than {{ $historyDays }} days ago aren't listed. <a href="{{ route('industry-manager.jobs', ['history' => 'all']) }}">Show all of them</a>
                        @endif
                    </p>
                @endif
            </div>
        </div>
    </div>
</div>
@stop

@push('javascript')
<script>
    (function () {
        function fmtRemaining(ms) {
            if (ms <= 0) return null;
            var s = Math.floor(ms / 1000);
            var d = Math.floor(s / 86400); s -= d * 86400;
            var h = Math.floor(s / 3600); s -= h * 3600;
            var m = Math.floor(s / 60);
            var parts = [];
            if (d) parts.push(d + 'd');
            if (h) parts.push(h + 'h');
            if (!d) parts.push(m + 'm');
            return parts.join(' ');
        }

        function parseEve(str) {
            if (!str) return null;
            // SeAT stores UTC 'YYYY-MM-DD HH:MM:SS'; treat as UTC.
            var iso = str.replace(' ', 'T');
            if (!/[zZ]|[+-]\d\d:?\d\d$/.test(iso)) iso += 'Z';
            var d = new Date(iso);
            return isNaN(d.getTime()) ? null : d;
        }

        function tick() {
            var now = Date.now();
            document.querySelectorAll('.im-eta').forEach(function (el) {
                var end = parseEve(el.getAttribute('data-end'));
                var state = el.getAttribute('data-state');
                if (!end) { el.textContent = '—'; return; }
                var local = end.toLocaleString();
                if (state === 'in_progress' || state === 'ready') {
                    var remaining = state === 'in_progress' ? fmtRemaining(end.getTime() - now) : null;
                    if (remaining) {
                        el.innerHTML = '<span class="im-eta-remaining">' + remaining + '</span> <span class="im-eta-local">' + local + '</span>';
                    } else {
                        el.innerHTML = '<span class="im-eta-done">Complete</span> <span class="im-eta-local">' + local + '</span>';
                    }
                } else {
                    el.innerHTML = '<span class="im-eta-local">' + local + '</span>';
                }
            });
        }

        setInterval(tick, 60000);

        $(function () {
            if (!$.fn.DataTable || !document.getElementById('im-jobs-table')) {
                return;
            }

            // activity, blueprint, product, runs, installer, facility, state, end date
            var rows = @json($rows);
            var icons = @json((object) $activities);
            var states = {
                in_progress: ['active', 'In progress'],
                abandoned: ['reverted', 'Never closed']
            };
            var text = $.fn.dataTable.render.text().display;
            var muted = function (value, type) {
                return type === 'display' ? '<span class="im-text-muted">' + (value ? text(value) : '&mdash;') + '</span>' : (value || '');
            };

            // Keeps the server's order: jobs still to deal with first, history after.
            $('#im-jobs-table').DataTable({
                data: rows,
                deferRender: true,
                order: [],
                pageLength: 25,
                // Only the rows on screen exist, so each draw has new times to fill in.
                drawCallback: tick,
                columns: [
                    { data: 0, render: function (name, type) { return type === 'display' ? '<i class="' + icons[name] + ' mr-1 im-text-muted"></i> ' + text(name) : name; } },
                    {
                        data: 1,
                        render: function (blueprint, type, row) {
                            if (type !== 'display') { return blueprint + ' ' + (row[2] || ''); }
                            return '<span class="im-bp-name">' + text(blueprint) + '</span>'
                                + (row[2] ? '<span class="im-text-muted"> &rarr; ' + text(row[2]) + '</span>' : '');
                        }
                    },
                    { data: 3, className: 'text-center', render: function (runs, type) { return type === 'display' ? runs.toLocaleString('en-US') : runs; } },
                    { data: 4, render: muted },
                    { data: 5, render: muted },
                    {
                        data: 6,
                        className: 'text-center',
                        render: function (state, type) {
                            var known = states[state] || [state, state.charAt(0).toUpperCase() + state.slice(1)];
                            return type === 'display' ? '<span class="im-badge im-status-' + text(known[0]) + '">' + text(known[1]) + '</span>' : known[1];
                        }
                    },
                    {
                        data: 7,
                        render: function (end, type, row) {
                            if (type !== 'display') { return end || ''; }
                            return '<span class="im-eta" data-end="' + text(end || '') + '" data-state="' + text(row[6]) + '"></span>';
                        }
                    }
                ]
            });
        });
    })();
</script>
@endpush
