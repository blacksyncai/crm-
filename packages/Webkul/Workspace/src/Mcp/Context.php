<?php

namespace Webkul\Workspace\Mcp;

/**
 * Who is calling and with which grant, for one MCP request.
 */
class Context
{
    /** Undo instructions a tool records for the change it just made. */
    public ?array $undo = null;

    /** Set once the user has confirmed a guarded action. */
    public bool $confirmed = false;

    public function __construct(
        public $user,
        public array $scopes,
        public ?int $connectionId = null,
        public ?string $clientName = null,
    ) {}

    public function allows(string $access): bool
    {
        return match ($access) {
            'read' => true,
            'write' => in_array('write', $this->scopes, true) || in_array('manage', $this->scopes, true),
            'manage' => in_array('manage', $this->scopes, true),
            default => false,
        };
    }

    public function undo(array $instructions): void
    {
        $this->undo = $instructions;
    }
}
