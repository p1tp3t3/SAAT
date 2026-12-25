<?php

namespace App\Support;

use App\Models\ActivityDay;
use App\Models\Enrollment;
use App\Models\Program;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who is already taken on a day: an activity may only be scheduled on a day for the year levels of its programs that
 * no other activity covers that day (ActivityRequest::after), whoever creates it. E.g. when the activity organizer's
 * activity on Jan 5 is for every program and year level, a program head cannot use Jan 5; when it is only for the
 * 1st and 2nd Year, the program head can still set Jan 5 for the 3rd and 4th Year. And the other way round: once a
 * program head has every year level of their program on a day, an activity for every program cannot use that day.
 *
 * Sections (App\Support\Sections) split a year level: activities for different sections of it do not clash, and a year
 * level only some of whose sections are taken is still open.
 *
 * Only days that still take place count: not cancelled, of activities that are not archived.
 */
class AudienceConflicts
{
    /**
     * The days that clash with an audience (programs, year levels: none = every year level), per date:
     * [date => ['activities' => [title, ...], 'taken' => [program_id => [year levels]], 'open' => [year levels]]].
     * 'open': the year levels still free on that day for every one of the programs.
     *
     * @param  array<int, string>  $dates  'Y-m-d'
     * @param  array<int, int>  $programIds
     * @param  array<int, int>  $yearLevels
     * @param  array<int, array>  $sections  the sections it is limited to (Sections::rows)
     * @return array<string, array{activities: array<int, string>, taken: array<int, array<int, int>>, open: array<int, int>}>
     */
    public static function find(array $dates, array $programIds, array $yearLevels, ?int $exceptActivityId = null, array $sections = []): array
    {
        if ($dates === [] || $programIds === []) {
            return [];
        }

        $allLevels = array_keys(Enrollment::YEAR_LEVELS);
        $mine = ['year_levels' => $yearLevels !== [] ? array_values(array_intersect($allLevels, array_map('intval', $yearLevels))) : [], 'sections' => $sections];
        $allPrograms = null;

        $days = ActivityDay::query()
            ->whereIn('date', $dates)
            ->where('status', '!=', 'cancelled')
            ->whereHas('activity', fn ($query) => $query->notArchived()
                ->when($exceptActivityId !== null, fn ($query) => $query->whereKeyNot($exceptActivityId)))
            ->with('activity.programs')
            ->get();

        $result = [];
        foreach ($days->groupBy(fn (ActivityDay $day) => $day->dateString()) as $date => $sameDay) {
            // every year level taken that day for these programs (what is still open), and the clashes with the
            // year levels asked for (what the message names)
            $takenAll = [];
            $clashes = [];
            $titles = [];

            foreach ($sameDay as $day) {
                $activity = $day->activity;
                // the day's own students, or its activity's
                $theirs = $activity->audienceOf($day);
                $theirPrograms = $theirs['scope'] === 'specific'
                    ? $theirs['program_ids']
                    : ($allPrograms ??= Program::pluck('id')->map(fn ($id) => (int) $id)->all());
                $theirLevels = $theirs['year_levels'] ?: $allLevels;
                $shared = array_intersect($programIds, $theirPrograms);

                foreach ($shared as $programId) {
                    // (a year level only some of whose sections they have is still open)
                    $whole = array_filter($theirLevels, fn (int $level) => Sections::of($theirs['sections'], $programId, $level) === []);
                    $takenAll[$programId] = array_values(array_unique([...($takenAll[$programId] ?? []), ...$whole]));

                    $clashLevels = Sections::sharedLevels($programId, $mine, $theirs);
                    if ($clashLevels !== []) {
                        $titles[] = $activity->title;
                        $clashes[$programId] = array_values(array_unique([...($clashes[$programId] ?? []), ...$clashLevels]));
                    }
                }
            }

            if ($clashes === []) {
                continue;
            }

            $result[$date] = [
                'activities' => array_values(array_unique($titles)),
                'taken' => $clashes,
                'open' => array_values(array_diff($allLevels, array_unique(array_merge(...array_values($takenAll))))),
                // the programs with every year level taken that day, and whether that is all of them
                'full' => array_keys(array_filter($takenAll, fn (array $taken) => array_diff($allLevels, $taken) === [])),
                'all_full' => count(array_filter($takenAll, fn (array $taken) => array_diff($allLevels, $taken) === [])) === count(array_unique($programIds)),
            ];
        }

        ksort($result);

        return $result;
    }

    /**
     * "Jan 05 is already taken by “Foundation Week” for 1st Year, 2nd Year of BSHM. Still open that day: 3rd Year,
     * 4th Year." (first come, first served: the activity scheduled first keeps the day for its year levels)
     */
    public static function message(string $date, array $conflict): string
    {
        $codes = Program::pluck('abbreviation', 'id');
        // programs with the same year levels taken are named together
        $taken = collect($conflict['taken'])
            ->map(fn (array $levels, int $programId) => ['program' => $programId, 'levels' => self::sorted($levels)])
            ->groupBy(fn (array $item) => implode(',', $item['levels']))
            ->map(function (Collection $group) use ($codes) {
                $levels = $group->first()['levels'];
                $programs = $group->pluck('program');
                $who = $programs->count() === $codes->count() ? 'every program' : $programs->map(fn (int $id) => $codes[$id] ?? 'a program')->implode(', ');

                return self::levels($levels).' of '.$who;
            })
            ->implode('; ');
        $titles = collect($conflict['activities'])->map(fn (string $title) => "“{$title}”")->implode(', ');
        $full = collect($conflict['full'] ?? [])->map(fn (int $id) => $codes[$id] ?? 'a program');
        $open = match (true) {
            $conflict['open'] !== [] => 'Still open that day: '.self::levels($conflict['open']).'.',
            $conflict['all_full'] ?? false => 'No year level is open that day: choose another date.',
            $full->isNotEmpty() => 'Every year level of '.$full->implode(', ').' is taken that day: leave '.($full->count() === 1 ? 'it' : 'them').' out or choose another date.',
            default => 'No year level is open that day for all of these programs: choose other year levels or another date.',
        };

        return Carbon::parse($date)->format('M d')." is already taken by {$titles} for {$taken}. {$open}";
    }

    /** "1st and 2nd Year", or "every year level" */
    private static function levels(array $levels): string
    {
        $levels = self::sorted($levels);
        if ($levels === array_keys(Enrollment::YEAR_LEVELS)) {
            return 'every year level';
        }

        return collect($levels)->map(fn (int $level) => Enrollment::YEAR_LEVELS[$level] ?? "Year {$level}")->implode(', ');
    }

    private static function sorted(array $levels): array
    {
        $levels = array_values(array_unique(array_map('intval', $levels)));
        sort($levels);

        return $levels;
    }

    /** @return Collection<int, string> */
    public static function dates(array $days): Collection
    {
        return collect($days)->pluck('date')->filter()->unique()->values();
    }
}
