<?php

/**
 * Everything a person can do in Editorial Planner, whichever screen they do it from.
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
use DateTimeZone;
use stdClass;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Content\QueuedItem;
use Teme\Contracts\Content\QueueQuery;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Notices\NoticeMessage;
use Teme\Contracts\Notices\Notices;
use Teme\Contracts\People\PeopleReader;
use Teme\Contracts\Site\SiteInfo;
use Throwable;

/**
 * Plans articles: who is on them, when they are planned for, and the team's notes. Every change
 * first reads the draft as the person, so Teme's own rules decide who may plan what.
 */
final readonly class Planner
{
    private const int MOST_WAITING = 600;

    public function __construct(
        private ContentReader $content,
        private ContentWriter $writer,
        private PeopleReader $people,
        private Notices $notices,
        private SiteInfo $site,
    ) {}

    /**
     * The names of the people who write here, by account ID.
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        $names = [];
        $after = null;

        do {
            $page = $this->people->writers($after, 200);
            foreach ($page->people as $person) {
                $names[$person->id] = $person->name;
            }
            $after = $page->next;
        } while ($after !== null);

        return $names;
    }

    /**
     * What the screen shows this person for one month, given as YYYY-MM.
     *
     * @return array<string, mixed>
     */
    public function overview(string $personId, ?string $month): array
    {
        $zone = $this->zone();
        $today = new DateTimeImmutable('today', $zone);
        $first = self::month($month, $zone) ?? $today->modify('first day of this month');
        // The grid also shows the days either side that fill its first and last week.
        $from = $first->modify('-7 days');
        $to = $first->modify('first day of next month')->modify('+14 days');

        [$waiting, $more] = $this->waiting(['draft', 'review'], $personId, self::MOST_WAITING);
        [$scheduled, $moreScheduled] = $this->waiting(['scheduled'], $personId, self::MOST_WAITING);
        $queued = [...$waiting, ...$scheduled];
        $ids = array_map(fn (QueuedItem $q): string => $q->item->id, $queued);
        $mine = Store::assignedTo($personId);
        $published = Store::published($from, $to);
        $rows = Store::many($ids);
        $notes = Store::noteCounts([...$ids, ...array_column($mine, 'item_id'), ...array_column($published, 'item_id')]);
        $items = [];

        foreach ($queued as $q) {
            $items[$q->item->id] = $this->card($rows[$q->item->id] ?? null, $notes, [
                'id' => $q->item->id,
                'title' => $q->item->title,
                'type' => $q->item->type,
                'status' => $q->item->status,
                'canEdit' => true,
                'at' => $q->scheduledFor?->setTimezone($zone),
            ]);
        }
        foreach ($mine as $row) {
            // Assigned to them, but someone else's draft: they may read the plan, not the article.
            $items[$row->item_id] ??= $this->card($row, $notes, ['id' => $row->item_id, 'title' => $row->title, 'type' => $row->type, 'status' => $row->status, 'canEdit' => false, 'at' => null]);
        }
        foreach ($published as $row) {
            $isMine = $row->assignee_id === $personId;
            // A private article shows only to those who could open it anyway.
            if (isset($items[$row->item_id]) || ($row->public_title === null && ! $isMine && ! $this->canEdit($row->item_id, $personId))) {
                continue;
            }
            $at = (new DateTimeImmutable($row->published_at))->setTimezone($zone);
            // The title kept from the draft may be an edit that isn't out yet, so others get the public one.
            $title = $isMine ? $row->title : ($row->public_title ?? $row->title);
            // Everyone here sees that it's out; the plan is left for detail(), which checks who asks.
            $items[$row->item_id] = $this->card($isMine ? $row : null, $isMine ? $notes : [], ['id' => $row->item_id, 'title' => $title, 'type' => $row->type, 'status' => 'published', 'canEdit' => false, 'at' => $at]);
        }

        return [
            'me' => $personId,
            'month' => $first->format('Y-m'),
            'today' => $today->format('Y-m-d'),
            'timeZone' => $zone->getName(),
            'people' => array_map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name], array_map(strval(...), array_keys($names = $this->names())), $names),
            'stages' => Statuses::all(),
            'items' => array_values($items),
            'incomplete' => $more || $moreScheduled,
        ];
    }

    /**
     * One article's brief and notes, for someone who may edit it or is assigned to it.
     *
     * @return array<string, mixed>
     */
    public function detail(string $itemId, string $personId): array
    {
        $this->mayDiscuss($itemId, $personId);
        $names = $this->names();
        $notes = [];

        foreach (Store::notes($itemId) as $note) {
            $notes[] = ['id' => $note->id, 'by' => mb_substr($names[$note->author_id] ?? 'Someone who left', 0, 60), 'mine' => $note->author_id === $personId, 'at' => (new DateTimeImmutable($note->created_at))->format(DATE_ATOM), 'body' => $note->body];
        }

        return ['brief' => Store::find($itemId)?->brief, 'notes' => $notes, 'total' => Store::noteCounts([$itemId])[$itemId] ?? 0];
    }

    /**
     * Saves an article's status, who is on it, its planned day and its brief. A key left out is left as it is.
     *
     * @param  array<string, mixed>  $plan
     */
    public function plan(string $itemId, array $plan, string $personId): void
    {
        $draft = $this->editable($itemId, $personId);
        // Kept so a note from an assignee who can't read the draft still reaches its owner.
        $values = ['owner_id' => $draft->ownerId];

        if (array_key_exists('assignee', $plan)) {
            $assignee = trim((string) $plan['assignee']);
            if ($assignee !== '' && ! isset($this->names()[$assignee])) {
                throw new Refused('Choose someone who writes on this site.');
            }
            $values['assignee_id'] = $assignee === '' ? null : $assignee;
        }
        if (array_key_exists('planned', $plan)) {
            $planned = trim((string) $plan['planned']);
            if ($planned !== '' && self::day($planned, $this->zone()) === null) {
                throw new Refused('Give the day as YYYY-MM-DD, such as 2027-01-31.');
            }
            $values['planned_for'] = $planned === '' ? null : $planned;
        }
        if (array_key_exists('status', $plan)) {
            $status = trim((string) $plan['status']);
            $had = (string) Store::find($itemId)?->stage;

            if ($status !== $had) {
                if ($draft->item->status !== 'draft') {
                    throw new Refused('Only a draft’s status can be changed here. This one is '.($draft->item->status === 'review' ? 'in review' : $draft->item->status).'.');
                }
                if ($status !== '' && ! Statuses::exists($status)) {
                    throw new Refused('That status is no longer there. Reload the page.');
                }
                $values['stage'] = $status === '' ? null : $status;
            }
        }
        if (array_key_exists('brief', $plan)) {
            $brief = trim((string) $plan['brief']);
            if (mb_strlen($brief) > 2000) {
                throw new Refused('Keep the brief under 2,000 characters.');
            }
            $values['brief'] = $brief === '' ? null : $brief;
        }

        $before = Store::find($itemId)?->assignee_id;
        Store::put($draft->item, $values);
        $now = $values['assignee_id'] ?? null;

        if ($now !== null && $now !== $before && $now !== $personId) {
            $this->tell('assigned', [$now], 'You’re on: '.$draft->item->title, ['An article was assigned to you in Editorial Planner.', ...(($values['brief'] ?? null) !== null ? [mb_substr($values['brief'], 0, 500)] : [])], $draft);
        }
    }

    /**
     * Moves an article to another day. A scheduled one is rescheduled, keeping its time; any other
     * only gets a planned day, so dragging a draft never makes it go live by itself.
     */
    public function move(string $itemId, string $day, string $personId): void
    {
        $zone = $this->zone();
        $to = self::day($day, $zone) ?? throw new Refused('That isn’t a day on the calendar.');
        $draft = $this->editable($itemId, $personId);

        if ($draft->item->status === 'published') {
            throw new Refused('It’s already published, so its day can’t be moved.');
        }
        if ($draft->scheduledFor === null) {
            $this->plan($itemId, ['planned' => $day], $personId);

            return;
        }

        // Teme schedules the latest version, so moving the day must not slip in changes nobody scheduled.
        $scheduled = Store::find($itemId)?->scheduled_revision_id;
        if ($scheduled === null) {
            throw new Refused('It was scheduled before Editorial Planner could see which version. Reschedule it in the article.');
        }
        if ($scheduled !== $draft->revisionId) {
            throw new Refused('It has changed since it was scheduled. Check it and reschedule it in the article.');
        }

        $was = $draft->scheduledFor->setTimezone($zone);
        $at = $to->setTime((int) $was->format('G'), (int) $was->format('i'));

        if ($at <= new DateTimeImmutable) {
            throw new Refused('That time has passed. Choose a later day.');
        }

        try {
            $this->writer->schedule($draft->item, $at->setTimezone(new DateTimeZone('UTC')), $personId);
        } catch (WriteRefused $refused) {
            throw new Refused($refused->getMessage(), previous: $refused);
        }

        // Teme can't be told which version to schedule, or to undo it, so a save in between is at least never silent.
        if (Store::find($itemId)?->scheduled_revision_id !== $scheduled) {
            throw new Refused('Its day was changed, but the article was saved at the same moment, so that newer version is now scheduled. Check it in the article.');
        }
    }

    /** Leaves a private note, and tells the article's owner and the person on it. */
    public function note(string $itemId, string $body, string $personId): void
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 1000) {
            throw new Refused('A note is 1 to 1,000 characters.');
        }

        $draft = $this->mayDiscuss($itemId, $personId);
        Store::addNote($itemId, $personId, $body);
        $row = Store::find($itemId);
        $to = array_values(array_diff(array_unique(array_filter([$draft->ownerId ?? $row?->owner_id, $row?->assignee_id])), [$personId]));

        if ($to !== []) {
            $this->tell('note', $to, 'A note on: '.($draft->item->title ?? $row->title ?? ''), [($this->names()[$personId] ?? 'Someone').' wrote:', mb_substr($body, 0, 500)], $draft);
        }
    }

    public function deleteNote(string $noteId, string $itemId, string $personId): void
    {
        if (! Store::deleteNote($noteId, $itemId, $personId)) {
            throw new Refused('Only the person who wrote a note can delete it.');
        }
    }

    /** The draft, when Teme lets this person edit it. */
    private function editable(string $itemId, string $personId): ItemSnapshot
    {
        try {
            return $this->content->draft($itemId, $personId);
        } catch (ReadRefused $refused) {
            throw new Refused('You can’t plan this article, because you can’t edit it.', previous: $refused);
        }
    }

    private function canEdit(string $itemId, string $personId): bool
    {
        try {
            $this->content->draft($itemId, $personId);

            return true;
        } catch (ReadRefused) {
            return false;
        }
    }

    /** Lets through who may edit the article or is assigned to it; the draft is null for the second. */
    private function mayDiscuss(string $itemId, string $personId): ?ItemSnapshot
    {
        try {
            return $this->content->draft($itemId, $personId);
        } catch (ReadRefused $refused) {
            if (Store::find($itemId)?->assignee_id === $personId) {
                return null;
            }

            throw new Refused('You can’t see this article’s notes.', previous: $refused);
        }
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $lines
     */
    private function tell(string $kind, array $to, string $subject, array $lines, ?ItemSnapshot $draft): void
    {
        // The editor opens only for the article's owner and editors, so the button is left out unless every reader owns it.
        $opens = $draft !== null && $to === [$draft->ownerId];
        $lines = array_map(fn (string $line): string => trim((string) preg_replace('/\s+/u', ' ', $line)), $lines);
        $subject = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $subject)), 0, 120);

        $message = $opens
            ? new NoticeMessage($subject, $lines, 'Open the article', 'content.edit', ['content' => $draft->item->id])
            : new NoticeMessage($subject, [...$lines, 'Open Editorial Planner in the admin menu to see it.']);

        try {
            $this->notices->send($kind, $to, $message);
        } catch (Throwable $failure) {
            // What the person did is already saved, so a notice that can't go is logged, not shown as a failure.
            report($failure);
        }
    }

    /**
     * @param  list<string>  $statuses
     *
     * @return array{list<QueuedItem>, bool} the items, and whether more were left out
     */
    private function waiting(array $statuses, string $personId, int $most): array
    {
        $items = [];
        $after = null;

        do {
            $page = $this->content->queue(new QueueQuery(statuses: $statuses, after: $after, limit: 200), $personId);
            $items = [...$items, ...$page->items];
            $after = $page->next;
        } while ($after !== null && count($items) < $most);

        return [$items, $after !== null];
    }

    /**
     * @param  array<string, int>  $notes
     * @param  array<string, mixed>  $facts
     *
     * @return array<string, mixed>
     */
    private function card(?stdClass $row, array $notes, array $facts): array
    {
        $at = $facts['at'];
        $day = $at?->format('Y-m-d') ?? $row?->planned_for;

        return [
            ...$facts,
            'at' => $at?->format('H:i'),
            'day' => $day,
            'stage' => $facts['status'] === 'draft' ? $row?->stage : null,
            'assignee' => $row?->assignee_id,
            'planned' => $row?->planned_for,
            'brief' => $row?->brief,
            'notes' => $notes[$facts['id']] ?? 0,
        ];
    }

    private function zone(): DateTimeZone
    {
        return new DateTimeZone($this->site->timeZone());
    }

    private static function month(?string $month, DateTimeZone $zone): ?DateTimeImmutable
    {
        return $month !== null && preg_match('/^\d{4}-\d{2}$/D', $month) === 1 ? self::day($month.'-01', $zone) : null;
    }

    /** A real calendar day at midnight, or null: 2027-02-30 is none. */
    private static function day(string $day, DateTimeZone $zone): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, $zone);

        return $date !== false && $date->format('Y-m-d') === $day ? $date : null;
    }
}
