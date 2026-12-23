<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * The workspace's colour palette. The admin picks it once and everyone in the workspace, invited people included,
 * sees that palette and can't change it. Light or dark stays each person's own choice.
 */
class Appearance extends Controller
{
    public const PALETTES = ['mono', 'pastel', 'ocean', 'sage'];

    public const CODE = 'workspace.appearance.palette';

    public static function palette(): string
    {
        $value = rescue(fn () => DB::table('core_config')->where('code', self::CODE)->value('value'), null, false);

        return in_array($value, self::PALETTES, true) ? $value : 'mono';
    }

    public static function canChange($user): bool
    {
        return $user?->role?->permission_type === 'all';
    }

    public function update()
    {
        abort_unless(self::canChange(auth()->guard('user')->user()), 403, 'Only an admin can change the workspace colours.');
        $palette = request()->validate(['palette' => 'required|in:'.implode(',', self::PALETTES)])['palette'];
        DB::transaction(function () use ($palette) {
            DB::table('core_config')->where('code', self::CODE)->delete();
            DB::table('core_config')->insert(['code' => self::CODE, 'value' => $palette, 'created_at' => now(), 'updated_at' => now()]);
        });

        return response()->json(['palette' => $palette]);
    }
}
