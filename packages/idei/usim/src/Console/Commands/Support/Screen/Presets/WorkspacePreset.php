<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen\Presets;

use Idei\Usim\Console\Commands\Support\Screen\LayoutDeclaration;

/**
 * Full Workbench workspace Screen preset (`--type=workspace`).
 */
final class WorkspacePreset extends BasicPreset
{
    public function name(): string
    {
        return 'workspace';
    }

    public function defaultSlots(LayoutDeclaration $layout): array
    {
        return ['top_bar', 'left_panel', 'right_panel', 'status_bar'];
    }
}
