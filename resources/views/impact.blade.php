@if ($preview)
    <div>
        <p>Deleting this record can affect {{ number_format($preview->totalRelatedRows()) }} related rows.</p>
        <table class="w-full text-sm">
            <caption class="sr-only">Potential cascade deletions by table</caption>
            <thead><tr><th scope="col" class="text-start">Table</th><th scope="col" class="text-end">Affected rows</th></tr></thead>
            <tbody>
                @foreach ($preview->tables as $impact)
                    <tr><td>{{ $impact->table }}</td><td class="text-end">{{ number_format($impact->rows) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><th scope="row" class="text-start">Total including this record</th><td class="text-end">{{ number_format($preview->totalAffectedRows()) }}</td></tr></tfoot>
        </table>
        <p>Counts may change before deletion. Other constraints can still prevent deletion.</p>
    </div>
@else
    <p role="alert">A complete cascade preview is unavailable. Deletion is disabled. For soft deletion, use Filament's standard delete action.</p>
@endif
