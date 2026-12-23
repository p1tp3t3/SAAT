<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * A PDF report from a view that extends reports.layout: rendered, then "Page X of Y" written at the bottom right of
 * every page (dompdf cannot count the pages in CSS).
 */
class PdfReport
{
    /** @param  callable(int): void|null  $onPage  called after each page is drawn, with how many are drawn so far */
    public static function make(string $view, array $data, string $orientation = 'portrait', ?callable $onPage = null): DomPdf
    {
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', $orientation);
        if ($onPage) {
            $pages = 0;
            $pdf->getDomPDF()->setCallbacks([['event' => 'end_page_render', 'f' => function () use (&$pages, $onPage) {
                $onPage(++$pages);
            }]]);
        }
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('Times-Roman');
        // the footer's line, at the right margin (30pt) and level with the footer's text
        $canvas->page_text($canvas->get_width() - 70, $canvas->get_height() - 27, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0, 0, 0]);

        return $pdf;
    }
}
