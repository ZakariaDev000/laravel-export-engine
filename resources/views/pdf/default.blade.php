<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title ?? 'Export' }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #1a1a1a;
            padding: 20px;
        }

        h1 {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .meta {
            font-size: 9px;
            color: #666;
            margin-bottom: 16px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        thead th {
            background-color: #f3f4f6;
            border-bottom: 2px solid #d1d5db;
            padding: 6px 8px;
            text-align: left;
            font-weight: 600;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #374151;
        }

        tbody td {
            padding: 5px 8px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
        }

        tbody tr:nth-child(even) {
            background-color: #f9fafb;
        }

        .footer {
            margin-top: 20px;
            font-size: 8px;
            color: #9ca3af;
            text-align: right;
        }
    </style>
</head>
<body>
    <h1>{{ $title ?? 'Export' }}</h1>
    <div class="meta">
        Generated on {{ now()->format('d/m/Y H:i') }} &mdash; {{ count($rows) }} record{{ count($rows) !== 1 ? 's' : '' }}
    </div>

    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th>{{ $column->label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td>{{ $row[$column->key] ?? '' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}" style="text-align: center; padding: 20px; color: #9ca3af;">
                        No data to display.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Powered by Laravel Export Engine
    </div>
</body>
</html>
