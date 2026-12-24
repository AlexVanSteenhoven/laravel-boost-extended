<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Support;

use AlexVanSteenhoven\BoostExtended\Exceptions\SourceException;
use Laravel\Boost\Concerns\RendersBladeGuidelines;

/** Renders Blade the way Boost does for guidelines and skills. */
final class BladeRenderer
{
    use RendersBladeGuidelines;

    public function render(string $path): string
    {
        // Boost catches render errors itself, and then returns nothing.
        $content = $this->renderBladeFile($path);

        if (trim($content) === '') {
            throw new SourceException('Blade could not render it, or it is empty.');
        }

        return $content;
    }
}
