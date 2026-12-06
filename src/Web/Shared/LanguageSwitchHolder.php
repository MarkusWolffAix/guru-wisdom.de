<?php

declare(strict_types=1);

namespace App\Web\Shared;

/**
 * Shared holder for the language switch data. LocaleMiddleware fills it per request,
 * the layout reads it as $languageSwitch.
 */
final class LanguageSwitchHolder
{
    /** @var array{current: string, target: string, currentLabel: string, targetLabel: string, targetName: string, url: string, alternate: ?array{self: string, other: string}}|null */
    private ?array $data = null;

    /** @param array{current: string, target: string, currentLabel: string, targetLabel: string, targetName: string, url: string, alternate: ?array{self: string, other: string}}|null $data */
    public function set(?array $data): void
    {
        $this->data = $data;
    }

    /** @return array{current: string, target: string, currentLabel: string, targetLabel: string, targetName: string, url: string, alternate: ?array{self: string, other: string}}|null */
    public function get(): ?array
    {
        return $this->data;
    }
}
