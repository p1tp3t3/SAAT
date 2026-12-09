<?php

namespace Database\Seeders;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Support\ActivityFiles;
use GdImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The pictures of the test activities (ActivitySeeder), drawn here and stamped "Sample": a poster each, and a photo of each
 * venue, in the activity's "pics" folder (App\Support\ActivityFiles). Run by ActivitySeeder; on its own, it gives them to the
 * test activities that have none (a picture already uploaded stays):
 *
 *   php artisan db:seed --class=ActivityPictureSeeder
 */
class ActivityPictureSeeder extends Seeder
{
    private const COLORS = [[30, 64, 175], [153, 27, 27], [22, 101, 52], [107, 33, 168], [15, 118, 110], [154, 52, 18]];

    /** Venues in the open; the others are rooms. */
    private const OUTDOORS = ['Grounds', 'Sports Complex', 'Paseo'];

    public function run(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->command?->warn('ActivityPictureSeeder: the GD extension is missing, so the test activities have no pictures.');

            return;
        }

        $disk = Storage::disk('local');
        $venues = [];
        $count = 0;
        $activities = ActivitySchedule::whereHas('activityDays', fn ($days) => $days->where('qr_code', 'like', ActivitySeeder::QR_PREFIX.'%'))->with('activityDays')->orderBy('id')->get();

        foreach ($activities as $index => $activity) {
            $folder = ActivityFiles::pics($activity);

            if (! $activity->poster && $disk->put($folder.'/poster.jpg', $this->poster($activity, self::COLORS[$index % count(self::COLORS)]))) {
                ActivitySchedule::whereKey($activity->id)->toBase()->update(['poster' => 'poster.jpg']);
                $count++;
            }

            // (the days at the same place share one photo)
            foreach ($activity->activityDays->whereNull('venue_photo')->whereNotNull('location')->groupBy('location') as $place => $days) {
                $name = 'venue-'.Str::slug($place).'.jpg';
                if ($disk->put($folder.'/'.$name, $venues[$place] ??= $this->venue($place))) {
                    ActivityDay::whereKey($days->modelKeys())->toBase()->update(['venue_photo' => $name]);
                    $count++;
                }
            }
        }

