<?php

namespace Webkul\Workspace\Ai;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Webkul\Workspace\RealEstate\Wholesaling;

/**
 * Jarvis driving the CRM screen. Each step he may first look things up directly (the same read-only tools as the
 * chat and the MCP server: deals, leads, tasks, boards, stage moves, wholesale rankings), then either answer or take
 * one action on screen: open a page, click, type, pick an option or scroll. The browser sends the page as a numbered
 * list of its controls. PilotPolicy, outside the model, decides whether each screen action runs, waits for the
 * person's OK (send, delete, spend, call, text, invite, import, save) or is refused.
 */
class AgentPilot
{
    /** Steps per stretch; the person can let him keep going a few more stretches. */
    public const MAX_STEPS = 40;

    public const MAX_STRETCHES = 4;

    /** Lookups inside one step before he has to act or answer. */
    public const MAX_LOOKUPS = 8;

    public function __construct(protected Mistral $mistral, protected AgentBrain $brain, protected PilotWrites $writes) {}

    public function available(): bool
    {
        return $this->mistral->configured();
    }

    public static function limit(int $stretches = 0): int
    {
        return self::MAX_STEPS * (1 + max(0, min(self::MAX_STRETCHES, $stretches)));
    }

    /**
     * @param  array{path?: string, title?: string, text?: string, elements?: array}  $page
     * @param  array<int, array{action?: array, result?: string}>  $done  the latest steps taken for this goal
     * @param  array<int, string>  $notes  what earlier lookups found, carried by the browser between steps
     * @param  callable|null  $progress  told what he is doing while he works: ('look', ['text' => 'Checked tasks']) and ('think', ['turn' => n])
     * @return array{say: string, action: array, gate: string, why: string|null, target: array|null, step: int, limit: int, notes: array, records: array, looked: array}
     */
    public function next(string $goal, array $page, array $done, $user, ?array $owners = null, array $notes = [], int $count = 0, int $stretches = 0, ?callable $progress = null): array
    {
        $progress ??= fn () => null;
        $started = microtime(true);
        $timings = [];
        $elements = collect($page['elements'] ?? [])->take(160)->map(fn ($e) => [
            'id' => (int) ($e['id'] ?? 0), 'tag' => mb_substr((string) ($e['tag'] ?? ''), 0, 12), 'role' => mb_substr((string) ($e['role'] ?? ''), 0, 20),
            'label' => mb_substr(trim((string) ($e['label'] ?? '')), 0, 90), 'type' => mb_substr((string) ($e['type'] ?? ''), 0, 20), 'href' => mb_substr((string) ($e['href'] ?? ''), 0, 160),
            'value' => mb_substr((string) ($e['value'] ?? ''), 0, 60), 'form' => mb_substr((string) ($e['form'] ?? ''), 0, 60), 'method' => mb_substr((string) ($e['method'] ?? ''), 0, 8),
            'submit' => (bool) ($e['submit'] ?? false), 'action' => (bool) ($e['action'] ?? false), 'options' => array_slice(array_map(fn ($o) => mb_substr((string) $o, 0, 40), (array) ($e['options'] ?? [])), 0, 25),
        ])->filter(fn ($e) => $e['id'] > 0)->values()->all();
        $step = max($count, count($done)) + 1;
        $limit = self::limit($stretches);
        $notes = array_values(array_slice(array_map(fn ($n) => mb_substr((string) $n, 0, 3500), $notes), -8));
        if ($step > $limit) {
            return $this->reply('ask', 'I have taken '.($step - 1).' steps on this. Press Keep going to let me continue, or tell me what to change.', $step, $limit, $notes, ['cap' => true]);
        }

        $list = collect($elements)->map(fn ($e) => '['.$e['id'].'] '.$e['tag'].($e['type'] ? ':'.$e['type'] : '').' "'.$e['label'].'"'
            .($e['href'] ? ' → '.$e['href'] : '').($e['value'] !== '' ? ' value="'.$e['value'].'"' : '').($e['options'] ? ' options: '.implode(' | ', $e['options']) : ''))->implode("\n");
        $recent = array_slice($done, -12);
        $history = collect($recent)->map(fn ($d, $i) => ($step - count($recent) + $i).'. '.json_encode($d['action'] ?? [], JSON_UNESCAPED_SLASHES).' → '.mb_substr((string) ($d['result'] ?? 'ok'), 0, 200))->implode("\n");
        $stuck = count($recent) >= 3 && count(array_unique(array_map(fn ($d) => json_encode($d['action'] ?? []), array_slice($recent, -3)))) === 1;
        // Going back and forth between the same two or three things (open the view, click its tab, open it again...).
        $circling = count($recent) >= 6 && count(array_unique(array_map(fn ($d) => json_encode($d['action'] ?? []), array_slice($recent, -6)))) <= 3;
        // The person just said no to a proposed change: no more proposals, and no doing it by hand on screen.
        $last = end($recent) ?: [];
        $declined = ($last['action']['type'] ?? '') === 'change' && str_starts_with((string) ($last['result'] ?? ''), 'the user said no');
        // The person allowed a change and it was made: confirm it and stop, without checking again or proposing more.
        $made = ($last['action']['type'] ?? '') === 'change' && str_starts_with((string) ($last['result'] ?? ''), 'applied:');
        $failed = collect(array_slice($recent, -2))->filter(fn ($d) => preg_match('/^(failed|control not found|no such option|refused|page failed)/', (string) ($d['result'] ?? '')))->count();

        $messages = [
            ['role' => 'system', 'content' => implode("\n", array_filter([
                'You are Jarvis, working in a CRM web app for '.($user->name ?? 'the user').' while they watch. Today is '.now()->toDayDateTimeString().'.',
                'Each turn: first call lookup tools to get the facts fast (they read the CRM directly and change nothing). Call several at once when you can.',
                'Then call exactly one of: screen_action (show something or act on the page: open a page, click, type, pick, scroll) or finish (the final answer) or ask_user (you need a decision).',
                'Drive the screen when the goal asks to open, show or do something on a page, or to put the most useful record in front of them when you finish digging. Otherwise answer from lookups.',
                'For a goal like "open each one", open them one after another with navigate to their url (one per step), then finish with the answer.',
                'Never call finish in the same turn as a lookup: wait for the lookup results, then finish.',
                'Controls are numbered on the page; use only those ids. navigate takes a CRM path. Record pages: a lead (company) is /admin/workspace/leads/{lead_id}; a deal is /admin/leads/view/{deal_id}; tasks /admin/workspace/tasks; calendar /admin/workspace/calendar; pipeline board /admin/leads; inbox /admin/workspace/inbox. Prefer a url returned by a lookup.',
                'finish.answer: a real answer from the data, short, specific, with names, numbers, dates and why. Never invent values; say when something is not in the CRM.',
                'To change something (add a note, create or complete a task, move a deal stage, set a follow-up) call propose_change with the ids from a lookup, never by filling in forms on screen; the user sees exactly what changes and presses Allow. One change per goal unless asked for more. After a change shows as applied in the steps, finish with a short confirmation.',
                'You never send emails or texts, call, import, delete or spend. Clicking buttons that send, delete or save waits for the user\'s Allow; do that only when it is clearly the goal.',
                'finish.headline is what you say out loud: one short sentence with the key fact. finish.answer is the full answer shown on screen.',
                'When a step failed, try another way (search, another link, navigate) instead of repeating it.',
                'Once the page shows what the goal asked to see, finish right away; never open the page you are already on again.',
                Wholesaling::enabled() ? 'This workspace wholesales properties: for counts and rankings of wholesale leads (no phone, not contacted, title checks, free and clear, deadlines, value) use wholesale_leads; its totals are exact. Tags such as tax-forfeit-2027 come back from search_crm with a url to the tagged leads.' : null,
                'Buttons and links on the page (Done, Complete, Reply, Archive) are actions someone could take, not the state of a record; take facts from lookups and the page text.',
                'A task\'s status comes only from list_tasks: the tasks page always shows a Done column and a Done button for every open task, so never call tasks done because of that page.',
            ]))],
            ['role' => 'user', 'content' => "Goal: {$goal}\n\nStep {$step} of up to {$limit}.\n\nWhat you found earlier:\n".($notes ? implode("\n---\n", $notes) : 'nothing yet')
                ."\n\nSteps so far:\n".($history ?: 'none').($stuck ? "\n\nYou repeated the same action three times. Do something different or finish." : '')
                .(preg_match('/\bopen (each|all|every|them|those|these)\b|\beach one\b|one (after|by) (another|one)|\bopen (the |my )?(top |best )?\d+\b/i', $goal)
                    ? "\n\nThis goal opens several records: look them up, then call finish with open set to their urls in order; the screen opens each in turn. Do not navigate to them one by one." : '')
                .(! $declined && preg_match('/\b(create|add|make|new|set|schedule|log)\b.{0,40}\b(task|note|follow.?up|reminder)\b|\bmove\b.{0,60}\b(stage|deal)\b|\bmark\b.{0,60}\bdone\b|\bcomplete\b.{0,40}\btask\b/i', $goal)
                    ? "\n\nThis goal is a change you make with propose_change (look up any ids first). Do not open forms or click Save on screen." : '')
                .($made ? "\n\nThe change was just made because the user allowed it: ".mb_substr((string) $last['result'], 9, 300).' Finish now: the headline confirms in a few words what changed (for example "Note added to Acme."), the answer says what changed and that Undo is there. Do not look it up again or propose anything else.' : '')
                .($declined ? "\n\nThe user said no to that change. Do not propose it or anything like it again. Finish: say it was left as it was, or ask what they want instead." : '')
                .($circling ? "\n\nYou are going in circles on screen. The page already shows what it can. Finish now: answer from what is on the page and the lookups." : '').($failed ? "\n\nThe last step failed. Try another way." : '')
                ."\n\nPage now: ".mb_substr((string) ($page['title'] ?? ''), 0, 120).' ('.mb_substr((string) ($page['path'] ?? ''), 0, 200).")\nVisible text (start):\n"
                .mb_substr((string) ($page['text'] ?? ''), 0, 2500)."\n\nControls:\n{$list}"],
        ];
        $screen = $circling || $declined ? array_slice($this->screenTools(), 1) : $this->screenTools();
        $tools = $made ? array_slice($this->screenTools(), 1) : array_merge($this->brain->lookupTools(), $screen, $declined ? [] : [$this->writes->tool()]);
        $model = ['model' => config('workspace.ai.pilot_model') ?: null];
        $looked = [];
        $pushed = [];
        $ran = [];
        // A goal that asks to open or show something is not done until something was opened on screen.
        $wantsScreen = (bool) preg_match('/\b(open|show|go to|take me|pull up|bring up|navigate|click)\b/i', $goal);
        $shown = collect($done)->contains(fn ($d) => in_array($d['action']['type'] ?? '', ['navigate', 'click'], true));

        for ($i = 0; $i <= self::MAX_LOOKUPS; $i++) {
            $last = $i === self::MAX_LOOKUPS;
            $progress('think', ['turn' => $i + 1]);
            $t = microtime(true);
            $turn = $this->mistral->turn($messages, $last ? $this->screenTools() : $tools, ['tool_choice' => 'any', 'temperature' => 0.1, 'max_tokens' => 6000] + $model);
            $timings[] = (int) round((microtime(true) - $t) * 1000);
            $message = $turn['message'];
            $calls = (array) ($message['tool_calls'] ?? []);
            $content = trim((string) ($message['content'] ?? ''));
            if (! $calls) {
                if ($content === '') {
                    Log::warning('Jarvis pilot got no reply', ['finish' => $turn['finish'] ?? null, 'usage' => $turn['usage'] ?? null, 'step' => $step]);
                }
                if ($content === '' && ! isset($pushed['empty'])) {
                    $pushed['empty'] = true;
                    $messages[] = ['role' => 'user', 'content' => 'Call finish with the full answer text, or screen_action.'];

                    continue;
                }

                if ($content === '') {
                    break;
                }

                return $this->reply('done', $content, $step, $limit, $notes, $this->timed($started, $timings), $looked);
            }
            $lookups = collect($calls)->filter(fn ($c) => in_array($c['function']['name'] ?? '', AgentBrain::LOOKUPS, true));
            $final = collect($calls)->first(fn ($c) => in_array($c['function']['name'] ?? '', ['screen_action', 'finish', 'ask_user', 'propose_change'], true));
            // An answer written in the same breath as the lookups has not seen their results: look first, answer next turn.
            if ($final && $lookups->isNotEmpty() && ! in_array($final['function']['name'] ?? '', ['screen_action'], true)) {
                $calls = $lookups->values()->all();
                $final = null;
            }
            if ($final) {
                $args = $this->args($final);
                $name = $final['function']['name'];
                if ($name === 'propose_change') {
                    $change = $this->writes->preview($args, $user, $owners);
                    if (! $change['ok']) {
                        $messages[] = ['role' => 'assistant', 'content' => '', 'tool_calls' => [$final]];
                        $messages[] = ['role' => 'tool', 'name' => $name, 'tool_call_id' => (string) ($final['id'] ?? ''), 'content' => 'Not proposed: '.$change['error'].' Fix it, or ask_user.'];

                        continue;
                    }
                    Log::info('Jarvis pilot', ['user' => $user->id ?? null, 'step' => $step, 'goal' => mb_substr($goal, 0, 200), 'change' => $change['kind'], 'title' => $change['title'], 'ms' => $timings]);

                    return ['say' => Str::limit($change['title'], 80), 'action' => ['type' => 'change', 'target' => null, 'text' => $change['title'], 'url' => ''], 'gate' => 'confirm',
                        'why' => $change['title'], 'change' => array_diff_key($change, ['ok' => 1]), 'target' => null, 'step' => $step, 'limit' => $limit,
                        'notes' => $notes, 'records' => $this->brain->records(), 'looked' => $this->brain->progress()] + $this->timed($started, $timings);
                }
                if ($name === 'finish' || $name === 'ask_user') {
                    $text = trim((string) ($args['answer'] ?? $args['question'] ?? collect($args)->first(fn ($v) => is_string($v) && trim($v) !== '') ?? '')) ?: $content;
                    if ($text === '') {
                        Log::warning('Jarvis pilot got an empty answer', ['tool' => $name, 'raw' => mb_substr(json_encode($final['function']['arguments'] ?? null), 0, 600), 'finish' => $turn['finish'] ?? null]);
                    }
                    if (($text === '' || $text === 'Done.' || $text === 'Done') && ! isset($pushed['empty'])) {
                        $pushed['empty'] = true;
                        $messages[] = ['role' => 'assistant', 'content' => '', 'tool_calls' => [$final]];
                        $messages[] = ['role' => 'tool', 'name' => $name, 'tool_call_id' => (string) ($final['id'] ?? ''), 'content' => 'The answer was empty. Call finish again with the full answer: names, numbers, dates and why.'];

                        continue;
                    }
                    // Records to show one after another: the screen opens them in turn, no model turn each.
                    $open = $name === 'finish' ? collect((array) ($args['open'] ?? []))->filter(fn ($u) => is_string($u) && trim($u) !== '')->map(fn ($u) => trim($u))
                        ->filter(fn ($u) => PilotPolicy::check(['type' => 'navigate', 'url' => $u], [])['gate'] === 'run')->unique()->take(8)->values()->all() : [];
                    if ($name === 'finish' && $wantsScreen && ! $shown && ! $open && ! isset($pushed['screen'])) {
                        $pushed['screen'] = true;
                        $messages[] = ['role' => 'assistant', 'content' => '', 'tool_calls' => [$final]];
                        $messages[] = ['role' => 'tool', 'name' => $name, 'tool_call_id' => (string) ($final['id'] ?? ''), 'content' => 'Not yet: the goal asks to open or show something on screen. For one record, use screen_action navigate; for several, call finish again with open set to their urls in order.'];

                        continue;
                    }

                    $headline = trim((string) ($args['headline'] ?? ''));

                    return $this->reply($name === 'finish' ? 'done' : 'ask', $text ?: 'I could not put an answer together. Try asking in another way.', $step, $limit, $notes,
                        ['speak' => mb_substr($headline !== '' ? $headline : $this->firstSentence($text), 0, 300)] + ($open ? ['open' => $open] : []) + $this->timed($started, $timings), $looked);
                }
                $action = ['type' => (string) ($args['type'] ?? ''), 'target' => isset($args['target']) && is_numeric($args['target']) ? (int) $args['target'] : null,
                    'text' => mb_substr((string) ($args['text'] ?? ''), 0, 600), 'url' => mb_substr((string) ($args['url'] ?? ''), 0, 300)];
                // The same thing twice already and nothing changed: a third time will not help.
                $again = collect(array_slice($recent, -2))->filter(fn ($d) => ($d['action']['type'] ?? null) === $action['type'] && ($d['action']['target'] ?? null) === $action['target'] && ($d['action']['url'] ?? '') === $action['url'] && ($d['action']['text'] ?? '') === $action['text'])->count() === 2;
                if ($again) {
                    if (isset($pushed['repeat'])) {
                        break;
                    }
                    $pushed['repeat'] = true;
                    $messages[] = ['role' => 'assistant', 'content' => '', 'tool_calls' => [$final]];
                    $messages[] = ['role' => 'tool', 'name' => $name, 'tool_call_id' => (string) ($final['id'] ?? ''), 'content' => 'Refused: you did exactly this twice already and it did not get you there. Use a lookup instead, try a different control or page, or finish with what you know.'];

                    continue;
                }
                // A page opened earlier in this goal: for "open each one", going back round them again adds nothing.
                $visited = $action['type'] === 'navigate' && collect($recent)->contains(fn ($d) => ($d['action']['type'] ?? '') === 'navigate' && $this->samePage((string) ($d['action']['url'] ?? ''), $action['url']));
                if ($visited && ! $this->samePage($action['url'], (string) ($page['path'] ?? ''))) {
                    if (isset($pushed['visited'])) {
                        break;
                    }
                    $pushed['visited'] = true;
                    $messages[] = ['role' => 'assistant', 'content' => '', 'tool_calls' => [$final]];
                    $messages[] = ['role' => 'tool', 'name' => $name, 'tool_call_id' => (string) ($final['id'] ?? ''), 'content' => 'You already opened that page earlier for this goal. If everything asked for has been opened, call finish now with the answer.'];

                    continue;
                }
                // Opening the page that is already open changes nothing.
                if ($action['type'] === 'navigate' && $this->samePage($action['url'], (string) ($page['path'] ?? ''))) {
                    if (isset($pushed['here'])) {
                        break;
                    }
                    $pushed['here'] = true;
                    $shown = true;
                    $messages[] = ['role' => 'assistant', 'content' => '', 'tool_calls' => [$final]];
                    $messages[] = ['role' => 'tool', 'name' => $name, 'tool_call_id' => (string) ($final['id'] ?? ''), 'content' => 'You are already on that page. If it shows what the goal asks, call finish now with what it shows (and the lookups); otherwise do something else.'];

                    continue;
                }
                $check = PilotPolicy::check($action, $elements);
                Log::info('Jarvis pilot', ['user' => $user->id ?? null, 'step' => $step, 'goal' => mb_substr($goal, 0, 200), 'action' => $action, 'gate' => $check['gate'], 'lookups' => $looked, 'ms' => $timings]);

                return ['say' => mb_substr(trim((string) ($args['say'] ?? '')), 0, 120) ?: 'Working on it', 'action' => $action, 'gate' => $check['gate'], 'why' => $check['why'],
                    'target' => $check['element'] ? ['id' => $check['element']['id'], 'label' => $check['element']['label']] : null, 'step' => $step, 'limit' => $limit,
                    'notes' => $notes, 'records' => $this->brain->records(), 'looked' => $this->brain->progress()] + $this->timed($started, $timings);
            }

            $messages[] = ['role' => 'assistant', 'content' => (string) ($message['content'] ?? ''), 'tool_calls' => $calls];
            foreach ($calls as $call) {
                $name = (string) ($call['function']['name'] ?? '');
                $args = $this->args($call);
                $key = $name.json_encode($args);
                // The same lookup twice gives the same answer: point back to it instead of filling the context.
                $result = isset($ran[$key]) ? ['note' => 'Same as the earlier '.$name.' result above. Use it and move on.'] : $this->brain->lookup($name, $args, $user, $owners);
                $progress('look', ['text' => (string) (collect($this->brain->progress())->last() ?? str_replace('_', ' ', $name))]);
                $ran[$key] = true;
                $json = mb_substr(json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 7000);
                $looked[] = $name;
                $notes[] = $name.' '.json_encode($args, JSON_UNESCAPED_SLASHES).': '.mb_substr($json, 0, 3500);
                $messages[] = ['role' => 'tool', 'name' => $name, 'tool_call_id' => (string) ($call['id'] ?? ''), 'content' => $json];
            }
            $notes = array_slice($notes, -8);
        }

        // Out of lookups: one last turn that can only answer, from what was found.
        $messages[] = ['role' => 'user', 'content' => 'Stop looking things up. Call finish now with the best full answer from what you found (names, numbers, dates), or say plainly what is not in the CRM.'];
        $turn = $this->mistral->turn($messages, [$this->screenTools()[1]], ['tool_choice' => 'any', 'temperature' => 0.1, 'max_tokens' => 6000] + $model);
        $call = collect((array) ($turn['message']['tool_calls'] ?? []))->first();
        $finalArgs = $call ? $this->args($call) : [];
        $text = trim((string) ($call ? ($finalArgs['answer'] ?? '') : ($turn['message']['content'] ?? '')));
        if ($text === '') {
            Log::warning('Jarvis pilot final answer was empty', ['finish' => $turn['finish'] ?? null, 'usage' => $turn['usage'] ?? null, 'calls' => mb_substr(json_encode($turn['message']['tool_calls'] ?? null), 0, 400)]);
        }

        return $this->reply($text !== '' ? 'done' : 'ask', $text ?: 'I looked a lot up but could not put it together. What should I focus on?', $step, $limit, $notes,
            ['speak' => mb_substr(trim((string) ($finalArgs['headline'] ?? '')) ?: $this->firstSentence($text), 0, 300)] + $this->timed($started, $timings), $looked);
    }

