<?php

namespace Webkul\Workspace\Ai;

/**
 * The rules for Jarvis driving the CRM screen, kept outside the model: the model only proposes an action, and this
 * decides whether it runs, waits for the person's OK, or is refused. Anything that sends, deletes, spends, calls,
 * invites or launches waits for an explicit Allow; leaving the CRM, signing out and password fields are refused.
 */
class PilotPolicy
{
    public const ACTIONS = ['click', 'type', 'select', 'navigate', 'scroll', 'done', 'ask'];

    /** Words on a control that mean the click has an effect outside the screen. */
    public const RISKY = '/\b(send|sent|reply|forward|e-?mail (it|now)|delete|remove|trash|archive|erase|destroy|merge|disconnect|revoke|unsubscribe|pay|buy|purchase|charge|checkout|subscribe|upgrade|refund|call|dial|ring|text|sms|launch|start campaign|start calling|invite|transfer|skip ?trace|paid|import|apply to selected|bulk|publish|approve|mark (as )?(won|lost)|close deal|log ?out|sign ?out|reset|confirm)\b/i';

    /** Buttons that keep a change, whether or not they sit in a form (modals save with JavaScript). */
    public const SAVES = '/^\s*(\+\s*)?(save|create|add|update|submit|post|done|complete|finish|mark|move|assign|set|change|confirm|ok|yes|apply|keep|schedule|book|log)\b/i';

    /** Pages that do something just by being opened (sign out, OAuth callbacks, imports, marking read, downloads). */
    public const NO_OPEN = '#/(logout|login|owner/workspaces/\d+/open|owner/leave|onboarding/(enter|setup)|[^/]+/callback|callback$|notifications/\d+/read|data-transfer/imports/(import|start)/|export(\.csv|-pdf)?(/|$|\?))#';

