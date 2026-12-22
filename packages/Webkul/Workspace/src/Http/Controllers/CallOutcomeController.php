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
