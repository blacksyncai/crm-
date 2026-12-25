<?php

namespace Webkul\Workspace\Ai;

use Illuminate\Support\Facades\Log;

/**
 * Jarvis driving the CRM screen. The browser sends what is on the page as a list of numbered controls (like an
 * accessibility tree) plus a little visible text; the model proposes one next action; PilotPolicy decides whether it
 * runs, waits for the person's OK, or is refused. Nothing is sent, deleted or spent without that OK.
 */
class AgentPilot
{
    public const MAX_STEPS = 15;

    public function __construct(protected Mistral $mistral) {}

    public function available(): bool
    {
        return $this->mistral->configured();
    }

    /**
     * @param  array{path?: string, title?: string, text?: string, elements?: array}  $page
     * @param  array<int, array{action?: array, result?: string}>  $done  steps already taken for this goal
     * @return array{say: string, action: array, gate: string, why: string|null, target: array|null, step: int}
     */
    public function next(string $goal, array $page, array $done, $user): array
    {
        $elements = collect($page['elements'] ?? [])->take(160)->map(fn ($e) => [
            'id' => (int) ($e['id'] ?? 0), 'tag' => mb_substr((string) ($e['tag'] ?? ''), 0, 12), 'role' => mb_substr((string) ($e['role'] ?? ''), 0, 20),
            'label' => mb_substr(trim((string) ($e['label'] ?? '')), 0, 90), 'type' => mb_substr((string) ($e['type'] ?? ''), 0, 20), 'href' => mb_substr((string) ($e['href'] ?? ''), 0, 160),
            'value' => mb_substr((string) ($e['value'] ?? ''), 0, 60), 'form' => mb_substr((string) ($e['form'] ?? ''), 0, 60), 'method' => mb_substr((string) ($e['method'] ?? ''), 0, 8),
            'submit' => (bool) ($e['submit'] ?? false), 'action' => (bool) ($e['action'] ?? false), 'options' => array_slice(array_map(fn ($o) => mb_substr((string) $o, 0, 40), (array) ($e['options'] ?? [])), 0, 25),
        ])->filter(fn ($e) => $e['id'] > 0)->values()->all();
        $step = count($done) + 1;
        if ($step > self::MAX_STEPS) {
            return $this->finish('I stopped after '.self::MAX_STEPS.' steps. Tell me what to do next.', $step);
        }

        $list = collect($elements)->map(fn ($e) => '['.$e['id'].'] '.$e['tag'].($e['type'] ? ':'.$e['type'] : '').' "'.$e['label'].'"'
            .($e['href'] ? ' → '.$e['href'] : '').($e['value'] !== '' ? ' value="'.$e['value'].'"' : '').($e['options'] ? ' options: '.implode(' | ', $e['options']) : ''))->implode("\n");
        $history = collect($done)->map(fn ($d, $i) => ($i + 1).'. '.json_encode($d['action'] ?? [], JSON_UNESCAPED_SLASHES).' → '.mb_substr((string) ($d['result'] ?? 'ok'), 0, 160))->implode("\n");

        $data = $this->mistral->json([
            ['role' => 'system', 'content' => implode("\n", [
                'You are Jarvis, operating a CRM web app on screen for '.($user->name ?? 'the user').' while they watch. Do the goal one action at a time.',
                'Reply with JSON only: {"say": "short present-tense caption of what you are doing, max 12 words", "action": {"type": "click|type|select|navigate|scroll|done|ask", "target": <control id or null>, "text": "text to type, option to select, or your final answer/question", "url": "/admin/... for navigate"}}.',
                'Use only control ids from the list. Prefer clicking visible links and buttons; use navigate only for a known CRM path. After typing in a search box, the list updates by itself.',
                'When the goal is reached, or the answer is on the screen, use "done" and put a one or two sentence answer in text, reading real values from the page. If you are stuck or need a choice from the user, use "ask".',
                'Never invent values. Do not send emails, delete, pay, call or invite on your own: you may click such a button only when it is clearly the goal, and the user will be asked to allow it.',
                'Useful pages: /admin/workspace/leads (leads; ?q=search), /admin/leads (pipeline board), /admin/workspace/real-estate/wholesale (wholesale command center), /admin/workspace/inbox, /admin/workspace/tasks, /admin/dashboard.',
            ])],
            ['role' => 'user', 'content' => "Goal: {$goal}\n\nPage: ".mb_substr((string) ($page['title'] ?? ''), 0, 120).' ('.mb_substr((string) ($page['path'] ?? ''), 0, 200).")\n\nVisible text (start):\n"
                .mb_substr((string) ($page['text'] ?? ''), 0, 2500)."\n\nControls:\n{$list}\n\nSteps so far:\n".($history ?: 'none')],
        ], ['temperature' => 0.1, 'max_tokens' => 400]);

        $action = is_array($data['action'] ?? null) ? $data['action'] : ['type' => 'ask', 'text' => 'I could not work out the next step. What should I do?'];
        $action = ['type' => (string) ($action['type'] ?? ''), 'target' => isset($action['target']) && is_numeric($action['target']) ? (int) $action['target'] : null,
            'text' => mb_substr((string) ($action['text'] ?? ''), 0, 600), 'url' => mb_substr((string) ($action['url'] ?? ''), 0, 300)];
        $check = PilotPolicy::check($action, $elements);
        Log::info('Jarvis pilot', ['user' => $user->id ?? null, 'step' => $step, 'goal' => mb_substr($goal, 0, 200), 'action' => $action, 'gate' => $check['gate']]);

        return ['say' => mb_substr(trim((string) ($data['say'] ?? '')), 0, 120) ?: 'Working on it', 'action' => $action, 'gate' => $check['gate'], 'why' => $check['why'],
            'target' => $check['element'] ? ['id' => $check['element']['id'], 'label' => $check['element']['label']] : null, 'step' => $step];
    }

    protected function finish(string $text, int $step): array
    {
        return ['say' => $text, 'action' => ['type' => 'ask', 'target' => null, 'text' => $text, 'url' => ''], 'gate' => 'run', 'why' => null, 'target' => null, 'step' => $step];
    }
}
