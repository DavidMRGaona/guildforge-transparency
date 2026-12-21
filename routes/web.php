<?php

declare(strict_types=1);

use App\Http\Middleware\KeepOutOfSearchEngines;
use Illuminate\Support\Facades\Route;
use Modules\Transparency\Http\Controllers\TransparencyPortalController;
use Modules\Transparency\Http\Middleware\EnsureAssociationMember;

/*
|--------------------------------------------------------------------------
| Web routes of the transparency module
|--------------------------------------------------------------------------
|
| The module loader already applies the "web" middleware. With `auth`, the
| core's email verification applies too. Every answer from a signed-in
| account (the members-only 403 included) is kept out of search engines.
|
*/

Route::get('transparencia', TransparencyPortalController::class)
    ->middleware(['auth', KeepOutOfSearchEngines::class, EnsureAssociationMember::class])
    ->name('transparency.index');
