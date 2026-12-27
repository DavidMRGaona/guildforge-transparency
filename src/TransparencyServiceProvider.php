<?php

declare(strict_types=1);

namespace Modules\Transparency;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Legal\Contracts\PrivacyPolicyPiecesInterface;
use App\Application\Mail\DTOs\MailCategoryDTO;
use App\Application\Media\Contracts\MediaUsageSourceInterface;
use App\Application\Modules\DTOs\ModuleRouteDTO;
use App\Application\Modules\DTOs\PagePrefixDTO;
use App\Application\Modules\DTOs\PermissionDTO;
use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\Search\Contracts\IndexedSearchSourceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Media\Observers\RefreshMediaUsagesObserver;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\ModuleServiceProvider;
use Filament\Pages\Page;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Application\Services\AssemblyNoticesInterface;
use Modules\Transparency\Application\Services\AssociationFactsInterface;
use Modules\Transparency\Application\Services\BoardRosterInterface;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;
use Modules\Transparency\Application\Services\MembershipFiguresInterface;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublicationNoticesInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Application\Services\PublishedItemsInterface;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Application\Services\RuleSearchInterface;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Filament\Media\RuleVersionCopyMediaSource;
use Modules\Transparency\Filament\Media\TransparencyDocumentMediaSource;
use Modules\Transparency\Filament\Pages\TransparencySettings;
use Modules\Transparency\Infrastructure\Console\RefreshGrantsCommand;
use Modules\Transparency\Infrastructure\Console\ResumeNoticesCommand;
use Modules\Transparency\Infrastructure\Console\SweepAnonymizedAccountsCommand;
use Modules\Transparency\Infrastructure\Legal\TransparencyPolicyPieces;
use Modules\Transparency\Infrastructure\Notices\AssemblyNotices;
use Modules\Transparency\Infrastructure\Notices\EloquentPublishedItems;
use Modules\Transparency\Infrastructure\Notices\PublicationNotices;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Queries\EloquentPublishedDocuments;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Queries\EloquentPublishedGrants;
use Modules\Transparency\Infrastructure\PersonalData\AgendaProposalsPersonalDataSource;
use Modules\Transparency\Infrastructure\PersonalData\BoardNames;
use Modules\Transparency\Infrastructure\PersonalData\BoardPositionsPersonalDataSource;
use Modules\Transparency\Infrastructure\PersonalData\DocumentRequestsPersonalDataSource;
use Modules\Transparency\Infrastructure\Search\AssemblySearchSource;
use Modules\Transparency\Infrastructure\Search\DocumentSearchSource;
use Modules\Transparency\Infrastructure\Search\PortalBlockSearchSource;
use Modules\Transparency\Infrastructure\Search\RefreshAssemblySearchDocuments;
use Modules\Transparency\Infrastructure\Search\RefreshDocumentSearchDocuments;
use Modules\Transparency\Infrastructure\Search\RefreshPortalBlockSearchDocuments;
use Modules\Transparency\Infrastructure\Search\RefreshRuleSearchDocuments;
use Modules\Transparency\Infrastructure\Search\RuleArticleSearchSource;
use Modules\Transparency\Infrastructure\Search\SiteRuleSearch;
use Modules\Transparency\Infrastructure\Services\AgendaProposalService;
use Modules\Transparency\Infrastructure\Services\AnonymizedAccountsSweep;
use Modules\Transparency\Infrastructure\Services\CoreMembershipFigures;
use Modules\Transparency\Infrastructure\Services\DocumentRequestService;
use Modules\Transparency\Infrastructure\Services\DocumentService;
use Modules\Transparency\Infrastructure\Services\DocumentTypeService;
use Modules\Transparency\Infrastructure\Services\EloquentBoardRoster;
use Modules\Transparency\Infrastructure\Services\EloquentDocumentTypes;
use Modules\Transparency\Infrastructure\Services\EloquentPortalAssemblies;
use Modules\Transparency\Infrastructure\Services\EloquentRuleBookReader;
use Modules\Transparency\Infrastructure\Services\FollowedGrants;
use Modules\Transparency\Infrastructure\Services\ModulePortalSettings;
use Modules\Transparency\Infrastructure\Services\PortalAccess;
use Modules\Transparency\Infrastructure\Services\RuleVersionService;
use Modules\Transparency\Infrastructure\Services\SiteAssociationFacts;
use Modules\Transparency\Policies\AgendaProposalPolicy;
use Modules\Transparency\Policies\AssemblyPolicy;
use Modules\Transparency\Policies\BoardMemberPolicy;
use Modules\Transparency\Policies\DocumentRequestPolicy;
use Modules\Transparency\Policies\DocumentTypePolicy;
use Modules\Transparency\Policies\GrantPolicy;
use Modules\Transparency\Policies\RuleVersionPolicy;
use Modules\Transparency\Policies\TransparencyDocumentPolicy;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Transparency («Transparencia»): the portal where the association's members read what the law
 * entitles them to know (LO 1/2002, art. 21.b and 14.2). `/transparencia` is for current members,
 * asked on every request, but for the parts the board makes public; the board manages it from the panel with `transparency.manage`.
 */
