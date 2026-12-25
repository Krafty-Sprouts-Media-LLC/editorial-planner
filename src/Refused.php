<?php

/**
 * A refusal in words the person can act on.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\EditorialPlanner;

use RuntimeException;

/** Thrown when Editorial Planner won't do what was asked; its message is shown to the person. */
final class Refused extends RuntimeException {}
