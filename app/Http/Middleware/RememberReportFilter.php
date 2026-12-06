<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The report pages share one filter (resources/js/Components/Forms/ReportFilterBar.jsx): the period (a school year /
 * semester, or a date range) and the program (the administrators' reports: the role). The filter applied on one of them is remembered (in the session), so
 * the next report page opens with it instead of starting over:
 * - a request with any of the filter's fields: they are remembered (the whole filter, replacing the last one)
 * - a request with none of them (e.g. from the sidebar): the remembered filter is applied to it
 * - ?reset=1: the filter is forgotten (and the page opens without it)
 * The program is ?program_id on the Reports pages and ?program on Analytics: either is remembered for both.
 */
class RememberReportFilter
{
    private const SESSION_KEY = 'report_filter';

    private const FIELDS = ['period', 'school_year', 'semester', 'date_from', 'date_to', 'program_id', 'program', 'role', 'year_level'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->boolean('reset')) {
            $request->session()->forget(self::SESSION_KEY);

            // the same page without the filter in its address
            return redirect()->to($request->url().$this->query($request->except(['reset', ...self::FIELDS])));
        }

        $given = array_filter($request->only(self::FIELDS), fn ($value) => $value !== null && $value !== '');

        if ($given !== []) {
            $program = $given['program_id'] ?? $given['program'] ?? null;
            unset($given['program_id'], $given['program']);
            $request->session()->put(self::SESSION_KEY, [...$given, 'program' => $program]);
        } elseif ($remembered = $request->session()->get(self::SESSION_KEY)) {
            $program = $remembered['program'] ?? null;
            unset($remembered['program']);
            $request->merge([...$remembered, ...($program ? ['program_id' => $program, 'program' => $program] : [])]);
        }

        return $next($request);
    }

    private function query(array $values): string
    {
        $query = http_build_query($values);

        return $query === '' ? '' : '?'.$query;
    }
}
