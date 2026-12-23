<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use Modules\Transparency\Application\DTOs\PublishedItemDTO;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedItemsInterface;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

final readonly class EloquentPublishedItems implements PublishedItemsInterface
{
    public function __construct(
        private PortalSettingsInterface $settings,
        private DocumentTypesInterface $types,
    ) {}

    public function stillReadable(array $publications): array
    {
        $documents = $this->documents($this->idsOf($publications, AnnouncedThing::Document));
        $proposals = $this->rules($this->idsOf($publications, AnnouncedThing::RuleProposal), RuleVersionStatus::Proposed);
        $inForce = $this->rules($this->idsOf($publications, AnnouncedThing::RuleInForce), RuleVersionStatus::InForce);

        $items = [];

        foreach ($publications as $publication) {
            $found = match ($publication->thing) {
                AnnouncedThing::Document => $documents[$publication->id] ?? null,
                AnnouncedThing::RuleProposal => $proposals[$publication->id] ?? null,
                AnnouncedThing::RuleInForce => $inForce[$publication->id] ?? null,
            };

            if ($found !== null) {
                $items[] = new PublishedItemDTO($publication, $found[0], $found[1]);
            }
        }

        return $items;
    }

    /**
     * @param  list<Publication>  $publications
     * @return list<string>
     */
    private function idsOf(array $publications, AnnouncedThing $thing): array
    {
        $ids = [];

        foreach ($publications as $publication) {
            if ($publication->thing === $thing) {
                $ids[] = $publication->id;
            }
        }

        return $ids;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array{0: string, 1: string}> kind and title by id
     */
    private function documents(array $ids): array
    {
        if ($ids === [] || ! $this->settings->shows(PortalBlock::Documents)) {
            return [];
        }

        $found = [];

        foreach (TransparencyDocumentModel::query()->whereKey($ids)->where('status', DocumentStatus::Published->value)->get(['id', 'type', 'title']) as $document) {
            $found[$document->id] = [$this->types->of($document->type)->name, $document->title];
        }

        return $found;
    }

    /**
     * The rules are always shown: no setting hides them.
     *
     * @param  list<string>  $ids
     * @return array<string, array{0: string, 1: string}> kind and name by id
     */
    private function rules(array $ids, RuleVersionStatus $status): array
    {
        if ($ids === []) {
            return [];
        }

        $found = [];

        foreach (RuleVersionModel::query()->whereKey($ids)->where('status', $status->value)->get(['id', 'kind', 'name']) as $version) {
            $found[$version->id] = [
                (string) __('transparency::messages.notices.publications.kinds.'.$status->value.'.'.$version->kind->value),
                $version->name,
            ];
        }

        return $found;
    }
}
