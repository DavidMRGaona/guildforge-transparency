<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * A draft is only seen in the panel; a published document is listed in the portal and downloaded by
 * members. Unpublishing takes it back to a draft without deleting anything.
 */
enum DocumentStatus: string
{
    case Draft = 'draft';
    case Published = 'published';

    public function label(): string
    {
        return (string) __('transparency::messages.documents.statuses.'.$this->value);
    }

    /** In the panel: never grey, whose chosen button shows white text on light grey */
    public function colour(): string
    {
        return $this === self::Published ? 'success' : 'warning';
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Draft->value => self::Draft->label(),
            self::Published->value => self::Published->label(),
        ];
    }
}
