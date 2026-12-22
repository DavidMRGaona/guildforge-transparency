<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

final class ListAssemblies extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = AssemblyResource::class;

    /** Links of the warning at most, so it never pushes the table off the screen */
    private const int STILL_CALLED_LINKS = 5;

    /**
     * Read once for all the pieces of the warning
     *
     * @var Collection<int, AssemblyModel>|null
     */
    private ?Collection $stillCalled = null;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([CreateAction::make(), $this->knowledgeGuideAction('transparency.panel.assemblies')]);
    }

    /**
     * Above the table, the past assemblies still marked as called, each a link to its form
     */
    public function content(Schema $schema): Schema
    {
        $schema = parent::content($schema);

        return $schema->components([$this->stillCalledWarning(), ...$schema->getComponents(withHidden: true)]);
    }

    /** The list with the past assemblies still called and nothing else */
    public static function stillCalledUrl(): string
    {
        return self::getUrl(['filters' => [
            'when' => ['value' => 'past'],
            'status' => ['value' => AssemblyStatus::Called->value],
        ]]);
    }

    /**
     * Read again for what is about to be drawn: an action of the table may have just changed it
     */
    public function rendering(): void
    {
        $this->stillCalled = null;
    }

    private function stillCalledWarning(): Callout
    {
        return Callout::make(fn (): string => $this->stillCalledText('heading'))
            ->description(fn (): string => $this->stillCalledText('description'))
            ->warning()
            ->visible(fn (): bool => $this->stillCalled()->isNotEmpty())
            ->footer(fn (): array => $this->stillCalledLinks());
    }

    /**
     * The newest ones, and the filtered list when there are more
     *
     * @return list<Action>
     */
    private function stillCalledLinks(): array
    {
        $assemblies = $this->stillCalled();
        $links = $assemblies->take(self::STILL_CALLED_LINKS)
            ->map(static fn (AssemblyModel $assembly): Action => Action::make('stillCalled_'.$assembly->id)
                ->label(AssemblyResource::title($assembly))
                ->link()
                ->url(AssemblyResource::getUrl('edit', ['record' => $assembly])))
            ->all();

        if ($assemblies->count() > self::STILL_CALLED_LINKS) {
            $links[] = Action::make('stillCalledAll')
                ->label(__('transparency::messages.assemblies.still_called.all', ['count' => $assemblies->count()]))
                ->link()
                ->url(self::stillCalledUrl());
        }

        return array_values($links);
    }

    private function stillCalledText(string $key): string
    {
        $count = $this->stillCalled()->count();

        return trans_choice('transparency::messages.assemblies.still_called.'.$key, $count, ['count' => $count]);
    }

    /**
     * @return Collection<int, AssemblyModel>
     */
    private function stillCalled(): Collection
    {
        return $this->stillCalled ??= AssemblyResource::pastStillCalled();
    }
}
