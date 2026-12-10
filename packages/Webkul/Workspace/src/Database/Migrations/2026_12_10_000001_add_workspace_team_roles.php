<?php

use Illuminate\Database\Migrations\Migration;
use Webkul\Workspace\Services\TeamRoles;

return new class extends Migration
{
    public function up(): void
    {
        app(TeamRoles::class)->seed();
    }

    public function down(): void
    { /* Preserve roles that may now have members assigned. */
    }
};
