<?php

/**
 * Keeps the title visitors see, which also says that an article is public.
 *
 * @package EditorialPlanner
 *
 * @since   0.2.2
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
            // Null when visitors can't open it, or Teme hasn't said, so nothing private shows by mistake.
            $table->string('public_title', 512)->nullable();
            $table->dropColumn('is_public');
        });
    }
};
