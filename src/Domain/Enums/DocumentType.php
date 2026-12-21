<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * What a document of the archive is: a closed list. The order of the cases is the portal's order.
 * Accounts, budgets and activity reports belong to a fiscal year, and the portal lists them by it.
 */
enum DocumentType: string
{
    /** Actas de asamblea */
    case Minutes = 'minutes';
    /** Convocatorias */
    case Notices = 'notices';
    /** Cuentas anuales */
    case AnnualAccounts = 'annual_accounts';
    /** Presupuesto */
    case Budget = 'budget';
    /** Memoria de actividades */
    case ActivityReport = 'activity_report';
    /** Otros documentos */
    case Other = 'other';

    public function requiresFiscalYear(): bool
    {
        return match ($this) {
            self::AnnualAccounts, self::Budget, self::ActivityReport => true,
            self::Minutes, self::Notices, self::Other => false,
        };
    }

    /** The singular name, for the panel */
    public function label(): string
    {
        return (string) __('transparency::messages.documents.types.'.$this->value);
    }

    /** The heading of its group in the portal */
    public function groupLabel(): string
    {
        return (string) __('transparency::messages.documents.groups.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }
}
