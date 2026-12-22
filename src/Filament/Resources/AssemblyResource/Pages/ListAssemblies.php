<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Schema;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

final class ListAssemblies extends ListRecords
{
    protected static string $resource = AssemblyResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /**
     * Above the table, the past assemblies still marked as called, each a link to its form
     */
    public function content(Schema $schema): Schema
    {
        $schema = parent::content($schema);

        return $schema->components([$this->stillCalledWarning(), ...$schema->getComponents(withHidden: true)]);
    }

    private function stillCalledWarning(): Callout
    {
        return Callout::make(static fn (): string => self::stillCalledText('heading'))
            ->description(static fn (): string => self::stillCalledText('description'))
            ->warning()
            ->visible(static fn (): bool => AssemblyResource::pastStillCalled()->isNotEmpty())
            ->footer(static fn (): array => AssemblyResource::pastStillCalled()
                ->map(static fn (AssemblyModel $assembly): Action => Action::make('stillCalled_'.$assembly->id)
                    ->label(AssemblyResource::title($assembly))
                    ->link()
                    ->url(AssemblyResource::getUrl('edit', ['record' => $assembly])))
                ->all());
    }

    private static function stillCalledText(string $key): string
    {
        $count = AssemblyResource::pastStillCalled()->count();

        return trans_choice('transparency::messages.assemblies.still_called.'.$key, $count, ['count' => $count]);
    }
}
