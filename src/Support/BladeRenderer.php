<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Support;

use AlexVanSteenhoven\BoostExtended\Exceptions\SourceException;
use Laravel\Boost\Concerns\RendersBladeGuidelines;
use Throwable;

/** Renders Blade the way Boost does for guidelines and skills. */
final class BladeRenderer
{
    use RendersBladeGuidelines;

    public function render(string $path): string
    {
        try {
            $content = $this->renderBladeFile($path);
        } catch (Throwable $e) {
            throw new SourceException('Blade could not render it: '.$e->getMessage());
        }

        if (trim($content) === '') {
            throw new SourceException('Blade could not render it, or it is empty.');
        }

        return $content;
    }
}
