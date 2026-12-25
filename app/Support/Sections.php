<?php

namespace App\Support;

use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ProgramSection;

/**
 * How sections narrow an activity's students. An audience (ActivitySchedule::audienceOf) keeps its sections as rows
 * [id, program_id, year_level, name]. For a program and year level with sections among them, only the students of those
 * sections can attend; a program and year level with none: all of its students (so sections only ever narrow).
 */
class Sections
{
    /**
     * The section ids an audience has for one program and year level (none: all of its students).
     *
     * @param  array<int, array{id: int, program_id: int, year_level: int}>  $sections
     * @return array<int, int>
     */
    public static function of(array $sections, int $programId, ?int $yearLevel): array
    {
        if ($yearLevel === null) {
            return [];
        }

        return array_values(array_map(fn (array $section) => (int) $section['id'], array_filter(
            $sections,
            fn (array $section) => (int) $section['program_id'] === $programId && (int) $section['year_level'] === $yearLevel,
        )));
    }

    /**
     * The student (their standing: program_id, year_level, section_id) is in the audience's sections: theirs has none for
     * their program and year level, or has their section. A student whose year level is not known (a past semester
     * without an enrollment) has no section, and only sections can leave them out: they stay in.
     */
    public static function admits(array $sections, array $standing): bool
    {
        if ($sections === [] || $standing['program_id'] === null) {
            return true;
        }
        $ids = self::of($sections, (int) $standing['program_id'], $standing['year_level']);

        return $ids === [] || in_array($standing['section_id'] ?? null, $ids, true);
    }

    /**
     * The section rows of these ids.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int, array{id: int, program_id: int, year_level: int, name: string}>
     */
    public static function rows(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return $ids === [] ? [] : ProgramSection::query()->whereKey($ids)->orderBy('year_level')->orderBy('name')->get()->map->row()->all();
    }

    /**
     * The sections to save for an audience: only those of its programs (all of them for every program) and year levels
     * (all of them for every year level), of a program divided into sections.
     *
     * @param  array<int, int|string>  $sectionIds
     * @param  array<int, int|string>  $programIds
     * @param  array<int, int|string>  $yearLevels
     * @return array<int, int>
     */
    public static function keep(array $sectionIds, string $scope, array $programIds, array $yearLevels): array
    {
        $ids = array_values(array_unique(array_map('intval', $sectionIds)));
        if ($ids === []) {
            return [];
        }

        return ProgramSection::query()
            ->whereKey($ids)
            ->whereHas('program', fn ($program) => $program->where('has_sections', true))
            ->when($scope === 'specific', fn ($query) => $query->whereIn('program_id', array_map('intval', $programIds)))
            ->when($yearLevels !== [], fn ($query) => $query->whereIn('year_level', array_map('intval', $yearLevels)))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * The year levels of a program that two audiences share, with their sections: a program and year level is shared
     * when either takes all of its students, or both have a section in common.
     *
     * @param  array{program_ids: array<int, int>, year_levels: array<int, int>, sections: array}  $one  (program_ids: theirs, or every program)
     * @return array<int, int> the year levels (1-4)
     */
    public static function sharedLevels(int $programId, array $one, array $two): array
    {
        $all = array_keys(Enrollment::YEAR_LEVELS);
        $levels = array_intersect($one['year_levels'] ?: $all, $two['year_levels'] ?: $all);

        return array_values(array_filter($levels, function (int $level) use ($programId, $one, $two) {
            $mine = self::of($one['sections'] ?? [], $programId, $level);
            $theirs = self::of($two['sections'] ?? [], $programId, $level);

            return $mine === [] || $theirs === [] || array_intersect($mine, $theirs) !== [];
        }));
    }

    /**
     * A section named in a file (the import, the bulk update): ['id' => its id or null, 'error' => why it cannot be used
     * or null]. An empty name: no section.
     */
    public static function named(?int $programId, mixed $yearLevel, string $name): array
    {
        $name = strtoupper(trim($name));
        $program = $name === '' || $programId === null ? null : Program::find($programId);
        if (! $program) {
            return ['id' => null, 'error' => null];
        }
        if (! $program->has_sections) {
            return ['id' => null, 'error' => "{$program->abbreviation} is not divided into sections: leave the section empty."];
        }
        if (! is_int($yearLevel)) {
            return ['id' => null, 'error' => null];
        }
        $section = $program->sections()->where('year_level', $yearLevel)->where('name', $name)->first();
        $where = "{$program->abbreviation} ".Enrollment::yearLevelLabel($yearLevel);

        return match (true) {
            ! $section => ['id' => null, 'error' => "{$where} has no section \"{$name}\"."],
            $section->archived_at !== null => ['id' => null, 'error' => "Section {$name} of {$where} is archived."],
            default => ['id' => (int) $section->id, 'error' => null],
        };
    }

    /** "BSIT 1-A, 1-B; BSN 2-C": the sections of an audience, by program ("" for none). */
    public static function label(array $sections): string
    {
        if ($sections === []) {
            return '';
        }
        $codes = Program::query()->whereKey(array_unique(array_column($sections, 'program_id')))->pluck('abbreviation', 'id');

        return collect($sections)
            ->groupBy('program_id')
            ->map(fn ($group, $programId) => ($codes[$programId] ?? 'Program').' '.$group->map(fn (array $section) => $section['year_level'].'-'.$section['name'])->implode(', '))
            ->implode('; ');
    }
}
