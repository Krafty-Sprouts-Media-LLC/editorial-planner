<?php

/**
 * Reads and writes the plugin's own tables, and nothing else.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\EditorialPlanner;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;
use Teme\Contracts\Content\ItemRef;

/** The only class that touches editorial_planner_items and editorial_planner_notes, through the query builder. */
final class Store
{
    /**
     * Records values for an article, keeping its title and type current.
     *
     * @param  array<string, mixed>  $values
     */
    public static function put(ItemRef $item, array $values): void
    {
        DB::table('editorial_planner_items')->upsert(
            [['item_id' => $item->id, 'type' => $item->type, 'title' => mb_substr($item->title, 0, 512), 'status' => $item->status, 'updated_at' => now(), ...$values]],
            ['item_id'],
            array_values(array_unique(['type', 'title', 'status', 'updated_at', ...array_keys($values)])),
        );
    }

    /**
     * The article's row as it is now, or null when nothing is planned for it.
     *
     * @phpstan-impure
     */
    public static function find(string $itemId): ?stdClass
    {
        return DB::table('editorial_planner_items')->where('item_id', $itemId)->first();
    }

    /**
     * Rows by article ID.
     *
     * @param  list<string>  $itemIds
     *
     * @return array<string, stdClass>
     */
    public static function many(array $itemIds): array
    {
        return DB::table('editorial_planner_items')->whereIn('item_id', $itemIds)->get()->keyBy('item_id')->all();
    }

    /**
     * Unpublished articles assigned to this person, latest change first.
     *
     * @return list<stdClass>
     */
    public static function assignedTo(string $personId): array
    {
        return DB::table('editorial_planner_items')->where('assignee_id', $personId)->whereIn('status', ['draft', 'review', 'scheduled'])->orderByDesc('updated_at')->limit(200)->get()->all();
    }

    /**
     * Articles published in a span of time.
     *
     * @return list<stdClass>
     */
    public static function published(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return DB::table('editorial_planner_items')->where('status', 'published')->where('published_at', '>=', $from)->where('published_at', '<', $to)->orderBy('published_at')->limit(300)->get()->all();
    }

    /**
     * How many notes each article has.
     *
     * @param  list<string>  $itemIds
     *
     * @return array<string, int>
     */
    public static function noteCounts(array $itemIds): array
    {
        return DB::table('editorial_planner_notes')->whereIn('item_id', $itemIds)->groupBy('item_id')->selectRaw('item_id, count(*) as notes')->pluck('notes', 'item_id')->map(fn ($n): int => (int) $n)->all();
    }

    /**
     * An article's notes, newest first.
     *
     * @return list<stdClass>
     */
    public static function notes(string $itemId, int $limit = 50): array
    {
        return DB::table('editorial_planner_notes')->where('item_id', $itemId)->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get()->all();
    }

    public static function addNote(string $itemId, string $authorId, string $body): void
    {
        DB::table('editorial_planner_notes')->insert(['id' => strtolower((string) Str::ulid()), 'item_id' => $itemId, 'author_id' => $authorId, 'body' => $body, 'created_at' => now()]);
    }

    /** Deletes a note only when this person wrote it; answers whether one went. */
    public static function deleteNote(string $noteId, string $itemId, string $authorId): bool
    {
        return DB::table('editorial_planner_notes')->where(['id' => $noteId, 'item_id' => $itemId, 'author_id' => $authorId])->delete() === 1;
    }

    /** Drops everything kept about an article that was deleted for good. */
    public static function forget(string $itemId): void
    {
        DB::table('editorial_planner_notes')->where('item_id', $itemId)->delete();
        DB::table('editorial_planner_items')->where('item_id', $itemId)->delete();
    }

    /**
     * A page of notes one person wrote.
     *
     * @return list<stdClass>
     */
    public static function notesBy(string $personId, int $page, int $size): array
    {
        return DB::table('editorial_planner_notes')->where('author_id', $personId)->orderBy('id')->forPage($page, $size)->get()->all();
    }

    /** Erases what is kept about a person: their notes, and who they were assigned. Answers how many rows changed. */
    public static function erase(string $personId): int
    {
        return DB::table('editorial_planner_notes')->where('author_id', $personId)->delete()
            + DB::table('editorial_planner_items')->where('assignee_id', $personId)->update(['assignee_id' => null])
            + DB::table('editorial_planner_items')->where('owner_id', $personId)->update(['owner_id' => null]);
    }
}
