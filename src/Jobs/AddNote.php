<?php

/**
 * Adds the note typed in the editor's panel.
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
use KraftySprouts\EditorialPlanner\Refused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

/** Leaves a note on the open article, as the person who typed it. */
final readonly class AddNote implements JobHandler
{
    public function __construct(private Planner $planner) {}

    public function handle(JobContext $context): void
    {
        $payload = $context->payload();

        try {
            $this->planner->note((string) ($payload['itemId'] ?? ''), (string) ($payload['values']['body'] ?? ''), $context->personId());
        } catch (Refused $refused) {
            throw JobFailed::permanently($refused->getMessage());
        }

        $context->summary('Note added.');
    }
}