final class TransparencyServiceProvider extends ModuleServiceProvider
{
    /** Downloads of documents, per account: a member reading the whole archive stays well inside it */
    public const string DOWNLOAD_LIMITER = 'transparency-documents';

    public const int DOWNLOADS_PER_MINUTE = 30;

    public const int DOWNLOADS_PER_HOUR = 300;

    /** Requests to the board: its notice when one arrives, the member's when it is closed */
    public const string MAIL_REQUESTS = 'transparency.requests';

    /** Documents and versions of the rules published, to the members: the bell, and mail only for whoever turns it on */
    public const string MAIL_DOCUMENTS = 'transparency.documents';

    /** Assemblies called, changed or cancelled, to the members */
    public const string MAIL_ASSEMBLIES = 'transparency.assemblies';

    /** Proposals for the agenda: the board's notice when one arrives, its author's when it is closed */
    public const string MAIL_PROPOSALS = 'transparency.proposals';

    /** Mail subject type of a request to the board */
    public const string SUBJECT_REQUEST = 'transparency.request';

    /** Mail subject type of a proposal for the agenda */
    public const string SUBJECT_PROPOSAL = 'transparency.proposal';

    /** Name of the limiter of «Preguntar a la junta», per account */
    public const string REQUESTS_LIMITER = 'transparency-requests';

    /** Requests one account may send in an hour and in a day */
    public const int REQUESTS_PER_HOUR = 5;

    public const int REQUESTS_PER_DAY = 20;

    /** Name of the limiter of the proposals for the agenda, per account */
    public const string PROPOSALS_LIMITER = 'transparency-proposals';

    /** Proposals one account may send in an hour and in a day */
    public const int PROPOSALS_PER_HOUR = 5;

    public const int PROPOSALS_PER_DAY = 20;

    /** Searches in the rules, per account: a member typing one search after another stays inside it */
    public const string RULES_SEARCH_LIMITER = 'transparency-rules-search';

    public const int RULES_SEARCHES_PER_MINUTE = 30;

    public const int RULES_SEARCHES_PER_HOUR = 300;

    /** The same for whoever is not signed in, per address: tighter, since anybody can ask */
    public const int VISITOR_RULES_SEARCHES_PER_MINUTE = 10;

    public const int VISITOR_RULES_SEARCHES_PER_HOUR = 100;

    /** Limiter of the page with every document: each search, filter and page is a request */
    public const string DOCUMENT_LISTS_LIMITER = 'transparency-document-lists';

    public const int DOCUMENT_LISTS_PER_MINUTE = 60;

    public const int DOCUMENT_LISTS_PER_HOUR = 600;

    public function moduleName(): string
    {
        return 'transparency';
    }

