<?php

/**
 * The site's own statuses: listing, making, changing, ordering and deleting them.
 *
 * @package EditorialPlanner
 *
 * @since   0.2.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\EditorialPlanner;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps the statuses a site gives its drafts. An article keeps a status's ID, so renaming one
 * changes no article; Teme itself still sees each of them as a draft.
 */
final class Statuses
{
    public const array TONES = ['neutral', 'info', 'ok', 'warn', 'danger'];

    public const int MOST = 20;

    /** Teme's own states, which a status may not be mistaken for. */
    private const array TAKEN = ['draft', 'in review', 'scheduled', 'published'];

    /**
     * Every status in its order.
     *
     * @return list<array{key: string, label: string, description: string, tone: string}>
     */
    public static function all(): array
    {
        return array_values(DB::table('editorial_planner_statuses')->orderBy('position')->orderBy('id')->get()
            ->map(fn (object $row): array => ['key' => $row->id, 'label' => $row->label, 'description' => $row->description, 'tone' => $row->tone])->all());
    }

    public static function exists(string $key): bool
    {
        return DB::table('editorial_planner_statuses')->where('id', $key)->exists();
    }

    /**
     * How many unpublished articles hold each status, by its ID.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        return DB::table('editorial_planner_items')->whereNotNull('stage')->whereIn('status', ['draft', 'review'])->groupBy('stage')
            ->selectRaw('stage, count(*) as items')->pluck('items', 'stage')->map(fn ($n): int => (int) $n)->all();
    }

    /** Makes a status at the end of the list. */
    public static function add(string $label, string $description, string $tone): void
    {
        DB::transaction(function () use ($label, $description, $tone): void {
            self::lock();
            $values = self::checked($label, $description, $tone, null);

            if (DB::table('editorial_planner_statuses')->count() >= self::MOST) {
                throw new Refused('A site can have at most '.self::MOST.' statuses.');
            }

            DB::table('editorial_planner_statuses')->insert([...$values, 'id' => strtolower((string) Str::ulid()), 'position' => 1 + (int) DB::table('editorial_planner_statuses')->max('position')]);
        });
    }

    /** Changes a status's name, description and colour. Its articles keep it. */
    public static function change(string $key, string $label, string $description, string $tone): void
    {
        DB::transaction(function () use ($key, $label, $description, $tone): void {
            self::lock();
            self::required($key);
            DB::table('editorial_planner_statuses')->where('id', $key)->update(self::checked($label, $description, $tone, $key));
        });
    }

    /** Swaps a status with the one before it, or after it. At the end of the list, nothing changes. */
    public static function shift(string $key, bool $up): void
    {
        DB::transaction(function () use ($key, $up): void {
            self::lock();
            self::required($key);
            $keys = array_column(self::all(), 'key');
            $at = (int) array_search($key, $keys, true);
            $to = $up ? $at - 1 : $at + 1;

            if (isset($keys[$to])) {
                [$keys[$at], $keys[$to]] = [$keys[$to], $keys[$at]];
            }
            foreach ($keys as $position => $id) {
                DB::table('editorial_planner_statuses')->where('id', $id)->update(['position' => $position + 1]);
            }
        });
    }

    /** Deletes a status, giving its articles another one, or none when $to is empty. */
    public static function delete(string $key, string $to): void
    {
        DB::transaction(function () use ($key, $to): void {
            self::lock();
            self::required($key);

            if ($to === $key) {
                throw new Refused('Choose another status for its articles.');
            }
            if ($to !== '') {
                self::required($to);
            }

            DB::table('editorial_planner_items')->where('stage', $key)->update(['stage' => $to === '' ? null : $to]);
            DB::table('editorial_planner_statuses')->where('id', $key)->delete();
        });
    }

    /** One change to the list at a time, so two people can't make the same name or lose an article's status. */
    private static function lock(): void
    {
        DB::statement("select pg_advisory_xact_lock(hashtext('editorial_planner_statuses'))");
    }

    private static function required(string $key): void
    {
        if (! self::exists($key)) {
            throw new Refused('That status is no longer there. Reload the page.');
        }
    }

    /**
     * The values, once they are fit to keep.
     *
     * @return array{label: string, description: string, tone: string}
     */
    private static function checked(string $label, string $description, string $tone, ?string $except): array
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', $label));
        $description = trim((string) preg_replace('/\s+/u', ' ', $description));

        if ($label === '' || mb_strlen($label) > 40) {
            throw new Refused('A status’s name is 1 to 40 characters.');
        }
        if (mb_strlen($description) > 200) {
            throw new Refused('Keep the description under 200 characters.');
        }
        if (! in_array($tone, self::TONES, true)) {
            throw new Refused('Choose one of the colours listed.');
        }
        if (in_array(mb_strtolower($label), self::TAKEN, true)) {
            throw new Refused('Teme already uses that name. Choose another.');
        }
        foreach (self::all() as $status) {
            if ($status['key'] !== $except && mb_strtolower($status['label']) === mb_strtolower($label)) {
                throw new Refused('There is already a status with that name.');
            }
        }

        return ['label' => $label, 'description' => $description, 'tone' => $tone];
    }
}
