@if ($preview)
    <div style="display: grid; gap: 1rem;">
        <p>Deleting this record can affect <strong>{{ number_format($preview->totalRelatedRows()) }} related rows</strong>.</p>
        <table style="width: 100%; border-collapse: collapse; font-size: .875rem;">
            <caption style="text-align: start; padding-bottom: .75rem; font-weight: 600;">Potential cascade deletions by table</caption>
            <thead><tr><th scope="col" style="text-align: start; padding: .5rem 0;">Table</th><th scope="col" style="text-align: end; padding: .5rem 0;">Affected rows</th></tr></thead>
            <tbody>
                @foreach ($preview->tables as $impact)
                    <tr style="border-top: 1px solid rgb(128 128 128 / .2);"><td style="padding: .5rem 0;">{{ $impact->table }}</td><td style="text-align: end; padding: .5rem 0; font-variant-numeric: tabular-nums;">{{ number_format($impact->rows) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr style="border-top: 1px solid rgb(128 128 128 / .4);"><th scope="row" style="text-align: start; padding-top: .75rem;">Total including this record</th><td style="text-align: end; padding-top: .75rem; font-weight: 600;">{{ number_format($preview->totalAffectedRows()) }}</td></tr></tfoot>
        </table>
        @if ($preview->hasBlockers())
            <div role="alert">
                <p><strong>Potential deletion blockers</strong></p>
                <ul>
                    @foreach ($preview->blockers as $blocker)
                        <li>{{ $blocker->table }}: {{ number_format($blocker->rows) }} references to {{ $blocker->referencedTable }} ({{ $blocker->rule }}, {{ $blocker->constraint }}).</li>
                    @endforeach
                </ul>
                <p>Deletion is disabled. Review these constraints before proceeding.</p>
            </div>
        @endif
        <p>Counts may change before deletion. Other constraints can still prevent deletion.</p>
    </div>
@else
    <p role="alert">A complete cascade preview is unavailable. Deletion is disabled. For soft deletion, use Filament's standard delete action.</p>
@endif
