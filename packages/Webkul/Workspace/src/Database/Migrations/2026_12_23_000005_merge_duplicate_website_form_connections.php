<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A text match on the connection's JSON never matched on MySQL, so the website-forms page made a new "Web3Forms
 * (website emails)" connection on every look. Keep each mailbox owner's first one, move the others' events onto it,
 * and remove the empty copies. Every removed row is kept in workspace_connections_merged first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workspace_connections_merged')) {
            Schema::create('workspace_connections_merged', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('connection_id');
                $t->unsignedInteger('merged_into');
                $t->longText('row');
                $t->timestamp('created_at')->nullable();
            });
        }
        $rows = DB::table('workspace_connections')->where('kind', 'ingestion')->where('provider', 'website')->orderBy('id')->get()
            ->filter(fn ($c) => (json_decode((string) $c->data, true)['via'] ?? null) === 'mail')->groupBy('user_id');
        foreach ($rows as $group) {
            $keep = $group->first()->id;
            foreach ($group->slice(1) as $dupe) {
                DB::transaction(function () use ($dupe, $keep) {
                    $taken = DB::table('workspace_external_events')->where('connection_id', $keep)->pluck('external_id')->all();
                    DB::table('workspace_external_events')->where('connection_id', $dupe->id)->whereNotIn('external_id', $taken ?: [''])->update(['connection_id' => $keep]);
                    if (DB::table('workspace_external_events')->where('connection_id', $dupe->id)->exists()) {
                        return;
                    }
                    DB::table('workspace_connections_merged')->insert(['connection_id' => $dupe->id, 'merged_into' => $keep, 'row' => json_encode((array) $dupe), 'created_at' => now()]);
                    try {
                        DB::table('workspace_connections')->where('id', $dupe->id)->delete();
                    } catch (Throwable) {
                        // Something else still points at it: leave it.
                    }
                });
            }
        }
    }

    public function down(): void {}
};
