{{-- The heading of a day's check-ins: "Day 1 Morning · Tuesday, November 10, 2026" and how many (activity, slot, records). --}}
<table class="day">
    <tr>
        <td>
            @if ($activity && $activity->dayCount() > 1 && ($day = $activity->dayOfSlot($slot))) {{ $activity->dayName($day) }} · @endif
            {{ \Illuminate\Support\Carbon::parse($records->first()->dayDate())->format('l, F d, Y') }}
        </td>
        <td class="right">{{ $records->count() }} {{ \Illuminate\Support\Str::plural('record', $records->count()) }}</td>
    </tr>
</table>
