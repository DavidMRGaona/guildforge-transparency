<?php

declare(strict_types=1);

use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Http\Middleware\ThrottleWhereListed;
use Illuminate\Support\Facades\Route;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Http\Controllers\AgendaProposalController;
use Modules\Transparency\Http\Controllers\AssemblyCalendarController;
use Modules\Transparency\Http\Controllers\DocumentRequestController;
use Modules\Transparency\Http\Controllers\RuleBookController;
use Modules\Transparency\Http\Controllers\RuleSearchController;
use Modules\Transparency\Http\Controllers\RuleVersionCopyController;
use Modules\Transparency\Http\Controllers\TransparencyDocumentDownloadController;
use Modules\Transparency\Http\Controllers\TransparencyDocumentsController;
use Modules\Transparency\Http\Controllers\TransparencyPortalController;
use Modules\Transparency\Http\Middleware\EnsureAssociationMember;
use Modules\Transparency\Http\Middleware\EnsureMemberHasPublicName;
use Modules\Transparency\Http\Middleware\EnsurePortalPartIsOpen;
use Modules\Transparency\Http\Middleware\EnsureProposalsAreTaken;
use Modules\Transparency\Http\Middleware\EnsureRequestsAreTaken;
use Modules\Transparency\Http\Middleware\KeepOutOfBrowserHistory;
use Modules\Transparency\Http\Middleware\LetSearchEnginesIn;
use Modules\Transparency\TransparencyServiceProvider;

/*
|--------------------------------------------------------------------------
| Web routes of the transparency module
|--------------------------------------------------------------------------
|
| The module loader already applies the "web" middleware. With `auth`, the
| core's email verification applies too. The pages that may be public carry no
| `auth`: EnsurePortalPartIsOpen lets through whoever reads something of them
| and answers the rest as a page for members, and EnsureMemberHasPublicName
| asks a member for the public name `auth` would. Everything else asks for a
| member, whatever is public. Every answer is kept out of search engines, but
| a public page while the settings let them in (LetSearchEnginesIn), and the
| pages a member reads out of the browser's history (KeepOutOfBrowserHistory).
|
*/

Route::get('transparencia', TransparencyPortalController::class)
    ->middleware([
        LetSearchEnginesIn::class,
        EnsurePortalPartIsOpen::for(),
        EnsureMemberHasPublicName::class,
        KeepOutOfBrowserHistory::class,
    ])
    ->name('transparency.index');

// The way in from the public page: `auth` asks to sign in and comes back here, and here to the portal
Route::redirect('transparencia/entrar', '/transparencia')
    ->middleware(['auth', KeepOutOfSearchEngines::class])
    ->name('transparency.sign-in');

// Every published document, searched, filtered and by pages. The limit is per account, where it is
// listed (ThrottleWhereListed), and wide enough for somebody filtering and turning pages
Route::get('transparencia/documentos', TransparencyDocumentsController::class)
    ->middleware([
        'auth',
        KeepOutOfSearchEngines::class,
        EnsureAssociationMember::class,
        ThrottleWhereListed::class.':'.TransparencyServiceProvider::DOCUMENT_LISTS_LIMITER,
        KeepOutOfBrowserHistory::class,
    ])
    ->name('transparency.documents.index');

// No pattern on the id: a malformed one must reach the controller, past `auth` and the membership
// check, and get the same 404 as a draft. The limit counts members only and stays where it is listed
// (ThrottleWhereListed), so its 429 keeps the group's headers
Route::get('transparencia/documentos/{document}', TransparencyDocumentDownloadController::class)
    ->middleware([
        'auth',
        KeepOutOfSearchEngines::class,
        EnsureAssociationMember::class,
        ThrottleWhereListed::class.':'.TransparencyServiceProvider::DOWNLOAD_LIMITER,
    ])
    ->name('transparency.documents.download');

// «Preguntar a la junta» (LO 1/2002, arts. 14.2 and 21): a member asks the board for a document or for
// information. The limit is per account and runs where it is listed, so it counts for an impersonated
// account too.
// With the block hidden in the settings nothing is taken, ahead of the limit.
Route::post('transparencia/solicitudes', [DocumentRequestController::class, 'store'])
    ->middleware([
        'auth',
        KeepOutOfSearchEngines::class,
        EnsureAssociationMember::class,
        EnsureRequestsAreTaken::class,
        ThrottleWhereListed::class.':'.TransparencyServiceProvider::REQUESTS_LIMITER,
    ])
    ->name('transparency.requests.store');

// «Proponer un punto para el orden del día»: taken only while the settings say so, with a limit of
// its own
Route::post('transparencia/propuestas', [AgendaProposalController::class, 'store'])
    ->middleware([
        'auth',
        KeepOutOfSearchEngines::class,
        EnsureAssociationMember::class,
        EnsureProposalsAreTaken::class,
        ThrottleWhereListed::class.':'.TransparencyServiceProvider::PROPOSALS_LIMITER,
    ])
    ->name('transparency.proposals.store');

// The statutes and the internal rules, each on its own page (`?version=` for another published one)
Route::get('transparencia/estatutos', RuleBookController::class)
    ->defaults('kind', RuleKind::Statutes->value)
    ->middleware([
        LetSearchEnginesIn::class,
        EnsurePortalPartIsOpen::for(PortalBlock::Statutes),
        EnsureMemberHasPublicName::class,
        KeepOutOfBrowserHistory::class,
    ])
    ->name(RuleKind::Statutes->routeName());

Route::get('transparencia/normas-de-regimen-interno', RuleBookController::class)
    ->defaults('kind', RuleKind::InternalRules->value)
    ->middleware([
        LetSearchEnginesIn::class,
        EnsurePortalPartIsOpen::for(PortalBlock::InternalRules),
        EnsureMemberHasPublicName::class,
        KeepOutOfBrowserHistory::class,
    ])
    ->name(RuleKind::InternalRules->routeName());

// The PDF of a published version's certified copy: the same checks and limit as the documents
Route::get('transparencia/normas/{version}/copia', RuleVersionCopyController::class)
    ->middleware([
        'auth',
        KeepOutOfSearchEngines::class,
        EnsureAssociationMember::class,
        ThrottleWhereListed::class.':'.TransparencyServiceProvider::DOWNLOAD_LIMITER,
    ])
    ->name('transparency.rules.copy');

// The search box of the portal and of the rules' pages: the site's search limited to the articles
// of the rules the person reads, as JSON. Per account, and tighter per address for whoever is not
// signed in, where it is listed (ThrottleWhereListed)
Route::get('transparencia/normas/buscar', RuleSearchController::class)
    ->middleware([
        KeepOutOfSearchEngines::class,
        EnsurePortalPartIsOpen::for(PortalBlock::Statutes, PortalBlock::InternalRules),
        EnsureMemberHasPublicName::class,
        ThrottleWhereListed::class.':'.TransparencyServiceProvider::RULES_SEARCH_LIMITER,
    ])
    ->name('transparency.rules.search');

// A called assembly as an iCalendar file, for members only (never in the public calendar). No
// pattern on the id: a malformed one gets the same 404 as a cancelled assembly
Route::get('transparencia/asambleas/{assembly}/calendario.ics', AssemblyCalendarController::class)
    ->middleware(['auth', KeepOutOfSearchEngines::class, EnsureAssociationMember::class])
    ->name('transparency.assemblies.calendar');
