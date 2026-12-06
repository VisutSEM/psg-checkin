<h2>PSG-Checkin Attendance Report</h2>
<p>Branch: {{ $branch->name }}<br>Date: {{ $date }}<br>Total staff: {{ $rows->count() }}</p>

<table width="100%" border="1" cellpadding="6" style="border-collapse: collapse">
    <thead>
        <tr><th>#</th><th>Name</th><th>Check-in</th><th>Status</th><th>Check-out</th><th>Hours</th></tr>
    </thead>
    <tbody>
    @foreach ($rows as $row)
        @php($status = $row->checkInStatus())
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ $row->user->name }}</td>
            <td>{{ $row->check_in_at->format('d/m H:i') }}</td>
            <td style="color: {{ $status === 'late' ? '#b91c1c' : '#047857' }}; font-weight: bold">{{ ucfirst($status) }}</td>
            <td>{{ $row->check_out_at?->format('d/m H:i') ?? 'No check-out' }}</td>
            <td>{{ $row->check_out_at ? gmdate('H:i', (int) $row->check_in_at->diffInSeconds($row->check_out_at, true)) : '-' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
