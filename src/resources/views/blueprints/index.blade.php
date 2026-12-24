@extends('web::layouts.grids.12')

@section('title', 'Blueprints — Industry Manager')
@section('page_header', 'Blueprint Library')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/industry-manager/css/industry-manager.css') }}?v=6">
@endpush

@section('full')
<div class="industry-manager-wrapper">
    <div class="industry-manager">

        @unless($sdeReady)
            @include('industry-manager::_partials.sde_notice')
        @endunless

        <div class="card card-dark">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title mb-0"><i class="fas fa-scroll mr-2"></i> Blueprint Library</h3>
                <div class="im-owner-filter">
                    <a href="{{ route('industry-manager.blueprints') }}"
                       class="im-pill {{ $ownerFilter ? '' : 'active' }}">All</a>
                    <a href="{{ route('industry-manager.blueprints', ['owner' => 'character']) }}"
                       class="im-pill {{ $ownerFilter === 'character' ? 'active' : '' }}">My Characters</a>
                    <a href="{{ route('industry-manager.blueprints', ['owner' => 'corporation']) }}"
                       class="im-pill {{ $ownerFilter === 'corporation' ? 'active' : '' }}">My Corporations</a>
                </div>
            </div>
            <div class="card-body">
                <p class="im-text-muted">
                    Showing {{ number_format(count($rows)) }} blueprint type(s) across {{ number_format($totalBlueprints) }} blueprint(s) you can see. Originals and copies are grouped per type, with the ME and TE of the best one.
                    @can('industry-manager.calculate')
                        Click <strong>Calculate</strong> to break down what a blueprint needs to build.
                    @endcan
                </p>

                @if(empty($rows))
                    <div class="im-empty-state">
                        <i class="fas fa-scroll"></i>
                        <p>No blueprints found for your characters or corporations.</p>
                        <p class="im-text-muted">If you just added an API key, SeAT may still be syncing your blueprints. Check back shortly.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table id="im-blueprints-table" class="table im-table" style="width:100%">
                            <thead>
                                <tr>
                                    <th>Blueprint</th>
                                    <th class="text-center">Originals</th>
                                    <th class="text-center">Copies</th>
                                    <th class="text-center">Best ME</th>
                                    <th class="text-center">Best TE</th>
                                    <th>Owner(s)</th>
                                    @can('industry-manager.calculate')
                                        <th class="text-right">Action</th>
                                    @endcan
                                </tr>
                            </thead>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@stop

@push('javascript')
<script>
    $(function () {
        if (!$.fn.DataTable || !document.getElementById('im-blueprints-table')) {
            return;
        }

        // type id, name, originals, copies, best ME, best TE, owners
        var rows = @json($rows);
        var calculator = @json(auth()->user()->can('industry-manager.calculate') ? route('industry-manager.calculator') : null);
        var text = $.fn.dataTable.render.text().display;
        var count = function (badge) {
            return function (n, type) {
                if (type !== 'display') { return n; }
                return n > 0 ? '<span class="im-badge ' + badge + '">' + n + '</span>' : '<span class="im-text-muted">&mdash;</span>';
            };
        };
        var level = function (css) {
            return function (n, type) {
                return type === 'display' ? '<span class="im-eff ' + css + '">' + n + '</span>' : n;
            };
        };
        var columns = [
            { data: 1, render: function (name, type) { return type === 'display' ? '<span class="im-bp-name">' + text(name) + '</span>' : name; } },
            { data: 2, className: 'text-center', render: count('im-badge-bpo') },
            { data: 3, className: 'text-center', render: count('im-badge-bpc') },
            { data: 4, className: 'text-center', render: level('im-eff-me') },
            { data: 5, className: 'text-center', render: level('im-eff-te') },
            { data: 6, render: function (owners, type) { return type === 'display' ? '<span class="im-text-muted">' + text(owners) + '</span>' : owners; } }
        ];
        if (calculator) {
            columns.push({
                data: 0,
                className: 'text-right',
                orderable: false,
                searchable: false,
                render: function (id, type, row) {
                    return '<a href="' + calculator + '?bp=' + id + '&amp;me=' + row[4] + '&amp;te=' + row[5] + '" class="btn btn-sm btn-im-primary"><i class="fas fa-calculator mr-1"></i> Calculate</a>';
                }
            });
        }

        $('#im-blueprints-table').DataTable({
            data: rows,
            columns: columns,
            deferRender: true,
            order: [[0, 'asc']],
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']]
        });
    });
</script>
@endpush