    public function register(): void
    {
        parent::register();

        $this->app->bind(PortalSettingsInterface::class, ModulePortalSettings::class);
        $this->app->bind(PortalAccessInterface::class, PortalAccess::class);
        $this->app->bind(AssociationFactsInterface::class, SiteAssociationFacts::class);
        $this->app->bind(MembershipFiguresInterface::class, CoreMembershipFigures::class);
        $this->app->bind(DocumentServiceInterface::class, DocumentService::class);
        // Scoped: every document shown asks for its type, and they are read once
        $this->app->scoped(DocumentTypesInterface::class, EloquentDocumentTypes::class);
        $this->app->bind(DocumentTypeServiceInterface::class, DocumentTypeService::class);
        $this->app->bind(PublishedDocumentsInterface::class, EloquentPublishedDocuments::class);
        $this->app->bind(PublishedGrantsInterface::class, EloquentPublishedGrants::class);
        // Scoped: it asks the treasury once per request
        $this->app->scoped(FollowedGrantsInterface::class, FollowedGrants::class);
        $this->app->bind(BoardRosterInterface::class, EloquentBoardRoster::class);
        $this->app->bind(PortalAssembliesInterface::class, EloquentPortalAssemblies::class);
        $this->app->bind(DocumentRequestServiceInterface::class, DocumentRequestService::class);
        $this->app->bind(AgendaProposalServiceInterface::class, AgendaProposalService::class);
        $this->app->bind(RuleVersionServiceInterface::class, RuleVersionService::class);
        $this->app->bind(RuleBookReaderInterface::class, EloquentRuleBookReader::class);
        $this->app->bind(RuleSearchInterface::class, SiteRuleSearch::class);
        $this->app->bind(PublishedItemsInterface::class, EloquentPublishedItems::class);
        $this->app->bind(PublicationNoticesInterface::class, PublicationNotices::class);
        // Scoped: it remembers the silent save running in this request
        $this->app->scoped(AssemblyNoticesInterface::class, AssemblyNotices::class);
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

        RateLimiter::for(self::RULES_SEARCH_LIMITER, static function (Request $request): array {
            $key = self::accountKey($request);
            $visitor = $request->user() === null;

            return [
                Limit::perMinute($visitor ? self::VISITOR_RULES_SEARCHES_PER_MINUTE : self::RULES_SEARCHES_PER_MINUTE)->by('transparency-rules-search:'.$key),
                Limit::perHour($visitor ? self::VISITOR_RULES_SEARCHES_PER_HOUR : self::RULES_SEARCHES_PER_HOUR)->by('transparency-rules-search-hour:'.$key),
            ];
        });

        RateLimiter::for(self::DOCUMENT_LISTS_LIMITER, static function (Request $request): array {
            $key = self::accountKey($request);

            return [
                Limit::perMinute(self::DOCUMENT_LISTS_PER_MINUTE)->by('transparency-document-lists:'.$key),
                Limit::perHour(self::DOCUMENT_LISTS_PER_HOUR)->by('transparency-document-lists-hour:'.$key),
            ];
        });

        // Every request is counted before it runs (atomic, so parallel requests cannot go past the
        // limit); a form refused by validation gives its hit back (StoreDocumentRequestRequest,
        // StoreAgendaProposalRequest), so errors block nobody. Past the limit the person gets the
        // message in the form
        RateLimiter::for(
            self::REQUESTS_LIMITER,
            static fn (Request $request): array => [
                self::counted(Limit::perHour(self::REQUESTS_PER_HOUR)->by('transparency-requests-hour:'.self::accountKey($request)), 'document', 'requests'),
                self::counted(Limit::perDay(self::REQUESTS_PER_DAY)->by('transparency-requests-day:'.self::accountKey($request)), 'document', 'requests'),
            ],
        );

        RateLimiter::for(
            self::PROPOSALS_LIMITER,
            static fn (Request $request): array => [
                self::counted(Limit::perHour(self::PROPOSALS_PER_HOUR)->by('transparency-proposals-hour:'.self::accountKey($request)), 'point', 'proposals'),
                self::counted(Limit::perDay(self::PROPOSALS_PER_DAY)->by('transparency-proposals-day:'.self::accountKey($request)), 'point', 'proposals'),
            ],
        );

        $this->keepMediaUsagesUpToDate();
        $this->tellMembersOfAssemblies();
        RefreshRuleSearchDocuments::register();
        RefreshAssemblySearchDocuments::register();
        RefreshDocumentSearchDocuments::register();
        RefreshPortalBlockSearchDocuments::register();

        // Enabling a module runs no hook of its own (onEnable() is never called), so what was
        // anonymized while it was off is caught up daily; names of the board also expire then
        if ($this->app->runningInConsole()) {
            $this->commands([SweepAnonymizedAccountsCommand::class, ResumeNoticesCommand::class, RefreshGrantsCommand::class]);
        }

        $this->callAfterResolving(
            Schedule::class,
            fn (Schedule $schedule) => $schedule->command('transparency:sweep-anonymized')
                ->dailyAt(BoardNames::SWEEP_AT)
                ->timezone($this->app->make(TimezoneServiceInterface::class)->displayTimezone())
                ->withoutOverlapping(),
        );

        // Notices to the members whose job was lost or ran out of tries
        $this->callAfterResolving(
            Schedule::class,
            static fn (Schedule $schedule) => $schedule->command('transparency:resume-notices')->everyFiveMinutes()->withoutOverlapping(10),
        );

        // The amounts of the grants that follow the treasury
        $this->callAfterResolving(
            Schedule::class,
            static fn (Schedule $schedule) => $schedule->command('transparency:refresh-grants')->hourly()->withoutOverlapping(10),
        );

        // A permanent deletion runs no personal data source: the foreign keys drop the requests, the
        // proposals and the links to the board, so their notices are forgotten and the names marked first
        UserModel::forceDeleting(
            fn (UserModel $user) => $this->app->make(AnonymizedAccountsSweep::class)->beforeDeletingForGood((string) $user->getKey()),
        );
    }

