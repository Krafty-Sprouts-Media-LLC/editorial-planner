<?php

/**
 * The Editorial Planner panel beside an article in the editor.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\EditorialPlanner;

use Teme\Contracts\Admin\FieldChoice;
use Teme\Contracts\Admin\OffersFieldChoices;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\PanelRow;
use Teme\Contracts\Editor\PanelView;

/** Shows the article's plan and its latest notes, and offers the people it can be assigned to. */
final readonly class PlannerPanel implements EditorPanel, OffersFieldChoices
{
    private const string NOBODY = 'nobody';

    private const string NO_STATUS = 'none';

    public function __construct(private Planner $planner) {}

    public function view(EditorPanelContext $context): PanelView
    {
        $row = Store::find($context->itemId);
        $names = $this->planner->names();
        $rows = [];

        foreach (Store::notes($context->itemId, 10) as $note) {
            $rows[] = new PanelRow(mb_substr($names[$note->author_id] ?? 'Someone who left', 0, 60), self::short($note->body));
        }

        $who = $row?->assignee_id === null ? 'Nobody is on this yet' : 'Assigned to '.($names[$row->assignee_id] ?? 'someone who left');
        $when = $row?->planned_for === null ? '' : ', planned for '.$row->planned_for;

        return new PanelView(
            status: mb_substr($who.$when.'.', 0, 200),
            tone: $row?->assignee_id === null ? 'neutral' : 'info',
            rows: $rows,
            saved: ['status' => $row->stage ?? self::NO_STATUS, 'assignee' => $row->assignee_id ?? self::NOBODY, 'planned' => $row->planned_for ?? '', 'brief' => $row->brief ?? ''],
            rowsHeading: $rows === [] ? null : 'Latest notes',
        );
    }

    public function settled(string $suggestionId, bool $used, EditorPanelContext $context): void
    {
        // The panel makes no suggestions.
    }

    public function fieldChoices(string $form, string $field): array
    {
        if ($field === 'status') {
            return [new FieldChoice(self::NO_STATUS, 'No status (plain draft)'), ...array_map(fn (array $status): FieldChoice => new FieldChoice($status['key'], $status['label']), Statuses::all())];
        }

        $choices = [new FieldChoice(self::NOBODY, 'Nobody')];

        foreach (array_slice($this->planner->names(), 0, 49, true) as $id => $name) {
            $choices[] = new FieldChoice((string) $id, $name);
        }

        return $choices;
    }

    /** The form's choice as an account ID, or an empty string for nobody. */
    public static function person(string $choice): string
    {
        return $choice === self::NOBODY ? '' : $choice;
    }

    /** The form's choice as a status's ID, or an empty string for none. */
    public static function status(string $choice): string
    {
        return $choice === self::NO_STATUS ? '' : $choice;
    }

    private static function short(string $body): string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', $body));

        return mb_strlen($line) > 120 ? mb_substr($line, 0, 119).'…' : $line;
    }
}
