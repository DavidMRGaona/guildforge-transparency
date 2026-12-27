<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Infrastructure\Persistence\Eloquent\Models\SettingModel;
use Modules\Transparency\Domain\Enums\LegalFact;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;

/**
 * Keeps the search documents of the portal's blocks in line with what they show. What changes by
 * itself, as a position that starts or ends some day, waits for the nightly `search:sync`; whether a
 * block has something to show is asked again when its result is read.
 */
final class RefreshPortalBlockSearchDocuments
{
    private const array SHOWN_OF_THE_BOARD = ['position', 'starts_on', 'ends_on', 'sort'];

    private const array SHOWN_OF_A_GRANT = ['grantor', 'purpose', 'year', 'source_withdrawn_at'];

    public static function register(): void
    {
        BoardMemberModel::created(static fn () => self::refresh(PortalBlock::Board));
        BoardMemberModel::deleted(static fn () => self::refresh(PortalBlock::Board));
        BoardMemberModel::updated(static function (BoardMemberModel $entry): void {
            if ($entry->wasChanged(self::SHOWN_OF_THE_BOARD)) {
                self::refresh(PortalBlock::Board);
            }
        });

        GrantModel::created(static fn () => self::refresh(PortalBlock::Grants));
        GrantModel::deleted(static fn () => self::refresh(PortalBlock::Grants));
        GrantModel::updated(static function (GrantModel $grant): void {
            if ($grant->wasChanged(self::SHOWN_OF_A_GRANT)) {
                self::refresh(PortalBlock::Grants);
            }
        });

        // The site's legal texts hold the name, the tax id, the registry and the address. Their cache
        // is renewed after the row is written, so the document is asked for once the request ends:
        // read before that, it would be written again with the old text
        SettingModel::saved(static function (SettingModel $setting): void {
            $legal = array_map(static fn (LegalFact $fact): string => $fact->settingKey(), LegalFact::cases());

            if (in_array($setting->key, $legal, true) && ($setting->wasRecentlyCreated || $setting->wasChanged('value'))) {
                app()->terminating(static fn () => self::refresh(PortalBlock::Association));
            }
        });
    }

    public static function refresh(PortalBlock $block): void
    {
        self::documents()->refresh(static fn (): array => [$block->value]);
    }

    /** Every one again: the settings changed who finds them */
    public static function all(): void
    {
        self::documents()->all(static fn (): array => array_column(PortalBlockSearchSource::BLOCKS, 'value'));
    }

    private static function documents(): StoredSearchDocuments
    {
        return new StoredSearchDocuments(PortalBlockSearchSource::TYPE, 'the blocks');
    }
}
