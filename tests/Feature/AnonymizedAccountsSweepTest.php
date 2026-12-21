<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Services\UserServiceInterface;
use App\Domain\Events\UserAnonymized;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Infrastructure\Console\SweepAnonymizedAccountsCommand;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An account anonymized while the module was off never reached its listeners: the sweep does later
 * what they would have done, and only for anonymized accounts.
 */
final class AnonymizedAccountsSweepTest extends ModuleTestCase
{
    use CreatesBoardMembers;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        // The module is enabled after the console application was built: in production the enabled
        // module's provider boots first and registers it
        Artisan::registerCommand($this->app->make(SweepAnonymizedAccountsCommand::class));
    }

    public function test_the_sweep_does_what_the_listeners_missed(): void
    {
        $account = UserModel::factory()->create();
        $other = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $untouched = $this->boardMember('Tesorería', 'Berto Escrito', ['user_id' => $other->id]);
        $gone = $this->request($account);
        $kept = $this->request($other);

        // The module was off: nobody heard the event
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($account->id);
        $this->assertSame($account->id, BoardMemberModel::query()->findOrFail($entry->id)->user_id);

        $this->artisan('transparency:sweep-anonymized')->assertSuccessful();

        $entry = BoardMemberModel::query()->findOrFail($entry->id);
        $this->assertNull($entry->user_id);
        $this->assertSame('Ana Escrita', $entry->display_name);
        $this->assertSame('Presidencia', $entry->position);
        $this->assertSame($other->id, BoardMemberModel::query()->findOrFail($untouched->id)->user_id);
        $this->assertNull(DocumentRequestModel::query()->find($gone->id));
        $this->assertNotNull(DocumentRequestModel::query()->find($kept->id));
    }

    public function test_running_it_twice_changes_nothing(): void
    {
        $account = UserModel::factory()->create();
        $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $this->request($account);
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($account->id);

        $this->artisan('transparency:sweep-anonymized')->assertSuccessful();
        $this->artisan('transparency:sweep-anonymized')->assertSuccessful();

        $this->assertSame(1, BoardMemberModel::query()->whereNull('user_id')->count());
        $this->assertSame(0, DocumentRequestModel::query()->count());
    }

    public function test_an_account_only_deactivated_is_not_touched(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $request = $this->request($account);
        $account->delete();

        $this->artisan('transparency:sweep-anonymized')->assertSuccessful();

        $this->assertSame($account->id, BoardMemberModel::query()->findOrFail($entry->id)->user_id);
        $this->assertNotNull(DocumentRequestModel::query()->find($request->id));
    }

    public function test_a_request_closed_by_an_anonymized_account_loses_the_closer(): void
    {
        $member = UserModel::factory()->create();
        $manager = UserModel::factory()->create();
        $request = $this->request($member);
        $request->update(['closed_by' => $manager->id, 'status' => RequestStatus::Pending]);
        Event::forget(UserAnonymized::class);
        app(UserServiceInterface::class)->anonymize($manager->id);

        $this->artisan('transparency:sweep-anonymized')->assertSuccessful();

        $this->assertNull(DocumentRequestModel::query()->findOrFail($request->id)->closed_by);
    }

    public function test_the_sweep_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'transparency:sweep-anonymized'));

        $this->assertCount(1, $events);
        $this->assertSame('0 3 * * *', $events->first()->expression);
    }

    private function request(UserModel $member): DocumentRequestModel
    {
        return DocumentRequestModel::query()->create([
            'user_id' => $member->id,
            'document' => 'Cuentas',
            'purpose' => 'Verlo',
            'status' => RequestStatus::Pending,
        ]);
    }
}
