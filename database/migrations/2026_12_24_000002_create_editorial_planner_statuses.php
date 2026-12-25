<?php

/**
 * The statuses a site makes for its drafts, starting with four common ones.
 *
 * @package EditorialPlanner
 *
 * @since   0.2.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('editorial_planner_statuses', function (Blueprint $table): void {
            $table->string('id', 32)->primary();
            $table->string('label', 40);
            $table->string('description', 200)->default('');
            $table->string('tone', 10);
            $table->unsignedSmallInteger('position');
        });

        DB::table('editorial_planner_statuses')->insert([
            ['id' => 'pitch', 'label' => 'Pitch', 'description' => 'An idea, waiting for a yes.', 'tone' => 'info', 'position' => 1],
            ['id' => 'assigned', 'label' => 'Assigned', 'description' => 'Someone is on it.', 'tone' => 'warn', 'position' => 2],
            ['id' => 'in-progress', 'label' => 'In progress', 'description' => 'Being written.', 'tone' => 'info', 'position' => 3],
            ['id' => 'ready-to-edit', 'label' => 'Ready to edit', 'description' => 'Written, waiting for an editor.', 'tone' => 'ok', 'position' => 4],
        ]);

        Schema::table('editorial_planner_items', function (Blueprint $table): void {
            $table->index('stage');
        });
    }
};
