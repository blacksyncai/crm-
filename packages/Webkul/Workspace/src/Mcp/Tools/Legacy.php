<?php

namespace Webkul\Workspace\Mcp\Tools;

use Webkul\Workspace\Http\Controllers\McpController;
use Webkul\Workspace\Mcp\Tool;
use Webkul\Workspace\Mcp\Toolkit;

/**
 * The original connector tools, kept under their names for clients that already use them.
 * Providers registered later replace some of them with richer versions of the same name.
 */
class Legacy extends Toolkit
{
    public function tools(): array
    {
        $tools = [];
        $controller = app(McpController::class);

        foreach ($controller->definitions() as $name => [$description, $properties, $required, $scope]) {
            $tool = Tool::make($name, $description)->group($name === 'search' || $name === 'fetch' ? 'Search' : 'CRM')->args($properties, $required)
                ->handle(fn (array $args) => $controller->runLegacy($name, $args));
            $scope === 'write' ? $tool->write() : $tool->read();
            if ($name === 'get_revenue_metrics') {
                $tool->permission('workspace.finance');
            }
            if ($name === 'analyze_blacksync_fit') {
                $tool->external();
            }
            $tools[] = $tool;
        }

        return $tools;
    }
}
