<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use DateTimeImmutable;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleKind;

/**
 * Versions of the rules made through the module's service, as the panel makes them.
 */
trait CreatesRuleVersions
{
    protected function ruleText(int $articles = 1, string $prefix = 'Texto'): string
    {
        $lines = [];
        for ($number = 1; $number <= $articles; $number++) {
            $lines[] = 'Artículo '.$number.'. Título '.$number.'.';
            $lines[] = $prefix.' del artículo '.$number.'.';
        }

        return implode("\n", $lines);
    }

    protected function draft(RuleKind $kind, int $articles = 1, ?string $name = null, ?string $text = null): string
    {
        return app(RuleVersionServiceInterface::class)->create($kind, $name ?? $kind->label().' '.uniqid(), $text ?? $this->ruleText($articles));
    }

    protected function proposed(RuleKind $kind, string $assemblyOn, ?string $text = null): string
    {
        $id = $this->draft($kind, text: $text);
        app(RuleVersionServiceInterface::class)->propose($id, new DateTimeImmutable($assemblyOn));

        return $id;
    }

    protected function inForce(RuleKind $kind, string $approvedOn, ?string $text = null, ?string $name = null): string
    {
        $id = $this->draft($kind, name: $name, text: $text);
        app(RuleVersionServiceInterface::class)->bringIntoForce($id, new DateTimeImmutable($approvedOn));

        return $id;
    }

    protected function repealed(RuleKind $kind, string $approvedOn, string $repealedOn, ?string $text = null): string
    {
        $id = $this->draft($kind, text: $text);
        app(RuleVersionServiceInterface::class)->recordAsRepealed($id, new DateTimeImmutable($approvedOn), new DateTimeImmutable($repealedOn));

        return $id;
    }
}
