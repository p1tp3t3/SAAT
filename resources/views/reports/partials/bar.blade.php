{{-- A rate (0-100, null: none) as a bar: green at the threshold + 10 and up, orange from the threshold, red below it; the line marks the threshold. --}}
@php($threshold = $threshold ?? (float) config('attendance_analysis.alert_threshold', 75))
@if ($value !== null)
    <div class="track">
        <div class="bar {{ $value < $threshold ? 'below' : ($value < $threshold + 10 ? 'near' : '') }}" style="width: {{ min(100, max(0, (float) $value)) }}%"></div>
        <div class="limit" style="left: {{ $threshold }}%"></div>
    </div>
@endif
