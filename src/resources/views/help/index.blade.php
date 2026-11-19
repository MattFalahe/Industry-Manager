@extends('web::layouts.grids.12')

@section('title', 'Help | Industry Manager')
@section('page_header', 'Help & Documentation')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=4">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">
        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-question-circle mr-2"></i> Help &amp; Documentation</h3>
            </div>
            <div class="card-body">
                <h4>Static data from CCP</h4>
                <p class="im-text-muted">The production calculator, schematics, invention, reactions and the structure bonuses all need EVE's static data: what each blueprint or schematic consumes and produces, how long it takes, and what each structure and rig is worth. Industry Manager downloads CCP's static data export itself and keeps it in its own tables. It does not use SeAT's copy, so it is never held back to an older build.</p>
                <ul class="im-text-muted">
                    <li><strong>First import:</strong> within an hour of installing, from SeAT's hourly schedule. Until then those pages show a "recipe data not loaded yet" notice. Pages built on data SeAT syncs (blueprints, jobs, structures, planetary colonies) work from the start.</li>
                    <li><strong>Updates:</strong> the hourly check asks CCP for a new build at most every 20 hours and downloads it only when something Industry Manager uses has changed. It imports again every 30 days regardless.</li>
                    <li><strong>A failed import changes nothing.</strong> The tables keep the build they had, and the schedule tries again 6 hours later. The Diagnostic page says why it failed.</li>
                </ul>

                <h4>What's in v1.0.0</h4>
                <ul class="im-text-muted">
                    <li><strong>Blueprint Library</strong> — your characters' and corporations' blueprints, grouped by type, with originals/copies and best ME/TE.</li>
                    <li><strong>Production Calculator</strong> — pick a blueprint, set ME and runs, and get the exact material list plus a full recursive build tree down to base materials. The "Base Materials" panel is your shopping list.</li>
                    <li><strong>Production Tree</strong> — expand/collapse each buildable sub-component to see the whole manufacturing chain.</li>
                    <li><strong>Structures</strong> — your corporation's Engineering Complexes, Refineries and faction Fortizars, their fitted rigs, and the material, time and cost bonuses each one gives at the security of the system it stands in.</li>
                    <li><strong>Invention &amp; Reactions</strong> — T2 invention chances and the datacores each attempt needs, and reaction formulas.</li>
                    <li><strong>Jobs</strong> and <strong>Planetary Industry</strong> — your industry jobs (running and ready ones first, then history), colonies, extractors, schematics and PI projects.</li>
                </ul>

                <h4>How material quantities are calculated</h4>
                <p class="im-text-muted">Per material, Industry Manager uses EVE's formula: <code>required = max(runs, ceil(round(baseQuantity &times; runs &times; (1 - ME/100), 2)))</code>. Deeper components in the tree use the "Sub-build ME" you choose (default 0). The calculator does not apply structure and rig bonuses yet; the Structures page shows what yours are worth.</p>

                <h4>How structure and rig bonuses work</h4>
                <p class="im-text-muted">A structure's own bonus is the same everywhere. A rig's bonus depends on the system's security, and not every rig scales the same way: most engineering rigs are worth 1.9&times; their base in low-sec and 2.1&times; in null-sec and wormholes, reaction rigs 1.1&times; in null, and Thukker rigs pay off only in low-sec. Industry Manager reads each rig's scaling from CCP's data rather than assuming one rule for all.</p>

                <h4>Coming next</h4>
                <ul class="im-text-muted">
                    <li><strong>Structure and rig bonuses in the calculator</strong> — pick where you build and get quantities and times with your structure's bonuses applied.</li>
                    <li><strong>ISK valuation</strong> — material cost, product value, and build-vs-buy, via Manager Core pricing.</li>
                </ul>

                <h4>For plugin administrators</h4>
                <ul class="im-text-muted">
                    <li><strong>No ESI calls</strong> from this plugin. SeAT does the syncing; Industry Manager only reads, apart from fetching CCP's static data from <code>developers.eveonline.com</code>.</li>
                    <li><strong>Blueprints</strong> come from SeAT's <code>character_blueprints</code> / <code>corporation_blueprints</code>. If a page is empty, SeAT may still be syncing — check SeAT's status page.</li>
                    <li><strong>Diagnostic</strong> lives at <code>/industry-manager/diagnostic</code> (admin-only, not in the sidebar): health checks for the static data, row counts per table, the import history, and a line-by-line material trace.</li>
                </ul>

                <h4>Importing static data by hand</h4>
                <p class="im-text-muted">You never need to; the schedule does it. These are for loading data straight after installing, or for a server that cannot reach CCP.</p>
                <table class="table im-table im-table-compact">
                    <thead><tr><th>Command</th><th>What it does</th></tr></thead>
                    <tbody>
                        <tr>
                            <td><code>docker exec -it seat-docker-front-1 php artisan industry-manager:sde-import</code></td>
                            <td>Asks CCP for its latest build and imports it now if something Industry Manager uses changed.</td>
                        </tr>
                        <tr>
                            <td><code>--force</code></td>
                            <td>Imports even when the loaded build is current.</td>
                        </tr>
                        <tr>
                            <td><code>--build=3714173</code></td>
                            <td>Pins Industry Manager to that build and imports it. The schedule leaves a pinned build alone until you run <code>--build=latest</code>, which follows CCP again.</td>
                        </tr>
                        <tr>
                            <td><code>--file=/path/to/eve-online-static-data-3714173-jsonl.zip</code></td>
                            <td>Imports a JSONL export zip you downloaded yourself, for a server that cannot reach CCP. The path is inside the SeAT container.</td>
                        </tr>
                        <tr>
                            <td><code>--scheduled</code></td>
                            <td>What the hourly schedule runs: asks CCP at most every 20 hours and hands the download to the queue.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@stop
