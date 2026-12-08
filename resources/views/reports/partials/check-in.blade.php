{{--
    One check-in of a report's list: its number, who (or which activity), the details, and the photos at the right.
      @include('reports.partials.check-in', [
          'number' => 1, 'name' => 'Ana Cruz', 'about' => '2026-00001 · BSIT',
          'details' => ['Time In' => '7:54 AM', 'Time Out' => null, ...],     (empty ones show a dash)
          'photos' => ['Time In' => $src, 'Time Out' => null],                (data URIs from App\Support\PdfPhoto)
      ])
    The details and photos are in the same place in every entry; without any photo the entry is only its text.
    An entry is never split between two pages.
--}}
<table class="entry">
    <tr>
        <td class="number">{{ $number }}.</td>
        <td>
            <div class="who">{{ $name }}</div>
            @if (filled($about ?? null))<div class="about">{{ $about }}</div>@endif
            <table class="details">
                @foreach ($details as $label => $value)
                    <tr><td><div class="label">{{ $label }}</div><div class="{{ $value === 'Late' || $value === 'Absent' ? 'strong' : '' }}">{{ filled($value) ? $value : '—' }}</div></td></tr>
                @endforeach
            </table>
        </td>
        @if (array_filter($photos ?? []))
            @foreach ($photos as $caption => $src)
                <td class="photo">
                    @if ($src)<img src="{{ $src }}" alt="">@else<div class="no-photo">No photo</div>@endif
                    <div class="caption">{{ $caption }}</div>
                </td>
            @endforeach
        @endif
    </tr>
</table>
