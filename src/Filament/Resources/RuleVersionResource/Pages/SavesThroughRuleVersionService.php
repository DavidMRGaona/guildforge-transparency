<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\RuleVersionResource\Pages;

use DateTimeImmutable;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;
use Modules\Transparency\Domain\Enums\RuleVersionRefusal;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;

/**
 * Reads the form's values and turns the service's refusals into errors on the field they are about.
 */
trait SavesThroughRuleVersionService
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function date(array $data, string $key): ?DateTimeImmutable
    {
        $value = $this->text($data, $key);

        return $value === null || $value === '' ? null : new DateTimeImmutable($value);
    }

    private function textRefused(RuleTextNotRecognisedException $exception): ValidationException
    {
        return ValidationException::withMessages(['data.source_text' => $exception->reason->message()]);
    }

    /**
     * The refusal on the field it is about, or in a notice when that field is not in the form
     * (the version changed status since the page was opened).
     *
     * @param  array<string, mixed>  $data
     */
    private function versionRefused(RuleVersionRefusedException $exception, array $data): Halt|ValidationException
    {
        $field = match ($exception->reason) {
            RuleVersionRefusal::TextLocked => 'source_text',
            RuleVersionRefusal::NameMissing, RuleVersionRefusal::NameTaken => 'name',
            RuleVersionRefusal::AssemblyDateMissing => 'assembly_on',
            RuleVersionRefusal::ApprovalDateMissing, RuleVersionRefusal::ApprovalInTheFuture, RuleVersionRefusal::OlderThanTheVersionInForce,
            RuleVersionRefusal::ApprovalAfterTheVersionInForce, RuleVersionRefusal::ApprovalBeforeARepealedVersion => 'approved_on',
            RuleVersionRefusal::RegistrationNotApplicable, RuleVersionRefusal::RegistrationBeforeApproval, RuleVersionRefusal::RegistrationInTheFuture => 'registered_on',
            RuleVersionRefusal::RepealDateMissing, RuleVersionRefusal::RepealBeforeApproval, RuleVersionRefusal::RepealInTheFuture,
            RuleVersionRefusal::RepealAfterTheVersionInForce => 'repealed_on',
            default => null,
        };

        if ($field !== null && array_key_exists($field, $data)) {
            return ValidationException::withMessages(['data.'.$field => $exception->reason->message()]);
        }

        Notification::make()->danger()->title($exception->reason->message())->send();

        return new Halt;
    }
}
