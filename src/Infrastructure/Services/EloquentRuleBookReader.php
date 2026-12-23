<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Domain\PrivateFiles\PrivateFileKind;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\DTOs\RuleBookDTO;
use Modules\Transparency\Application\DTOs\RuleBookSummaryDTO;
use Modules\Transparency\Application\DTOs\RuleVersionSummaryDTO;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Domain\RuleCopyRules;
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

    public function __construct(private UpdateDay $updateDay) {}

    public function summaries(): array
    {
        $versions = RuleVersionModel::query()
            ->whereIn('status', [RuleVersionStatus::InForce->value, RuleVersionStatus::Proposed->value])
            ->get(['id', 'kind', 'status', 'name', 'assembly_on', 'approved_on', 'registered_on', 'copy_path', 'visible_changed_at']);

        return array_map(function (RuleKind $kind) use ($versions): RuleBookSummaryDTO {
            $inForce = $versions->first(static fn (RuleVersionModel $version): bool => $version->kind === $kind && $version->status === RuleVersionStatus::InForce);
            $proposal = $versions->first(static fn (RuleVersionModel $version): bool => $version->kind === $kind && $version->status === RuleVersionStatus::Proposed);

            return new RuleBookSummaryDTO(
                kind: $kind,
                url: route($kind->routeName(), [], false),
                inForceName: $inForce?->name,
                approvedOn: $inForce?->approved_on?->format('Y-m-d'),
                registeredOn: $inForce?->registered_on?->format('Y-m-d'),
                proposedForAssemblyOn: $proposal?->assembly_on?->format('Y-m-d'),
                copyUrl: $inForce instanceof RuleVersionModel ? $this->copyUrl($inForce) : null,
                updatedOn: $this->updateDay->of($inForce?->visible_changed_at, $proposal?->visible_changed_at),
            );
        }, RuleKind::cases());
    }

    public function publicSummaries(RuleKind ...$kinds): array
    {
        $versions = $this->inForce(...$kinds);

        return array_values(array_map(static function (RuleKind $kind) use ($versions): RuleBookSummaryDTO {
            $inForce = $versions->first(static fn (RuleVersionModel $version): bool => $version->kind === $kind);

            return new RuleBookSummaryDTO(
                kind: $kind,
                url: route($kind->routeName(), [], false),
                inForceName: $inForce?->name,
                approvedOn: $inForce?->approved_on?->format('Y-m-d'),
                registeredOn: $inForce?->registered_on?->format('Y-m-d'),
                proposedForAssemblyOn: null,
            );
        }, array_filter(RuleKind::cases(), static fn (RuleKind $kind): bool => in_array($kind, $kinds, true))));
    }

    public function publicBook(RuleKind $kind): RuleBookDTO
    {
        $current = $this->inForce($kind)->first();

        return new RuleBookDTO(
            kind: $kind,
            versions: [],
            current: $current === null ? null : new RuleVersionSummaryDTO(
                id: null,
                name: $current->name,
                status: $current->status,
                assemblyOn: null,
                approvedOn: $current->approved_on?->format('Y-m-d'),
                registeredOn: $current->registered_on?->format('Y-m-d'),
                repealedOn: null,
            ),
            isDefault: $current !== null,
            articles: $this->articles($current),
        );
    }

    public function book(RuleKind $kind, ?string $versionId = null): RuleBookDTO
    {
        if ($versionId !== null && ! Str::isUuid($versionId)) {
            throw new RuleVersionNotFoundException;
        }

        $versions = RuleVersionModel::query()
            ->published()
            ->where('kind', $kind->value)
            ->get(['id', 'kind', 'status', 'name', 'assembly_on', 'approved_on', 'registered_on', 'repealed_on', 'copy_path'])
            ->sortBy(static fn (RuleVersionModel $version): string => (self::STATUS_ORDER[$version->status->value] ?? 3)
                .'|'.(99_999_999 - (int) ($version->approved_on?->format('Ymd') ?? 0)))
            ->values();

        $default = $versions->first(static fn (RuleVersionModel $version): bool => $version->status === RuleVersionStatus::InForce)
            ?? $versions->first(static fn (RuleVersionModel $version): bool => $version->status === RuleVersionStatus::Proposed);

        $current = $versionId === null
            ? $default
            : ($versions->first(static fn (RuleVersionModel $version): bool => $version->id === strtolower($versionId)) ?? throw new RuleVersionNotFoundException);

        return new RuleBookDTO(
            kind: $kind,
            versions: array_values($versions->map($this->summary(...))->all()),
            current: $current === null ? null : $this->summary($current),
            isDefault: $current !== null && $current->id === $default?->id,
            articles: $this->articles($current),
        );
    }

    /**
     * What is public of the version in force of each kind: its copy is not read
     *
     * @return Collection<int, RuleVersionModel>
     */
    private function inForce(RuleKind ...$kinds): Collection
    {
        return RuleVersionModel::query()
            ->where('status', RuleVersionStatus::InForce->value)
            ->whereIn('kind', array_column($kinds, 'value'))
            ->get(['id', 'kind', 'status', 'name', 'approved_on', 'registered_on']);
    }

    /**
     * @return list<array{anchor: string, label: string, title: string|null, headings: list<string>, blocks: list<array<string, mixed>>}>
     */
    private function articles(?RuleVersionModel $version): array
    {
        return $version instanceof RuleVersionModel ? array_values(RuleArticleModel::query()
            ->where('version_id', $version->id)
            ->orderBy('position')
            ->get(['anchor', 'label', 'title', 'headings', 'body'])
            ->map(static fn (RuleArticleModel $article): array => [
                'anchor' => $article->anchor,
                'label' => $article->label,
                'title' => $article->title,
                'headings' => $article->headings,
                'blocks' => ArticleBody::blocks($article->body),
            ])
            ->all()) : [];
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
            copyUrl: $this->copyUrl($version),
        );
    }

    public function copy(string $versionId): ?DownloadableDocumentDTO
    {
        // PostgreSQL refuses a malformed uuid instead of finding nothing
        if (! Str::isUuid($versionId)) {
            return null;
        }

        // A proposal is not approved yet: whatever file it kept from when it was a draft stays out
        $version = RuleVersionModel::query()
            ->published()
            ->whereKey(strtolower($versionId))
            ->where('status', '!=', RuleVersionStatus::Proposed->value)
            ->whereNotNull('copy_path')
            ->first(['id', 'kind', 'name', 'copy_path']);

        if ($version === null || $version->copy_path === null) {
            return null;
        }

        return new DownloadableDocumentDTO(
            id: $version->id,
            title: RuleCopyRules::downloadName($version->kind, $version->name),
            filePath: $version->copy_path,
            kind: PrivateFileKind::Pdf,
        );
    }

    private function copyUrl(RuleVersionModel $version): ?string
    {
        return $version->copy_path === null || $version->status === RuleVersionStatus::Proposed ? null : route('transparency.rules.copy', ['version' => $version->id], false);
    }
}
