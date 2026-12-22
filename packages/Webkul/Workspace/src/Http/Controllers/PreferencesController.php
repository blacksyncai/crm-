<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Platform\Timezones;

/** Small per-person settings. */
class PreferencesController extends Controller
{
    /** The browser reports its zone once; a choice made later on purpose (manual) is kept. */
    public function timezone(Timezones $zones): JsonResponse
    {
        $data = request()->validate(['timezone' => 'required|string|max:64', 'manual' => 'sometimes|boolean']);
        if (! $zones->valid($data['timezone'])) {
            return response()->json(['message' => 'Unknown time zone.'], 422);
        }
        $user = $this->currentUser();
        $current = DB::table('workspace_user_preferences')->where('user_id', $user->id)->value('timezone');
        if ($current && empty($data['manual'])) {
            return response()->json(['timezone' => $current, 'saved' => false]);
        }
        DB::table('workspace_user_preferences')->updateOrInsert(['user_id' => $user->id], ['timezone' => $data['timezone'], 'updated_at' => now(), 'created_at' => now()]);

        return response()->json(['timezone' => $data['timezone'], 'saved' => true]);
    }
}
