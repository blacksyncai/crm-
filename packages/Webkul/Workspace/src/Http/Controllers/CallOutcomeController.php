<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Tools\Activities;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\CallOutcomes;
use Webkul\Workspace\Platform\CallRecordings;

class CallOutcomeController extends Controller
{
    /** Saves the outcome a person picked for a call; it replaces the AI's or the network's. */
    public function update(int $id)
    {
        $call = $this->call($id);
        $data = request()->validate([
            'outcome' => ['required', Rule::in(array_keys(CallOutcomes::OUTCOMES))],
            'note' => 'nullable|string|max:500',
            'follow_up_at' => 'nullable|date|after:now',
        ]);
        CallOutcomes::set($call, $data['outcome'], 'user', ['set_by' => $this->currentUser()->name, 'note' => $data['note'] ?? null, 'follow_up_at' => isset($data['follow_up_at']) ? Carbon::parse($data['follow_up_at'])->toIso8601String() : null]);
        AttributionService::audit('call.outcome_set', 'communication', $id, ['outcome' => $data['outcome']]);

        $task = null;
        if (! empty($data['follow_up_at']) && $call->organization_id) {
            $name = DB::table('organizations')->where('id', $call->organization_id)->value('name');
            $task = app(Activities::class)->createTask([
                'title' => ($data['outcome'] === 'callback_requested' ? 'Call back ' : 'Follow up with ').$name,
                'due_at' => Carbon::parse($data['follow_up_at'])->toIso8601String(), 'company_id' => $call->organization_id,
                'notes' => trim(CallOutcomes::label($data['outcome']).'. '.($data['note'] ?? '')),
            ], new Context($this->currentUser(), ['read', 'write'], null, 'Call outcome'));
        }
        $outcome = CallOutcomes::of($call->refresh());
        $message = $outcome['label'].' saved'.($task ? ', follow-up task created' : '').($data['outcome'] === 'do_not_call' ? '. This number won\'t be called again.' : '.');

        return request()->expectsJson()
            ? response()->json(['ok' => true, 'outcome' => $outcome, 'message' => $message])
            : back()->with('success', $message);
    }

    /** Saves a person's notes on a call: a BlackSync AI call (an activity) or a CRM phone call. */
    /** Plays a BlackSync call recording: the stored signed link while it is good, otherwise a fresh one. */
    public function recording(int $id, CallRecordings $recordings)
    {
        $activity = DB::table('activities')->where('type', 'call')->where('id', $id)->first();
        abort_unless($activity, 404);
        $owners = DB::table('workspace_organization_activities as l')->join('organizations as o', 'o.id', '=', 'l.organization_id')
            ->where('l.activity_id', $id)->pluck('o.user_id')->push($activity->user_id)->all();
        $userIds = $this->authorizedUserIds();
        abort_if($userIds !== null && ! array_intersect($owners, $userIds), 401, trans('admin::app.errors.unauthorized'));
        $url = $recordings->url($activity);
        abort_unless($url && str_starts_with($url, 'https://'), 404, 'No recording for this call yet.');

        return redirect()->away($url);
    }

    public function notes(string $kind, int $id)
    {
        $notes = (string) (request()->validate(['notes' => 'nullable|string|max:20000'])['notes'] ?? '');
        if ($kind === 'communication') {
            $call = $this->call($id);
            $call->data = array_merge($call->data ?? [], ['notes' => $notes]);
            $call->save();
        } else {
            $activity = DB::table('activities')->where('type', 'call')->where('id', $id)->first();
            abort_unless($activity, 404);
            $owners = DB::table('workspace_organization_activities as l')->join('organizations as o', 'o.id', '=', 'l.organization_id')
                ->where('l.activity_id', $id)->pluck('o.user_id')->push($activity->user_id)->all();
            $userIds = $this->authorizedUserIds();
            abort_if($userIds !== null && ! array_intersect($owners, $userIds), 401, trans('admin::app.errors.unauthorized'));
            $extra = json_decode((string) $activity->additional, true) ?: [];
            if (str_starts_with((string) ($extra['external_id'] ?? ''), 'blacksync-call-') || isset($extra['outcome_label'])) {
                $extra['notes'] = $notes;
                DB::table('activities')->where('id', $id)->update(['additional' => json_encode($extra, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            } else {
                // A call someone logged by hand keeps its notes in the comment, as the composer wrote them.
                DB::table('activities')->where('id', $id)->update(['comment' => $notes, 'updated_at' => now()]);
            }
        }
        AttributionService::audit('call.notes_saved', $kind, $id, ['length' => mb_strlen($notes)]);

        return request()->expectsJson()
            ? response()->json(['ok' => true, 'message' => 'Notes saved.'])
            : back()->with('success', 'Notes saved.');
    }

    /** The call this person just finished, so the phone panel can ask how it went. */
    public function recent()
    {
        $call = Communication::query()->where('kind', 'call')->where('user_id', $this->currentUser()->id)
            ->where('updated_at', '>=', now()->subMinutes(20))->whereNotIn('status', ['ringing', 'queued', 'submitting'])
            ->orderByDesc('id')->first();
        if (! $call || (($call->data['outcome']['source'] ?? null) === 'user')) {
            return response()->json(['call' => null]);
        }
        $name = $call->organization_id ? DB::table('organizations')->where('id', $call->organization_id)->value('name') : null;

        return response()->json(['call' => [
            'id' => $call->id, 'name' => $name, 'number' => $call->direction === 'incoming' ? $call->from_number : $call->to_number,
            'outcome' => CallOutcomes::of($call), 'url' => route('admin.workspace.calls.outcome', $call->id),
        ], 'options' => CallOutcomes::grouped()]);
    }

    protected function call(int $id): Communication
    {
        $call = Communication::query()->where('kind', 'call')->findOrFail($id);
        if ($call->user_id !== $this->currentUser()->id) {
            $this->ensureOwnerVisible($call->organization_id ? DB::table('organizations')->where('id', $call->organization_id)->value('user_id') : $call->user_id);
        }

        return $call;
    }
}
