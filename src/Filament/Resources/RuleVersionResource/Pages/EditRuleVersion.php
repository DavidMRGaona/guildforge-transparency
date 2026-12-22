<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\RuleVersionResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Transparency\Application\DTOs\RuleVersionChangesDTO;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Filament\Support\RuleVersionActions;

/**
 * Name, text (while a draft or a proposal) and the dates of its status, through the service; the
 * status changes are header actions.
 */
final class EditRuleVersion extends EditRecord
{
    use HasKnowledgeGuideAction;
    use SavesThroughRuleVersionService;

    protected static string $resource = RuleVersionResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([...RuleVersionActions::all(), $this->knowledgeGuideAction('transparency.panel.rules')]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(RuleVersionServiceInterface::class)->update((string) $record->getKey(), new RuleVersionChangesDTO(
                name: (string) $this->text($data, 'name'),
                // A locked text is not sent by the disabled field: unchanged
                text: $this->text($data, 'source_text'),
                assemblyOn: $this->date($data, 'assembly_on'),
                approvedOn: $this->date($data, 'approved_on'),
                registeredOn: $this->date($data, 'registered_on'),
                repealedOn: $this->date($data, 'repealed_on'),
            ));
        } catch (RuleTextNotRecognisedException $exception) {
            throw $this->textRefused($exception);
        } catch (RuleVersionRefusedException $exception) {
            throw $this->versionRefused($exception, $data);
        }

        return $record->refresh();
    }
}