    /** How long the step took, and each model turn in it, for the bar and the logs. */
    protected function timed(float $started, array $turns): array
    {
        return ['ms' => (int) round((microtime(true) - $started) * 1000), 'turns_ms' => $turns];
    }

    /** The same CRM page, whatever the order of its query string or the stage flag. */
    protected function samePage(string $url, string $path): bool
    {
        $norm = function (string $u) {
            $parts = parse_url($u) ?: [];
            parse_str($parts['query'] ?? '', $query);
            unset($query['stage']);
            ksort($query);

            return rtrim($parts['path'] ?? '', '/').'?'.http_build_query($query);
        };

        return $path !== '' && $norm($url) === $norm($path);
    }

    protected function firstSentence(string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['**', '__', '`'], '', $text))));

        return preg_match('/^(.{20,280}?[.!?])(\s|$)/u', $text, $m) ? $m[1] : Str::limit($text, 200);
    }

    protected function args(array $call): array
    {
        $args = $call['function']['arguments'] ?? [];
        if (is_array($args)) {
            return $args;
        }
        $raw = (string) $args;
        $data = json_decode($raw, true);
        // Long answers sometimes carry raw line breaks inside the JSON string.
        if (! is_array($data)) {
            $data = json_decode(preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"/s', fn ($m) => str_replace(["\r\n", "\r", "\n", "\t"], ['\\n', '\\n', '\\n', '\\t'], $m[0]), $raw), true);
        }
        if (! is_array($data) && preg_match('/"(answer|question)"\s*:\s*"(.*)"?\s*}?\s*$/s', $raw, $m)) {
            $data = [$m[1] => stripcslashes(rtrim($m[2], "\"} \n"))];
        }
        if (! is_array($data)) {
            Log::warning('Jarvis pilot could not read tool arguments', ['tool' => $call['function']['name'] ?? null, 'raw' => mb_substr($raw, 0, 600)]);
        }

        return is_array($data) ? $data : [];
    }

    protected function reply(string $type, string $text, int $step, int $limit, array $notes, array $extra = [], array $looked = []): array
    {
        return array_merge(['say' => $type === 'done' ? 'Done' : 'Needs you', 'action' => ['type' => $type, 'target' => null, 'text' => mb_substr($text, 0, 2000), 'url' => ''], 'gate' => 'run', 'why' => null,
            'target' => null, 'step' => $step, 'limit' => $limit, 'notes' => $notes, 'records' => $this->brain->records(), 'looked' => $this->brain->progress()], $extra);
    }

    protected function screenTools(): array
    {
        $fn = fn (string $name, string $description, array $properties, array $required) => ['type' => 'function', 'function' => ['name' => $name, 'description' => $description,
            'parameters' => ['type' => 'object', 'properties' => (object) $properties, 'required' => $required]]];

        return [
            $fn('screen_action', 'Do one thing on the screen while the user watches.', [
                'type' => ['type' => 'string', 'enum' => ['navigate', 'click', 'type', 'select', 'scroll']],
                'target' => ['type' => 'integer', 'description' => 'Control id from the list (click, type, select, scroll)'],
                'text' => ['type' => 'string', 'description' => 'Text to type, or the option to pick'],
                'url' => ['type' => 'string', 'description' => 'For navigate: a CRM path such as /admin/workspace/leads/12'],
                'say' => ['type' => 'string', 'description' => 'Short present-tense caption, max 10 words'],
            ], ['type', 'say']),
            $fn('finish', 'The goal is done: give the answer.', [
                'headline' => ['type' => 'string', 'description' => 'One short sentence said out loud: the key fact'],
                'answer' => ['type' => 'string', 'description' => 'The full answer in 1 to 6 short sentences or a short list, with real names, numbers, dates and why'],
                'open' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'When the goal says to open or show several records: their CRM urls, in order. The screen opens each in turn and stays on the last.'],
            ], ['headline', 'answer']),
            $fn('ask_user', 'You need the user to decide or clarify.', ['question' => ['type' => 'string']], ['question']),
        ];
    }
}