    /**
     * @return array<class-string, class-string>
     */
    public function registerPolicies(): array
    {
        return [
            TransparencyDocumentModel::class => TransparencyDocumentPolicy::class,
            DocumentTypeModel::class => DocumentTypePolicy::class,
            BoardMemberModel::class => BoardMemberPolicy::class,
            AssemblyModel::class => AssemblyPolicy::class,
            GrantModel::class => GrantPolicy::class,
            DocumentRequestModel::class => DocumentRequestPolicy::class,
            AgendaProposalModel::class => AgendaProposalPolicy::class,
            RuleVersionModel::class => RuleVersionPolicy::class,
        ];
    }

    /**
     * «Documentos de transparencia»: the private files of the archive, under transparency/documents/;
     * «Copias de los estatutos y las normas»: the PDF copies of the rules, under transparency/rules/
     *
     * @return array<class-string<MediaUsageSourceInterface>>
     */
    public function registerMediaSources(): array
    {
        return [TransparencyDocumentMediaSource::class, RuleVersionCopyMediaSource::class];
    }

    /**
     * What the module keeps of an account: its requests to the board, its proposals for the
     * agenda and its positions on the board
     *
     * @return array<class-string<PersonalDataSourceInterface>>
     */
    public function registerPersonalDataSources(): array
    {
        return [DocumentRequestsPersonalDataSource::class, AgendaProposalsPersonalDataSource::class, BoardPositionsPersonalDataSource::class];
    }

    /**
     * What the privacy policy says about the module (core >= 3.128, core#1278).
     *
     * @return array<class-string<PrivacyPolicyPiecesInterface>>
     */
    public function registerPrivacyPolicyPieces(): array
    {
        return [TransparencyPolicyPieces::class];
    }

    /**
     * The articles of the statutes and the internal rules: in force and proposed for members, and in
     * force for anybody while they are public
     *
     * @return array<class-string<IndexedSearchSourceInterface>>
     */
    public function registerSearchSources(): array
    {
        return [AssemblySearchSource::class, DocumentSearchSource::class, RuleArticleSearchSource::class, PortalBlockSearchSource::class];
    }

    /**
     * @return list<MailCategoryDTO>
     */
    public function registerMailCategories(): array
    {
        return [
            MailCategoryDTO::optional(
                key: self::MAIL_REQUESTS,
                section: 'transparency::messages.requests.mail_category.section',
                label: 'transparency::messages.requests.mail_category.label',
                description: 'transparency::messages.requests.mail_category.description',
                audience: $this->asksOrAnswers(...),
                icon: 'clipboard-list',
                site: true,
            ),
            MailCategoryDTO::optional(
                key: self::MAIL_PROPOSALS,
                section: 'transparency::messages.requests.mail_category.section',
                label: 'transparency::messages.proposals.mail_category.label',
                description: 'transparency::messages.proposals.mail_category.description',
                audience: $this->proposesOrAnswers(...),
                site: true,
            ),
            MailCategoryDTO::optional(
                key: self::MAIL_DOCUMENTS,
                section: 'transparency::messages.requests.mail_category.section',
                label: 'transparency::messages.notices.categories.documents.label',
                description: 'transparency::messages.notices.categories.documents.description',
                audience: $this->isMember(...),
                digestible: true,
                site: true,
                mailOffByDefault: true,
            ),
            MailCategoryDTO::optional(
                key: self::MAIL_ASSEMBLIES,
                section: 'transparency::messages.requests.mail_category.section',
                label: 'transparency::messages.notices.categories.assemblies.label',
                description: 'transparency::messages.notices.categories.assemblies.description',
                audience: $this->isMember(...),
                site: true,
            ),
        ];
    }

    /** Only members get the notices of the portal, so only they see their switches */
    private function isMember(object $user): bool
    {
        return $user instanceof UserModel && app(AssociationMembershipServiceInterface::class)->isAssociationMember($user);
    }

