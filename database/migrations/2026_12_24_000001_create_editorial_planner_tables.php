<?php

/**
 * The plugin's two tables: each article's plan, and the team's private notes.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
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
        Schema::create('editorial_planner_items', function (Blueprint $table): void {
            $table->string('item_id', 26)->primary();
            $table->string('type', 64);
            $table->string('title', 512);
            // Teme's status when last heard, or trashed.
            $table->string('status', 20);
            // A copy of the stage Teme keeps, without the plugin's code; null for a plain draft.
            $table->string('stage', 32)->nullable();
            $table->string('owner_id', 26)->nullable()->index();
            $table->string('assignee_id', 26)->nullable()->index();
            $table->date('planned_for')->nullable()->index();
            $table->text('brief')->nullable();
            $table->timestampTz('published_at')->nullable()->index();
            $table->timestampTz('updated_at');
        });

        Schema::create('editorial_planner_notes', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('item_id', 26);
            $table->string('author_id', 26)->index();
            $table->text('body');
            $table->timestampTz('created_at');
            $table->index(['item_id', 'created_at']);
        });
    }
};
