{{-- What the bars' colours mean (partials/bar). --}}
@php($threshold = round($threshold ?? (float) config('attendance_analysis.alert_threshold', 75)))
<span class="key"><span style="background: #2e7d32"></span>{{ $threshold + 10 }}% and up <span style="background: #ed6c02"></span>{{ $threshold }}-{{ $threshold + 10 }}% <span style="background: #d32f2f"></span>below {{ $threshold }}%; the line marks the {{ $threshold }}% threshold.</span>
