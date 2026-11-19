{{-- Shown while the plugin's static data tables are empty: a new install
     before its first import, or a box that has never reached CCP. --}}
<div class="im-sde-notice">
    <h4><i class="fas fa-circle-info mr-2"></i> Recipe data not loaded yet</h4>
    <p>The production calculator, schematics, invention and reactions need EVE's blueprint and schematic data. Industry Manager imports it from CCP by itself, within an hour of being installed.</p>
    <p class="im-text-muted">Everything else already works from data SeAT syncs: your blueprints, industry jobs, structures and planetary colonies.</p>
    @if(auth()->user() && auth()->user()->can('industry-manager.admin'))
        <p class="im-text-muted">To load it now: <code>docker exec -it seat-docker-front-1 php artisan industry-manager:sde-import</code>. The <a href="{{ route('industry-manager.diagnostic') }}">Diagnostic</a> page shows why an import failed.</p>
    @endif
</div>