    /**
     * @param  array{type?: string, target?: mixed, text?: mixed, url?: mixed}  $action
     * @param  array<int, array{id: int, tag?: string, role?: string, label?: string, type?: string, href?: string, form?: string}>  $elements
     * @return array{gate: 'run'|'confirm'|'blocked', why: string|null, element: array|null}
     */
    public static function check(array $action, array $elements): array
    {
        $type = (string) ($action['type'] ?? '');
        if (! in_array($type, self::ACTIONS, true)) {
            return ['gate' => 'blocked', 'why' => 'Unknown action.', 'element' => null];
        }
        if (in_array($type, ['done', 'ask'], true)) {
            return ['gate' => 'run', 'why' => null, 'element' => null];
        }
        if ($type === 'navigate') {
            $url = (string) ($action['url'] ?? '');
            $path = parse_url($url, PHP_URL_PATH) ?: '';
            $host = parse_url($url, PHP_URL_HOST);
            if ($host !== null && $host !== request()->getHost()) {
                return ['gate' => 'blocked', 'why' => 'Jarvis only opens pages inside this CRM.', 'element' => null];
            }
            if (! str_starts_with($path, '/admin') || preg_match(self::NO_OPEN, $path)) {
                return ['gate' => 'blocked', 'why' => 'Jarvis does not open pages that act when opened (sign out, switch workspace, imports, downloads).', 'element' => null];
            }

            return ['gate' => 'run', 'why' => null, 'element' => null];
        }

        $element = collect($elements)->firstWhere('id', (int) ($action['target'] ?? 0));
        if (! $element) {
            return ['gate' => 'blocked', 'why' => 'That control is not on the screen.', 'element' => null];
        }
        if ($type === 'scroll') {
            return ['gate' => 'run', 'why' => null, 'element' => $element];
        }
        if (in_array($type, ['type', 'select'], true)) {
            if (in_array(strtolower((string) ($element['type'] ?? '')), ['password', 'file', 'hidden'], true)) {
                return ['gate' => 'blocked', 'why' => 'Jarvis never fills in passwords or uploads files.', 'element' => $element];
            }
            // A dropdown outside any form often saves the moment it changes (a deal's stage, a task's owner), and so
            // does an inline edit; a dropdown inside a form that saves (not a GET filter) can autosave too.
            if ($type === 'select' && (($element['form'] ?? '') === '' || strtoupper((string) ($element['method'] ?? '')) !== 'GET')) {
                return ['gate' => 'confirm', 'why' => 'Changing this may save right away.', 'element' => $element];
            }
            if ($type === 'type' && ($element['form'] ?? '') === '' && ! in_array(strtolower((string) ($element['type'] ?? '')), ['search', 'text', ''], true)) {
                return ['gate' => 'confirm', 'why' => 'Changing this may save right away.', 'element' => $element];
            }
            if ($type === 'type' && ($element['tag'] ?? '') !== 'input' && ($element['tag'] ?? '') !== 'textarea') {
                return ['gate' => 'confirm', 'why' => 'This edits the record in place.', 'element' => $element];
            }

            return ['gate' => 'run', 'why' => null, 'element' => $element];
        }

        // A click: links inside the CRM are fine; buttons that send, delete, spend or reach someone wait for an OK.
        $href = (string) ($element['href'] ?? '');
        if ($href !== '' && ($host = parse_url($href, PHP_URL_HOST)) && $host !== request()->getHost()) {
            return ['gate' => 'blocked', 'why' => 'That link leaves the CRM.', 'element' => $element];
        }
        if ($href !== '' && preg_match(self::NO_OPEN, parse_url($href, PHP_URL_PATH) ?: '')) {
            return ['gate' => 'blocked', 'why' => 'That link acts when opened (sign out, imports, downloads).', 'element' => $element];
        }
        if (preg_match('#^(tel:|mailto:|sms:)#i', $href)) {
            return ['gate' => 'confirm', 'why' => 'This would start a call or a message.', 'element' => $element];
        }
        // A plain link to another CRM page only opens it.
        if (($element['tag'] ?? '') === 'a' && $href !== '' && ! ($element['action'] ?? false)) {
            return ['gate' => 'run', 'why' => null, 'element' => $element];
        }
        // View names that mention a risky word ("Needs reply", "Awaiting response", "Deleted", "Sent") only filter a list.
        $words = trim(preg_replace('/\b(needs?|awaiting|waiting( on)?|no|un)[ -]?(repl(y|ies|ied)|response)\b|\b(sent|deleted|archived|drafts?) (mail|items|folder)\b|^\s*(sent|deleted|archived)\s*\d*\s*$/i', '', ($element['label'] ?? '')).' '.($element['form'] ?? ''));
        if (preg_match(self::RISKY, $words, $m)) {
            return ['gate' => 'confirm', 'why' => 'This could '.self::effect(strtolower($m[1])).'.', 'element' => $element];
        }
        if (($element['submit'] ?? false) && strtoupper((string) ($element['method'] ?? '')) !== 'GET') {
            return ['gate' => 'confirm', 'why' => 'This saves a change.', 'element' => $element];
        }
        if (($element['tag'] ?? '') !== 'a' && preg_match(self::SAVES, (string) ($element['label'] ?? ''))) {
            return ['gate' => 'confirm', 'why' => 'This saves a change.', 'element' => $element];
        }
        // Checkboxes, radios and switches outside a filter form flip a setting or a record (done, pinned, on/off).
        if (in_array(strtolower((string) ($element['type'] ?? '')), ['checkbox', 'radio'], true) || in_array($element['role'] ?? '', ['switch', 'checkbox', 'radio', 'menuitemcheckbox'], true)) {
            if (strtoupper((string) ($element['method'] ?? '')) !== 'GET') {
                return ['gate' => 'confirm', 'why' => 'This switches something on or off.', 'element' => $element];
            }
        }

        return ['gate' => 'run', 'why' => null, 'element' => $element];
    }

    protected static function effect(string $word): string
    {
        return match (true) {
            (bool) preg_match('/send|sent|reply|forward|e-?mail|text|sms/', $word) => 'send a message',
            (bool) preg_match('/delete|remove|trash|archive|erase|destroy|merge|reset/', $word) => 'delete or change records',
            (bool) preg_match('/pay|buy|purchase|charge|checkout|subscribe|upgrade|refund|paid|skip/', $word) => 'spend money',
            (bool) preg_match('/call|dial|ring/', $word) => 'start a phone call',
            (bool) preg_match('/launch|start|invite|publish|import|bulk|apply/', $word) => 'reach people or change many records',
            default => 'make a change that matters',
        };
    }
}
