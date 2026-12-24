<?php

declare(strict_types=1);

namespace AlexVanSteenhoven\BoostExtended\Support;

final class SyncResult
{
    /** @var array<int, string> */
    public array $written = [];

    /** @var array<int, string> */
    public array $deleted = [];

    public int $unchanged = 0;

    /** @var array<int, string> handwritten files that are in the way */
    public array $blocked = [];

    /** @var array<int, string> */
    public array $notices = [];

    /** @var array<int, string> */
    public array $warnings = [];

    /** @var array<int, string> */
    public array $errors = [];
}
