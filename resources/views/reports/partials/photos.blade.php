{{--
    A check-in's photos, in their own row under the record's row (table.records), large enough to print:
      @include('reports.partials.photos', ['photos' => ['Time In · 07:45 AM' => $src, ...], 'columns' => 9])
    photos: caption => data URI (from App\Support\PdfPhoto; null entries are left out); columns: the table's columns.
    The record's row before it has the class "with-photos" (no line between the two). Nothing without a photo.
--}}
@php($photos = array_filter($photos ?? []))
@if ($photos)
    <tr class="photos">
        <td></td>
        <td colspan="{{ $columns - 1 }}">
            @foreach ($photos as $caption => $src)
                <div class="photo-box">
                    <img src="{{ $src }}" alt="">
                    <div class="caption">{{ $caption }}</div>
                </div>
            @endforeach
        </td>
    </tr>
@endif
