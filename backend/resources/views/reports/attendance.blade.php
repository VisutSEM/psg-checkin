<h2 style="margin: 0 0 6px;">PSG-Checkin Daily Attendance Report</h2>
<p style="margin: 0 0 10px;">
    <strong>Branch:</strong> {{ $branch->name }}<br>
    <strong>Date:</strong> {{ $date }}<br>
    <strong>Total users scanned:</strong> {{ $summary['total'] ?? $rows->count() }}
    @isset($summary)
        &nbsp;|&nbsp; <strong>Early:</strong> {{ $summary['earlyCount'] }}
        &nbsp;|&nbsp; <strong>Good:</strong> {{ $summary['goodCount'] }}
        &nbsp;|&nbsp; <strong>Late:</strong> {{ $summary['lateCount'] }}<br>
        <strong>Checked out:</strong> {{ $summary['checkedOut'] }}
        &nbsp;|&nbsp; <strong>Pending check-out:</strong> {{ $summary['openCount'] }}
    @endisset
</p>

<table width="100%" border="1" cellpadding="6" style="border-collapse: collapse; font-size: 11px;">
    <thead>
        <tr style="background: #f1f5f9;">
            <th>#</th>
            <th>Name</th>
            <th>Position</th>
            <th>Check-in</th>
            <th>In Status</th>
            <th>Check-out</th>
            <th>Out Status</th>
            <th>Hours</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($rows as $row)
        @php($status = $row->checkInStatus())
        @php($outStatus = $row->checkOutStatus())
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ $row->user->name }}</td>
            <td>{{ $row->user->position ?: '-' }}</td>
            <td>{{ $row->check_in_at->format('d/m H:i') }}</td>
            <td style="color: {{ $status === 'late' ? '#b91c1c' : ($status === 'good' ? '#1d4ed8' : '#047857') }}; font-weight: bold">{{ $status === 'good' ? 'GOOD' : ucfirst($status) }}</td>
            <td>{{ $row->check_out_at?->format('d/m H:i') ?? 'No check-out' }}</td>
            <td style="color: {{ $outStatus === 'early' ? '#c2410c' : ($outStatus === 'good' ? '#1d4ed8' : '#64748b') }}; font-weight: bold">{{ $outStatus === 'good' ? 'GOOD' : ($outStatus ? ucfirst($outStatus) : '-') }}</td>
            <td>{{ $row->check_out_at ? gmdate('H:i', (int) $row->check_in_at->diffInSeconds($row->check_out_at, true)) : '-' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
