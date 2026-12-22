<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\RuleVersionResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;

/**
 * A new version starts as a draft, through the service, which parses the text again: one without
 * any article is never kept.
 */
final class CreateRuleVersion extends CreateRecord
{
    use HasKnowledgeGuideAction;
    use SavesThroughRuleVersionService;

    protected static string $resource = RuleVersionResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('transparency.panel.rules')]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            $id = app(RuleVersionServiceInterface::class)->create(
                RuleKind::from((string) $this->text($data, 'kind')),
                (string) $this->text($data, 'name'),
                (string) $this->text($data, 'source_text'),
            );
        } catch (RuleTextNotRecognisedException $exception) {
            throw $this->textRefused($exception);
        } catch (RuleVersionRefusedException $exception) {
            throw $this->versionRefused($exception, $data);
        }

        return RuleVersionModel::query()->findOrFail($id);
    }

    protected function getRedirectUrl(): string
    {
        return RuleVersionResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
