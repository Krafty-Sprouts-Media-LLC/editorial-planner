<?php

/**
 * Saves the plan filled in in the editor's panel.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\EditorialPlanner\Jobs;

use KraftySprouts\EditorialPlanner\Planner;
use KraftySprouts\EditorialPlanner\PlannerPanel;
use KraftySprouts\EditorialPlanner\Refused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

/** Saves who is on the open article, its planned day and its brief, as the person who filled them in. */
final readonly class PlanItem implements JobHandler
{
    public function __construct(private Planner $planner) {}

    public function handle(JobContext $context): void
    {
        $payload = $context->payload();
        $plan = array_intersect_key((array) ($payload['values'] ?? []), ['status' => 1, 'assignee' => 1, 'planned' => 1, 'brief' => 1]);

        if (isset($plan['status'])) {
            $plan['status'] = PlannerPanel::status((string) $plan['status']);
        }
        if (isset($plan['assignee'])) {
            $plan['assignee'] = PlannerPanel::person((string) $plan['assignee']);
        }

        try {
            $this->planner->plan((string) ($payload['itemId'] ?? ''), $plan, $context->personId());
        } catch (Refused $refused) {
            throw JobFailed::permanently($refused->getMessage());
        }

        $context->summary('Plan saved.');
    }
}
