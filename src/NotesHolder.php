<?php

/**
 * Answers a person's request to see or erase what Editorial Planner keeps about them.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\EditorialPlanner;

use Teme\Contracts\Privacy\ErasePage;
use Teme\Contracts\Privacy\ExportGroup;
use Teme\Contracts\Privacy\ExportPage;
use Teme\Contracts\Privacy\PersonalDataHolder;
use Teme\Contracts\Privacy\PersonalDataSubject;

/** Exports the notes a person wrote, and erases them with their assignments. */
final readonly class NotesHolder implements PersonalDataHolder
{
    private const int SIZE = 100;

    public function key(): string
    {
        return 'editorial-planner.notes';
    }

    public function label(): string
    {
        return 'Editorial Planner notes and assignments';
    }

    public function export(PersonalDataSubject $subject, int $page): ExportPage
    {
        $notes = $subject->accountId === null ? [] : Store::notesBy($subject->accountId, $page, self::SIZE);

        return new ExportPage(
            array_map(fn (object $note): ExportGroup => new ExportGroup('Note', ['Written' => (string) $note->created_at, 'Note' => $note->body]), $notes),
            count($notes) < self::SIZE,
        );
    }

    public function erase(PersonalDataSubject $subject, int $page): ErasePage
    {
        return new ErasePage($subject->accountId === null ? 0 : Store::erase($subject->accountId), 0, [], true);
    }
}
