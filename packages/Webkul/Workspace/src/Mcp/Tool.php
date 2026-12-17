<?php

namespace Webkul\Workspace\Mcp;

use Closure;

/**
 * One MCP tool: its schema, the access it needs and the code that runs it.
 *
 * Access levels: read (looks only), write (routine record changes) and manage
 * (deletes, merges, bulk changes, pipeline design, sending email, campaign and
 * billing actions). A connection is granted one or more of these.
 */
class Tool
{
    public string $title;

    public array $properties = [];

    public array $required = [];

    public string $access = 'read';

    public array $permissions = ['workspace'];

    public bool $destructive = false;

    public bool $openWorld = false;

    public ?Closure $handler = null;

    /** Returns a preview array when the call must be confirmed first, or null. */
    public ?Closure $confirm = null;

    public string $group = 'CRM';

    public function __construct(public string $name, public string $description)
    {
        $this->title = ucfirst(str_replace('_', ' ', $name));
    }

    public static function make(string $name, string $description): self
    {
        return new self($name, $description);
    }

    public function group(string $group): self
    {
        $this->group = $group;

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function args(array $properties, array $required = []): self
    {
        $this->properties = $properties;
        $this->required = $required;

        return $this;
    }

    public function read(): self
    {
        $this->access = 'read';

        return $this;
    }

    public function write(): self
    {
        $this->access = 'write';
        $this->permissions[] = 'workspace.edit';

        return $this;
    }

    public function manage(): self
    {
        $this->access = 'manage';
        $this->permissions[] = 'workspace.edit';

        return $this;
    }

    public function permission(string ...$keys): self
    {
        $this->permissions = array_values(array_unique(array_merge($this->permissions, $keys)));

        return $this;
    }

    public function destructive(): self
    {
        $this->destructive = true;

        return $this;
    }

    public function external(): self
    {
        $this->openWorld = true;

        return $this;
    }

    /** Always ask for confirmation, showing the given preview. */
    public function confirmAlways(Closure $preview): self
    {
        $this->confirm = $preview;

        return $this;
    }

    /** Ask for confirmation only when the closure returns a preview. */
    public function confirmWhen(Closure $preview): self
    {
        $this->confirm = $preview;

        return $this;
    }

    public function handle(Closure $handler): self
    {
        $this->handler = $handler;

        return $this;
    }

    public function changes(): bool
    {
        return $this->access !== 'read';
    }

    /** The full input schema, including the arguments the server adds. */
    public function schema(): array
    {
        $properties = $this->properties;

        if ($this->changes()) {
            $properties['idempotency_key'] = S::string('Optional unique key for this change. Repeating a call with the same key returns the first result instead of changing anything twice.', 120, 8);
        }

        if ($this->confirm) {
            $properties['confirm_token'] = S::string('Token from a confirmation_required response. Send it, with the same arguments, after the user agrees.', 80);
        }

        return ['type' => 'object', 'properties' => (object) $properties, 'required' => $this->required, 'additionalProperties' => false];
    }

    public function definition(): array
    {
        return [
            'name' => $this->name,
            'title' => $this->title,
            'description' => $this->description,
            'inputSchema' => $this->schema(),
            'annotations' => [
                'title' => $this->title,
                'readOnlyHint' => ! $this->changes(),
                'destructiveHint' => $this->destructive,
                'idempotentHint' => ! $this->changes(),
                'openWorldHint' => $this->openWorld,
            ],
        ];
    }
}
