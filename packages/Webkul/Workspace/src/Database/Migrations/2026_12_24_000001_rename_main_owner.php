<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * BlackSync's own owner still carried the installer's placeholder name. Rename only that placeholder, only in the main
 * workspace; a name someone already changed is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app(Tenancy::class)->current() || app()->runningUnitTests()) {
            return;
        }
        $owner = DB::table('users')->orderBy('id')->first(['id', 'name']);
        if ($owner && $owner->name === 'Example Admin') {
            DB::table('users')->where('id', $owner->id)->update(['name' => 'Hamza Basal', 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
