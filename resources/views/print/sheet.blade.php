<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $documents[0]->name ?? 'Print' }}</title>
        <style>
            @page { size: A4 {{ ($documents[0]->landscape ?? false) ? 'landscape' : 'portrait' }}; margin: 12mm 10mm; }
            * { box-sizing: border-box; }
            body { margin: 0; color: #000; background: #e5e7eb; font: 12px/1.35 Arial, "Noto Sans Bengali", sans-serif; }
            .toolbar { position: sticky; top: 0; display: flex; gap: 8px; justify-content: center; padding: 12px; background: #fff; border-bottom: 1px solid #d1d5db; }
            .toolbar button { padding: 8px 20px; border: 1px solid #1d4ed8; border-radius: 6px; background: #1d4ed8; color: #fff; font: inherit; font-size: 14px; cursor: pointer; }
            .toolbar button + button { background: #fff; color: #1d4ed8; }
            .page { width: 190mm; margin: 16px auto; padding: 10mm; background: #fff; }
            .page.landscape { width: 277mm; }
            .page + .page { break-before: page; }
            header { display: flex; align-items: center; justify-content: center; gap: 14px; margin-bottom: 8px; text-align: center; }
            header img { height: 44px; }
            header p { margin: 0; font-weight: 700; }
            header p:first-child { font-size: 16px; }
            .details p { margin: 2px 0; font-weight: 600; white-space: pre-wrap; }
            table { width: 100%; margin-top: 6px; border-collapse: collapse; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
            th, td { padding: 3px 5px; border: 1px solid #000; text-align: left; vertical-align: middle; }
            th, .summary td { background: #eee; font-weight: 700; }
            th, .center { text-align: center; }
            .dense th, .dense td { padding: 2px; font-size: 9px; }
            .notes { margin-top: 8px; }
            .notes p { margin: 2px 0; }
            .empty { padding: 16px; text-align: center; }
            .signatures { display: flex; justify-content: space-between; gap: 24px; margin-top: 48px; break-inside: avoid; }
            .signatures span { flex: 1; padding-top: 4px; border-top: 1px solid #000; text-align: center; }
            @media print {
                body { background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                .toolbar { display: none; }
                .page, .page.landscape { width: auto; margin: 0; padding: 0; }
            }
        </style>
    </head>
    <body>
        <div class="toolbar">
            <button type="button" onclick="window.print()">Print</button>
            <button type="button" onclick="window.close()">Close</button>
        </div>

        @foreach ($documents as $document)
            <section @class(['page', 'landscape' => $document->landscape])>
                <header>
                    <img src="{{ asset('images/dipti-logo.webp') }}" alt="DIPTI">
                    <div>
                        @foreach ($document->titles as $title)
                            <p>{{ $title }}</p>
                        @endforeach
                    </div>
                </header>

                <div class="details">
                    @foreach ($document->details as $detail)
                        <p>{{ $detail }}</p>
                    @endforeach
                </div>

                <table @class(['dense' => count($document->columns) > 16])>
                    <thead>
                        @if ($document->groups !== [])
                            <tr>
                                @foreach ($document->groups as $group)
                                    <th colspan="{{ $group['span'] }}">{{ $group['label'] }}</th>
                                @endforeach
                            </tr>
                        @endif
                        <tr>
                            @foreach ($document->columns as $column)
                                <th>{{ $column['label'] }}</th>
                            @endforeach
                        </tr>
                        @foreach ($document->summaryRows as $row)
                            <tr class="summary">
                                @foreach ($row as $index => $value)
                                    <td @class(['center' => ($document->columns[$index]['align'] ?? 'left') === 'center'])>{{ $value }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </thead>
                    <tbody>
                        @forelse ($document->rows as $row)
                            <tr>
                                @foreach ($row as $index => $value)
                                    <td @class(['center' => ($document->columns[$index]['align'] ?? 'left') === 'center'])>{{ $value }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td class="empty" colspan="{{ count($document->columns) }}">No records yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>

                @if ($document->notes !== [])
                    <div class="notes">
                        @foreach ($document->notes as $note)
                            <p>{{ $note }}</p>
                        @endforeach
                    </div>
                @endif

                @if ($document->signatures !== [])
                    <div class="signatures">
                        @foreach ($document->signatures as $signature)
                            <span>{{ $signature }}</span>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach

        <script>
            window.addEventListener('load', () => window.print());
        </script>
    </body>
</html>