    /**
     * Members send requests to the board and whoever manages the portal answers them. Somebody who asked and
     * is no longer a member is still told of the answer, so they keep the switch too: without it the
     * link of that mail to unsubscribe would not work.
     */
    private function asksOrAnswers(object $user): bool
    {
        return $this->isMember($user)
            || app(AuthorizationServiceInterface::class)->can($user, TransparencyPermissions::MANAGE)
            || ($user instanceof UserModel && app(DocumentRequestServiceInterface::class)->hasAsked($user->id));
    }

    /**
     * Whoever manages the portal answers proposals and members make them, while they are taken: on a
     * site that takes none, members have nothing to be told of. Whoever ever proposed something keeps
     * the switch whatever changes since, or the link of that mail to unsubscribe would not work.
     */
    private function proposesOrAnswers(object $user): bool
    {
        return app(AuthorizationServiceInterface::class)->can($user, TransparencyPermissions::MANAGE)
            || (app(PortalSettingsInterface::class)->takesAgendaProposals() && $this->isMember($user))
            || ($user instanceof UserModel && app(AgendaProposalServiceInterface::class)->hasProposed($user->id));
    }

    /**
     * @param  string  $field  where the form shows the message
     * @param  string  $texts  whose texts say it: `requests` or `proposals`
     */
    private static function counted(Limit $limit, string $field, string $texts): Limit
    {
        $message = 'transparency::messages.'.$texts.'.too_many';

        return $limit
            ->response(static fn (Request $request, array $headers): SymfonyResponse => $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['error' => 'too_many_requests', 'message' => __($message)], 429, $headers)
                : back()->withErrors([$field => __($message)])->withHeaders($headers));
    }

    /**
     * Gives back the hit of a request that validation refused: nothing was saved.
     */
    public static function refundRequestHit(Request $request): void
    {
        self::refundHit($request, self::REQUESTS_LIMITER);
    }

    /**
     * The same for a proposal for the agenda.
     */
    public static function refundProposalHit(Request $request): void
    {
        self::refundHit($request, self::PROPOSALS_LIMITER);
    }

    private static function refundHit(Request $request, string $limiter): void
    {
        $account = self::accountKey($request);

        foreach ([$limiter.'-hour:', $limiter.'-day:'] as $prefix) {
            // The throttle stores the key hashed or as it is, by the framework's setting: only a
            // counter that exists is lowered, so the other spelling never goes below zero
            foreach ([md5($limiter.$prefix.$account), $limiter.':'.$prefix.$account] as $key) {
                if (RateLimiter::attempts($key) > 0) {
                    RateLimiter::decrement($key);
                }
            }
        }
    }

    private static function accountKey(Request $request): string
    {
        return (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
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
     * Whoever saves an assembly: the notices compare it with what members last heard of
     */
    private function tellMembersOfAssemblies(): void
    {
        AssemblyModel::created(static fn (AssemblyModel $assembly) => app(AssemblyNoticesInterface::class)->changed($assembly->id, null));
        AssemblyModel::updated(static function (AssemblyModel $assembly): void {
            if ($assembly->wasChanged(['held_at', 'second_call_at', 'place', 'online_url', 'status'])) {
                app(AssemblyNoticesInterface::class)->changed($assembly->id, $assembly->planBefore());
            }
        });
        AssemblyModel::deleted(static fn (AssemblyModel $assembly) => app(AssemblyNoticesInterface::class)->changed($assembly->id, $assembly->planBefore()));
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

        // A type under another name names all its files again
        $documentsOf = new RefreshMediaUsagesObserver(
            TransparencyDocumentMediaSource::TYPE,
            static fn (Model $type): array => array_values(TransparencyDocumentModel::query()->where('type', $type->getKey())->pluck('id')->all()),
        );
        DocumentTypeModel::created(static function (DocumentTypeModel $type) use ($documentsOf): void {
            if ($type->name !== null) {
                $documentsOf->saved($type);
            }
        });
        DocumentTypeModel::updated(static function (DocumentTypeModel $type) use ($documentsOf): void {
            if ($type->wasChanged('name')) {
                $documentsOf->saved($type);
            }
        });

        $copies = new RefreshMediaUsagesObserver(
            RuleVersionCopyMediaSource::TYPE,
            static fn (Model $model): array => [(string) $model->getKey()],
        );
        $whenCopyShownChanges = new RefreshMediaUsagesObserver(
            RuleVersionCopyMediaSource::TYPE,
            static fn (Model $model): array => $model->wasChanged(['copy_path', 'approved_on', 'assembly_on']) ? [(string) $model->getKey()] : [],
        );

        RuleVersionModel::updated($whenCopyShownChanges->saved(...));
        RuleVersionModel::deleted($copies->deleted(...));
    }
}
