<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * The types of document the platform brings, with what each one does: minutes record an assembly and
 * are approved, notices are linked from theirs, and accounts, budgets and activity reports belong to
 * a fiscal year. Its value is the key stored with each document, and what a type does follows from
 * that key, never from its name, which an association may change. The order of the cases is the one
 * they come in. The association's own types are only rows (DocumentTypesInterface).
 */
enum DocumentType: string
{
    /** Acta de asamblea */
    case Minutes = 'minutes';
    /** Convocatoria */
    case Notices = 'notices';
    /** Cuentas anuales */
    case AnnualAccounts = 'annual_accounts';
    /** Presupuesto */
    case Budget = 'budget';
    /** Memoria de actividades */
    case ActivityReport = 'activity_report';
    /** Otro documento: always in use, and where a document of an unknown type is shown */
    case Other = 'other';

    public function requiresFiscalYear(): bool
    {
        return match ($this) {
            self::AnnualAccounts, self::Budget, self::ActivityReport => true,
            self::Minutes, self::Notices, self::Other => false,
        };
    }

    /** The singular name it comes with */
    public function originalName(): string
    {
        return (string) __('transparency::messages.documents.types.'.$this->value);
    }

    /** The heading its group comes with in the portal */
    public function originalGroupName(): string
    {
        return (string) __('transparency::messages.documents.groups.'.$this->value);
    }

    /** What it does, for whoever is about to rename it */
    public function behaviour(): string
    {
        return (string) __('transparency::messages.document_types.behaviours.'.$this->value);
    }
}
