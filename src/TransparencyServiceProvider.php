<?php

declare(strict_types=1);

namespace Modules\Transparency;

use App\Application\Media\Contracts\MediaUsageSourceInterface;
use App\Application\Modules\DTOs\ModuleRouteDTO;
use App\Application\Modules\DTOs\PagePrefixDTO;
use App\Application\Modules\DTOs\PermissionDTO;
use App\Domain\Events\UserAnonymized;
use App\Infrastructure\Media\Observers\RefreshMediaUsagesObserver;
use App\Modules\ModuleServiceProvider;
use Filament\Pages\Page;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Transparency\Application\Services\BoardRosterInterface;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Filament\Media\TransparencyDocumentMediaSource;
use Modules\Transparency\Filament\Pages\TransparencySettings;
use Modules\Transparency\Infrastructure\Listeners\UnlinkAnonymizedBoardAccount;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Queries\EloquentPublishedDocuments;
use Modules\Transparency\Infrastructure\Services\DocumentService;
use Modules\Transparency\Infrastructure\Services\EloquentBoardRoster;
use Modules\Transparency\Infrastructure\Services\ModulePortalSettings;
use Modules\Transparency\Policies\BoardMemberPolicy;
use Modules\Transparency\Policies\TransparencyDocumentPolicy;

/**
 * Transparency («Transparencia»): the portal where the association's members read what the law
 * entitles them to know (LO 1/2002, art. 21.b and 14.2). `/transparencia` is for current members
 * only, asked on every request; the board manages it from the panel with `transparency.manage`.
 */
final class TransparencyServiceProvider extends ModuleServiceProvider
{
    /** Downloads of documents, per account: a member reading the whole archive stays well inside it */
    public const string DOWNLOAD_LIMITER = 'transparency-documents';

    public const int DOWNLOADS_PER_MINUTE = 30;

    public const int DOWNLOADS_PER_HOUR = 300;

    public function moduleName(): string
    {
        return 'transparency';
    }

    public function register(): void
    {
        parent::register();

        $this->app->bind(PortalSettingsInterface::class, ModulePortalSettings::class);
        $this->app->bind(DocumentServiceInterface::class, DocumentService::class);
        $this->app->bind(PublishedDocumentsInterface::class, EloquentPublishedDocuments::class);
        $this->app->bind(BoardRosterInterface::class, EloquentBoardRoster::class);
    }

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for(self::DOWNLOAD_LIMITER, static function (Request $request): array {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'unknown';
            $key = is_scalar($key) ? (string) $key : 'unknown';

            return [
                Limit::perMinute(self::DOWNLOADS_PER_MINUTE)->by('transparency-documents:'.$key),
                Limit::perHour(self::DOWNLOADS_PER_HOUR)->by('transparency-documents-hour:'.$key),
            ];
        });

        $this->keepMediaUsagesUpToDate();

        // The board is the association's record: an erased account only loses its link
        Event::listen(UserAnonymized::class, UnlinkAnonymizedBoardAccount::class);
    }

    /**
     * @return array<class-string, class-string>
     */
    public function registerPolicies(): array
    {
        return [
            TransparencyDocumentModel::class => TransparencyDocumentPolicy::class,
            BoardMemberModel::class => BoardMemberPolicy::class,
        ];
    }

    /**
     * «Documentos de transparencia»: the private files of the archive, under transparency/documents/
     *
     * @return array<class-string<MediaUsageSourceInterface>>
     */
    public function registerMediaSources(): array
    {
        return [TransparencyDocumentMediaSource::class];
    }

    /**
     * Stored as "transparency:transparency.manage", suggested for no role: an administrator gives
     * it to the roles of the board in the role editor. Reading the portal is not a permission.
     *
     * @return array<PermissionDTO>
     */
    public function registerPermissions(): array
    {
        return [
            new PermissionDTO(
                name: 'transparency.manage',
                label: __('transparency::messages.permissions.manage'),
                group: __('transparency::messages.title'),
                description: __('transparency::messages.permissions.manage_description'),
                module: $this->moduleName(),
            ),
        ];
    }

    /**
     * The portal, for the menu editor (Sitio web → Navegación). The link itself is added once, for
     * members only, when the module is first enabled (TransparencyMenuLinkSeeder).
     *
     * @return array<ModuleRouteDTO>
     */
    public function registerRoutes(): array
    {
        return [
            new ModuleRouteDTO(
                routeName: 'transparency.index',
                label: __('transparency::messages.title'),
                module: $this->moduleName(),
            ),
        ];
    }

    /**
     * Module Vue pages live in resources/js/pages/Transparency/ and are rendered as
     * "Transparency/<Page>", inside the core's layout.
     *
     * @return array<PagePrefixDTO>
     */
    public function registerPagePrefixes(): array
    {
        return [
            new PagePrefixDTO(prefix: 'Transparency', module: $this->moduleName(), usesCoreLayout: true),
        ];
    }

    /**
     * @return class-string<Page>
     */
    public function getSettingsPage(): string
    {
        return TransparencySettings::class;
    }

    /**
     * @return array<class-string<Page>>
     */
    public function registerFilamentPages(): array
    {
        return [TransparencySettings::class];
    }

    /**
     * The index follows each document's file and what the library names it by (its type and date):
     * always on creation and deletion, on an update only when one of them changed
     */
    private function keepMediaUsagesUpToDate(): void
    {
        $always = new RefreshMediaUsagesObserver(
            TransparencyDocumentMediaSource::TYPE,
            static fn (Model $model): array => [(string) $model->getKey()],
        );
        $whenShownChanges = new RefreshMediaUsagesObserver(
            TransparencyDocumentMediaSource::TYPE,
            static fn (Model $model): array => $model->wasChanged(['file_path', 'type', 'document_date']) ? [(string) $model->getKey()] : [],
        );

        TransparencyDocumentModel::created($always->saved(...));
        TransparencyDocumentModel::updated($whenShownChanges->saved(...));
        TransparencyDocumentModel::deleted($always->deleted(...));
    }
}
