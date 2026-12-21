<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\RuleBookDTO;
use Modules\Transparency\Application\DTOs\RuleBookSummaryDTO;
use Modules\Transparency\Application\DTOs\RuleVersionSummaryDTO;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Domain\Rules\ArticleBody;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleArticleModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;

/**
 * Reads the published versions straight from the tables: two queries for the portal's block, three
 * for a page (versions, the one shown, its articles).
 */
final readonly class EloquentRuleBookReader implements RuleBookReaderInterface
{
    /** Order of the version selector: in force, the proposal, then repealed ones */
    private const array STATUS_ORDER = ['in_force' => 0, 'proposed' => 1, 'repealed' => 2];

    public function summaries(): array
    {
        $versions = RuleVersionModel::query()
            ->whereIn('status', [RuleVersionStatus::InForce->value, RuleVersionStatus::Proposed->value])
            ->get(['id', 'kind', 'status', 'name', 'assembly_on', 'approved_on', 'registered_on']);

        return array_map(static function (RuleKind $kind) use ($versions): RuleBookSummaryDTO {
            $inForce = $versions->first(static fn (RuleVersionModel $version): bool => $version->kind === $kind && $version->status === RuleVersionStatus::InForce);
            $proposal = $versions->first(static fn (RuleVersionModel $version): bool => $version->kind === $kind && $version->status === RuleVersionStatus::Proposed);

            return new RuleBookSummaryDTO(
                kind: $kind,
                url: route($kind->routeName(), [], false),
                inForceName: $inForce?->name,
                approvedOn: $inForce?->approved_on?->format('Y-m-d'),
                registeredOn: $inForce?->registered_on?->format('Y-m-d'),
                proposedForAssemblyOn: $proposal?->assembly_on?->format('Y-m-d'),
            );
        }, RuleKind::cases());
    }

    public function book(RuleKind $kind, ?string $versionId = null): RuleBookDTO
    {
        if ($versionId !== null && ! Str::isUuid($versionId)) {
            throw new RuleVersionNotFoundException;
        }

        $versions = RuleVersionModel::query()
            ->published()
            ->where('kind', $kind->value)
            ->get(['id', 'kind', 'status', 'name', 'assembly_on', 'approved_on', 'registered_on', 'repealed_on'])
            ->sortBy(static fn (RuleVersionModel $version): string => (self::STATUS_ORDER[$version->status->value] ?? 3)
                .'|'.(99_999_999 - (int) ($version->approved_on?->format('Ymd') ?? 0)))
            ->values();

        $default = $versions->first(static fn (RuleVersionModel $version): bool => $version->status === RuleVersionStatus::InForce)
            ?? $versions->first(static fn (RuleVersionModel $version): bool => $version->status === RuleVersionStatus::Proposed);

        $current = $versionId === null
            ? $default
            : ($versions->first(static fn (RuleVersionModel $version): bool => $version->id === strtolower($versionId)) ?? throw new RuleVersionNotFoundException);

        $articles = $current === null ? [] : array_values(RuleArticleModel::query()
            ->where('version_id', $current->id)
            ->orderBy('position')
            ->get(['anchor', 'label', 'title', 'headings', 'body'])
            ->map(static fn (RuleArticleModel $article): array => [
                'anchor' => $article->anchor,
                'label' => $article->label,
                'title' => $article->title,
                'headings' => $article->headings,
                'blocks' => ArticleBody::blocks($article->body),
            ])
            ->all());

        return new RuleBookDTO(
            kind: $kind,
            versions: array_values($versions->map($this->summary(...))->all()),
            current: $current === null ? null : $this->summary($current),
            isDefault: $current !== null && $current->id === $default?->id,
            articles: $articles,
        );
    }

    private function summary(RuleVersionModel $version): RuleVersionSummaryDTO
    {
        return new RuleVersionSummaryDTO(
            id: $version->id,
            name: $version->name,
            status: $version->status,
            assemblyOn: $version->assembly_on?->format('Y-m-d'),
            approvedOn: $version->approved_on?->format('Y-m-d'),
            registeredOn: $version->registered_on?->format('Y-m-d'),
            repealedOn: $version->repealed_on?->format('Y-m-d'),
        );
    }
}
