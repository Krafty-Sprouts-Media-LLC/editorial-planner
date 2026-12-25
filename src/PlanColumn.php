<?php

/**
 * One of Editorial Planner's columns in the content lists.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\EditorialPlanner;

use Closure;
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Lists\ListRow;
use Teme\Contracts\Lists\ListRows;

/** Draws one value of each article's plan, read for the whole page of rows at once. */
final readonly class PlanColumn implements ListColumn
{
    /** @param Closure(object, array<string, string>): ?Cell $cell */
    public function __construct(private Closure $cell, private Planner $planner) {}

    public function cells(ListRows $rows): array
    {
        $names = $this->planner->names();
        $plans = Store::many(array_map(fn (ListRow $row): string => $row->id, $rows->rows));

        return array_filter(array_map(fn (object $row): ?Cell => ($this->cell)($row, $names), $plans));
    }
}
