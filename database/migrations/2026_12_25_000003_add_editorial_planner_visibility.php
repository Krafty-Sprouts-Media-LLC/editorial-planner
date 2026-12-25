<?php

/**
 * Remembers which version was scheduled, and whether a published article is public.
 *
 * @package EditorialPlanner
 *
 * @since   0.2.1
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('editorial_planner_items', function (Blueprint $table): void {
            // The version that will go live; null when Editorial Planner didn't hear it scheduled.
            $table->string('scheduled_revision_id', 26)->nullable();
            // Whether visitors can open it. False until Teme says so, so nothing private shows by mistake.
            $table->boolean('is_public')->default(false);
        });
    }
};
