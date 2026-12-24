@extends('web::layouts.grids.12')

@section('title', 'Help | Industry Manager')
@section('page_header', 'Help & Documentation')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">
        @include('industry-manager::help.partials.partner-card')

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
                    <li><strong>A failed import changes nothing.</strong> The tables keep the build they had, and the schedule tries again 6 hours later. @can('global.superuser') The Diagnostics page says why it failed. @endcan</li>
                </ul>

                <h4>What's in v1.0.0</h4>
                <ul class="im-text-muted">
                    <li><strong>Blueprint Library</strong> — your characters' and corporations' blueprints, grouped by type, with originals, copies and the ME and TE of the best one.</li>
                    <li><strong>Production Setup</strong> — where you build, whose skills count, the ME and TE of your components, and which hangars hold your stock. Saved per user and used on every calculation.</li>
                    <li><strong>Production Calculator</strong> — pick a blueprint, set runs, ME and TE, and get every build step in the order it can run, with your facility's bonuses applied. Each step shows what your hangars and running jobs already cover, how many runs and jobs are left, which of your blueprints fit, and whether it can start now. The Materials panel is your shopping list, and copies straight into the in-game Multibuy window.</li>
                    <li><strong>Job Slots</strong> — how many manufacturing, science and reaction jobs each of your characters can run, and how many are free.</li>
                    <li><strong>What to Build</strong> — every blueprint you can use, ranked by what a job slot earns in a day from it, held to the runs your copies have left and to what the market has listed. Products on thin markets are kept out of the ranking, so one odd order can't top the list.</li>
                    <li><strong>Research Planner</strong> — how long an original takes to research from its ME and TE now to where you want them, level by level, and what each ME level saves on a run.</li>
                    <li><strong>Recipe Tree</strong> — expand/collapse each buildable sub-component to see the whole manufacturing chain.</li>
                    <li><strong>Structures</strong> — your corporation's Engineering Complexes, Refineries and faction Fortizars, their fitted rigs, and the material, time and cost bonuses each one gives at the security of the system it stands in.</li>
                    <li><strong>Invention</strong> — every decryptor side by side: the chance with your skills, the copy you get, and what a T2 unit costs and earns.</li>
                    <li><strong>Reactions</strong> — every formula at your facility and skills, ranked by profit a day, with alchemy valued as what it refines into and thin markets at the bottom.</li>
                    <li><strong>Jobs</strong> and <strong>Planetary Industry</strong> — your industry jobs (running and ready ones first, then history), colonies, extractors, schematics with buy or make for every step, and PI projects that work out how long your planets need to reach a target. The Jobs page lists the last 90 days, with a link to everything older.</li>
                </ul>

                <h4>How material quantities are calculated</h4>
                <p class="im-text-muted">Per material, per job, Industry Manager uses EVE's formula: <code>required = max(runs, ceil(round(baseQuantity &times; runs &times; (1 - ME/100) &times; facility, 2)))</code>, where <em>facility</em> is your structure's material bonus times that of each rig that covers what the job makes. Parts the build makes for itself use the component ME and TE from your setup.</p>
                <p class="im-text-muted">Demand for a part is added up across every branch before its runs are worked out, so two branches that each need 30 of something made 100 at a time share one run. A build longer than the job length in your setup is split into even jobs, and each job's materials are rounded on their own, the way the game rounds them.</p>

                <h4>How stock is counted</h4>
                <ul class="im-text-muted">
                    <li><strong>Hangars:</strong> your characters' item hangars, and containers in them, if your setup counts them. Corporation hangar divisions count only where your setup ticks them, and only with the <em>Industry Manager: count corporation hangars</em> permission for that corporation. A corporation's CEO and directors hold it already.</li>
                    <li><strong>Running jobs:</strong> what open manufacturing and reaction jobs will deliver, including finished ones not yet delivered. It counts after what is already in your hangars.</li>
                    <li><strong>Not counted:</strong> assembled ships and modules, which a job won't take, ship cargo, deliveries, asset safety, and anything outside the facility's system if your setup says to count that system only. With no facility set, there's no system to limit it to and stock counts wherever it is.</li>
                    <li><strong>Jobs SeAT never saw closed:</strong> when a character's access lapses, a job can stay open in SeAT for good. One that ended more than 90 days ago no longer counts as stock or holds a slot, and the Jobs page calls it "Never closed".</li>
                    <li>All of it comes from SeAT's last sync, so a hangar emptied in the last hour can still look full.</li>
                    <li>The item you are calculating is never taken off its own job: the runs you ask for are the runs you get.</li>
                </ul>

                <h4>Job slots and job time</h4>
                <p class="im-text-muted">Slots come from Mass Production and Advanced Mass Production, Laboratory Operation and Advanced Laboratory Operation, and Mass Reactions and Advanced Mass Reactions: one of each kind, plus one per level. A finished job holds its slot until it is delivered. Job time uses the TE you set, your facility's time bonus, and the skills of the character your setup names: Industry and Advanced Industry for manufacturing, Reactions for reactions, Metallurgy, Research and Science for ME research, TE research and copying. The science and ship construction skills a blueprint asks for each take another 1% a level off building it, and Mutagenic Stabilization 2%. Skills count at the level that works now, so on a lapsed account Omega-only levels don't.</p>
                <p class="im-text-muted">Only an original can be researched, so the Research Planner starts from your best original, not from a copy.</p>

                <h4>How structure and rig bonuses work</h4>
                <p class="im-text-muted">A structure's own bonus is the same everywhere. A rig's bonus depends on the system's security, and not every rig scales the same way: most engineering rigs are worth 1.9&times; their base in low-sec and 2.1&times; in null-sec and wormholes, reaction rigs 1.1&times; in null, and Thukker rigs pay off only in low-sec. Industry Manager reads each rig's scaling from CCP's data rather than assuming one rule for all.</p>

                <h4>Cost and profit</h4>
                <p class="im-text-muted">With Manager Core installed, the calculator prices the build at the market you pick on the Setup page. Everything the build uses is valued at that market whether it comes from your hangars or not, so the profit doesn't change with what you hold. "Still to buy" is what you'd spend now on what's missing. Whole runs often make more of a part than the build uses, and that spare comes off the cost.</p>
                <p class="im-text-muted">Sales tax is 7.5%, less 11% of it per level of Accounting. The broker fee at an NPC station is 3%, less 0.3 points per level of Broker Relations, and never below 1%. Standings lower it further, so if you know your real fee, enter it on the Setup page. A player structure's owner sets its own fee, which Industry Manager can't see, so enter that there too. Buying through buy orders and selling through a sell order each pay the broker fee.</p>
                <p class="im-text-muted">Every part is built unless buying it is cheaper, and you can switch any part from the Build Steps and Materials lists. Your choices stay when you change the runs or the ME, and start over when you look up another blueprint. A part with an input that has no price is built, since there's nothing to compare. While any material has no price, or the market's broker fee isn't known, the page shows the cost as far as it's known and no profit.</p>

                <h4>Invention, reactions and planetary industry in ISK</h4>
                <p class="im-text-muted">Invention chance is CCP's base chance, raised by 1/40 per level of the encryption skill and 1/30 per level of each datacore skill, times the decryptor's modifier. The cost of a T2 unit counts the failed attempts: one attempt's datacores and decryptor, divided by the chance, spread across the copy's runs, plus the materials at the copy's ME. The T1 copy each attempt uses isn't priced, since most people copy their own. An ancient relic is used up the same way and does count.</p>
                <p class="im-text-muted">Reactions use your facility's material and time bonus and your Reactions skill. Alchemy's unrefined output hardly trades, so it's valued as what it refines into, at a reprocessing yield you set on the Reactions page. A structure refines at 50% before its rigs and your skills. An output with fewer sell orders than you set (5 to start with) is marked as a thin market and listed after the rest; for alchemy, that's the scarcest of what it refines into.</p>
                <p class="im-text-muted">Planetary industry compares buying each step with making it from inputs, each bought or made whichever is cheaper. Customs offices tax a percentage of CCP's fixed value for each tier (5 ISK for raw materials, 400 for P1, 7,200 for P2, 60,000 for P3 and 1,200,000 for P4), and an import pays half the export rate. The owner sets the rate, so enter yours. Raw materials are taken as extracted where they're processed, so they pay no import. When one side has no price, the page says which, and doesn't call the other one cheaper.</p>
                <p class="im-text-muted">A PI project adds up what your targets need in every tier and works out how long your assigned planets take to make it at the rate they run now. An extractor counts only while its program runs. SeAT can't see whether a factory has its inputs, so factories count as always running.</p>

                <h4>What to Build</h4>
                <p class="im-text-muted">Each blueprint is costed at its own ME and TE, with every part built or bought the way the calculator would choose, and ranked by the profit a day of the final job's slot. If you hold several of a type, the one that earns most is listed.</p>
                <ul class="im-text-muted">
                    <li><strong>Units a day</strong> are what one slot makes in a day, but never more than your copies have runs left for, nor more than the market has listed. If you sell to buy orders, it's what those orders want.</li>
                    <li><strong>Invented copies</strong> carry their share of the invention: datacores, decryptor, relic and failed attempts, with your skills. A copy doesn't say how it was invented, so the decryptor is read from its ME and TE.</li>
                    <li><strong>Copies from a drop, a loyalty store or a trade</strong> are marked, because nothing in SeAT says what they cost you. Take that off the profit yourself.</li>
                </ul>
                <p class="im-text-muted">Manager Core records what's listed on a market, not what trades, so a product with fewer sell orders than you set (5 to start with) goes under Thin markets instead of the ranking. Blueprints with a missing price wait under Not priced yet; Manager Core fetches what's missing, so most fill in within minutes.</p>

                <h4>Coming next</h4>
                <ul class="im-text-muted">
                    <li><strong>Job install fees</strong> — what each job costs to start where you build, and so how many runs a round of research takes to pay for itself.</li>
                </ul>

                <h4>For plugin administrators</h4>
                <ul class="im-text-muted">
                    <li><strong>No ESI calls</strong> from this plugin. SeAT does the syncing; Industry Manager only reads, apart from fetching CCP's static data from <code>developers.eveonline.com</code>.</li>
                    <li><strong>Blueprints</strong> come from SeAT's <code>character_blueprints</code> / <code>corporation_blueprints</code>. If a page is empty, SeAT may still be syncing — check SeAT's status page.</li>
                    <li><strong>Facilities:</strong> structures your corporations own are picked up with their fitted rigs. Add the ones your members use but don't own, with their rigs, on the Settings page; every user can then pick them in their setup.</li>
                    <li><strong>Prices:</strong> Manager Core keeps the prices these pages use fresh. Once a day Industry Manager tells it to stop for any that no page has needed for two weeks, so its list follows what your members look at.</li>
                    <li><strong>Corporation hangars</strong> need the <em>Industry Manager: count corporation hangars</em> permission, a corporation permission, so a role can limit it to chosen corporations.</li>
                    @can('global.superuser')
                        <li><strong><a href="{{ route('industry-manager.diagnostic') }}">Diagnostics</a></strong> is in the sidebar for SeAT admins only, right above Settings: health checks for the static data, row counts per table, the import history, and a line-by-line material trace.</li>
                    @endcan
                </ul>

                <h4>Commands</h4>
                <p class="im-text-muted">You never need these; the schedule runs both. The import is for loading data straight after installing, or for a server that cannot reach CCP.</p>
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
                        <tr>
                            <td><code>docker exec -it seat-docker-front-1 php artisan industry-manager:release-prices</code></td>
                            <td>Runs daily. Tells Manager Core to stop refreshing prices no page has needed for two weeks. It does nothing in its first two weeks, while it learns which ones are in use.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@stop
