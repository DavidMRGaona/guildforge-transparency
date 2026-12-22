<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Modules\Transparency\Application\DTOs\RuleVersionChangesDTO;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleTextRefusal;
use Modules\Transparency\Domain\Enums\RuleVersionRefusal;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleArticleModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Versions of the statutes and the internal rules: their text is parsed into articles on every
 * save, and their status moves from draft to proposal, in force and repealed, with at most one in
 * force and one proposed per kind.
 */
final class RuleVersionServiceTest extends ModuleTestCase
{
    use CreatesRuleVersions;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-03-10 12:00:00'));
    }

    public function test_a_new_version_is_a_draft_with_its_articles_in_order(): void
    {
        $text = "TÍTULO I. GENERAL\nArtículo 1. Nombre.\nLa asociación se llama Ejemplo.\nArtículo 2. Domicilio.\nCalle Mayor, 1.";

        $id = $this->service()->create(RuleKind::Statutes, '  Estatutos de 2027  ', $text);

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertSame(RuleKind::Statutes, $version->kind);
        $this->assertSame(RuleVersionStatus::Draft, $version->status);
        $this->assertSame('Estatutos de 2027', $version->name);
        $this->assertSame($text, $version->source_text);
        $this->assertNull($version->in_force_kind);

        $articles = $version->articles()->get();
        $this->assertSame([0, 1], $articles->pluck('position')->all());
        $this->assertSame(['articulo-1', 'articulo-2'], $articles->pluck('anchor')->all());
        $first = $articles->firstOrFail();
        $this->assertSame(['Título I. GENERAL'], $first->headings);
        $this->assertSame('Artículo 1', $first->label);
        $this->assertSame('1', $first->number);
        $this->assertSame('Nombre', $first->title);
        $this->assertSame('La asociación se llama Ejemplo.', $first->body);
    }

    public function test_a_version_needs_a_name_that_can_be_seen(): void
    {
        foreach (["\u{FE0F}", '  '] as $name) {
            try {
                $this->service()->create(RuleKind::Statutes, $name, "Artículo 1. Nombre.\nLa asociación se llama Ejemplo.");
                $this->fail('A version with nothing to see in its name was kept');
            } catch (RuleVersionRefusedException $exception) {
                $this->assertSame(RuleVersionRefusal::NameMissing, $exception->reason);
            }
        }

        $this->assertSame(0, RuleVersionModel::query()->count());
    }

    public function test_a_text_without_articles_is_not_kept(): void
    {
        try {
            $this->service()->create(RuleKind::InternalRules, 'Normas', 'Solo un párrafo sin artículos.');
            $this->fail('A text without articles was kept');
        } catch (RuleTextNotRecognisedException $exception) {
            $this->assertSame(RuleTextRefusal::NoArticles, $exception->reason);
        }

        $this->assertSame(0, RuleVersionModel::query()->count());
    }

    public function test_changing_the_text_of_a_draft_replaces_its_articles(): void
    {
        $id = $this->draft(RuleKind::Statutes, articles: 3);

        $this->service()->update($id, new RuleVersionChangesDTO(name: 'Reforma', text: "Artículo único. Objeto.\nTodo."));

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertSame('Reforma', $version->name);
        $this->assertSame(['Artículo único'], $version->articles()->pluck('label')->all());
        $this->assertSame(1, RuleArticleModel::query()->count());
    }

    public function test_a_text_that_no_longer_has_articles_leaves_the_version_as_it_was(): void
    {
        $id = $this->draft(RuleKind::Statutes, articles: 2);

        try {
            $this->service()->update($id, new RuleVersionChangesDTO(name: 'Otra', text: 'Nada que reconocer.'));
            $this->fail('A text without articles was kept');
        } catch (RuleTextNotRecognisedException) {
        }

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertNotSame('Otra', $version->name);
        $this->assertSame(2, $version->articles()->count());
    }

    public function test_the_text_of_a_version_in_force_cannot_change_but_its_dates_can_be_corrected(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01');
        $text = RuleVersionModel::query()->findOrFail($id)->source_text;

        $this->assertRefused(RuleVersionRefusal::TextLocked, fn () => $this->service()->update($id, new RuleVersionChangesDTO(
            name: 'Estatutos',
            text: "Artículo 1. Otro.\nTexto.",
            approvedOn: new DateTimeImmutable('2026-05-01'),
        )));

        // The same text sent back by the form is no change
        $this->service()->update($id, new RuleVersionChangesDTO(
            name: 'Estatutos vigentes',
            text: $text,
            approvedOn: new DateTimeImmutable('2026-04-30'),
            registeredOn: new DateTimeImmutable('2026-07-15'),
        ));

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertSame('Estatutos vigentes', $version->name);
        $this->assertSame('2026-04-30', $version->approved_on?->format('Y-m-d'));
        $this->assertSame('2026-07-15', $version->registered_on?->format('Y-m-d'));
    }

    public function test_a_proposal_says_which_assembly_it_is_for_and_there_is_one_per_kind(): void
    {
        $first = $this->draft(RuleKind::Statutes);
        $second = $this->draft(RuleKind::Statutes);
        $rules = $this->draft(RuleKind::InternalRules);

        $this->service()->propose($first, new DateTimeImmutable('2027-04-20'));

        $version = RuleVersionModel::query()->findOrFail($first);
        $this->assertSame(RuleVersionStatus::Proposed, $version->status);
        $this->assertSame('2027-04-20', $version->assembly_on?->format('Y-m-d'));

        $this->assertRefused(RuleVersionRefusal::AnotherProposal, fn () => $this->service()->propose($second, new DateTimeImmutable('2027-04-20')));
        $this->assertRefused(RuleVersionRefusal::WrongStatus, fn () => $this->service()->propose($first, new DateTimeImmutable('2027-05-01')));

        // The other kind has its own proposal
        $this->service()->propose($rules, new DateTimeImmutable('2027-04-20'));
        $this->assertSame(RuleVersionStatus::Proposed, RuleVersionModel::query()->findOrFail($rules)->status);
    }

    public function test_withdrawing_a_proposal_makes_it_a_draft_again(): void
    {
        $id = $this->draft(RuleKind::Statutes);
        $this->service()->propose($id, new DateTimeImmutable('2027-04-20'));

        $this->service()->withdraw($id);

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertSame(RuleVersionStatus::Draft, $version->status);
        $this->assertNull($version->assembly_on);
        $this->assertNull($version->proposed_kind);
        $this->assertRefused(RuleVersionRefusal::WrongStatus, fn () => $this->service()->withdraw($id));
    }

    public function test_bringing_a_version_into_force_repeals_the_one_in_force_until_then(): void
    {
        $old = $this->draft(RuleKind::Statutes);
        $this->assertNull($this->service()->bringIntoForce($old, new DateTimeImmutable('2020-06-01'), new DateTimeImmutable('2020-09-01')));

        $new = $this->draft(RuleKind::Statutes);
        $this->service()->propose($new, new DateTimeImmutable('2027-03-01'));
        $repealed = $this->service()->bringIntoForce($new, new DateTimeImmutable('2027-03-01'));

        $this->assertSame($old, $repealed);
        $oldVersion = RuleVersionModel::query()->findOrFail($old);
        $this->assertSame(RuleVersionStatus::Repealed, $oldVersion->status);
        $this->assertSame('2027-03-01', $oldVersion->repealed_on?->format('Y-m-d'));
        $this->assertNull($oldVersion->in_force_kind);

        $newVersion = RuleVersionModel::query()->findOrFail($new);
        $this->assertSame(RuleVersionStatus::InForce, $newVersion->status);
        $this->assertSame('2027-03-01', $newVersion->approved_on?->format('Y-m-d'));
        $this->assertNull($newVersion->assembly_on);
        $this->assertNull($newVersion->proposed_kind);
        $this->assertSame(1, RuleVersionModel::query()->where('status', RuleVersionStatus::InForce->value)->count());
    }

    public function test_the_other_kind_keeps_its_version_in_force(): void
    {
        $rules = $this->inForce(RuleKind::InternalRules, '2025-01-10');

        $this->assertNull($this->service()->bringIntoForce($this->draft(RuleKind::Statutes), new DateTimeImmutable('2026-01-10')));

        $this->assertSame(RuleVersionStatus::InForce, RuleVersionModel::query()->findOrFail($rules)->status);
    }

    public function test_the_dates_of_a_version_coming_into_force_are_checked(): void
    {
        $this->inForce(RuleKind::Statutes, '2025-01-10');
        $statutes = $this->draft(RuleKind::Statutes);
        $rules = $this->draft(RuleKind::InternalRules);

        $this->assertRefused(RuleVersionRefusal::ApprovalInTheFuture, fn () => $this->service()->bringIntoForce($statutes, new DateTimeImmutable('2027-03-11')));
        $this->assertRefused(RuleVersionRefusal::OlderThanTheVersionInForce, fn () => $this->service()->bringIntoForce($statutes, new DateTimeImmutable('2024-12-31')));
        $this->assertRefused(RuleVersionRefusal::RegistrationBeforeApproval, fn () => $this->service()->bringIntoForce($statutes, new DateTimeImmutable('2026-02-01'), new DateTimeImmutable('2026-01-31')));
        $this->assertRefused(RuleVersionRefusal::RegistrationInTheFuture, fn () => $this->service()->bringIntoForce($statutes, new DateTimeImmutable('2026-02-01'), new DateTimeImmutable('2027-03-11')));
        $this->assertRefused(RuleVersionRefusal::RegistrationNotApplicable, fn () => $this->service()->bringIntoForce($rules, new DateTimeImmutable('2026-02-01'), new DateTimeImmutable('2026-03-01')));

        $this->assertSame(RuleVersionStatus::Draft, RuleVersionModel::query()->findOrFail($statutes)->status);
    }

    public function test_a_version_in_force_can_be_repealed_without_another_one(): void
    {
        $id = $this->inForce(RuleKind::InternalRules, '2025-01-10');

        $this->assertRefused(RuleVersionRefusal::RepealBeforeApproval, fn () => $this->service()->repeal($id, new DateTimeImmutable('2025-01-09')));
        $this->assertRefused(RuleVersionRefusal::RepealInTheFuture, fn () => $this->service()->repeal($id, new DateTimeImmutable('2027-03-11')));

        $this->service()->repeal($id, new DateTimeImmutable('2027-03-10'));

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertSame(RuleVersionStatus::Repealed, $version->status);
        $this->assertSame('2027-03-10', $version->repealed_on?->format('Y-m-d'));
        $this->assertNull($version->in_force_kind);
        $this->assertRefused(RuleVersionRefusal::WrongStatus, fn () => $this->service()->repeal($this->draft(RuleKind::InternalRules), new DateTimeImmutable('2027-03-10')));
    }

    public function test_an_old_version_is_recorded_as_repealed_without_touching_the_one_in_force(): void
    {
        $current = $this->inForce(RuleKind::Statutes, '2020-06-01');
        $old = $this->draft(RuleKind::Statutes);

        $this->service()->recordAsRepealed($old, new DateTimeImmutable('2005-03-01'), new DateTimeImmutable('2020-06-01'), new DateTimeImmutable('2005-05-01'));

        $version = RuleVersionModel::query()->findOrFail($old);
        $this->assertSame(RuleVersionStatus::Repealed, $version->status);
        $this->assertSame('2005-03-01', $version->approved_on?->format('Y-m-d'));
        $this->assertSame('2005-05-01', $version->registered_on?->format('Y-m-d'));
        $this->assertSame('2020-06-01', $version->repealed_on?->format('Y-m-d'));
        $this->assertSame(RuleVersionStatus::InForce, RuleVersionModel::query()->findOrFail($current)->status);
        $this->assertRefused(RuleVersionRefusal::RepealBeforeApproval, fn () => $this->service()->recordAsRepealed(
            $this->draft(RuleKind::Statutes),
            new DateTimeImmutable('2010-01-01'),
            new DateTimeImmutable('2009-01-01'),
        ));
    }

    public function test_an_old_version_cannot_be_dated_after_the_one_in_force(): void
    {
        $this->inForce(RuleKind::Statutes, '2020-06-01');

        $this->assertRefused(RuleVersionRefusal::ApprovalAfterTheVersionInForce, fn () => $this->service()->recordAsRepealed(
            $this->draft(RuleKind::Statutes),
            new DateTimeImmutable('2021-01-01'),
            new DateTimeImmutable('2021-02-01'),
        ));
        $this->assertRefused(RuleVersionRefusal::RepealAfterTheVersionInForce, fn () => $this->service()->recordAsRepealed(
            $this->draft(RuleKind::Statutes),
            new DateTimeImmutable('2005-03-01'),
            new DateTimeImmutable('2021-02-01'),
        ));

        $old = $this->draft(RuleKind::Statutes);
        $this->service()->recordAsRepealed($old, new DateTimeImmutable('2005-03-01'), new DateTimeImmutable('2020-06-01'));
        $this->assertRefused(RuleVersionRefusal::ApprovalAfterTheVersionInForce, fn () => $this->service()->update($old, new RuleVersionChangesDTO(
            name: 'Antiguos',
            approvedOn: new DateTimeImmutable('2020-07-01'),
            repealedOn: new DateTimeImmutable('2020-07-02'),
        )));
    }

    public function test_the_version_in_force_cannot_be_dated_before_a_repealed_one(): void
    {
        $this->repealed(RuleKind::InternalRules, '2018-01-01', '2019-01-01');
        $current = $this->inForce(RuleKind::InternalRules, '2019-01-01');

        $this->assertRefused(RuleVersionRefusal::ApprovalBeforeARepealedVersion, fn () => $this->service()->update($current, new RuleVersionChangesDTO(
            name: 'Normas',
            approvedOn: new DateTimeImmutable('2017-12-31'),
        )));

        // Nothing in force: a new one is still not older than what it follows
        $this->repealed(RuleKind::Statutes, '2018-01-01', '2019-01-01');
        $statutes = $this->draft(RuleKind::Statutes);
        $this->assertRefused(RuleVersionRefusal::ApprovalBeforeARepealedVersion, fn () => $this->service()->bringIntoForce($statutes, new DateTimeImmutable('2017-06-01')));
    }

    public function test_names_are_unique_per_kind(): void
    {
        $this->draft(RuleKind::Statutes, name: 'Estatutos de 2027');
        $other = $this->draft(RuleKind::Statutes, name: 'Otro');

        $this->assertRefused(RuleVersionRefusal::NameTaken, fn () => $this->service()->create(RuleKind::Statutes, ' Estatutos de 2027 ', $this->ruleText()));
        $this->assertRefused(RuleVersionRefusal::NameTaken, fn () => $this->service()->update($other, new RuleVersionChangesDTO(name: 'Estatutos de 2027')));

        // The other kind may use it
        $this->draft(RuleKind::InternalRules, name: 'Estatutos de 2027');
        $this->assertSame(3, RuleVersionModel::query()->count());
    }

    public function test_only_drafts_and_proposals_are_deleted(): void
    {
        $draft = $this->draft(RuleKind::Statutes, articles: 2);
        $inForce = $this->inForce(RuleKind::Statutes, '2025-01-10');

        $this->service()->delete($draft);

        $this->assertNull(RuleVersionModel::query()->find($draft));
        $this->assertSame(0, RuleArticleModel::query()->where('version_id', $draft)->count());
        $this->assertRefused(RuleVersionRefusal::NotDeletable, fn () => $this->service()->delete($inForce));
    }

    public function test_an_unknown_or_malformed_id_is_not_found(): void
    {
        $this->expectException(RuleVersionNotFoundException::class);

        $this->service()->propose('not-a-uuid', new DateTimeImmutable('2027-04-20'));
    }

    /**
     * The database itself keeps one version in force per kind, whatever writes to it.
     */
    public function test_the_table_refuses_a_second_version_in_force_of_the_same_kind(): void
    {
        $this->inForce(RuleKind::Statutes, '2025-01-10');
        $other = RuleVersionModel::query()->findOrFail($this->draft(RuleKind::Statutes));

        $this->expectException(QueryException::class);

        $other->forceFill(['status' => RuleVersionStatus::InForce, 'in_force_kind' => RuleKind::Statutes->value])->save();
    }

    private function assertRefused(RuleVersionRefusal $reason, callable $change): void
    {
        try {
            $change();
            $this->fail('The change was not refused: '.$reason->value);
        } catch (RuleVersionRefusedException $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }

    private function service(): RuleVersionServiceInterface
    {
        return app(RuleVersionServiceInterface::class);
    }
}
