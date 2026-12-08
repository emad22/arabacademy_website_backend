<?php

namespace App\Services\Shortcodes;

interface ShortcodeInterface
{
    public function name(): string;
    public function description(): string;
    public function attributes(): array;
    public function resolve(array $attrs): array;
}