        $this->command?->info("ActivityPictureSeeder: added {$count} posters and venue photos.");
    }

    /** A poster (JPEG bytes, 600 x 800): the title, when and where. */
    private function poster(ActivitySchedule $activity, array $color): string
    {
        $image = imagecreatetruecolor(600, 800);
        $this->shade($image, 0, 800, $color, array_map(fn (int $part) => (int) ($part * 0.45), $color));
        $light = imagecolorallocatealpha($image, 255, 255, 255, 112);
        imagefilledellipse($image, 520, 90, 420, 420, $light);
        imagefilledellipse($image, 60, 720, 360, 360, $light);
        $white = imagecolorallocate($image, 255, 255, 255);
        $gold = imagecolorallocate($image, 253, 224, 130);

        $this->write($image, 'YOU ARE INVITED', 18, 150, $gold);
        imagefilledrectangle($image, 260, 176, 340, 180, $gold);
        $y = 270;
        foreach (explode("\n", wordwrap($activity->title, 16, "\n")) as $line) {
            $this->write($image, $line, 38, $y, $white);
            $y += 62;
        }

        $days = $activity->activityDays->sortBy('starts_at');
        [$first, $last] = [$days->first()->starts_at, $days->last()->starts_at];
        $this->write($image, $first->isSameDay($last) ? $first->format('F j, Y') : $first->format('F j').' - '.$last->format('F j, Y'), 22, 560, $gold);
        $y = 605;
        foreach ($days->pluck('location')->filter()->unique() as $place) {
            foreach (explode("\n", wordwrap($place, 40, "\n")) as $line) {
                $this->write($image, $line, 15, $y, $white);
                $y += 28;
            }
        }
        $this->write($image, 'Sample poster', 11, 775, $white);

        return $this->jpeg($image);
    }

    /** A picture of a venue (JPEG bytes, 800 x 450): a room with a stage, or a building in the open, with its name. */
    private function venue(string $place): string
    {
        $image = imagecreatetruecolor(800, 450);
        $rgb = fn (int $red, int $green, int $blue) => imagecolorallocate($image, $red, $green, $blue);

        if (Str::contains($place, self::OUTDOORS)) {
            $this->shade($image, 0, 300, [125, 190, 240], [215, 236, 250]);
            $this->shade($image, 300, 450, [120, 180, 95], [80, 140, 65]);
            imagefilledellipse($image, 690, 120, 70, 70, $rgb(255, 226, 120));
            imagefilledrectangle($image, 180, 170, 620, 310, $rgb(238, 230, 214));
            imagefilledpolygon($image, [160, 170, 640, 170, 400, 95], $rgb(160, 66, 52));
            for ($x = 205; $x < 600; $x += 68) {
                imagefilledrectangle($image, $x, 235, $x + 36, 285, $rgb(96, 140, 176));
            }
            foreach ([70, 130, 680, 745] as $x) {
                imagefilledrectangle($image, $x - 6, 260, $x + 6, 325, $rgb(110, 78, 50));
                imagefilledellipse($image, $x, 235, 80, 100, $rgb(52, 120, 62));
            }
        } else {
            $tint = self::COLORS[crc32($place) % count(self::COLORS)];
            $this->shade($image, 0, 320, [240, 234, 222], [216, 206, 190]);
            $this->shade($image, 320, 450, [172, 128, 88], [128, 90, 60]);
            foreach ([40, 690] as $x) {
                imagefilledrectangle($image, $x, 110, $x + 70, 250, $rgb(168, 208, 232));
                imagefilledrectangle($image, $x + 33, 110, $x + 37, 250, $rgb(255, 255, 255));
            }
            // the stage: curtains, backdrop, platform
            imagefilledrectangle($image, 170, 95, 630, 300, $rgb(...$tint));
            imagefilledrectangle($image, 225, 115, 575, 290, $rgb(250, 248, 242));
            imagefilledrectangle($image, 150, 300, 650, 335, $rgb(104, 70, 44));
            for ($row = 0; $row < 2; $row++) {
                for ($x = 130 - $row * 40; $x < 680 + $row * 40; $x += 60) {
                    imagefilledrectangle($image, $x, 350 + $row * 38, $x + 38, 374 + $row * 38, $rgb(...$tint));
                }
            }
        }

        imagefilledrectangle($image, 0, 0, 800, 62, imagecolorallocatealpha($image, 15, 23, 42, 35));
        $this->write($image, $place, 20, 42, $rgb(255, 255, 255));
        $this->write($image, 'Sample photo', 11, 442, $rgb(255, 255, 255));

        return $this->jpeg($image);
    }

    /** Fills a band of the image from one colour to another, top to bottom. */
    private function shade(GdImage $image, int $top, int $bottom, array $from, array $to): void
    {
        for ($y = $top; $y < $bottom; $y++) {
            $part = ($y - $top) / ($bottom - $top);
            $mixed = array_map(fn (int $a, int $b) => (int) ($a + ($b - $a) * $part), $from, $to);
            imageline($image, 0, $y, imagesx($image), $y, imagecolorallocate($image, ...$mixed));
        }
    }

    /** A centred line of text, its base at $y (in the PDF reports' font, else GD's own). */
    private function write(GdImage $image, string $text, int $size, int $y, int $color): void
    {
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        if (function_exists('imagettftext') && is_file($font)) {
            $box = imagettfbbox($size, 0, $font, $text);
            imagettftext($image, $size, 0, intdiv(imagesx($image) - ($box[2] - $box[0]), 2), $y, $color, $font, $text);

            return;
        }
        imagestring($image, 5, intdiv(imagesx($image) - strlen($text) * imagefontwidth(5), 2), $y - 15, $text, $color);
    }

    private function jpeg(GdImage $image): string
    {
        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }
}
