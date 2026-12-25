<?php

/**
 * Editorial Planner's plugin class: what it hears, its screen, columns, panel and jobs.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\EditorialPlanner;

use KraftySprouts\EditorialPlanner\Jobs\AddNote;
use KraftySprouts\EditorialPlanner\Jobs\PlanItem;
use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentScheduled;
use Teme\Contracts\Content\ContentTrashed;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ContentVisibilityChanged;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Editor\HasEditorPanels;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\HasListColumns;
use Teme\Contracts\Notices\Notices;
use Teme\Contracts\People\PeopleReader;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Privacy\CollectPersonalDataHolders;
use Teme\Contracts\Site\SiteInfo;

/** Wires Editorial Planner into Teme; the work itself is in Planner. */
final readonly class EditorialPlannerPlugin implements HasEditorPanels, HasListColumns, HasPluginPages, Plugin, PluginHasJobs
{
    private Planner $planner;

    public function __construct(ContentReader $content, ContentWriter $writer, PeopleReader $people, Notices $notices, SiteInfo $site, private ItemCardReader $cards)
    {
        $this->planner = new Planner($content, $writer, $people, $notices, $site);
    }

    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentScheduled::class, fn (ContentScheduled $e) => Store::put($e->item, ['stage' => null, 'scheduled_revision_id' => $e->revisionId]));
        $hooks->on(ContentPublished::class, fn (ContentPublished $e) => Store::put($e->item, ['stage' => null, 'published_at' => $e->publishedAt, 'scheduled_revision_id' => null, 'public_title' => $this->publicTitle($e->item->id)]));
        $hooks->on(ContentUnpublished::class, fn (ContentUnpublished $e) => Store::put($e->item, ['published_at' => null, 'public_title' => null]));
        $hooks->on(ContentVisibilityChanged::class, fn (ContentVisibilityChanged $e) => Store::put($e->item, ['public_title' => $this->publicTitle($e->item->id)]));
        $hooks->on(ContentTrashed::class, fn (ContentTrashed $e) => Store::put($e->item, ['stage' => null, 'status' => 'trashed']));
        $hooks->on(ContentRestored::class, fn (ContentRestored $e) => Store::put($e->item, []));
        $hooks->on(ContentDeleted::class, fn (ContentDeleted $e) => Store::forget($e->id));
        $hooks->on(CollectPersonalDataHolders::class, fn (): array => [new NotesHolder]);
    }

    /** The title visitors see, or null when they can't open the article. The events carry the draft's. */
    private function publicTitle(string $itemId): ?string
    {
        try {
            return mb_substr($this->cards->card($itemId)->item->title, 0, 512);
        } catch (ReadRefused) {
            return null;
        }
    }

    public function pageProps(string $page, PageRequest $request): array
    {
        if ($page === 'statuses') {
            return ['statuses' => Statuses::all(), 'counts' => (object) Statuses::counts(), 'most' => Statuses::MOST];
        }

        $month = $request->query['month'] ?? null;

        return $this->planner->overview($request->personId, is_string($month) ? $month : null);
    }

    public function pageAct(string $page, string $action, array $input, PageRequest $request): ActionAnswer
    {
        $text = fn (string $key): string => is_scalar($input[$key] ?? null) ? (string) $input[$key] : '';
        $item = $text('item');
        $me = $request->personId;

        try {
            // Teme has checked the page's own permission, so only those who may manage statuses get here.
            if ($page === 'statuses') {
                match ($action) {
                    'add' => Statuses::add($text('label'), $text('description'), $text('tone')),
                    'change' => Statuses::change($text('status'), $text('label'), $text('description'), $text('tone')),
                    'up', 'down' => Statuses::shift($text('status'), $action === 'up'),
                    'delete' => Statuses::delete($text('status'), $text('to')),
                    default => throw new Refused('Editorial Planner doesn’t know that action.'),
                };

                return ActionAnswer::accepted();
            }

            match ($action) {
                'detail' => null,
                'move' => $this->planner->move($item, $text('day'), $me),
                'plan' => $this->planner->plan($item, array_filter(array_intersect_key($input, ['status' => 1, 'assignee' => 1, 'planned' => 1, 'brief' => 1]), is_scalar(...)), $me),
                'note' => $this->planner->note($item, $text('body'), $me),
                'delete-note' => $this->planner->deleteNote($text('note'), $item, $me),
                default => throw new Refused('Editorial Planner doesn’t know that action.'),
            };

            return ActionAnswer::accepted(in_array($action, ['detail', 'note', 'delete-note'], true) ? $this->planner->detail($item, $me) : []);
        } catch (Refused $refused) {
            return ActionAnswer::refused($refused->getMessage());
        }
    }

    public function listColumns(): array
    {
        $statuses = array_column(Statuses::all(), null, 'key');

        return [
            'status' => new PlanColumn(fn (object $row): ?Cell => $row->status === 'draft' && isset($statuses[$row->stage ?? '']) ? Cell::badge(mb_substr($statuses[$row->stage]['label'], 0, 24), $statuses[$row->stage]['tone']) : null, $this->planner),
            'assignee' => new PlanColumn(fn (object $row, array $names): ?Cell => $row->assignee_id === null ? null : Cell::text($names[$row->assignee_id] ?? 'Someone who left'), $this->planner),
            'planned' => new PlanColumn(fn (object $row): ?Cell => $row->planned_for === null ? null : Cell::text($row->planned_for), $this->planner),
        ];
    }

    public function editorPanels(): array
    {
        return ['plan' => new PlannerPanel($this->planner)];
    }

    public function jobs(): array
    {
        return ['add-note' => new AddNote($this->planner), 'plan-item' => new PlanItem($this->planner)];
    }
}
