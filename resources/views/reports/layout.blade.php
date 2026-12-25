{{--
    The template of every PDF report (dompdf, made with App\Support\PdfReport): the letterhead (SAAT's logo and the
    system's name, once, at the top of the first page), the footer on every page (who generated it and
    when; PdfReport adds the page number) and the shared styles. A report extends it and fills:
      @section('title')    the report's name ("Attendance Report")
      @section('subtitle') optional: a line under the title (e.g. the activity or the student)
      @section('content')  the report itself (use the .meta, .totals and .records tables, and h2 for sections)
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>@yield('title') - SAAT</title>
    <style>
        /* formal: black on white, a serif face, ruled tables; no colours */
        @page { margin: 36px 40px 56px; }
        body { font-family: "Times New Roman", Times, serif; font-size: 10px; color: #000; }

        /* the letterhead (first page only) and the footer (every page) */
        header { height: 62px; border-bottom: 1.5px solid #000; margin-bottom: 16px; }
        header table { width: 100%; border-collapse: collapse; }
        header td { vertical-align: middle; }
        header .logo { width: 56px; }
        header .logo img { width: 48px; height: 48px; }
        header .brand { text-align: center; }
        header .name { font-size: 14px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.04em; }
        header .system { font-size: 9px; letter-spacing: 0.08em; }
        header .report { font-size: 11px; font-weight: bold; margin-top: 3px; text-transform: uppercase; }
        footer { position: fixed; bottom: -40px; left: 0; right: 0; height: 18px; border-top: 0.75px solid #000; padding-top: 4px; font-size: 8px; }

        /* the report's parts */
        h1 { font-size: 15px; margin: 0 0 2px; text-align: center; text-transform: uppercase; letter-spacing: 0.04em; }
        .subtitle { font-size: 11px; margin: 0 0 12px; text-align: center; }
        h2 { font-size: 11px; margin: 16px 0 6px; text-transform: uppercase; letter-spacing: 0.04em; border-bottom: 0.75px solid #000; padding-bottom: 2px; }
        .muted { color: #000; }
        .meta { margin: 0 0 12px; }
        .meta td { padding: 1px 14px 1px 0; }
        .meta td.muted { font-weight: bold; }
        .totals { width: 100%; margin: 0 0 12px; border-collapse: collapse; }
        .totals td { border: 0.75px solid #000; padding: 6px 8px; width: 25%; text-align: center; }
        .totals .muted { font-size: 8px; text-transform: uppercase; letter-spacing: 0.04em; }
        .totals .value { font-size: 13px; font-weight: bold; }
        table.records { width: 100%; border-collapse: collapse; }
        table.records th { border-top: 1px solid #000; border-bottom: 1px solid #000; text-align: left; padding: 5px 6px; font-size: 8px; text-transform: uppercase; letter-spacing: 0.03em; }
        table.records td { padding: 4px 6px; border-bottom: 0.5px solid #999; vertical-align: middle; }
        table.records td.muted { font-weight: bold; }
        .right, table.records th.right { text-align: right; }
        /* below the threshold: bold, with an asterisk (no colour) */
        .flag { font-weight: bold; }
        .flag:after { content: " *"; }
        /* a rate as a bar (partials/bar) */
        .track { position: relative; height: 9px; background: #e6e6e6; }
        .bar { height: 9px; background: #2e7d32; }
        .bar.below { background: #d32f2f; }
        .bar.near { background: #ed6c02; }
        .limit { position: absolute; top: -3px; width: 0; height: 15px; border-left: 1px solid #000; }
        .key span { display: inline-block; width: 9px; height: 9px; margin: 0 3px 0 10px; vertical-align: -1px; }
        .note { margin-top: 10px; font-size: 10px; line-height: 1.5; color: #333; }
        /* a list of check-ins (partials/check-in): under its activity (h2.group) and day (partials/day) */
        h2.group { font-size: 13px; margin-top: 22px; }
        .info { margin: 0 0 8px; }
        table.day { width: 100%; border-collapse: collapse; margin: 10px 0 0; }
        table.day td { background: #eee; padding: 4px 8px; font-weight: bold; }
        /* (the photos' size: three entries fill a page) */
        table.entry { width: 100%; border-collapse: collapse; border-bottom: 0.5px solid #999; page-break-inside: avoid; }
        table.entry td { vertical-align: top; padding: 6px 0; }
        table.entry td.number { width: 26px; padding-left: 8px; }
        .entry .who { font-size: 14px; font-weight: bold; }
        .entry .about { margin-top: 2px; font-size: 11px; }
        .entry table.details { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .entry table.details td { padding: 0 6px 10px 0; font-size: 12px; }
        .entry .label { font-size: 8px; text-transform: uppercase; letter-spacing: 0.04em; color: #444; margin-bottom: 1px; }
        .entry .strong { font-weight: bold; }
        table.entry td.photo { width: 219px; padding-left: 8px; text-align: center; }
        .entry .photo img { display: block; width: 219px; height: 292px; border: 0.5px solid #000; }
        .entry .no-photo { width: 219px; height: 154px; padding-top: 138px; border: 0.5px solid #999; font-size: 8px; color: #444; }
        .entry .caption { font-size: 8px; margin-top: 2px; }
        .keep { page-break-inside: avoid; }
    </style>
    @stack('styles')
</head>
<body>
    <header>
        <table>
            <tr>
                {{-- empty, as wide as the logo on the right, so the name stays centred --}}
                <td class="logo"></td>
                <td class="brand">
                    <div class="name">School Activity Attendance Tracker</div>
                    <div class="system">SAAT</div>
                </td>
                <td class="logo" style="text-align: right">@php($saat = \App\Support\PdfPhoto::asset('images/logo-icon.png'))@if ($saat)<img src="{{ $saat }}" alt="">@endif</td>
            </tr>
        </table>
    </header>

    <footer>
        Generated {{ $generatedAt->format('M d, Y h:i A') }} by {{ $generatedBy }}
    </footer>

    <h1>@yield('title')</h1>
    @hasSection('subtitle')
        <p class="subtitle">@yield('subtitle')</p>
    @endif

    @yield('content')
</body>
</html>
